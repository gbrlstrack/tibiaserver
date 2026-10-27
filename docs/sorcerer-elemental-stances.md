# Posturas elementais do Sorcerer

Master of Flames (`uteta flam`), Master of Thunder (`uteta vis`) e Master of Decay
(`uteta mort`) preparam uma conversão ao lançar uma magia de dano do seu elemento
natural: fogo, energia ou morte, respectivamente.

A próxima magia ofensiva usa o elemento preparado, incluindo seus efeitos visuais.
A conversão é consumida por lançamento, mantendo o mesmo elemento em todos os
impactos da magia. Uma magia convertida não prepara outra conversão automaticamente.
Curas e magias de suporte não consomem a conversão. Trocar a postura limpa a
conversão preparada. Repetir a postura já ativa mantém a escolha e a conversão,
conforme a revisão em `docs/vocation-stances.md`. Lançamentos que retornam falha
preservam o estado anterior.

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

## Executável usado na inicialização

`start.sh` usa `./crystalserver` por padrão. O comando `cmake --build build -j 2`
gera `build/bin/crystalserver`, sem atualizar o executável da raiz. Reiniciar com
o executável antigo mantém a API Lua antiga e produz o erro
`getSpellElementalStance (a nil value)` nos scripts atualizados.

Em 2026-10-27, o binário compilado foi instalado em `./crystalserver` por troca
atômica após cópia completa e verificação do SHA-256. O executável anterior foi
preservado em `build/backups/crystalserver-pre-elemental-stances-20261027`.
SHA-256 instalado:
`31f3eb95e125f77193ef0c3391482fd08259190581541a106f3ca8c9c9f76367`.

Essa troca prepara a próxima inicialização; o processo já em execução continua
com o binário que carregou anteriormente. É necessário reiniciá-lo para registrar
a nova função Lua. Apenas recarregar as spells não atualiza a API C++.
