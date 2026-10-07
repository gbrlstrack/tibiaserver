# Integração de pagamentos

## Requisitos confirmados por Strack

- Recebimentos no Brasil, com Pix e cartão.
- Mercado Pago como referência de provedor.
- Coins compradas são **transferíveis**, vinculadas à conta e utilizáveis na Store dentro do jogo.
- Compra de tempo VIP vinculada à conta, com entrega automática e imediata após a confirmação de aprovação do pagamento.
- Compras de VIP ativo somam os dias comprados ao tempo restante.
- Integração envolvendo site e servidor.

## Pacotes de compra confirmados por Strack

Os valores são em reais (BRL). A quantidade de coins indicada é o total entregue por pacote.

| Coins | Preço |
| ---: | ---: |
| 100 | R$ 10,00 |
| 300 | R$ 30,00 |
| 500 | R$ 50,00 |
| 1.000 | R$ 100,00 |
| 3.200 | R$ 300,00 |
| 5.400 | R$ 500,00 |
| 10.900 | R$ 1.000,00 |
| 27.500 | R$ 2.500,00 |

## Pacotes de tempo VIP confirmados por Strack

Os valores são em reais (BRL).

| Tempo VIP | Preço |
| ---: | ---: |
| 30 dias | R$ 36,00 |
| 90 dias | R$ 102,00 |
| 180 dias | R$ 194,00 |
| 360 dias | R$ 367,00 |

Após a confirmação de aprovação do pagamento pelo provedor, a conta compradora deve receber imediatamente e de forma automática o tempo VIP contratado, sem intervenção manual. A entrega deve funcionar com o jogador online ou offline e refletir no site e no servidor, sem exigir novo login para ativar o VIP de um jogador online.

A confirmação e a entrega seguem as mesmas validações dos pagamentos de coins: retornar à página de sucesso não comprova pagamento, e notificações repetidas não podem conceder o tempo VIP novamente.

## Status e escopo deste planejamento

Planejamento aprofundado em 2026-10-06 e implementação local executada em 2026-10-07 com agentes, revisão independente e commits atômicos. O contrato implementado está em `docs/payments-contract.md`; evidências em `docs/payments-validation.md`, revisão em `docs/payments-review.md` e operação em `docs/payments-operations.md`.

Código do servidor e do site estão neste repositório; o MyAAC está em `crystalserver-myacc/`. A cópia de trabalho separada apontava para o upstream `zimbadev/crystalserver-myacc`, mas seus 14 commits foram reaplicados atomicamente no histórico principal, cujo `origin` é `gbrlstrack/tibiaserver`. Migrações e benefícios foram exercitados exclusivamente em bancos sintéticos. Nenhuma cobrança, migração de produção, implantação ou reinicialização do servidor ativo foi executada. Checkpoints externos e operacionais permanecem abertos.

### Decisões ainda necessárias

| Decisão | Encaminhamento | Bloqueia |
| --- | --- | --- |
| Conta/aplicação Mercado Pago e domínio HTTPS | Strack confirmou indisponibilidade; integração preparada localmente e vendas desligadas | Homologação externa e produção |
| VIP atual baseado em premium | Confirmado por Strack: reutilizar premium | Resolvido para implementação |
| Conta com VIP ilimitado | Confirmado por Strack: bloquear compra e conservar ilimitado | Resolvido para implementação |
| Reembolso/contestação após consumo | Confirmado por Strack: revisão manual, sem débito ou punição automática | Operação manual a homologar |
| Aprovação tardia após pedido expirado | Confirmado por Strack: aceitar pagamento legítimo e revisar pagamentos excedentes | Implementado e validado localmente |
| Meta de entrega imediata | Confirmado por Strack: 5 segundos até crédito e mais 5 segundos para atualização online | Medição com cliente/carga pendente |

A latência começa quando nossa integração consegue confirmar a aprovação no provedor. O tempo de aprovação do cartão, chegada da notificação ou indisponibilidade externa não permite promessa de entrega instantânea absoluta. Durante falhas, o pedido deve permanecer recuperável e mostrar seu estado verdadeiro.

