# Posturas de vocação

As spells de postura selecionam um modo permanente, sem duração para renovar.
Usar a mesma spell mantém a postura escolhida, exceto nas auras de
enfraquecimento do Sorcerer: repeti-las desliga a aura. Escolher outra do mesmo grupo
substitui a anterior e remove seus atributos. Mana, níveis, cooldowns e valores
dos bônus foram preservados.

| Vocação | Escolhas exclusivas no grupo |
| --- | --- |
| Druid | Elemental Synthesis / Shared Conservation |
| Knight | Blood Rage / Protector |
| Paladin | Divine Defiance / Sharpshooter |
| Monk | Virtue of Harmony / Virtue of Justice / Virtue of Sustain |
| Sorcerer: elemental | Master of Flames / Master of Thunder / Master of Decay |
| Sorcerer: enfraquecimento | Aura of Sapped Strength / Aura of Exposed Weakness |

O Sorcerer mantém uma escolha em cada um dos seus dois grupos. Repetir a postura
elemental ativa também preserva a conversão preparada para a próxima magia.
As auras de enfraquecimento usam `Stances.toggleCrippling`, enquanto a
restauração de login continua usando a seleção sem alternância. Detalhes dos
comandos e da aplicação por dano estão em `docs/sorcerer-debuff-auras.md`.
Os atributos usam condições de buff com duração `-1`; as virtudes do Monk usam o
estado permanente nativo, que já controla seus bônus, aura e indicador no cliente.
As três virtudes agora pertencem também ao grupo de cooldown de posturas.

A biblioteca `data/libs/systems/stances.lua` concentra a seleção, os atributos e a
restauração. Remover a condição anterior antes de adicionar a nova também evita
o caminho de atualização de Blood Rage que podia deixar a defesa habilitada.
Os scripts das spells delegam a seleção à biblioteca, e o login usa
`Stances.restore(player)` para reconstruir os buffs da escolha salva.

Paladin e Druid deixam de acumular condições de posturas diferentes. No login,
a escolha e seus atributos são restaurados juntos. As escolhas de Sorcerer são
lidas antes de qualquer alteração, pois o setter nativo salva os dois grupos.
As virtudes continuam persistidas na coluna SQL `virtue`. Escolhas incompatíveis
com a vocação são descartadas no login; outros buffs não são removidos.

## Validação e ativação

Executar na raiz:

```sh
build/vcpkg_installed/x64-linux/tools/luajit/luajit tests/lua/stances_test.lua
build/vcpkg_installed/x64-linux/tools/luajit/luajit tests/lua/stances_test.lua --legacy-enums
build/vcpkg_installed/x64-linux/tools/luajit/luajit tests/lua/elemental_stances_test.lua
```

Os testes usam os scripts reais com capturas das APIs do jogo, sem conectar ao
servidor ou ao banco. Cobrem trocas em ambos os sentidos, repetição sem desligar,
atributos permanentes, restauração no login, grupos independentes, falha ao aplicar
condição e preservação de buffs alheios. A validação visual no cliente continua
necessária para confirmar o indicador da postura no ambiente em execução.

A biblioteca funciona com o binário da revisão elemental anterior. Na próxima
inicialização, as bibliotecas são carregadas antes das spells. Para atualizar um
processo ativo, é necessário carregar também a nova biblioteca e o callback de
login; recarregar apenas os scripts de spells deixa `Stances` indisponível.
O binário ainda precisa conter a API de conversão elemental da revisão anterior.

## Correção do carregamento de Shared Conservation

O parâmetro `CONDITION_PARAM_BUFF_HEALINGRECEIVED` existe no motor como código
`83`, mas não era exportado para Lua. Ao montar a tabela de parâmetros da
biblioteca, sua ausência causava `table index is nil` e interrompia `core.lua`.
A exportação foi adicionada a `LuaEnums::initConditionParamEnums`.

A biblioteca também aceita o código nativo `83` quando o nome ainda não está
exportado, permitindo inicializar com o executável já instalado sem perder o
bônus de cura recebida de Shared Conservation. Executáveis recompilados passam
a exportar o nome normalmente.

O teste agora consulta os registros de enums no código C++ e os valores reais de
`ConditionParam_t`, em vez de inventar parâmetros ausentes. O modo
`--legacy-enums` reproduz a ausência desse registro: falhava na linha original e
passa com a compatibilidade, verificando também o bônus de cura recebida.

A compilação da correção foi instalada em `./crystalserver`, preservando o binário
anterior em `build/backups/crystalserver-pre-healing-enum-20261027`.
