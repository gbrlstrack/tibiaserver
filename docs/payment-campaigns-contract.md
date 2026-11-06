# Contrato técnico de campanhas v1

F0 decidido por Strack em 2026-11-05. Este contrato orienta F1–F3 e não autoriza migração, ativação ou reset em produção. Schema de pagamentos v3; PHP 8.1; namespace `Crystal\Payments` e bootstrap existente.

## Regras financeiras

Coins: multiplicador inteiro em centésimos de 100 a 1000; nenhuma fração de coin é aceita na ativação. VIP conserva dias originais. Preço/moeda são os do catálogo. Restituição conserva o total contratado, sem multiplicá-lo novamente. Nenhuma inclusão retroativa de pedido antigo.

Novos pedidos recebem snapshot, inclusive sem campanha. Limite inclusivo: `provider_approved_at <= approval_deadline*1000`; não arredondar a data de aprovação. `policy_version=1`, `approval_seconds=86400`, `approval_deadline=created_at+86400`; aprovação efetiva dentro do prazo conserva contrato mesmo com notificação posterior. Aprovação fora do prazo ou data efetiva ausente abre revisão; nunca descartar dinheiro recebido. Pedidos legados, identificados pela ausência de snapshot, conservam política anterior de aprovação tardia. `provider_approved_at` é UNIX em milissegundos, separado de `provider_updated_at` em milissegundos. Preservar aprovação original nas atualizações subsequentes.