## Evidências do código e riscos a resolver

Caminhos abaixo são relativos a `~/crystalserver`; caminhos do site começam em `crystalserver-myacc/`.

| Componente inspecionado | Situação atual | Trabalho necessário |
| --- | --- | --- |
| `src/account/account.cpp` e `account_repository_db.cpp` | Adição e débito simples usam leitura seguida de sobrescrita; histórico separado. Débito combinado já usa transação e bloqueio | Tornar todos os caminhos concorrentes de saldo seguros e manter histórico consistente |
| `src/account/account_repository_db.cpp::save` | Salva premium com dados da memória | Impedir que save antigo apague VIP recém-comprado |
| `src/server/network/protocol/protocolgame.cpp` | `sendCoinBalance` envia cache; `updateCoinBalance` relê saldo | Atualizar cache e cliente de todos os personagens online da conta |
| `data/libs/systems/vip.lua`, `data/scripts/creaturescripts/player/login.lua` | Benefícios e flag VIP aplicados no fluxo de login | Aplicar/remover benefícios online sem relogar, sem duplicar bônus |
| `data/modules/scripts/gamestore/init.lua` | Store também compra premium e movimenta coins | Unificar semântica de persistência e testar concorrência site/Store |
| `crystalserver-myacc/system/libs/pot/OTS_Account.php` | `setPremDays` usa agora + dias; `save` pode gravar snapshot antigo | Preservar tempo restante e impedir sobrescrita por objetos desatualizados |
| `crystalserver-myacc/login.php::checkPremium` | Atualiza premium por leitura seguida de escrita | Compatibilizar com concessões concorrentes e relógio do servidor |
| `crystalserver-myacc/payments/donate.php` e `system/pages/pagsegurodonate.php` | Legado PagSeguro separa crédito da entrega e aceita referência enviada pelo cliente | Não copiar esse modelo para a nova integração; conta vem da sessão autenticada |
| `crystalserver-myacc/system/migrate.php` e `common.php` | Migrações automáticas; versão observada 36 | Planejar ativação controlada e definir um responsável por versão/schema |

O VIP atual usa o premium da conta (`accounts.lastday`, `premdays`, `premdays_purchased`) e depende de `VIP_SYSTEM_ENABLED`. O KV `account/vip-system` indica aplicação de benefícios; não é fonte de verdade da duração. Verificar somente configurações necessárias, sem imprimir arquivos com credenciais.

O site tem repositório Git próprio, dentro da pasta do servidor, e muitas alterações anteriores. Antes de implementar, registrar o estado dos dois repositórios e separar mudanças existentes. Não adicionar o site inteiro ao repositório pai nem executar `git add -A` indiscriminadamente.

## Arquitetura proposta e contratos

```mermaid
flowchart LR
    A[Jogador autenticado] --> B[Catálogo e pedido no site]
    B --> C[Checkout Mercado Pago]
    C --> D[Webhook autenticado]
    R[Reconciliação periódica] --> E[Consulta e validação na API]
    D --> E
    E --> F[Serviço único de entrega]
    F --> G[Transação: benefício + registro + evento]
    G --> H[Consulta do pedido no site]
    G --> I[Servidor atualiza conta e cliente]
```

### Catálogo e pedido

- Usar identificadores estáveis, por exemplo `coins_100`, `coins_27500`, `vip_30`, `vip_360`.
- Guardar preços em centavos inteiros e moeda `BRL`; evitar ponto flutuante. Os oito pacotes de coins e quatro de VIP são a fonte inicial do catálogo.
- Começar com um pacote por pedido; conta destinatária sempre derivada da sessão autenticada. Compra para terceiros não faz parte deste escopo.
- Congelar no pedido produto, tipo, quantidade de coins/dias, preço, moeda, versão do catálogo e conta. Mudanças futuras no catálogo não alteram pedidos já criados.
- Proteger criação com CSRF, validação de sessão e idempotência local; duplo clique/reenvio não cria cobrança extra involuntária.
- Prever operações para listar catálogo, criar checkout e consultar pedido/histórico somente do titular. Retorno do checkout consulta estado; nunca entrega por parâmetros da URL.

