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

## Site — cópia Git isolada em build/payments-site

Base: `e364fcb`. Estes commits ainda precisam ser aplicados no site original,
resolvendo as permissões de escrita. Bundle verificado em
`build/payments-artifacts/site-payments.bundle`; patch em
`build/payments-artifacts/site-payments.patch`.

| Commit | Unidade |
| --- | --- |
| `b96461e` | feat(payments): add explicit versioned InnoDB migration |
| `380df11` | feat(payments): add transactional orders and benefit delivery |
| `53391bc` | feat(payments): add Preferences checkout and durable provider recovery |
| `edc9d46` | fix(payments): accept sandbox Checkout Pro redirects |
| `38d4c85` | fix(accounts): preserve payment balances and VIP in PHP writers |
| `3f02d13` | fix(bazaar): serialize coin mutations and auction settlement |
| `ed55e07` | feat(payments): persist order environment and reconciliation progress |
| `5174eed` | fix(payments): bind orders and idempotency to provider environment |
| `ce6effa` | fix(payments): resume reconciliation and preserve financial reviews |
| `52e4eee` | feat(payments): add authenticated coins and VIP purchase pages |
| `034a292` | fix(payments): handle expiry and late approval consistently |
| `981e2f1` | fix(payments): restrict migration and test entry points to CLI |
| `e988c6f` | test(payments): verify migration replay and partial DDL recovery |
| `11d9544` | test(payments): verify simultaneous PHP and C++ account grants |
