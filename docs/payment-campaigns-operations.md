# Operação e ensaios de campanhas de compras

Inventário estático de 2026-11-05 para a frente F do [plano de campanhas](plan/payment-campaigns.md). Este documento prepara os ensaios; não comprova sua execução. Nenhum reset, restore, restituição, migração ou alteração de dados reais foi executado ou validado nesta atividade. Nenhuma operação real está autorizada por este roteiro. Ativação e reset exigem configuração concreta e autorização nas fases F5/F6.

## Regras e pendências

Strack aprovou multiplicador total de coins entre 1,00× e 10,00×, cálculo exato e rejeição de combinações que produzam fração de coin; prazo de aprovação de 24 horas; início do VIP restituído na abertura oficial; administração e atendimento inicialmente restritos a Strack. A aplicação dessas decisões depende dos contratos e controles das fases F1–F3.

Aprovações efetivas dentro do prazo preservam o contrato mesmo com notificação posterior. Encerrar campanha não encerra pagamentos, não altera a fase do jogo e não autoriza reset. A restituição deve usar o total contratado, sem multiplicar novamente.

Strack também aprovou bloquear benefícios ainda pendentes em estornos/contestações, sem débito ou punição automática; VIP entregue após a abertura começa na entrega, com os dias integrais. Strack julgará sozinho todos os casos manuais, inclusive exceções. Essa decisão substitui a proposta de segundo aprovador da revisão de riscos; autorização, justificativa, evidências e auditoria continuam obrigatórias.

Decisões adicionais de Strack em 2026-11-05: alertas somente no painel por ora; sinalização imediata de falhas críticas e revisão em até 24 horas. Backup externo diário retido por 30 dias e mensal por 12 meses. Exportação diária da auditoria sem exclusão automática. Strack posteriormente autorizou armazenamento somente local por ora; destino padrão `/home/tibiaserver/payment-campaign-artifacts`, fora do webroot. Geração/restore real e lista real de personagens protegidos permanecem pendentes. Essas políticas aprovadas ainda não foram automatizadas ou ensaiadas.

## Mapa de componentes e barreiras

| Componente | Arquivos ou dados | Consequência operacional |
| --- | --- | --- |
| Escrita financeira PHP | `crystalserver-myacc/payments/src/AccountWriter.php`, `PaymentService.php`, `RecoveryWorker.php` | Benefício, direito, entrega e auditoria devem compartilhar a transação; pausar entregas durante a limpeza. |
| Escrita financeira do jogo | `src/account/account_repository_db.cpp` | Coins e premium também mudam no jogo; congelar jogo e sessões antes do reset. |
| Market | `src/io/iomarket.cpp`, `market_offers`, `market_web_orders` | Há escrita em coins fora do serviço de pagamentos; congelar processamento e inventariar pendências. |
| Escritores legados/admin/Store | `crystalserver-myacc/system/libs/pot/OTS_Account.php`, fluxos de edição e bazaar, Store do jogo | Bloquear mutações durante manutenção; desligar novas vendas não basta. |
| Atualização online | `data/scripts/globalevents/payment_updates.lua` | Atualiza contas online a cada dois segundos; confirmar refresh e VIP antes de considerar notificação consumida. |
| VIP derivado | `data/libs/systems/vip.lua`, `accounts`, `kv_store` | Inventariar `premdays`, `lastday`, `premdays_purchased` e a marca `account/vip-system`; não deduzir direitos desses saldos. |
| Save do servidor | `src/game/scheduling/save_manager.cpp` | O save persiste KV; impedir save antigo depois da limpeza e incluir persistência associada no backup. |
| Schema e fixtures | `schema.sql`, `payments/schema/`, `payments/tests/`, `tests/integration/main.cpp`, `tests/lua/payment_updates_test.lua` | Inspecionar schema real da fixture, engines, triggers e referências antes de executar o ensaio. |

O consumidor Lua captura `MAX(id)` de `myaac_payment_outbox` antes do refresh e só avança o cursor se todas as atualizações online terminarem. Atualmente ele atualiza todas as contas online mesmo sem novo evento. A nova restituição precisa de identidade e notificação próprias, com adaptação explícita e testes do consumidor; esse comportamento periódico não substitui comprovante durável da notificação. Preservar `UNIQUE(order_id)` da entrega e do outbox originais.

A barreira de manutenção precisa ser persistida, transacional e comum aos escritores financeiros. A quiescência operacional deve cobrir servidor, workers, reconciliadores, ações administrativas, Store, market e demais mutações do site. Receber notificações em fila durável ou garantir retry enquanto a entrega estiver suspensa. Não responder como entregue antes do commit, nem descartar aprovação recebida na manutenção.