### Modelo de dados lógico

Nomes são propostos; o responsável pelo schema define prefixos e migrações após verificar convenções existentes.

| Entidade | Dados e restrições essenciais |
| --- | --- |
| `payment_orders` | ID público não sequencial, conta, snapshot do produto/preço, moeda, idempotência local, criação/expiração; separar estado financeiro da entrega |
| `provider_payments` | Provedor, ambiente, ID externo, pedido, recebedor, valor/moeda e status verificado; `UNIQUE(provider, environment, external_id)`, independente do status |
| `payment_deliveries` | `UNIQUE(order_id)` garante uma concessão por pedido; vínculo ao pagamento aceito, quantidade, saldo/prazo anterior e posterior, instante e versão da regra |
| `payment_events` | Recebimentos e tentativas processáveis, erro sanitizado, próximo processamento e correlação; política de retenção para dados pessoais |
| `payment_outbox` | Evento persistente de atualização da conta, versão/evento, tentativas e confirmação por consumidor/mundo quando necessário |

Estados locais de pagamento: `created`, `pending`, `approved`, `rejected`, `cancelled`, `expired`, `refunded`, `charged_back`. Mapear estados oficiais da API escolhida; não assumir nomes iguais nas APIs Orders e Preferences. Pagamento parcial reembolsado e contestação aberta precisam de registro próprio sem apagar o histórico anterior.

Estados de entrega: `not_ready`, `pending`, `delivered`, `failed_retryable`, `manual_review`. Um pagamento aprovado pode aguardar recuperação da entrega. Estorno não apaga uma entrega registrada nem libera sua chave de unicidade.

Um pedido pode receber várias tentativas. Somente um pagamento válido concede o pacote. Se duas tentativas realmente forem pagas, registrar a segunda como pagamento excedente para tratamento/reembolso conforme política; não sumir com o dinheiro nem entregar duas vezes silenciosamente.

### Confirmação e entrega

1. Validar assinatura do webhook conforme documentação da modalidade escolhida e persistir o evento de forma durável. Confirmar recebimento HTTP apenas após garantir recuperação; falha antes disso deve permitir nova tentativa do provedor.
2. Buscar o pagamento na API usando credencial do servidor. Validar aprovação final, ambiente, recebedor, referência do pedido, valor bruto e moeda. Taxas do provedor não mudam o preço esperado.
3. Não confiar em payload recebido, redirecionamento, e-mail do pagador ou conta enviada pelo navegador para conceder benefício. Consultas usam host fixo do provedor, nunca URL arbitrária recebida.
4. Chamar o mesmo serviço de entrega pelo webhook e pela reconciliação. Chamadas externas ficam fora da transação SQL.
5. Serializar transições financeiras por pagamento e rejeitar snapshots antigos por versão/instante confiável do provedor, quando disponível; caso contrário, usar consulta serializada e reconsulta controlada. Um estorno já conhecido não pode ser revertido por uma aprovação atrasada. Alterações externas posteriores à consulta são reconciliadas pela política de compensação.
6. Em transação curta: bloquear registros na ordem documentada, verificar entrega anterior, atualizar conta, registrar benefício/histórico, marcar entrega e criar evento de atualização. Tudo confirma junto ou tudo reverte.
7. Coins: incrementar apenas `accounts.coins_transferable` e registrar a operação no histórico compatível com o jogo.
8. VIP: para conta finita, calcular `max(vencimento_atual, instante_da_entrega) + dias * 86400`, preservando frações do tempo restante. Manter campos derivados coerentes com o modelo existente; não chamar simplesmente o setter que reinicia a contagem.
9. O servidor consome a outbox apenas para reler estado, atualizar cache e benefícios e notificar o cliente. Reprocessar evento nunca concede coins ou dias novamente. Executar alterações do jogador na thread apropriada.
10. Tratar jogadores offline pelo banco e próximo login; com jogo parado, o benefício continua persistido. Ao retornar, o servidor recupera atualizações pendentes. Eventos antigos devem reler o estado atual, não restaurar snapshots antigos.