Preferências Mercado Pago podem usar `expires=true`, `expiration_date_from` e `expiration_date_to` ISO8601 conforme [documentação oficial](https://www.mercadopago.com.br/developers/pt/docs/checkout-pro-preferences/additional-settings/term-of-preference). Expiração local ou da preferência não comprova ausência de cobrança; reconciliação continua.

Estorno parcial/total ou contestação bloqueia benefícios pendentes, preserva compras e entregas anteriores e abre revisão. Nenhum débito/punição automática. Excedentes reais são casos próprios. Strack decide sozinho, inclusive exceções; esta decisão substitui a proposta anterior de dupla aprovação independente.

VIP restituído inicia na abertura oficial ou no instante da entrega se posterior. Nunca consumir dias durante manutenção, reiniciar contagem em retry ou estender novamente uma entrega registrada. Instante `benefit_starts_at` e vencimento constam do comprovante.

## Autoridade e configuração

Config externa: `campaigns_enabled` boolean estrito, padrão false; `campaign_admin_account_id` inteiro positivo, sem valor padrão presumido. Só a conta de Strack configurada pode consultar administração, alterar campanha, revisar ou transicionar fase. Ausência/valor inválido recusa administração. Conta vem da sessão; motivo e chave idempotente obrigatórios em POST com CSRF validado pelo controller e autorização repetida no serviço. Canais/prazos de alerta, retenção/exportação, IDs reais e datas ficam para F5.

## Contratos do motor — frente A

`CampaignService(PDO $db,array $options)` recebe environment (`test`/`production`), `campaign_admin_account_id`, `campaigns_enabled=false` (boolean estrito), `allow_internal_offer=false`. Sem relógio PHP de negócio: usar `SELECT UNIX_TIMESTAMP()` na transação depois do lock de ambiente. Testes controlam datas sintéticas no banco.

- `offers(): array`: catálogo enriquecido; chama `offer` por produto sob leitura consistente.
- `offer(string $productId): array`: retorna campos originais do catálogo mais `original_quantity`, `multiplier`, `bonus_quantity`, `total_quantity`, `campaign_id`/`campaign_revision`/`campaign_name` nullable, `restitution_enabled` bool, `launch_id` nullable, `approval_seconds`, `policy_version=1`, `offer_revision` string, `starts_at`/`ends_at` nullable e `timezone`.
- `selectForOrder(string $productId,?string $expectedRevision): array`: exige transação e lock de ambiente; retorna a mesma oferta acrescida de `created_at` e `approval_deadline`. Compara revisão e intervalo inclusivo/exclusivo no momento do pedido. Revisão nula somente quando `allow_internal_offer===true`; browser sempre envia revisão com feature ativa. Colisão inesperada recusa pedido.
- `save(?int $id,array $input,int $actorId,string $reason,string $actionKey,?int $expectedRevision): array`: salva configuração como revisão imutável. Input: public_id, name, environment, starts_at UTC segundos, ends_at nullable, timezone IANA, multiplier inteiro, restitution_enabled bool, launch_id nullable, products array de IDs. Estado inicial draft. Para edição exigir revisão atual.
- `transition(int $id,string $action,int $actorId,string $reason,string $actionKey,int $expectedRevision): array`: `enable`, `pause`, `resume`, `close`. Revisiona ação, ambiente e auditoria atomicamente; `close` final, repetição mesma chave retorna resultado original.
- `list(int $actorId): array`, `get(int $id,int $actorId): ?array`, `history(int $id,int $actorId): array`: consulta administrativa autenticada pelo serviço/controller. Arrays retornam configuração e produtos, estado persistido e efetivo, quantidade de pedidos.

Alterações de estado também incrementam `current_revision` com cópia completa da configuração. Revisões de ofertas incluem revisão do ambiente e campanha, catálogo, produto e termos; devem mudar ao alterar período/estado/produtos/multiplicador. Expiração temporal é revalidada mesmo sem incremento de revisão. Campanha sem fim reserva intervalo infinito. Enabled e paused reservam intervalo por produto/ambiente; closed libera futuro. Configurações financeiras fixas após primeiro snapshot: environment, restitution_enabled e launch_id. Não reabrir campanha expirada ou closed. Repetição idempotente é resolvida antes de verificar revisão antiga.

## Integração de pedidos — frente D

`PaymentService::createOrder(int $accountId,string $productId,string $key,?string $offerRevision=null): array` mantém compatibilidade quando feature desligada; com feature ativa obtém motor e exige revisão de browser. Somente serviços internos explicitamente configurados podem omiti-la. Repetir chave retorna pedido original e snapshot antes de avaliar oferta atual. `quantity` do pedido é total final. Inserir snapshot 1:1 no mesmo commit da criação; nunca reescrever. Pedido mantém preço, moeda, tipo/produto e conta originais.

`applyVerifiedPayment(array $payment): array` recebe adicional `provider_approved_at` nullable; novo contrato exige data em approved. Criar direito de restituição a partir do pagamento elegível mesmo se crédito original falhar. Aprovação sem data cria direito blocked com provider_approved_at null e caso obrigatório; nunca inventar timestamp zero. Validar lançamento e campanha no mesmo ambiente sob lock. Pagamento excedente não cria segundo direito. Right `quantity` = quantidade final do snapshot. Ambiente test usa somente direitos/lançamentos sintéticos test; nunca entrega a destino production.

Fase de ambiente `beta`, `reset_em_manutencao`, `lancamento`. Beta entrega original e registra direito; manutenção persiste aprovação/direito e entrega pendente; lançamento encaminha compra beta ao direito/destino sem criar entrega beta sobre base limpa. Somente `campaign_environments.phase` governa roteamento; lançamento não tem fase concorrente. Estado comercial e `sales_enabled` são independentes de `deliveries_enabled` e fase. Flag global externa de vendas também deve permitir venda; desligar campanha não desliga pagamentos.

`EntitlementService::observe(array $order,array $payment,array $stored,array $snapshot,?array $originalDelivery,int $now): array` é o contrato da frente E chamado por D sob transação, após persistir/travar pagamento e antes do ramo de entrega original. Retorna `allow_original` bool, `review_reason` nullable e overrides nullable `financial_status`/`delivery_status`. Produz direito antes da concessão e decide manutenção, lançamento, atraso, estorno e excedentes. Pedido sem snapshot usa array vazio e conserva legado. Serviço E implementa `deliverRight(int $rightId,...): array` e `resolveCase` com mesma rotina transacional; nenhuma outra frente escreve saldo. Deve revalidar estado financeiro, direito, reset concluído e abertura antes de creditar. Unique por direito conserva idempotência entre runs/operadores. Falha cria pendência; retorno após resposta perdida consulta comprovante existente.

## Auditoria e revisão — frente E

`CampaignAudit`/`CampaignReviewService` compartilham PDO e transação de D. Nomes de métodos internos podem ser coordenados antes de implementação, mantendo contratos: evento append-only obrigatório no mesmo commit do benefício; tentativa operacional persistida por conexão independente após rollback; `openCase` idempotente por pagamento/motivo; `resolveCase` autorizado, motivo obrigatório, chave de ação e hash do conteúdo. A resolução chama rotina financeira compartilhada, nunca edição de saldo. Exceção é lançamento em `myaac_payment_compensations` único por caso, com evidência e destinatário explícitos, sem editar direito ou reabrir restituição. Gera seu próprio evento online. Serviço E expõe `resumePending` com varredura durável de direitos/pendências de manutenção, mesmo após evento do provedor marcado done. Estado open/resolved; falha técnica mantém open. Evidências são JSON filtrado, sem tokens/payload integral.

Ações usam `(environment,action_key)` único, actor/action/request_hash e result_json. Hash diferente com a mesma chave gera `action_conflict`; hash igual devolve resposta persistida sem repetir efeitos. Auditoria nunca é atualizada/apagada pela aplicação. Tentativa é uma linha por resultado, correlacionada; não declarar entrega confirmada antes do commit. Revisão guarda as evidências anteriores e posteriores na auditoria.

## Schema e identidades

Migração `003.sql` e `CampaignSchema::apply(PDO)` não alteram nem apagam unicidades de entrega/outbox originais. Migração é manual CLI, DDL retomável, marker v3 ao final. Novas tabelas não criam campanha ativa ou snapshot retroativo.

| Tabela | Identidade e campos relevantes |
| --- | --- |
| `myaac_payment_launches` | id, unique(environment,public_id), name, opened_at nullable, reset_status, reset_completed_at, revision, created_at/updated_at |
| `myaac_payment_reset_steps` | id, unique(launch_id,step_key), state pending/running/completed, manifest_hash, actor_id, reason, started_at/completed_at, result_json, created_at/updated_at; checkpoint durável de etapas futuras |
| `myaac_payment_campaign_environments` | environment PK; phase, revision, launch_id nullable, sales_enabled, deliveries_enabled, updated_at; lock comum por ambiente; duas linhas padrão sem campanha |
| `myaac_payment_campaigns` | id, public_id, name, environment, state, current_revision, closed_at, created_by, created_at/updated_at; unique(environment,public_id) |
| `myaac_payment_campaign_revisions` | PK(campaign_id,revision); starts_at/ends_at, timezone, multiplier, restitution_enabled, launch_id, approval_seconds, created_by, reason, created_at |
| `myaac_payment_campaign_products` | PK(campaign_id,revision,product_id), FK revisão composta |
| `myaac_payment_campaign_order_snapshots` | order_id PK; campaign_id/campaign_revision/campaign_name nullable, offer_revision, original_quantity, multiplier, bonus_quantity, total_quantity, restitution_enabled, launch_id nullable, approval_seconds, approval_deadline, policy_version, created_at |
| `myaac_provider_payments` | campo adicional nullable provider_approved_at; dados anteriores preservados |
| `myaac_payment_rights` | id, unique(order_id,launch_id), payment_id, account_id, product_type, quantity, state pending/blocked/delivered, review_reason, provider_approved_at, financial_version, created_at/updated_at |
| `myaac_payment_restitutions` | id, unique(right_id), account_id, product_type, quantity, balance_before/after, premium_before_json/after_json nullable, benefit_starts_at/expires_at nullable, actor_type/id, delivered_at |
| `myaac_payment_restitution_outbox` | id monotônico próprio, unique(restitution_id), account_id, event_type, created_at |
| `myaac_payment_restitution_consumers` | world_id PK, last_event_id, updated_at; cursor separado do original |
| `myaac_payment_review_cases` | id, environment, order_id, payment_id/right_id nullable, reason, state, evidence_json, resolution/resolved_by/resolved_at nullable, created_at/updated_at, case_key; unique(environment,case_key), unique(payment_id,reason) |
| `myaac_payment_actions` | id, environment, action_key, actor_id, action, request_hash, result_json, created_at; unique(environment,action_key) |
| `myaac_payment_audit` | id, environment, event_type, actor_type/id, campaign_id/order_id/payment_id/right_id/case_id nullable, correlation_id, reason, before_json/after_json, created_at |
| `myaac_payment_compensations` | id, unique(case_id), account_id, product_type, quantity, balance_before/after, premium_before_json/after_json, benefit_starts_at/expires_at, actor_id, reason, evidence_json, created_at |
| `myaac_payment_compensation_outbox` | id, unique(compensation_id), account_id, event_type, created_at |
| `myaac_payment_compensation_consumers` | world_id PK, last_event_id, updated_at |
| `myaac_payment_attempts` | id, environment, correlation_id, origin, order_public_id/external_id nullable, result, error_code, duration_ms, created_at |

IDs financeiros BIGINT UNSIGNED, contas INT UNSIGNED; quantidades INT UNSIGNED; timestamps UNIX UTC segundos, aprovação e versão do provedor milissegundos. FK RESTRICT preserva histórico. Sem ON DELETE CASCADE. Launch é identidade estável, nunca ID de execução. Reset `not_started`, `running`, `completed`, com marca de conclusão antes de qualquer restituição; etapa futura operacional não é executada pela migração.

## Ordem de locks e erros

Todas as novas operações financeiras/campanhas: ambiente → lançamento/campanhas em ID crescente → pedido → pagamento → direito/caso em ID crescente → conta(s) em ID crescente. Leitura inicial para localizar ambiente é permitida, mas após lock revalidar identidade. Criadores serializam no ambiente antes de travar conta para idempotência. Não chamar API externa mantendo locks. Ordem é obrigatória também em revisão manual, transição e restituição; autores de escritores existentes devem coordenar barreira de manutenção na F3.

Códigos sanitizados: `campaigns_disabled`, `campaign_admin_forbidden`, `invalid_campaign`, `invalid_multiplier`, `fractional_coins`, `invalid_period`, `invalid_timezone`, `unknown_product`, `campaign_not_found`, `campaign_revision_conflict`, `campaign_closed`, `campaign_expired`, `campaign_overlap`, `campaign_selection_conflict`, `campaign_contract_locked`, `offer_revision_required`, `offer_outdated`, `transaction_required`, `action_conflict`, `invalid_action_key`, `reason_required`, `approval_date_missing`, `approval_after_deadline`, `launch_not_ready`, `delivery_paused`, `right_blocked`, `financial_review`, `excess_payment`. Erros não revelam credenciais. Oferta desatualizada retorna catálogo atual sem criar cobrança e exige nova confirmação.

## Propriedade e validação

F1 (validada externamente por Strack em 2026-11-05): agente foundation é dono de schema/003, CampaignSchema, migrate, campaign-schema e deste contrato. F2: mesmo agente foundation possui A/CampaignService e testes próprios; outro agente possui B/C controllers/templates comprador e administração, sem PageController; agente E possui EntitlementService, auditoria/revisão/restituição e tela própria; root D possui PaymentService/PageController/RecoveryWorker/MercadoPago, consumidor Lua, operação e shared files. Ninguém altera schema/contratos sem avisar dependentes.

Fixtures/teste F1 em `payments/tests/campaign-schema.php`: valida DSN exato de socket isolado e banco sintético antes de abrir PDO; cria bancos próprios aleatórios, contas sintéticas, cenário legado v2 com entrega/outbox, retomada v3 parcial, repetição e FKs/uniquidades. Não carrega configuração MyAAC ou produção. Evidências de execução são registradas separadamente; existência de teste não comprova execução.

## Evidência F1 em 2026-11-05 — parcial

Schema, contrato e fixtures escritos; lint PHP passou em CampaignSchema, migrate, campaign-schema e schema existente; `git diff --check` passou. Inspeção estática confirmou FK RESTRICT e preservação dos índices originais, sem alteração de contas ou snapshots retroativos.

Execução de `php crystalserver-myacc/payments/tests/campaign-schema.php` neste sandbox falhou antes de criar qualquer banco: PDO MySQL `SQLSTATE[HY000] [2002] Operation not permitted` ao abrir o socket isolado. Root reproduziu o mesmo bloqueio. Socket/config existem e DSN foi conferido sem imprimir credenciais. Não há evidência de SQL/migração executada nesta fase; F1 permanece parcial e F2 depende dessa validação.

Com acesso permitido ao socket isolado, executar no diretório do repositório:

```sh
php crystalserver-myacc/payments/tests/campaign-schema.php
php crystalserver-myacc/payments/tests/schema.php
```

O primeiro cria e remove apenas bancos sintéticos aleatórios pelo socket `/tmp/crystal-payments-test/mysql.sock`; o segundo usa o teste legado de migração com expectativa atualizada para versão 3. Nenhum deles carrega configuração real. Não executar migração no banco de produção para contornar esse bloqueio.

Na tentativa externa seguinte, Strack reportou `Connection refused` nos dois testes. A inspeção encontrou socket/PID antigos e nenhum servidor de testes atendendo. A tentativa de iniciar MariaDB isolado pelo agente falhou no bind do socket com `Operation not permitted`, em `/tmp/crystal-payments-test/campaign-mysql.log`. Isso não é resultado de migração nem valida o schema.

Para iniciar a fixture existente e executar ambos os testes fora do sandbox:

```sh
bash /home/tibiaserver/crystalserver/docs/test-payment-campaigns.sh
```

O runner valida a configuração sintética, datadir e rede TCP desabilitada; inicia apenas o banco isolado quando necessário e encerra somente o processo que iniciou. Não inicializa/recria a fixture nem carrega configuração real. Pode ser chamado como `tibiaserver` ou como root, que delega a esse usuário. `bash -n` e `git diff --check` passaram; execução completa continua pendente de acesso externo ao socket.


## Fechamento da F1 — evidência externa de Strack

Em 2026-11-05, Strack executou `docs/test-payment-campaigns.sh` no terminal da VPS, fora do sandbox, e enviou a saída completa: `PASS: 43 campaign schema checks: fresh/existing/partial/replay, immutable legacy, identities, FK preservation and synthetic financial fixtures.` O teste legado também concluiu: `Migration checks passed: empty core schema, representative synthetic accounts, partial DDL recovery, replay and unsafe engine rejection.` O runner terminou com `F1: ambos os testes de migração passaram.`

Essa execução valida a fundação dos commits `3ef7544f` e `e9e00515` em bancos sintéticos; o coordenador não executou SQL pelo sandbox. F1 concluída e frentes F2 liberadas. O bloqueio de sockets do sandbox permanece, portanto novos testes SQL exigem execução externa e evidência própria. Nenhuma migração/campanha/reset real foi executada por esses testes.


## Implementação F2/F3 — checkpoint para teste SQL

Motor no commit `09258e06`; interfaces no commit `54602ce0`; adaptador de aprovação/expiração no commit `03581586`. Coordenador concluiu a integração inicial de PaymentService, PageController, worker, EntitlementService, auditoria, revisão administrativa e notificações online. Os arquivos deste checkpoint constam do commit que introduz esta atualização; não atesta homologação SQL nem prontidão de produção.

- `PaymentService::offers()` expõe ofertas reais; criação salva snapshot na mesma transação. Schema v2 conserva caminho legado; schema v3 serializa operações no ambiente. Snapshot existente é processado mesmo quando `campaigns_enabled=false`.
- `PaymentService::resumeOriginal(orderId,paymentId)` revalida o pagamento persistido e usa a entrega original; `setPaymentRefresher(callable)` é configurado pelo RecoveryWorker para consulta externa antes de retomar pendências. `resumePending(limit)` encaminha ao serviço de direitos.
- `EntitlementService::observe/afterOriginal/recordFailure` compartilham a transação original. `deliverRight`, `resolveCase`, `resumePending`, `phaseTransition`, `listCases/getCase` são os contratos reais. Aprovação ausente/tardia/inconsistente, estorno, excedente e limites geram pendências auditadas. Tentativas de pagamento/restituição/revisão são registradas depois de commit/rollback; não são comprovantes de entrega.
- Rotas administrativas `payment_campaigns` e `payment_reviews` verificam actor antes de acessar dados. Motivo, CSRF, confirmação e chave idempotente são obrigatórios. Preparar campanhas com aplicação a novos pedidos desativada é permitido; contratos anteriores permanecem válidos.
- A manutenção financeira não executa reset nem para o servidor. Abertura exige marca de limpeza concluída/checkpoints; nenhuma tela permite fabricar essa marca. Procedimento concreto de reset e barreiras dos demais escritores continuam dependências F3/F4/F6.
- Consumidor Lua mantém cursores separados para entrega original, restituição e compensação. IDs BIGINT permanecem strings; captura antes de refresh; falha de refresh não confirma nenhum lote. Schema antigo e falhas de uma fonte não interrompem refresh periódico.

Validação executada pelo coordenador em 2026-11-05: PHP puro 34 motor + 34 UI + 68 provedor + 7 auditoria/revisão = 143 verificações; Lua passou nos cenários de três outboxes, precisão BIGINT, lote capturado, falhas, cache/schema v2, sessões múltiplas, replay e VIP. Lints e `bash -n` passaram. Esses testes não acessam banco, jogo nem provedor reais.

O runner `docs/test-payment-campaigns.sh` foi ampliado para executar também `campaigns.php`, `campaign-admin.php` e `campaign-payments.php`, além das suítes puras e Lua. Todos os testes SQL novos criam seus próprios bancos sintéticos e os removem ao final. `campaign-payments.php` executa regressões service/page/recovery/review-recovery numa fixture v3 descartável e cobre snapshots, replay, prazo, revisão, rollback, manutenção, lançamento sintético, duas restituições concorrentes, VIP e compensações. SQL e regressões novas AINDA NÃO EXECUTADOS neste checkpoint. A saída externa de Strack continua necessária; não marcar F2/F3 completas nem ativar campanha antes da validação e das demais condições do plano.


## Homologação externa seguinte — falha de concorrência e correção

Strack enviou nova saída do runner em 2026-11-05 sobre `4aeb9a23`: migrações 43 + regressão passaram; provedor 68 e UI 34 passaram; motor SQL/puro passou em 77 verificações; administração SQL passou em 13. Regressões de catálogo/serviço/concorrência de entrega original, página (24), recovery (15) e reconciliação de 606 tentativas passaram. A suíte `campaign-payments.php` parou na restituição concorrente: `concurrent_restitution_failed:right_blocked`, depois `concurrent_restitution_process`. Não há PASS dessa suíte nem da F2/F3 inteira.

Revisão estática do coordenador e agente A identificou: `lockedRight` estabelecia o read view do InnoDB com `rightIdentity` antes de esperar pelo bloqueio do ambiente. Depois da entrega concorrente, o lock do direito lia `delivered`, mas o SELECT simples do comprovante podia continuar no snapshot anterior, sem enxergar a restituição recém-commitada. A combinação produzia `right_blocked` para uma repetição que deveria devolver o comprovante.

Correção: bloquear o ambiente antes da leitura de identidade, e consultar o comprovante na seção crítica com `FOR UPDATE` (current read). Não liberar direitos bloqueados nem retirar proteção financeira. A regressão agora mantém o lock de ambiente no coordenador, espera os dois processos entrarem em `LOCK WAIT` (metadados da instância sintética), libera o lock e exige o mesmo comprovante nos dois processos, 100 repetições por processo, um crédito, uma restituição/outbox e nenhum caso financeiro artificial. O teste aguarda/recolhe ambos os processos antes da limpeza mesmo se houver falha na observação.

Lint, diff check e 7 verificações puras de pagamentos passaram após a correção. O cenário SQL corrigido ainda requer execução externa com o mesmo runner; não atribuir PASS antecipado. O usuário sintético dos testes precisa poder observar `information_schema.INNODB_TRX` para a barreira determinística.


## Runner completo aprovado após correção — evidência externa

Em 2026-11-05, Strack executou novamente `docs/test-payment-campaigns.sh` sobre o commit `9058f608` e enviou saída integral com conclusão `Campanhas: componentes e integração SQL passaram.` Resultados: schema campanhas 43; regressão de migração; provedor 68; UI pura 34; motor campanhas 77; administração SQL 13; serviço legado com concorrência; página 24; recovery 15; reconciliação de 606 tentativas; pagamentos de campanhas 57; consumidor Lua com três fontes/cursores. A restituição concorrente corrigida passou: ambos os processos retornam o mesmo comprovante, com 100 replays por processo, crédito e notificação únicos.

Evidência recebida do terminal externo de Strack, não de execução SQL pelo coordenador no sandbox. A fixture inclui transição/reset sintéticos do livro financeiro; não equivale a reset integral do mundo/personagens, restauração representativa, cliente real, falta de espaço ou validação de todas as falhas da F4. Nenhuma campanha real ativada. Próxima frente: operação, alertas/relatórios/exportação, manifesto de reset e cenários restantes de homologação.


## Extensão operacional — schema v4 e validações preparadas

Após o runner completo `9058f608`, a revisão A/F identificou pendências de operação: divergência de valor verificada ficava só no evento técnico; scan de direitos podia priorizar sempre um item com erro; listagem de casos limitava a descoberta dos mais antigos; referências de direito adulteradas podiam não gerar alerta. O contrato foi ampliado de forma coordenada, com DDL sob responsabilidade única do coordenador.

Migração aditiva `004.sql`, aplicada por `CampaignSchema::apply` depois da v3: `myaac_payment_recovery_cursors` (PK ambiente/stream), `myaac_payment_recovery_queue` (PK ambiente/stream/item, tentativas, prazo de retry, lease, estado/erro) e `myaac_payment_observations` (evidência filtrada/hash único, vínculo pedido/pagamento/caso). Marker v4 ao final; testes de migração agora também cobrem interrupção da v4 preservando cursor e tentativas. Nenhum contrato anterior ou chave original de entrega foi removido.

`CampaignRecoveryQueue` e integração E (commit `725d2f66`) oferecem descoberta com cursor persistido, limite global por rodada, lease de 60s, backoff e caso bloqueado após 12 falhas, tudo com proteção de revisão/lease. Stream `right` identifica direito; `original` identifica pagamento. Dados rejeitados por valor/identidade não entram como candidatos a entrega. Schema v3 permanece compatível por fallback. O reconciliador avança segmentos mesmo com erro transitório e volta ao início após a varredura; pedidos continuam persistidos para revisita.

`PaymentService::quarantinePayment` preserva pagamento de valor divergente, observação e caso sem conceder benefício. Repetir a mesma evidência não duplica caso/observação; nova evidência financeira posterior reabre caso resolvido com auditoria, sem débito automático nem nova compensação implícita. Notificação antiga não invalida prova mais recente. Um pagamento legítimo distinto não perde seu contrato por causa de um segundo pagamento de valor errado. Se o provedor corrigir o valor do pagamento em quarentena, a revisão continua exigindo decisão explícita; a evidência original permanece consultável. `refreshVerifiedPayment` permite reconsulta do caso divergente, sem transformar observação em autorização de entrega. Cumprir contrato continua exigindo valor correto; compensação é lançamento explícito de Strack.

`CampaignOperations::report(actorId)` é somente leitura, autorizado antes do SQL e separado por ambiente. Mostra casos/idade/atraso de 24h, fila de notificações e recuperação, erros recentes, conciliação de quantidades por coins/VIP, divergências de contrato/conta/pagamento e ausência de direito, além dos registros de backup/exportação. Direitos e saldos nunca são corrigidos por esse relatório. `payment_reviews` pagina casos abertos mais antigos; notificações rejeitadas antes da identidade financeira ficam visíveis como conferência técnica, sem afirmar compra elegível. CLI `payments/bin/operations.php --report` exige configuração privada e identidade administrativa configurada.

Arquivamento local implementado em `5eaf340b`; detalhes em [backup e auditoria](payment-campaign-archive.md). Strack autorizou destino LOCAL por ora: `/home/tibiaserver/payment-campaign-artifacts`, com subdiretórios privados `backups/daily`, `backups/monthly` e `audit`. Rotina não foi executada sobre banco real nem agendada. Eventos de geração permitem ao painel consultar metadados sem abrir backups privados; falhas CLI são registradas como tentativas quando o banco estiver acessível. Restore de fixture é teste separado; a geração de dump não atesta restauração de produção.

Novas suítes SQL preparadas: `campaign-recovery.php` (fila/equidade/exaustão/replay/paginação/refund), `campaign-operations.php` (quarentena, decisão, alertas/paginação/invariantes e reconciliador com item problemático), `campaign-faults.php` (`b0aa1567`: commit sem resposta, rollback e corrida manual/automática/webhook, limites de horário e campanha sem restituição), `campaign-archive.php` (dump/restore em bancos próprios, 24 tabelas não vazias incluindo livros, filas, observações e reset). Runner inclui todas. Banco/instância são sintéticos; nenhum reset de mundo ou restauração real executados.

Validação local: 176 verificações PHP puras passaram, incluindo 7 verificações de isolamento da suíte de falhas que NÃO executam os cenários financeiros. Lint PHP, `bash -n` e diff check passaram. Migração v4, novos cenários SQL e restore AINDA aguardam execução externa por Strack. O PASS anterior continua válido para seu código histórico; não comprova estas alterações novas. F2/F3/F4 não estão integralmente concluídas.


## Runner v4 — falha de identidade interna e correção

Em 2026-11-05, Strack enviou saída sobre `b71ada17`: migração de campanhas 58 e regressão de schema passaram; provedor 68, UI 34, motor 77, administração 13, serviço legado/concorrência, página 24, recovery 15, reconciliação de 606 tentativas e campanhas 57 passaram. O runner parou em `campaign-recovery.php` com `excess_preserves_launch_delivery`. Os cenários posteriores de operações, falhas financeiras e dump/restore NÃO foram executados nessa rodada.

Coordenador e agente A confirmaram estaticamente a causa: `array_replace($stored,$payment)` permitia que um array interno carregado de `SELECT p.*`, reaproveitado para outro `external_id`, substituísse o ID novo persistido pelo ID antigo. A comparação com o pagamento do direito deixava de reconhecer o excedente. A mesma construção podia sobrescrever em memória `order_id`, `review_reason` e metadados, contrariando a autoridade da identidade persistida.

Correção: depois dos UPDATEs, reler a linha canônica pelo ID obtido do banco, sob `FOR UPDATE`; não mesclar metadados da entrada sobre o registro interno. O raw continua separado somente para flags verificadas pelo servidor, como conflito de aprovação. A regressão de recuperação agora injeta IDs/revisão/timestamps adulterados e exige caso vinculado ao pagamento real, entrega/comprovante preservados e nenhum crédito extra. A suíte operacional também testa que `review_reason=null` enviado junto à correção de valor não contorna uma quarentena que ainda exige decisão explícita.

Lint dos três arquivos e testes puros direcionados (6 recuperação, 3 operação, 7 pagamentos) passaram. Correção SQL e demais suítes aguardam nova execução externa do mesmo runner. Não atribuir PASS antecipado a recuperação/arquivamento/F4.


## Configuração do acesso administrativo

Strack reportou bloqueio mesmo autenticado na conta indicada. A inspeção da configuração privada confirmou `campaign_admin_account_id` ausente; o ID real ainda não foi consultado pelo agente porque a conexão ao banco real é bloqueada neste ambiente. Não presumir ID por nome/e-mail ou liberar autorização somente pelo endereço da sessão.

Preparado CLI `payments/bin/configure-campaign-admin.php email-da-conta`: consulta somente o ID no banco configurado, exige correspondência única e grava exclusivamente a autorização por ID na configuração privada externa ao Git/webroot. Não muda flags de campanhas/vendas, não migra banco nem concede benefícios. Faz backup 0600 da configuração anterior e mantém inode/modo/ACL do original. Só reescreve configuração literal, recusando código dinâmico para não congelar variáveis/segredos de ambiente; hash impede sobrescrever uma configuração concorrente. Runtime usa lock compartilhado e invalida o OPcache da configuração durante a leitura, inclusive no PHP-FPM; atualização usa lock exclusivo.

Executar na VPS como proprietário do arquivo privado; `PAYMENT_CONFIG_FILE` seleciona o arquivo, com padrão `/home/tibiaserver/payments.php`. A conta vem do lookup `accounts.email`, não de um ID recebido do navegador. Não incluir o arquivo privado ou seu backup em commits. O painel distingue configuração de acesso ausente (503) de conta autenticada sem autorização (403).

Validação: 15 verificações locais de arquivos/privacidade/flags/hash/lock/atualização do cache passaram, também com OPcache CLI habilitado e validação de timestamps desativada; UI pura 34 e lints passaram. Nenhuma configuração real foi alterada pelo agente nem lookup de identidade declarado como concluído. O CLI informa separadamente se o schema de campanhas ainda não estiver instalado.


## Runner v4 completo — evidência externa de 2026-11-06

Strack enviou PASS de todas as suítes alcançadas: schema 58, provedor 68, UI 34, motor 77, administração 13, serviço legado, página 24, recovery 15, reconciliação de 606 tentativas, campanhas 57, fila/recovery 47, operação 36, falhas financeiras 140, arquivamento/dump/restore 52 e Lua. A correção `778f001e` foi validada nos cenários de excedente e metadados internos; fila, quarentena, alertas, resposta perdida após commit, rollback e restauração financeira sintética passaram. Detalhes e limites em [evidências de validação](payment-campaigns-validation.md).

Strack também executou o configurador de acesso e o agente confirmou o ID autorizado persistido na configuração privada. O comando indicou que o schema de campanhas ainda não foi instalado no banco real. Flags de vendas e campanhas não foram alteradas, e não ocorreu migração real. O acesso passou a estar vinculado; abrir o módulo requer instalação controlada separada. Os 15 testes locais de configuração não apareceram na saída externa do runner e são registrados somente como evidência local.


## Preparação da instalação administrativa

Após o vínculo real do administrador, o configurador confirmou ausência do schema de campanhas em produção. Preparado `payments/bin/install-campaign-panel.php` em dois modos separados: `--prepare` gera backup privado e plano recente sem migrar; `--apply` valida o plano/arquivo/configuração, mantém campanhas desativadas e chama o migrador testado. Detalhes em [instalação do painel](payment-campaign-panel-install.md). Nenhuma execução real ou decisão de instalação foi presumida.

O arquivador admite opt-in estrito de backup pré-schema (`f03c3c58`) somente quando a tabela de auditoria está comprovadamente ausente (erro MySQL 1146/42S02), retornando `audit_pending`. Permissões/conexão continuam obrigatórias e exportação sem auditoria continua recusada. O instalador registra o evento adiado depois da migração. Novos testes sintéticos de bootstrap/instalação foram preparados em `campaign-archive.php`; SQL desses novos caminhos ainda pendente, sem invalidar a evidência histórica de 52 verificações do arquivamento anterior.


## Homologação do instalador e backup real — 2026-11-06

Strack confirmou runner completo aprovado, agora incluindo 15 testes de acesso e 66 de arquivamento/instalação sintética. Executou `--prepare`: banco real v2, alvo v4, administrador ID 2, campanhas desativadas, nenhuma migração/reset. Backup de 362325 bytes criado às 00:57:29 UTC; o agente conferiu SHA256 e modo 0600 do plano/dump. Caminhos e hash em [validação](payment-campaigns-validation.md). Restore real permanece não verificado; aplicação real depende da decisão explícita seguinte e da validade de uma hora do plano.


## Instalação administrativa real concluída — 2026-11-06

Strack autorizou instalar o painel e executou `install-campaign-panel.php --apply` na VPS. Saída confirmou `installed=true`, schema v4, administrador ID 2, campanhas desativadas, vendas habilitadas e nenhum reset. Backup utilizado: `20261106T005729Z-6fde46397ad71b77`. O instalador concluiu suas verificações e auditoria; confirmação visual da navegação autenticada permanece pendente. Nenhuma ativação de promoção ou conclusão integral de F4/F5 decorre desta instalação.


## Destino da restituição e validação do formulário — 2026-11-06

Strack confirmou tentativa de salvar `beta-2026`, multiplicador 2,00, restituição marcada e lançamento vazio. Essa combinação era recusada com mensagem genérica. O formulário passa a exigir destino quando há restituição, explicar o cadastro na Revisão financeira e preservar os campos após essa validação. Strack aprovou a identidade de destino `lancamento-oficial`, nome `Lançamento oficial`; aprovação da identidade não significa que o cadastro já tenha sido executado nem autoriza abertura/reset. O cadastro usa a ação operacional existente `create_launch`, sem data de abertura e sem executar entrega.


## Diagnóstico de compra com multiplicador não aplicado — 2026-11-06

Strack relatou compra de R$ 10 com 100 coins recebidos enquanto a campanha estava habilitada no painel em 2,00×. A leitura local da configuração privada confirmou `environment=production`, `campaigns_enabled=false`, `sales_enabled=true`. Esse estado faz `PaymentService::createOrder` usar o catálogo normal sem snapshot de campanha; é um achado da configuração atual, não substitui conferir o registro do pedido real. O sandbox recusou a conexão SQL (2002); contrato, entrega e eventual diferença da compra relatada ainda precisam de inspeção externa.

O painel passa a destacar que habilitar uma campanha não libera a configuração geral, inclusive na situação da tabela e na confirmação da ação. Preparado `payments/bin/inspect-campaign-order.php` para consultar apenas um pedido por código ou ID do provedor, em transação READ ONLY: contrato, pagamentos locais, entrega, direitos, revisões e compensações. A configuração atual e as campanhas atuais são identificadas separadamente do snapshot histórico. O comando não consulta o provedor, não concede benefício e não ativa campanhas. Não foi presumido crédito pendente nem alterado contrato anterior; diagnóstico SQL externo permanece necessário.

O teste da sinalização identificou ainda que o filtro Twig `default(true)` tratava o booleano `false` como vazio e ocultava o aviso anterior. Substituído por teste explícito de variável definida/valor; a regressão cobre configuração desligada e ligada.


## Compra normal confirmada e decisão de correção — 2026-11-06

Strack executou o inspetor somente leitura e confirmou pedido de R$ 10 na conta ID 2, quantidade contratada 100 coins, pagamento aprovado de R$ 10 sem estorno e entrega original de 100 coins. Não havia snapshot de campanha, direito ao lançamento, compensação ou caso de revisão. A configuração geral estava desligada; a campanha `beta-2026` estava habilitada na revisão 2, multiplicador 200, sem fim, sem restituição e sem lançamento vinculado. Não se trata de uma entrega de 200 parcialmente cumprida: o pedido foi registrado no catálogo normal.

Após receber esse diagnóstico, Strack definiu expressamente: próximas compras em 2× coins com restituição no lançamento oficial; complementar a compra anterior com 100 coins por compensação auditada, preservando o pedido original. O destino aprovado continua sendo `lancamento-oficial`, nome `Lançamento oficial`, sem data/abertura/reset. A definição para novas compras não cria retroativamente direito de restituição no pedido normal antigo. Ativação e compensação estão autorizadas, mas ainda não executadas; helpers, verificações atuais de pagamento e homologação sintética serão preparados antes da execução real. Nenhum segundo aprovador é exigido; Strack julga os casos sozinho conforme decisão anterior.

Preparação da correção aprovada concluída: helper de ativação `28289d74`, complemento auditado `3c091ee2`, roteiro privado em `/home/tibiaserver/payment-campaign-artifacts/beta-correction-20261106.sh` (0600). O modo `--apply` executa o runner isolado antes de qualquer efeito real e interrompe em falha. Evidência local/pontos de execução em [correção do beta](payment-campaigns-beta-correction.md). Até este registro não houve ativação nem compensação produtiva pelo agente. A execução real permanece autorizada por Strack, dependendo da VPS porque o sandbox recusou acesso ao banco.


A consulta real do bloqueio confirmou lançamento existente ID 1, nome `Devolução do beta para o lançamento`, com objetivo de restituir o beta na abertura oficial, sem direitos/reset/abertura. O destino já cadastrado pelo usuário será preservado em vez de substituído pela sugestão anterior de código. Adicionado argumento explícito `--launch-id` no helper de ativação; o roteiro privado fixa ID 1 e conserva todas as restrições anteriores. Esse ajuste não concede os 100 coins nem publica a flag por si só: o roteiro ainda precisa concluir os testes e a aplicação autorizada na VPS.


Conclusão real recebida de Strack: runner completo aprovado, bônus 237 e ativação 36 verificações; complemento único de 100 coins concedido pelo caso/compensação ID 1, saldo 200→300, pedido antigo preservado em 100 sem direito retroativo. Campanha `beta-2026` revisão 3 ativa em 2× com restituição no destino ID 1 já existente, apenas oito pacotes de coins; VIP fora. Flag geral e vendas habilitadas. Backup da configuração anterior privado 0600 conferido; nenhum reset ou abertura executado. Detalhes em [correção do beta](payment-campaigns-beta-correction.md). Os recibos concluem essas ações, sem concluir automaticamente a homologação de mundo/reset ou a primeira compra futura com contrato de campanha.
