# Commits de implementação de pagamentos

Operações Git foram serializadas pelo coordenador; nenhum agente incluiu arquivos de outra frente.

## Servidor — repositório principal

| Commit | Unidade |
| --- | --- |
| `0a909db7` | docs: define payments v1 implementation contract |
| `955930b7` | fix(database): preserve transactions and propagate commit failures |
| `1f653206` | fix(account): transact coins and preserve concurrent premium grants |
| `b33d3587` | feat(payments): refresh online benefits and transact Store purchases |
| `57055960` | fix(market): honor coin failures and transfer balances atomically |
| `da6e2519` | fix(database): reconnect before starting account transactions |
| `06e7cb84` | fix(payments): include coin enum for online refresh |
| `f63f5569` | fix(account): preserve unlimited premium in login response |
| `9674c20a` | test(payments): isolate SQL integration and verify transactional accounts |

## Site — integrado ao repositório principal

O MyAAC foi importado em `crystalserver-myacc/` a partir da base `e364fcb`
no commit `b69488b0`.
Os commits de pagamentos abaixo agora fazem parte do histórico principal e
serão enviados para `origin/main` em `gbrlstrack/tibiaserver`. A cópia Git
isolada em `build/payments-site` apontava para `zimbadev/crystalserver-myacc`;
ela foi usada apenas como fonte e não é o destino de publicação. O checkout
antigo foi preservado localmente em `crystalserver-myacc-original/`.

O patch consolidado do prefixo está em
`build/payments-artifacts/site-payments-monorepo.patch`.

| Commit | Unidade |
| --- | --- |
| `2e14f2e9` | feat(payments): add explicit versioned InnoDB migration |
| `75d60824` | feat(payments): add transactional orders and benefit delivery |
| `0779e15a` | feat(payments): add Preferences checkout and durable provider recovery |
| `7b0c469f` | fix(payments): accept sandbox Checkout Pro redirects |
| `5e47015d` | fix(accounts): preserve payment balances and VIP in PHP writers |
| `03a942e6` | fix(bazaar): serialize coin mutations and auction settlement |
| `bc473e99` | feat(payments): persist order environment and reconciliation progress |
| `f81caef7` | fix(payments): bind orders and idempotency to provider environment |
| `2b3dc088` | fix(payments): resume reconciliation and preserve financial reviews |
| `5ba0be2f` | feat(payments): add authenticated coins and VIP purchase pages |
| `544e3a10` | fix(payments): handle expiry and late approval consistently |
| `c830bb3c` | fix(payments): restrict migration and test entry points to CLI |
| `9bbb2e1f` | test(payments): verify migration replay and partial DDL recovery |
| `131c8ac0` | test(payments): verify simultaneous PHP and C++ account grants |
