# Contrato de pagamentos v1

Regras confirmadas por Strack em 2026-10-07: VIP usa premium existente;
venda para VIP ilimitado bloqueada; aprovações tardias válidas aceitas;
estornos/contestações/pagamentos excedentes em revisão manual;
metas normais 5 segundos para persistir entrega e mais 5 segundos online.
Sem aplicação Mercado Pago ou domínio HTTPS para homologação externa.

## Schema e semântica

Migrações manuais `payments/schema/001.sql` e `002.sql`, independentes da automática
36 do MyAAC. Prefixo fixo `myaac_`, InnoDB. Coordenador é dono exclusivo de
schema. Uma entrega por pedido e pagamento; identidade externa permanente
`(provider,environment,external_id)`. FK RESTRICT preserva auditoria financeira.

Checkout Pro pode devolver `live_mode=true` para vendedor de teste. Para esses
pagamentos, o adaptador consulta `GET /users/me` autenticado, exige que o ID
coincida com `receiver_id` e usa a tag `test_user`: presente apenas em ambiente
local `test`, ausente em `production`. Tags ausentes ou conta divergente
impedem a entrega. `live_mode=false` permanece exclusivo de `test`. Prefixo de
token e corpo do webhook nao classificam a conta. As demais validacoes de
valor, moeda, referencia, recebedor e idempotencia permanecem obrigatorias.
Valores inteiros em centavos BRL. Snapshot do catálogo de 12 pacotes confirmado.
Pedido conserva environment test/production; criação, leitura, checkout e
reconciliação filtram o ambiente. Idempotência local inclui conta e ambiente.
`reconcile_offset` guarda progresso por pedido entre execuções limitadas,
reiniciando em zero apenas quando a varredura completa termina.
Locks pedido → pagamento → conta; transferências bloqueiam contas por ID.
Chamadas externas fora de transação. Comparar provider_updated_at em
milissegundos; refunded/charged_back não voltam a approved. Conservar histórico
em estorno e marcar revisão sem punição ou débito automático.

Premium: lastday = vencimento UNIX segundos, max(lastday,now)+days*86400;
premdays derivado floor, sentinel 65535 ilimitado; premdays_purchased acumula
concessões positivas. Save comum não grava snapshot premium. Limites UINT32
para coins/lastday e INT32 para dias comprados.
Outbox `myaac_payment_outbox(id,account_id,order_id,event_type,created_at)`;
cursor por mundo em `myaac_payment_consumers(world_id,last_event_id,updated_at)`.
C++ relê estado atual, atualiza na dispatcher e só depois confirma cursor;
nunca concede novamente. Tick periódico também verifica vencimento VIP.
Schema ausente mantém integração desativada sem erros contínuos.

## Contrato PHP

Namespace `Crystal\Payments`; autoload explícito em `payments/bootstrap.php`.
A possui `payments/src/Catalog.php`, `PaymentService.php`, `AccountWriter.php`
e escritores PHP existentes. B possui bootstrap, Runtime, MercadoPago,
RecoveryWorker, Webhook, endpoint e comandos CLI exceto migrate.
D possui página/template e controller autenticado. Coordenador possui
schema/migrate/contrato. Código compatível PHP 8.1 e testável sem MyAAC inteiro.

`Catalog::all():array`, `Catalog::get(string $productId):array`.
`PaymentService::__construct(PDO $db,array $options)`; options environment
(test/production), receiver_id, sales_enabled=false, clock callable opcional.
`createOrder(int $accountId,string $productId,string $idempotencyKey):array`;
`getOrder(int $accountId,string $publicId):?array`;
`listOrders(int $accountId,int $limit=20):array`.
`applyVerifiedPayment(array $payment):array`: provider=mercadopago,
environment, external_id, order_public_id, receiver_id, amount_cents,
currency=BRL, status=pending/approved/rejected/cancelled/refunded/charged_back,
provider_updated_at em milissegundos, refunded_cents default 0.
Chamado somente pelo adapter validado ou simulações internas CLI.
Retornos usam campos do schema public_id/product_id/product_type/quantity/
amount_cents/currency/financial_status/delivery_status/checkout_state/
checkout_url/review_reason; nunca detalhes sensíveis do recebedor ao titular.
Erros por códigos sanitizados. Conta vem da sessão; criação exige CSRF.

## Provedor e operação

Checkout Pro via Preferences: POST /checkout/preferences; recuperar criação
incerta buscando external_reference antes de repetir. Resultado vazio não
autoriza nova cobrança. checkout_state=not_started/creating/ready/uncertain/
manual_review. GET /v1/payments/{id} valida ID, live_mode, collector_id,
referência, valor bruto em centavos, BRL e date_last_updated.
Host fixo https://api.mercadopago.com. Webhook HMAC SHA256 valida query data.id
(data_id no PHP), request-id e ts: `id:<id>;request-id:<request-id>;ts:<ts>;`.
Persistir evento recuperável antes do 2xx. Worker limitado com lease/retry e
reconciliação paginada, incluindo pagamentos entregues para alterações futuras.
Não misturar Preferences com Orders. Config externa `PAYMENT_CONFIG_FILE`
fora webroot/Git. Novas vendas desligadas não param entregas já iniciadas.

## Checkout de desenvolvimento

O site MyAAC foi integrado como `crystalserver-myacc/` no repositório
`gbrlstrack/tibiaserver`. O clone original de site apontava para o repositório
de upstream `zimbadev/crystalserver-myacc`; commits novos foram reaplicados no
histórico principal e o destino de push fica em `origin`.
Todas operações Git foram serializadas pelo coordenador. Checkpoints
externos/de produção permanecem abertos até homologação real.
