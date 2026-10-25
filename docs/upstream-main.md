# Atualizações da base oficial

## Integração de 2026-10-25

- Repositório próprio: `origin` (`gbrlstrack/tibiaserver`), branch `main`.
- Base oficial: `upstream` (`https://github.com/zimbadev/crystalserver.git`), branch `main`.
- Estado local anterior: `2bd5efcc`.
- Referência de segurança: `backup/pre-upstream-main-20261025`.
- Base comum anterior: `ff7ede59`.
- Main oficial incorporada: `201189f8` (26 commits novos desde a base comum).

O histórico local continha a integração da branch experimental `summer-update`
em `d6b3ed19`. A versão oficial desse conteúdo chegou à `main` em `9d4f337a`.
A integração atual usa merge, preservando o histórico e as customizações locais.
As próximas atualizações devem vir de `upstream/main`.

## Resolução dos conflitos

Mapa `world.otbm`, spawns `world-monster.xml`, Echo Warden e True Feverbloom
Asura eram iguais aos arquivos da `upstream/summer-update`, sem customização
local adicional. Foram adotadas as versões atuais da `upstream/main`.

Nos arquivos C++ e no XML de itens, foram incorporados os trechos oficiais:
correções do protocolo e das recompensas de Echo Warden, novos bindings Lua,
escala de custo de dust da forge e definições de escadas. As mudanças locais
de loot pouch, VIP, pagamentos, transferências transacionais de coins e itens
da Store foram conservadas.

`tests/integration/main.cpp` conserva o harness local de pagamentos. A versão
oficial ainda pressupõe outro banco e comportamentos de gravação de premium
substituídos pela implementação local. O harness preservado exige explicitamente
o socket sintético descrito em [payments-validation.md](payments-validation.md).

## Validação

- Os 158 arquivos Lua adicionados ou modificados passaram em `luaL_loadfile`
  com o LuaJIT das dependências existentes, sem executar os scripts.
- Os três XMLs alterados passaram no parser XML.
- `git diff --check` passou após a resolução dos conflitos.
- `cmake --build build/payments-test --parallel 1` passou: servidor e binários
  de testes unitários e de integração gerados, 36 etapas concluídas.
- `ctest --test-dir build/payments-test/tests/unit -R '^unit$' --output-on-failure`
  passou: 114 testes / 337 verificações, incluindo 56 testes de contas.
- `tests/lua/payment_updates_test.lua` passou com LuaJIT: múltiplas sessões,
  coins/VIP, reprocessamento, expiração e falhas de atualização.

O build repetiu o warning de `src/security/rsa.cpp::decodeLength` já registrado
em [payments-validation.md](payments-validation.md). Esse arquivo não mudou.
Os testes de integração SQL não foram executados: o socket do banco sintético
não estava disponível. Não houve inicialização do servidor nem validação em
cliente real; o novo mapa e a migração 67 ainda exigem validação operacional.
Log da compilação desta sessão: `/tmp/crystalserver-upstream-build.log`.

## Ativação

A integração inicial de código não substituiu o executável da raiz nem reiniciou
o servidor. O build de validação fica em `build/payments-test`. Na correção de
inicialização descrita abaixo, o executável atualizado foi instalado na raiz.

A atualização oficial adiciona `data/migrations/67.lua`, a tabela
`market_web_orders`, o processamento de ordens de mercado web e configurações
de Character Bazaar. Antes da ativação, fazer backup do banco e dos dados do
mundo, conferir essas funcionalidades com o site instalado e acompanhar a
migração durante a inicialização. Não importar `schema.sql` sobre o banco
existente. As opções novas estão em `config.lua.dist`; o `config.lua` local
não foi alterado.

## Próximas atualizações

Com as alterações locais já commitadas, executar na branch `main`:

```bash
git fetch upstream main
git merge upstream/main
```

Resolver conflitos preservando as customizações, validar e concluir o commit
de merge quando necessário. O acompanhamento da branch local continua em
`origin/main`, pois esse é o repositório próprio. A origem das atualizações da
base é `upstream/main`. Depois da revisão, publicar os commits com
`git push origin main`.

## Correção dos erros de inicialização em 2026-10-25

O executável `./crystalserver` ainda era de 7 de outubro e não continha os oito
enums `CHARBAZAAR_*` exigidos pelo Lua atualizado. Foi substituído pelo binário
validado em `build/payments-test/bin/crystalserver`, com troca por rename após
cópia completa. SHA-256 do executável instalado:
`20cd6313c4aa0e6ff57fadddfffa5619aebfc19a336451b6d6740b3836172797`.
O anterior foi preservado em `build/backups/crystalserver-pre-main-20261025`.
Esses binários são artefatos locais ignorados pelo Git.

A própria base oficial também continha oito registros de monstros duplicados
em `data-global/monster/quests/grave_danger/` e no subdiretório `bosses/`:
Condensed Sins, Dark Druid, Dark Knight, Dark Paladin, Dark Sorcerer, Fetter,
Shard of Magnor e Vampiric Blood. `Game.createMonsterType` retorna nil quando
o nome já está registrado; a segunda chamada a `mType:register` causava o erro.
Foram removidas as definições antigas do diretório pai, conservando as versões
de `bosses/` com as correções de atributos e eventos da quest.

Um harness LuaJIT temporário executou as definições de Grave Danger com um
registro simulado que rejeita nomes repetidos: antes da correção, reproduziu
oito erros de `mType` nil; depois, registrou 36 monstros sem erros. As oito
chaves de configuração foram verificadas no executável instalado, cujo hash
coincide com o build validado. `git diff --check` passou. Essa verificação não
substitui a inicialização real com banco e mapa. Nenhum processo do servidor
foi iniciado ou reiniciado durante a correção; um processo já em execução só
usará o executável atualizado após reiniciar.
