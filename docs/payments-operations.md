# Operação de pagamentos

## Estado atual

Implementação local em 2026-10-07. Vendas desabilitadas por padrão. Strack
confirmou premium como VIP, bloqueio de compra para ilimitados, aprovação
tardia válida e tratamento manual de estornos/contestações/excedentes.
A aplicação Mercado Pago e o domínio HTTPS ainda não estão disponíveis.

Código do servidor está no repositório principal. Código do site está na cópia
Git `build/payments-site`, baseada no commit `e364fcb`. O site original pertence
a `nobody`; faltam permissões para gravar em `payments` e `.git`. Não substituir
o site inteiro pela cópia: ela não contém os arquivos locais de configuração e
as exclusões anteriores de `install/`. Aplicar somente os commits novos,
preservando configurações, permissões e alterações existentes.

O coordenador gera `build/payments-artifacts/site-payments.bundle` e
`site-payments.patch` ao final. O bundle preserva os commits atômicos; o patch
permite revisão. Ambos representam somente o intervalo após `e364fcb`.

## Preparação de homologação

1. Usar banco, aplicação Mercado Pago, credenciais e contas de teste separados
   de produção. Pedidos também registram o ambiente; isso não substitui bancos
   separados. Nunca apontar os scripts de teste para produção.
2. Criar configuração fora do webroot/Git, com permissão restrita, a partir de
   `payments/config.example.php`. Definir `PAYMENT_CONFIG_FILE` no PHP/worker.
   Manter `sales_enabled=false` até validar servidor, workers e contrato.
3. Fazer backup transacional e ensaiar restauração. Confirmar engines InnoDB
   em accounts, coins_transactions e nas tabelas de pagamentos.
4. Aplicar explicitamente `php payments/bin/migrate.php --apply`. A migração é
   independente de DATABASE_VERSION=36; visitas ao site não a executam.
   Ela suporta repetição e retomada de DDL parcialmente concluído. Não aplicar
   SQL de versões isoladas sobre bancos existentes; usar o comando de migração.
5. Disponibilizar o servidor recompilado com os escritores seguros e o evento
   `PaymentAccountUpdates`. Validar coins/VIP no cliente real e em cada mundo
   antes de abrir checkout. O build de validação fica em `build/payments-test`.
6. Configurar aplicação Mercado Pago Checkout Pro via Preferences, recebedor,
   segredo Webhooks e URL HTTPS `/payments/webhook.php`. Guardar credenciais
   fora da conversa. Retornos apontam para a página `payments` do próprio site.
7. Homologar cartão e Pix com os recursos oficiais da aplicação. Testes internos
   com transport simulado não comprovam comunicação externa ou pagamento real.

## Workers e recuperação

Executar `php payments/bin/worker.php 50` continuamente sob supervisão, com
intervalo inicial de um segundo entre execuções e reinício após falha. Ajustar
lote/paralelismo conforme limites da API e medição da fila. O lease evita que
workers confirmem resultados de tentativas já substituídas; entrega permanece
idempotente mesmo quando processamento simultâneo acontece.

Executar `php payments/bin/reconcile.php 100 0` periodicamente. O argumento 1
limita páginas de pedidos por execução; o argumento 2 é o cursor de pedidos.
Persistir `next_id` retornado quando `complete=false`; reiniciar em zero após
`complete=true`. A reconciliação também visita pedidos já entregues para
detectar alterações financeiras posteriores. Cada pedido conserva seu cursor
de tentativas de pagamento no banco, permitindo avançar além de 500 tentativas
entre execuções limitadas. Falha em um pagamento não bloqueia os demais.

Timeout na criação de preferência não autoriza uma segunda criação. Recuperar
a preferência existente por referência. Ausência ou multiplicidade mantém
checkout em revisão; uma aprovação válida posterior ainda pode conceder o
benefício. Nunca editar saldo ou conceder dias manualmente para "destravar"
uma entrega antes de consultar os registros duráveis do pedido.

Revisar eventos `manual_review`, idade de eventos pendentes, tentativas,
`last_error`, pedidos com `review_reason`, pagamentos excedentes e atraso do
cursor de cada mundo. Logs guardam códigos sanitizados, sem tokens/payloads.
Para suporte, usar `public_id` do pedido e consultar status financeiro e entrega
separadamente. Nenhum estorno retira benefício ou aplica banimento automático
na integração nova.

A busca do provedor impõe limite de offset. O código audita o caso acima de
10.000, sem afirmar cobertura ilimitada. Volume e limites precisam ser medidos
antes de produção. A ordenação e paginação usadas seguem a
[referência oficial de busca de pagamentos](https://www.mercadopago.com.br/developers/pt/reference/online-payments/subscriptions/search-payments/get).

## Ativação, desligamento e rollback

Habilitar produção somente depois dos checkpoints CP3/CP4. Qualquer compra real
de validação precisa de valor, conta e finalidade combinados com Strack.
Desabilitar `sales_enabled` interrompe novas vendas, preservando consulta,
webhooks e processamento de pedidos já iniciados.

Antes de substituir o legado PagSeguro, inventariar cobranças pendentes e
encerrar novos checkouts legados de forma controlada. Seu callback antigo não
foi reescrito e mantém entrega/histórico separados e regras próprias de
estorno. Não deixá-lo ativo indiscriminadamente junto da nova integração nem
interromper notificações de compras existentes sem plano de resolução.

Rollback preserva pedidos, pagamentos, entregas, eventos e outbox. Não apagar
tabelas, restaurar backup antigo sobre pagamentos novos ou reinstalar binário
com escritores de saldo/premium inseguros enquanto entregas continuam. Em
falha, parar novas vendas e reparar para a frente; manter pedidos recuperáveis.

## Validações ainda necessárias

- Navegador real, cliente do jogo, múltiplas sessões/mundos e login/logout/restart.
- Medição dos 5 segundos de entrega e 5 segundos adicionais online sob carga.
  O refresh atual faz consultas por jogador a cada dois segundos.
- Homologação Mercado Pago/HTTPS, supervisão/alertas reais e ensaio de deploy.
- Fluxos completos do bazaar e recuperação de falhas de persistência de ofertas
  do Market. A correção do saldo não torna oferta e escrow uma única transação.
- Produtos comuns da Store ainda têm a sequência anterior de concessão antes
  de débito; validar falhas entre objetos do jogo e persistência. Premium da
  Store e transferência de coins usam a nova operação transacional.
- Backup/restauração representativos de produção e revisão das permissões para
  integrar os commits do site original.