Banco é a autoridade proposta do saldo e do vencimento. Essa arquitetura depende da correção de **todos** os escritores concorrentes no PHP, C++ e Lua antes de habilitar vendas. Acrescentar uma transação apenas ao webhook não resolve sobrescritas posteriores.

### Recuperação e operação

- Worker com tentativas limitadas por execução, espera progressiva e retomada após reinício; falhas persistentes entram em revisão com motivo visível.
- Reconciliação periódica de pedidos sem confirmação, pagamentos aprovados sem entrega e alterações financeiras posteriores. Usar paginação/cursor e limites do provedor; intervalos devem ser configuráveis.
- Retry de checkout usa a mesma identidade da tentativa. Se a modalidade não garantir idempotência remota no endpoint escolhido, reconciliar criação incerta antes de criar outra sessão.
- Proteger credenciais fora do webroot/Git, separar teste/produção, exigir HTTPS e não armazenar dados de cartão. Sanitizar logs e não registrar tokens/payloads completos por padrão.
- Definir política para reembolsos/contestações; nenhuma retirada ou suspensão automática sem regra acordada. Compensações, se aprovadas, usam registros próprios e não permitem saldo unsigned negativo.

## Etapas, entregáveis e checkpoints

Cada checkpoint exige evidência anexada ao plano/relatório e commits identificados por repositório. Não marcar concluído por existir código sem validação.

### E0 — Preparação e decisões

- Inventariar versões PHP, extensões, MySQL/MariaDB, engines, build ativo e configurações relevantes; confirmar correspondência entre código e binário em execução.
- Registrar baseline dos dois repositórios sem coletar segredos; verificar permissões e preparar ambiente de teste isolado com dados sintéticos ou anonimizados.
- Confirmar decisões de produto pendentes; conferir domínio/HTTPS e disponibilidade da aplicação Mercado Pago.
- Escolher Checkout Pro via Preferences ou Orders conforme suporte da aplicação e ambiente; registrar a escolha e não misturar contratos das duas APIs.
- Confirmar plano de backup/restauração e infraestrutura dos workers, sem ativar cobranças.

**CP0:** [ ] Baseline registrado; ambientes separados; decisões bloqueadoras identificadas com responsável; API escolhida e compatibilidade demonstrada.

### E1 — Contratos e persistência

- Publicar contrato versionado do catálogo, pedidos, pagamentos, entrega, erros e outbox.
- Especificar estados/transições, chaves únicas, precisão monetária, bloqueios e limite de valores; mapear multiworld e titularidade por conta.
- Definir quem escreve cada campo premium e como saves comuns preservam alterações concorrentes; tratar VIP ilimitado.
- Entregar a migração inicial nesta etapa, sob um único responsável por tabelas compartilhadas e números de versão; distinguir migração do site e migração do servidor.
- Produzir fixtures dos 12 pacotes, pedidos e eventos de exemplo sem dados reais.

**CP1:** [ ] Contratos revisados pelas frentes site/servidor; migração aplicada em banco vazio e cópia representativa; retomada e falha de migração avaliadas; preço/conta não podem ser alterados pelo cliente.

### E2 — Implementação paralela após CP1

**E2-A — Serviço de pedidos, entrega e persistência (backend):** consumir o schema entregue em E1; qualquer evolução de migração retorna ao coordenador. Implementar catálogo, snapshots, autorização, transações, unicidade, concessão coins/VIP, histórico e outbox; corrigir escritores PHP existentes com o mesmo contrato. Entrega precisa aceitar simulações internas sem acessar dinheiro real.

**CP2-A:** [ ] Evento repetido, webhook concorrente com reconciliação e falha no meio da transação produzem exatamente uma concessão; compra simultânea com login/save PHP preserva saldo e prazo.

