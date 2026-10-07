# Commits de implementação de pagamentos

Operações Git foram serializadas pelo coordenador; nenhum agente incluiu arquivos de outra frente.

## Servidor — repositório principal

| Commit | Unidade |
| --- | --- |
| `e66da56f` | docs: define payments v1 implementation contract |
| `81e22e98` | fix(database): preserve transactions and propagate commit failures |
| `a6490a8c` | fix(account): transact coins and preserve concurrent premium grants |
| `d91d42d0` | feat(payments): refresh online benefits and transact Store purchases |
| `48f05f66` | fix(market): honor coin failures and transfer balances atomically |
| `124585aa` | fix(database): reconnect before starting account transactions |
| `ec4d7b31` | fix(payments): include coin enum for online refresh |
| `bff11044` | fix(account): preserve unlimited premium in login response |
| `7ee92eab` | test(payments): isolate SQL integration and verify transactional accounts |

## Site — integrado ao repositório principal

O MyAAC foi importado em `crystalserver-myacc/` a partir da base `e364fcb`.
Os commits de pagamentos abaixo agora fazem parte do histórico principal e
serão enviados para `origin/main` em `gbrlstrack/tibiaserver`. A cópia Git
isolada em `build/payments-site` apontava para `zimbadev/crystalserver-myacc`;
ela foi usada apenas como fonte e não é o destino de publicação. O checkout
antigo foi preservado localmente em `crystalserver-myacc-original/`.

O patch consolidado do prefixo está em
`build/payments-artifacts/site-payments-monorepo.patch`.

| Commit | Unidade |
| --- | --- |
| `0fde2b49` | feat(payments): add explicit versioned InnoDB migration |
| `171493a8` | feat(payments): add transactional orders and benefit delivery |
| `fb15f450` | feat(payments): add Preferences checkout and durable provider recovery |
| `c08e2329` | fix(payments): accept sandbox Checkout Pro redirects |
| `f4017214` | fix(accounts): preserve payment balances and VIP in PHP writers |
| `b96ec27f` | fix(bazaar): serialize coin mutations and auction settlement |
| `42375f42` | feat(payments): persist order environment and reconciliation progress |
| `a7737a82` | fix(payments): bind orders and idempotency to provider environment |
| `5139619a` | fix(payments): resume reconciliation and preserve financial reviews |
| `bc5bb2be` | feat(payments): add authenticated coins and VIP purchase pages |
| `e6ab9ca8` | fix(payments): handle expiry and late approval consistently |
| `1a605d64` | fix(payments): restrict migration and test entry points to CLI |
| `6b06ae8d` | test(payments): verify migration replay and partial DDL recovery |
| `1fd134a1` | test(payments): verify simultaneous PHP and C++ account grants |
