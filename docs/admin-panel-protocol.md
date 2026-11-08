# Painel administrativo — servidor

Implementação local de descoberta de comandos para o painel do CrystalOTC. O arquivo novo `data/scripts/admin/admin_panel.lua` registra os eventos e os aliases; não depende do exemplo desativado `#extended_opcode.lua` e não altera comandos existentes, grupos ou despachante.

## Contrato v1

Extended opcode **173**, JSON bruto (sem framing S/P/E). O opcode normal 173 pertence a outro namespace e não conflita com este extended opcode. A busca no checkout não encontrou outro usuário deste extended opcode; conferir plugins adicionais antes de instalar em outra instância.

Pedido:

```json
{"version":1,"kind":"catalog","requestId":"adm100-1","page":1,"pageSize":20}
```

Resposta:

```json
{"version":1,"kind":"catalog","requestId":"adm100-1","allowed":true,"groupId":4,"groupName":"gamemaster","page":1,"pages":1,"actions":[{"id":"/goto","words":"/goto","aliases":["/goto"],"description":"","minGroup":4}]}
```

O catálogo usa `Game.getTalkActions()`, contém somente requisitos de grupo >=2 e <= grupo real do personagem e exclui os aliases de abertura. A primeira palavra registrada é o ID/canonical alias e a ordenação é por ID. As condições internas do comando continuam sendo verificadas na execução original. Tutor pode receber `allowed:true` com lista vazia. Grupo 7 mantém a hierarquia atual, que permite os comandos mínimos GOD. `accountType` não concede permissões adicionais ao painel.

O servidor não tem dependência JSON Lua no checkout. O parser novo aceita apenas o objeto plano de pedido acima, com inteiros decimais e strings ASCII de identificadores (`a-z`, `A-Z`, dígitos, `_`, `:`, `/`, `-`). Não aceita chaves duplicadas/desconhecidas, escapes, objetos/arrays, booleanos, valores fracionários, versões diferentes nem texto após o objeto. O client deve gerar `requestId` sem escapes. O encoder de resposta escapa aspas, barras invertidas e controles, preservando UTF-8.

Limites: pedido 512 bytes, ID 1–64 caracteres, 20 ações por página, resposta 6000 bytes e burst de 20 pedidos por personagem por segundo. Pedidos inválidos, páginas inexistentes, respostas que excedem o limite e excesso de consultas são ignorados; o client deve expirar a consulta e manter envio indisponível. Uma página nunca é truncada. Grupo abaixo de Tutor recebe `allowed:false` e lista vazia para um pedido de página 1 válido. Outros opcodes são ignorados sem consumir a cota.

Os aliases `/paineladm` e `!paineladm` exigem grupo Tutor e enviam:

```json
{"version":1,"kind":"open","requestId":"open"}
```

O client deve iniciar uma consulta nova antes de abrir/habilitar as ações. Este evento não concede autorização por si só. Os aliases também compartilham a cota de consultas. Os botões executam comandos por fala normal, nunca por este protocolo: não existe operação de execução neste handler.

### Lista de criaturas

Pedido separado, sob demanda: `{"version":1,"kind":"creatures","requestId":"adm100-3","page":1,"pageSize":100}`. A resposta tem os mesmos campos de identificação, grupo e paginação, com `kind:"creatures"` e `creatures:["Demon","Dragon"]` em lugar de `actions`. O tamanho de página deste endpoint é **100**, com os mesmos limites de bytes e cota compartilhada.

A autorização exige que o catálogo real do personagem contenha o alias `/m`; não concede acesso apenas pelo nome/ID do grupo. GM não recebe a lista com os requisitos atuais. Remover ou restringir `/m` também revoga o endpoint. O servidor usa `Game.getMonsterTypes()` e `MonsterType:name()`, remove nomes duplicados e ordena os nomes de forma estável. Inclui mobs e bosses registrados sem presumir classificação separada. Não há filtro de texto no pedido; a interface busca localmente após receber as páginas. Nomes UTF-8 e caracteres escapados são transportados pelo encoder de resposta normalmente.

## Registro e carregamento

O evento global de login registra `AdminPanelOpcode` e `AdminPanelLogout` no personagem; logout remove o estado da cota. Os registros estão em um único script para evitar dependência da ordem de arquivos. A implementação C++ inspecionada envia o handshake de extended opcode no login de OTClient e chama os eventos de extended opcode registrados no personagem. Jogadores já conectados precisam reconectar após carregar os novos scripts.

O servidor/client deve ser compatível e usar o identificador de sistema de OTClient, pois `Player.sendExtendedOpcode` existente recusa clients que não se identificam assim. Não mudar esse identificador nem os comandos existentes para contornar a negociação. A entrega local ainda não foi publicada no diretório remoto `/home/tibiaserver/crystalserver`.

## Verificação

Da raiz do repositório `tibiaserver`, no checkout Windows:

```powershell
& ../CrystalOTC/build/windows-release/vcpkg_installed/x64-windows-static/tools/luajit/luajit.exe tests/lua/admin_panel_test.lua
```

67 checks sintéticos aprovados: registro de eventos, matriz dos sete grupos, exclusão de comandos comuns/aliases do painel, aliases, ordenação, paginação, escape JSON, parser inválido, limites, burst de consultas e abertura. Inclui pedidos gerados pelo encoder JSON real do client e leitura das respostas pelo decoder real do client, inclusive array vazio e caracteres escapados. A lista de criaturas cobre autorização por `/m`, acesso negado sem consultar o registro, revogação, aliases, 201 nomes em três páginas, deduplicação e nomes UTF-8. Não foi iniciado servidor, banco, client real ou sessão em produção. O teste não comprova login/negociação/carregamento de scripts na instância real nem efeitos dos comandos; isso exige validação integrada em servidor de teste com a mesma versão do client.
