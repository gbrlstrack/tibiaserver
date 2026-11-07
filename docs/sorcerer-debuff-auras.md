# Auras de debuff do Sorcerer

As auras são modos persistentes, sem alvo no lançamento:

| Magia | Comando | Debuff mantido |
| --- | --- | --- |
| Aura of Exposed Weakness | `exori moe tempo` | +8% de dano recebido de fogo, gelo, energia e terra |
| Aura of Sapped Strength | `exori kor tempo` | -10% de dano causado |

O primeiro uso ativa a aura. Repetir a mesma magia desliga a aura; usar a outra
substitui a seleção anterior. Cada Sorcerer mantém apenas uma aura de debuff
ativa. Sorcerer e Master Sorcerer conservam acesso às magias, nível 175,
200 de mana e cooldowns de 2 segundos.

Master of Flames, Master of Thunder e Master of Decay pertencem ao grupo
elemental independente. Trocar ou desligar uma aura não altera esse grupo.
Trocar a postura elemental não altera a aura de debuff. As duas escolhas
continuam salvas e restauradas no login, inclusive quando a aura está desligada.

A aplicação do debuff ocorre após a perda efetiva de vida em
`Game::combatChangeHealth`. Cobre magias, runas, ataques e dano periódico
atribuído ao Sorcerer, respeitando a autorização de combate de cada origem.
Cura, dano nulo, golpes completamente bloqueados ou absorvidos, autoataque
contra si e alvos mortos não aplicam a aura. Um golpe totalmente absorvido
por mana shield não aplica debuff, pois não remove vida.

O debuff no inimigo mantém duração de 10 segundos e é renovado pelo mesmo
sub-ID, sem acumular cópias da mesma condição. Desligar ou trocar a aura
altera os próximos danos; condições já aplicadas terminam no prazo normal.
Os comandos estavam invertidos nos scripts e foram associados aos nomes
conforme solicitado por Strack. IDs das magias e valores dos debuffs foram
preservados.

## Validação e ativação

```sh
build/vcpkg_installed/x64-linux/tools/luajit/luajit tests/lua/stances_test.lua
build/vcpkg_installed/x64-linux/tools/luajit/luajit tests/lua/stances_test.lua --legacy-enums
build/vcpkg_installed/x64-linux/tools/luajit/luajit tests/lua/elemental_stances_test.lua
cmake --build build -j 2
```

Os testes de Lua cobrem ativação, substituição, desligamento, comandos reais,
restauração e coexistência de cada aura com as três posturas elementais.
A compilação valida a integração do motor; efeitos em monstros e PvP ainda
precisam de conferência em uma sessão de jogo.

A mudança exige scripts e binário atualizados juntos. O build gera
`build/bin/crystalserver`; o serviço usa `./crystalserver`. Um processo já
em execução precisa ser reiniciado para carregar a revisão C++.

Nesta revisão, os dois modos do teste de posturas passaram com 42 cenários
e 14 callbacks reais cada; os 175 cenários elementais também passaram. O
build C++ concluiu com sucesso. O executável compilado foi instalado por
troca atômica em `./crystalserver`, com conferência SHA-256 e backup em
`build/backups/crystalserver-pre-crippling-auras-20261107`.
Nenhum processo do servidor foi reiniciado nesta ação.