## Inventário de limpeza e preservação

Preservar contas com IDs, credenciais, e-mails e permissões; pedidos, pagamentos, entregas originais, direitos, auditoria, lançamentos e checkpoints financeiros. Zerar os três saldos de coins e os campos/estados VIP previstos no contrato antes da restituição. A limpeza não deve apagar/recriar contas nem desabilitar chaves estrangeiras.

A lista de GOD/samples deve conter IDs, nomes e mundo conferidos no banco alvo e aprovados antes da operação. Os samples do `schema.sql` são exemplos de instalação e não comprovam identidades reais. Não preservar todos os personagens da conta do GOD nem selecionar por nome contendo `Sample`.

Inventariar dependências por FK e por referência lógica:

- Personagens e itens: `players`, `player_items`, `player_depotitems`, `player_inboxitems`, `player_rewards`, `player_stash`, hirelings e demais tabelas `player_*`.
- Relações e progresso: guilds/ranks/membership/wars, nomes antigos, mortes, bans, VIP lists, spells, storages, mounts/outfits, tasks, prey e recompensas.
- Casas: `houses`, `house_lists`, `tile_store`, donos, novos donos, bids e listas de acesso. O trigger `ondelete_players` apenas zera `houses.owner`; não constitui limpeza completa de conteúdo/leilões/referências.
- Market/bazaar e histórico de Store: ofertas, pedidos pendentes, vendedor/comprador por ID e dados que não possuem FK. Separar história necessária à auditoria de progresso recuperável.
- Persistência global/KV e arquivos usados pelo servidor: separar estados que permitem recuperar progresso de configurações e dados protegidos. Não apagar `kv_store` inteiro sem classificação.

Antes da implementação da limpeza, produzir manifesto por tabela/arquivo: chave do personagem/conta/mundo, ação, exceções, ordem, contagem esperada e verificação posterior. Usar o schema efetivo do ambiente de ensaio; esta lista estática não é inventário completo de uma instalação real. Fechar com Strack o tratamento de casas/conteúdo dos personagens preservados e referências administrativas a personagens excluídos.

## Preparação de ambiente isolado

A fixture documentada do sistema existente usa socket exclusivo em `/tmp/crystal-payments-test/mysql.sock` e banco `payments_test`, com recebedor sintético e sem carregar configuração MyAAC real. A presença de arquivos nesse diretório não demonstra disponibilidade do banco nem execução recente de testes.

Para campanhas/reset, criar fixtures próprias por cenário, identificadas por nome e socket/DSN permitidos explicitamente. Nunca executar limpeza, restore ou concorrência de reset no banco compartilhado por testes financeiros em andamento. Usar contas/pagamentos sintéticos, sem chamadas de cobrança reais; registrar versão do código/schema e configuração sanitizada. Incluir um comprador sem personagem e fixtures de GOD/samples explicitamente sintéticos.

Os testes atuais em `payments/tests/schema.php`, `service.php`, `recovery.php`, `review-recovery.php`, `cross-runtime.php` e os testes Lua/C++ oferecem uma base. Eles não validam automaticamente os contratos novos, reset completo, falhas de espaço ou integração real online. Registrar resultados novos somente depois de executar os cenários correspondentes.

## Roteiro de ensaio sequencial

1. Criar fixture completa e manifesto; conferir contas, pagamentos, direitos e relações. Gerar prévia por conta, coins/dias VIP e pendências, sem entregar benefícios.
2. Fechar mutações e persistir fase de manutenção. Comprovar que pagamentos continuam rastreáveis e entregas não atravessam a barreira; esperar transações em curso terminarem.
3. Fazer backup consistente de contas, tabelas financeiras, direitos, auditoria, checkpoints, schema/triggers e persistência associada. Guardar manifesto e digest fora da cópia que será limpa.
4. Limpar dependências e personagens conforme o manifesto, preservando a lista explícita. Zerar coins/VIP e estados derivados. Gravar checkpoints duráveis; impedir execução concorrente da mesma etapa.
5. Conferir resultado e persistir conclusão do reset antes de liberar restituições. Uma retomada após essa marca nunca executa a limpeza novamente.
6. Revalidar situação financeira e restituir por identidade estável de direito e lançamento, com saldo/VIP, entrega, auditoria e notificação no mesmo commit. Falha antes do commit reverte tudo; resposta perdida exige consulta da identidade persistida.
7. Conferir invariantes, comprovantes, notificações e saldos online/offline. Verificar abertura/VIP conforme política aprovada, sem consumir dias durante manutenção.
8. Repetir execução, reiniciar processos e reenviar pagamentos antigos: nenhum crédito duplicado, reset repetido ou reinício de prazo VIP.
9. Restaurar o backup numa segunda fixture isolada. Comparar manifesto e consistência, reconciliar evidências externas sintéticas e ensaiar retomada; nunca sobrepor restore parcial em dados financeiros mais novos.

