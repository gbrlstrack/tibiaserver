# Posturas elementais do Sorcerer

Master of Flames (`uteta flam`), Master of Thunder (`uteta vis`) e Master of Decay
(`uteta mort`) preparam uma conversão ao lançar uma magia de dano do seu elemento
natural: fogo, energia ou morte, respectivamente.

A próxima magia ofensiva usa o elemento preparado, incluindo seus efeitos visuais.
A conversão é consumida por lançamento, mantendo o mesmo elemento em todos os
impactos da magia. Uma magia convertida não prepara outra conversão automaticamente.
Curas e magias de suporte não consomem a conversão. Trocar ou desligar a postura
limpa a conversão preparada. Lançamentos que retornam falha preservam o estado anterior.

Exemplo com Master of Flames:

1. Energy Wave causa energia, pois ainda não há conversão preparada.
2. Fire Wave causa fogo e prepara a conversão.
3. Energy Wave causa fogo e consome a conversão.
4. Energy Wave volta a causar energia.

Os bônus próprios de cada postura continuam sendo aplicados ao dano do elemento
correspondente. O Death Echo conserva o elemento escolhido no lançamento para seu
segundo impacto; esse impacto atrasado não altera a preparação da próxima magia.
As condições de dano periódico de Curse e Electrify também seguem o elemento escolhido.

## Validação

Executar na raiz do repositório:

```sh
build/vcpkg_installed/x64-linux/tools/luajit/luajit tests/lua/elemental_stances_test.lua
cmake --build build -j 2
```

O teste Lua verifica os scripts reais de 25 magias em 175 cenários, incluindo variantes
elementais, retorno ao elemento natural, condições periódicas, beams paralelos e eco
atrasado. Usa capturas de combate e não substitui a verificação do comportamento no jogo.

A alteração requer o binário recompilado e os scripts atualizados juntos, seguidos de
reinício do servidor; recarregar apenas os scripts não disponibiliza a nova API Lua.