**E2-B — Provedor e recuperação:** adapter Mercado Pago, criação de checkout, assinatura, consulta de pagamento, normalização de estados, recebedor/ambiente, retries e reconciliação. Chama serviço E2-A; não escreve saldo diretamente.

**CP2-B:** [ ] Aprovação válida alcança serviço de entrega; assinatura/dados divergentes não concedem nada; timeout/429/5xx ficam recuperáveis; mensagens fora de ordem não repetem crédito; nenhum segredo nos logs.

**E2-C — Servidor e atualização online:** corrigir operações C++/Lua de saldo e premium; consumidor da outbox; atualização real da Store, benefícios VIP e vencimento online; contemplar todas as sessões/personagens e mundos da conta.

**CP2-C:** [ ] Crédito concorrente com gasto/save não se perde; VIP ativo soma dias; jogador recebe coins e benefícios sem relogar; save/logout/restart não remove compra; evento repetido não duplica bônus.

**E2-D — Interface do site:** catálogo separado em coins/VIP, confirmação do pacote/preço, checkout, retorno pendente, histórico e página de pedido. Usar API contratada e fixtures até backend disponível. Não mostrar entrega concluída apenas porque pagamento foi aprovado.

**CP2-D:** [ ] Exatos 12 pacotes conferidos; conta A não vê pedido B; CSRF e reenvio tratados; estados pendente/aprovado/entregue/erro recuperável claros; experiência mobile e navegação verificadas.

### E3 — Integração e homologação

- Integrar commits na ordem do contrato e rodar matriz de cenários abaixo contra banco transacional real.
- Cobrir concorrência entre PHP e servidor; testes só em memória não demonstram bloqueios SQL.
- Homologar checkout/webhook com contas e meios de teste oficiais disponíveis. Documentar limitações do teste de Pix; nunca declarar teste real com base somente em mocks.
- Medir entrega persistida e atualização online separadamente; validar metas propostas sob carga representativa e falhas.
- Conferir regressões da Store, administração, login/logout e compra VIP interna.

**CP3:** [ ] Matriz crítica aprovada com evidências; nenhum crédito duplicado/perdido; nenhuma sobrescrita VIP; comportamento de recuperação demonstrado; limitações externas explicitadas.

### E4 — Preparação operacional e implantação

- Criar roteiro de implantação com commits dos dois repositórios, migrações, configuração dos workers, métricas e responsáveis.
- Tratar migração automática do MyAAC para impedir execução acidental durante tráfego; aplicar mudanças de schema compatíveis antes do código que as exige.
- Disponibilizar servidor com escritores seguros e consumidor antes de habilitar checkout. Ativar backend com vendas desabilitadas, conferir saúde e só então liberar vendas.
- Definir desligamento de novas vendas independentemente do processamento de pagamentos já iniciados.
- Rollback de aplicação preserva pedidos, ledger e eventos. Não voltar a um binário com escritores inseguros enquanto entregas continuam; preferir correção adiante ou pausa controlada com pedidos duráveis. Não apagar tabelas nem restaurar backup antigo sobre pagamentos novos.

**CP4:** [ ] Ensaio de deploy/rollback e restauração em ambiente isolado; workers supervisionados; alarmes funcionais; conta/domínio/credenciais e políticas de produção definidos.

### E5 — Ativação e acompanhamento

- Habilitar produção após CP3/CP4; qualquer compra real de validação deve ter valor, conta e finalidade explicitamente combinados com Strack.
- Acompanhar tempo de entrega, divergências financeiras, erros de API, idade da fila, falhas de atualização online e pedidos em revisão.
- Reconciliar amostra inicial e verificar saldo/VIP no site e cliente real. Documentar procedimento de suporte por ID do pedido.

**CP5:** [ ] Fluxo ponta a ponta verificado em produção, recuperação operacional disponível e evidências registradas; integração pronta para operação contínua.

## Matriz mínima de validação