Não copiar este roteiro diretamente para produção. A execução concreta exige manifesto conferido, backup restaurado com sucesso, lista protegida validada, contratos integrados e autorização da etapa real.

## Matriz mínima de ensaios

| Cenário | Resultado exigido | Estado nesta atividade |
| --- | --- | --- |
| Entrega automática/manual simultânea e 100 repetições | Uma entrega por direito/destino; mesmo comprovante nas repetições | Não executado |
| Crash antes/depois de benefício, auditoria e commit | Rollback completo ou resultado consultável; nenhuma perda/duplicação | Não executado |
| Aprovação em beta, manutenção e lançamento | Encaminhamento correto e pendência durável na barreira | Não executado |
| Aprovação dentro das 24h com webhook atrasado | Snapshot original preservado | Não executado |
| Aprovação fora do prazo, pagamento duplicado, estorno | Caso rastreável; estorno bloqueia benefícios pendentes sem débito automático | Não executado |
| VIP consumido, compras somadas e conta sem personagem | Restituição somente de compras elegíveis do site | Não executado |
| VIP da Store, gratuito, ilimitado e limites numéricos | Sem direitos indevidos; exceções/limites visíveis e seguros | Não executado |
| Reset interrompido em cada checkpoint | Retomada sem repetir limpeza após início das restituições | Não executado |
| Login/save/logout/reinício e múltiplas sessões | Crédito e VIP persistem; atualização online não concede novamente | Não executado |
| Banco/API indisponível, deadlock e falta de espaço | Pendências recuperáveis, trilha de tentativa e alerta | Não executado |
| Restore integral e tentativa de restore parcial | Consistência integral comprovada; restauração insegura impedida | Não executado |
| Permissões, CSRF e exceções manuais | Somente ações autorizadas; nenhum crédito direto contornando identidade | Não executado |

## Alertas, relatórios e evidências

Responsável inicial por administração, atendimento e alertas: Strack. Canal inicial aprovado: somente painel. Exibir imediatamente falhas críticas; Strack revisa em até 24 horas. Antes da ativação, conferir funcionamento do painel e cobertura operacional desse prazo. Alertar aprovação sem direito, entrega atrasada, fila parada, retries esgotados, casos manuais, idade do pedido mais antigo, cursor sem avanço, API indisponível, disco/banco sem capacidade e falhas de backup/exportação.

Relatórios devem separar ambiente, coins e dias VIP e conferir: contratado = entregue + pendente/revisão, com ajustes auditados explícitos. Toda entrega deve ter compra elegível e destino único. Saldo atual não é relatório de restituição, pois pode ter sido gasto.

Cada ensaio registra identificador, data UTC, commit/schema, fixture, configuração sanitizada, expectativa, resultado, contagens/totais, falha injetada e comprovação de retomada. Não registrar tokens, senhas, assinatura secreta, payloads integrais ou dados pessoais desnecessários. Exportar trilha financeira para destino separado com acesso restrito e retenção definida; hash guardado apenas no mesmo banco não oferece independência.

Esta preparação deriva de inspeção estática e dos documentos [beta](plan/beta-donate.md), [riscos](beta-donate-risk-review.md), [validação existente](payments-validation.md) e [operação existente](payments-operations.md). As evidências históricas desses documentos não são resultados da nova campanha.


## Checkpoint de implementação operacional

Financeiro sintético do runner `9058f608` aprovado externamente por Strack: inclui concorrência de restituição/VIP/compensação e recuperação, mas não reset integral do mundo. Nova fila v4, observações de divergências, painel, backup/exportação local e testes de falha/restore estão preparados; SQL novo ainda não executado. Consultar [contrato](payment-campaigns-contract.md) e [arquivamento](payment-campaign-archive.md).

Decisão adicional confirmada por Strack: preservar GOD, GM, MOD e samples com inventários, storages e casas integralmente, além dos bans; apagar os demais personagens/progresso. Usar lista explícita de IDs validada antes da operação. O [manifesto](payment-campaign-reset-manifest.md) detalha referências sem FK, cascades que ameaçam bans, KV por personagem e checkpoints; é inventário, não comando de reset. Nenhuma tela marca limpeza como concluída sem procedimento próprio.
