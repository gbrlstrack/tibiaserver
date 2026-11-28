# Merge do upstream em 2026-11-15

Integra 22 commits de https://github.com/zimbadev/crystalserver, ate `7c6c3308`, na main local.

## Resolucao dos conflitos

- Loja: preservados tratamento de erros, cobranca e rollback locais; incorporados os novos pacotes de renomeacao e verificacoes de hirelings em lampadas.
- Migracoes: mantida a 68 local (leiloes de casas); Socials do upstream passa a 69. Schema novo declara versao 69 e inclui ambas as estruturas.
- Daily Reward: removido o modulo Lua substituido pelo C++; recompensas locais transportadas para data/XML/dailyrewards.xml: quatro rerolls nos dias 1/4/7, um equipamento de treino com 14400 cargas nos dias 2/5, 60 minutos de boost nos dias 3/6, iguais para free/premium.
- CI MySQL: mantida a importacao no container do servico, com nome StrackOT.

## Validacao

- Sintaxe dos 15 arquivos Lua alterados: sem erros.
- XML alterados: parse concluido; ciclo personalizado de sete recompensas conferido.
- tests/lua/store_purchase_flow_test.lua: passou.
- tests/lua/store_command_access_test.lua: passou.
- FreeQuests e migracao 68 comparados com HEAD anterior: identicos.
- git diff --check: sem erros.

Sem compilacao C++ completa, teste em jogo, execucao das migracoes no banco, reinicio ou publicacao do servidor. Nao havia diretorio build configurado neste checkout. A proxima inicializacao de um binario atualizado podera aplicar a migracao 69.

## Acessos

Nenhuma mudanca adicional de acesso foi feita neste merge. Retomar a analise das portas internas do MoTA e da progressao Hazard sobre esta base atualizada.