| Cenário | Resultado exigido |
| --- | --- |
| Cada pacote de coins/VIP | Preço em centavos e benefício exatamente iguais ao catálogo confirmado |
| Pix e cartão aprovados | Uma entrega no titular correto; retorno da página é dispensável |
| Pagamento pendente/recusado/cancelado | Nenhum benefício antes de aprovação verificada |
| Assinatura inválida, recebedor/ambiente/moeda/valor divergente | Nenhuma entrega; erro auditável sem vazamento |
| Alteração de conta/produto/preço no navegador | Pedido rejeitado ou valores confiáveis reconstruídos; nunca beneficiar outra conta |
| Dois webhooks e reconciliação concorrentes | Uma entrega e um registro do benefício |
| Aprovação antiga concorrente com estorno | Estado conhecido não regride; nenhuma entrega baseada em aprovação invalidada; mudança posterior é reconciliada |
| Transferência interna com falha entre débito e crédito | Remetente, destinatário e históricos confirmam juntos ou revertem juntos |
| Duas tentativas efetivamente pagas no mesmo pedido | Uma concessão e tratamento explícito do pagamento excedente |
| Falha antes do commit / após commit antes da resposta | Rollback integral / retry encontra entrega existente |
| Compra de coins simultânea com gasto/transferência/ação administrativa | Saldo correto, sem negativo nem atualização perdida |
| VIP novo, vencido e ativo | Inicia no instante da entrega ou soma ao prazo ativo; preserva fração de dia |
| Duas compras VIP simultâneas | Ambos os períodos são somados exatamente uma vez |
| VIP simultâneo com login/save/logout/compra Store | Tempo comprado permanece após salvar e reiniciar |
| VIP ilimitado e limites numéricos | Política definida respeitada; sem overflow ou prazo reduzido |
| Jogador online, offline, múltiplas sessões e mundos | Estado consistente; benefícios online sem relog e sem bônus duplicados |
| Vencimento VIP online | Benefícios removidos corretamente sem interferir em extensão concorrente |
| Queda do jogo/worker/API e webhook atrasado | Entrega/atualização recuperáveis; estado financeiro reconciliado |
| Evento de outbox antigo/repetido | Relê estado atual; nunca reaplica benefício ou restaura saldo antigo |
| Reembolso parcial/total ou contestação após entrega | Histórico preservado; política explícita, sem reentrega ou punição herdada |

Servidor: usar `tests/unit/account/account_test.cpp`, adaptar fixture do repositório em memória e acrescentar integração real em `tests/integration`. Compilar testes com `BUILD_TESTS=ON` e executar CTest no build isolado conforme `tests/README.md`.

Site: aproveitar lint PHP existente e criar testes funcionais de pedidos, webhook, entrega e autorização. Lint e mocks não substituem testes transacionais e ponta a ponta. Testes jamais usam banco de produção.

## Distribuição entre agentes e dependências

### Responsabilidades e fronteiras

| Frente | Arquivos/área sob responsabilidade | Limite |
| --- | --- | --- |
| Coordenador | `docs/plan/`, contratos, migrações compartilhadas, integração e revisão | Único aprovador de mudanças de contrato e dono da ordem de integração |
| A — Backend/entrega | Serviços de pedidos/entrega do site, migrations e escritores PHP sob acordo com coordenador | Não implementar chamadas ao provedor nem editar C++ |
| B — Mercado Pago | Adapter, endpoint webhook e worker de reconciliação no site | Chama contrato de entrega; nunca altera saldo/VIP diretamente |
| C — Servidor | `src/account/`, protocolo, scripts VIP/Store e consumidor de atualização | Não recria pedido nem consulta provedor; não duplica a concessão |
| D — Interface | Páginas/templates do catálogo, retorno e histórico do site | Consome contrato; não decide preço, conta ou aprovação no navegador |
| Q — Validação | Harness, fixtures e testes integrados, roteiro operacional | Reporta falhas ao dono; alterações em arquivos compartilhados coordenadas |

São frentes lógicas, não seis agentes simultâneos. Com quatro slots incluindo o coordenador:

