# Revisão de pagamentos em produção — 2026-10-26

Revisão solicitada por Strack após a primeira compra de produção funcionar.
Inspeção de código, consultas SQL em transação somente de leitura, consulta
GET autenticada ao Mercado Pago, estado dos serviços e testes em banco
isolado. Nenhum pedido, pagamento, saldo ou serviço de produção foi alterado.

## Compra e operação verificadas

- Pedido de produção `f9229467aa75179cadb9fe0b3ea48623`: R$ 10,00,
  100 coins transferíveis, pagamento aprovado e benefício entregue.
- Uma entrega, um lançamento de coins e um evento de atualização do jogo.
  A entrega registrou saldo 93 -> 193; não equivale ao saldo atual após gastos.
- Consulta GET do pagamento confirmou produção, aprovação, recebedor
  configurado, referência, valor e ausência de reembolso naquele momento.
- Dois eventos reais de webhook de produção, ambos `done`, uma tentativa
  cada e sem erro. O evento mais recente foi recebido em `1793029886` e
  concluído em `1793029888`: cerca de dois segundos. Isso mede processamento
  após recebimento, não a latência completa entre aprovação e cliente.
- Nenhum pedido de produção aprovado sem entrega, em revisão ou com checkout
  incerto antigo. A amostra de produção contém apenas um pedido.
- Timers de worker e reconciliação ativos; últimas execuções com resultado
  `success` e código zero. Serviços oneshot inativos entre ciclos são normais.
- Todas as tabelas de pagamentos, `accounts` e `coins_transactions` em InnoDB.
- O consumidor do mundo 1 estava um evento atrás, com heartbeat de cerca de
  dez horas. Não havia processo `crystalserver` nem listeners nas portas
  7171/7172 durante a consulta. Não foi demonstrada falha do consumidor:
  validar quando o jogo voltar a executar. O servidor não foi iniciado.

## Pontos que precisam de revisão

| Prioridade | Ponto | Evidência e impacto | Próximo trabalho |
| --- | --- | --- | --- |
| P2 | Verificação preventiva da configuração | `Runtime::config()` valida arquivo e ambiente, mas não compara credencial, tipo de conta e recebedor com a API. `MercadoPago::createPreference()` cria a preferência antes de `RecoveryWorker::savePreference()` comparar o recebedor. A divergência corrigida nesta sessão pode voltar a produzir checkouts locais incertos após outra troca de configuração. | Criar uma verificação controlada de credencial/recebedor/ambiente antes de liberar vendas após alteração de configuração; preservar as validações de cada pagamento. Não consultar a API sem limite a cada renderização do catálogo. |
| P2 | Falha persistente pode prender a reconciliação | `payments/bin/reconcile-cycle.php:26` mantém o cursor inteiro quando qualquer pedido do lote retorna retry. Uma falha repetida em um dos primeiros 20 pedidos pode impedir a varredura dos lotes seguintes. O webhook continua independente. Não há evidência desse bloqueio agora. | Separar retry por pedido do avanço da varredura, com fila durável, e testar uma falha persistente com pedidos em mais de um lote. |
| P2 | Ausência de alerta no instalador dos workers | `docs/setup-payments-workers.sh` supervisiona a execução, mas não instala alerta para falha, fila antiga, revisão manual ou cursor parado. Um comando de reconciliação também pode sair com código zero e informar `retry` no JSON. | Monitorar resultado e conteúdo das execuções, idade da fila e cursor; definir canal de alerta com Strack. Não basta observar se o timer está ativo. |
| P2 — validação pendente | VIP e atualização online | A compra observada exercitou coins. O jogo estava parado; compra VIP, extensão de tempo existente e atualização com jogador conectado não foram exercitadas nesta revisão. | Validar com Strack o cliente real, VIP, relog/restart e avanço do consumidor após ligar o jogo. Não criar compras reais de teste sem combinar conta, pacote e finalidade. |
| P3 | Histórico de homologação no mesmo banco | Há oito pedidos `test` no banco configurado, incluindo um checkout incerto e um evento antigo em revisão. Há também uma entrega de teste anterior. O filtro por ambiente funciona, mas não separa fisicamente as contas afetadas por homologação. | Usar banco e contas separados em novas homologações. Preservar registros antigos para auditoria e não converter pedidos de teste em produção. |

Esses itens não indicam duplicação ou perda de entrega na compra observada.
Revisão manual de estorno/contestação e pagamento excedente continua sendo
a regra de produto: a integração não remove automaticamente benefícios.
Não foram provocados estornos, contestações ou falhas em produção.

## Testes executados novamente

Banco exclusivo `payments_test` no socket `/tmp/crystal-payments-test/mysql.sock`,
sem rede. A configuração e os transportes dos testes são sintéticos.

| Teste | Resultado |
| --- | --- |
| `payments/tests/provider.php` | 57 verificações passaram |
| `payments/tests/service.php` | Passou: autorização, idempotência, ledger, entrega, rollback, estorno, excedentes, VIP e concorrência |
| `payments/tests/recovery.php` | 15 verificações passaram |
| `payments/tests/review-recovery.php` | Passou: 606 tentativas, paginação, ambiente, auditoria por item, preservação de revisão, expiração e aprovação tardia |
| `payments/tests/page.php` | 24 verificações passaram; renderização Twig |

Não foram repetidos build C++, testes do cliente real ou restauração de backup.
O ensaio de restauração e a validação de propagação online permanecem nos
itens operacionais de `payments-operations.md`. O journal detalhado dos serviços
não estava acessível ao usuário desta sessão; estado de execução e tabelas
duráveis foram consultados. A revisão não substitui teste de carga nem auditoria
completa de segurança.
