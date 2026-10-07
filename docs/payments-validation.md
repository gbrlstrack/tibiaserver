# Evidências de validação de pagamentos

Execução local em 2026-10-07, com dados sintéticos. PHP CLI 8.1.2, extensões
PDO MySQL/cURL/OpenSSL disponíveis; MariaDB instalado 10.6.23. Banco isolado
em `/tmp/crystal-payments-test`, com rede desligada e socket Unix exclusivo.
Nenhum teste carrega configuração MyAAC de produção.

## Site

No diretório integrado `crystalserver-myacc/`, comandos PHP passam o arquivo externo
`/tmp/crystal-payments-test/config.php` como argumento. Ele aponta exclusivamente
para `payments_test` no socket isolado e usa um recebedor sintético.

| Teste | Evidência |
| --- | --- |
| `payments/tests/provider.php` | 45 verificações puras: assinatura, dados verificados, decimal, ambiente/recebedor/moeda, respostas e paths |
| `payments/tests/service.php` | MariaDB real: 12 pacotes, sessão/titularidade, idempotência, ambiente, ledger/outbox, estados, estorno antigo, excedente, VIP com fração, rollback e quatro processos concorrentes |
| `payments/tests/legacy-writers.php` | Objeto OTS_Account real: save preserva VIP; CAS antigo falha; formulário administrativo antigo preserva compra e rejeita alteração conflitante |
| `payments/tests/bazaar-writers.php` | Dois processos executam encerramento real; venda/reembolso e transferência do personagem acontecem uma vez |
| `payments/tests/recovery.php` | 15 verificações SQL: checkout CAS, timeout/503, recuperação de preferência, eventos/lease/backoff, desligamento de vendas e entrega tardia |
| `payments/tests/review-recovery.php` | 606 tentativas atravessam execuções paginadas; item inválido é auditado; ambiente/revisão financeira preservados; expiração e aprovação tardia válida |
| `payments/tests/page.php` | 17 verificações: CSRF, sessão, conta/preço reconstruídos, reenvio, acesso a pedido alheio, retorno sem entrega e renderização real Twig |
| `payments/tests/schema.php` | Schema-base vazio, contas sintéticas representativas, repetição, retomada parcial de DDL e rejeição de engine não transacional |

Lint PHP passou nos 39 arquivos alterados rastreados naquele momento. Testes
novos são verificados separadamente antes do commit. Preview HTML do catálogo
foi renderizado em `/tmp/crystal-payments-test/catalog-preview.html`; isso não
equivale a verificação visual no navegador.

## Servidor

Build isolado `build/payments-test`, dependências reaproveitadas de
`build/linux-release/vcpkg_installed`, instalação de dependências desabilitada.
Compilação usa um processo por vez para limitar consumo de memória. Build final
passou, incluindo a resposta de login para VIP ilimitado. Executável de servidor
em `build/payments-test/bin/crystalserver`. O linker reportou warning anterior
em `src/security/rsa.cpp::decodeLength`, fora dos arquivos desta tarefa.

`tests/lua/payment_updates_test.lua` passou com múltiplos personagens,
reprocessamento sem duplicar XP, expiração, falha de refresh sem confirmação de
cursor e recuperação de erro de apresentação. Syntax check dos scripts Lua
envolvidos passou. O harness simula jogadores e não substitui cliente real.

CTest unit passou: 114 testes/337 assertions, incluindo 56 testes/218 assertions
da suíte account. Comando concreto usado:
`ctest --test-dir build/payments-test/tests/unit -R '^unit$' --output-on-failure`.
O diretório de build raiz não registra esses testes; não usar um CTest vazio
como evidência de aprovação.

Os testes transacionais C++ e PHP/C++ exigem explicitamente
`CRYSTAL_PAYMENTS_TEST_SOCKET=/tmp/crystal-payments-test/mysql.sock`.
`tests/integration/main.cpp` não se conecta por padrão; seu teste legado que
apontava para banco não isolado foi substituído. O harness usa o singleton real
e pool de conexões, com rollback de transferência forçado por trigger,
adição/débito concorrentes e save antigo após extensão de premium.

`payments/tests/cross-runtime.php` inicia o binário de integração C++ e usa
AccountWriter PHP simultaneamente. O saldo, vencimento e dias comprados devem
conservar 100 concessões de cada benefício. Ambos os testes passaram no banco
sintético: transferência reverteu integralmente sob falha forçada de ledger;
crédito/débito concorrentes preservaram saldo; save antigo preservou VIP;
50 operações PHP e 50 C++ preservaram 100 coins, 100 dias e o acumulador de
compras. O erro SQL 1644 do teste C++ é a falha sintética deliberada da trigger.

Backup transacional e restauração em `payments_restore_fixture` passaram:
8 entregas e 613 pagamentos conservaram suas contagens. Isso comprova o ensaio
da fixture, sem substituir um backup/restore representativo de produção.

## Commits e artefatos

Os 14 commits atômicos do site foram integrados ao histórico do repositório
principal em `crystalserver-myacc/`; a lista está em `docs/payments-commits.md`.
O patch consolidado do prefixo está em
`build/payments-artifacts/site-payments-monorepo.patch`. O checkout antigo foi
preservado localmente; nenhuma implantação ou troca do site em produção ocorreu.

## Limites dos checkpoints

Os testes SQL usam transações reais, mas não demonstram comunicação com Mercado
Pago ou comportamento do cliente real. CP0/CP1 têm evidências locais; ambiente
externo, cópia representativa de produção, carga, CP3 completo, implantação e
ativação permanecem pendentes. Consultar `docs/payments-operations.md` e
`docs/payments-review.md` antes de produção.