1. **Onda 0:** coordenador conduz E0/E1; agentes podem inventariar site, servidor e preparar cenários sem editar contratos em paralelo.
2. **Onda 1, após CP1:** agentes A, B e C trabalham simultaneamente. Coordenador revisa contratos e prepara evidências.
3. **Onda 2:** conforme slots liberarem, iniciar D e Q; D pode começar com fixtures desde CP1 se uma frente estiver bloqueada por credenciais. Q pode preparar casos antes da integração, mas aprovação final exige código integrado.
4. **Onda 3:** coordenador integra E3; agentes corrigem suas áreas e um agente independente revisa idempotência, concorrência e autorização.
5. **Onda 4:** E4/E5 seguem a ordem operacional; nenhuma paralelização de migrações conflitantes ou ativação prematura.

Dependência principal: `CP0 → CP1 → (CP2-A + CP2-B + CP2-C + CP2-D) → CP3 → CP4 → CP5`.

### Regras de execução para os agentes

- Ler `AGENTS.md` e instruções locais do repositório alvo; chamar o usuário de Strack em toda comunicação dirigida a ele.
- Receber tarefa com escopo, arquivos de propriedade, contrato de entrada/saída, dependências e critério de conclusão.
- Preferir worktrees isoladas por repositório e agente quando viável. Se compartilharem checkout, reservar arquivos explicitamente e serializar operações Git; não executar `git add`/`commit` simultaneamente sobre o mesmo índice.
- Commits no repositório correspondente, apenas dos arquivos da tarefa; registrar hash e evidência do checkpoint. Inspeção sem alterações não exige commit vazio.
- Não sobrescrever alterações anteriores nem incluir credenciais, logs privados, sessões PHP, binários ou dados de produção.
- Mudança de contrato retorna ao coordenador antes de implementação divergente; números de migração têm um único responsável.
- Entrega de cada agente: mudanças, testes executados, limitações, dependências restantes, repositório e commits. Checkpoint bloqueado permanece aberto e informa o motivo.

## Referências técnicas

Consultadas em 2026-10-06; confirmar documentação da modalidade selecionada em E0 antes de implementar:

- [Checkout Pro via Preferences](https://www.mercadopago.com.br/developers/pt/docs/checkout-pro-preferences/overview).
- [Notificações e assinatura do Checkout Pro via Preferences](https://www.mercadopago.com.br/developers/pt/docs/checkout-pro-preferences/payment-notifications).
- [Criação de order no Checkout Pro via Orders](https://www.mercadopago.com.br/developers/pt/docs/checkout-pro-orders/create-order?scope=prod).
- [Gestão de contestações](https://www.mercadopago.com.br/developers/pt/docs/checkout-pro-preferences/chargebacks/manage).

## Registro de execução

| Etapa | Situação | Evidência necessária |
| --- | --- | --- |
| Planejamento | Documento produzido e revisado nesta tarefa | Commit documental; inspeções não equivalem a testes de integração |
| E0 / CP0 | Preparação local registrada; externo pendente | PHP 8.1.2/MariaDB 10.6.23, baseline dos repositórios e banco sintético isolado; aplicação/domínio indisponíveis |
| E1 / CP1 | Contrato revisado A/B/C; migrações locais validadas | Schema v2 com ambientes e cursor; banco vazio-base, contas sintéticas, repetição e retomada parcial; cópia de produção pendente |
| E2 / CP2-A a D | Frentes implementadas; evidências locais disponíveis | Serviço/SQL real, escritores PHP/bazaar, provedor simulado, interface Twig, unitários e Lua; cliente/navegador reais pendentes |
| E3 / CP3 | Integração local validada; homologação completa aberta | C++ transacional e concorrência PHP/C++ reais no banco sintético; aplicação/HTTPS, cliente e carga pendentes |
| E4 / CP4 | Roteiro produzido; ensaio completo aberto | Backup/restauração sintéticos conferidos; integração do site original, workers/alertas e deploy reais pendentes |
| E5 / CP5 | Não ativado | Vendas desabilitadas; nenhuma compra real executada |
