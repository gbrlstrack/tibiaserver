# Too Hot to Handle e Within the Tides: acessos

## Escopo e fontes

Strack confirmou em 2026-11-15 que deseja os acessos e atalhos para FreeQuests, sem implementar a cadeia completa de missoes, NPCs, tasks e recompensas.

As quests existem no jogo oficial. O diagnostico anterior de ausencia se referia a cadeia de missoes nos scripts, e nao a inexistencia de areas, monstros ou bosses neste mapa.

Fontes de referencia para os acessos: [Too Hot To Handle](https://www.tibiawiki.com.br/wiki/Too_Hot_To_Handle_Quest) e [Within the Tides](https://www.tibiawiki.com.br/wiki/Within_the_Tides_Quest). As coordenadas usadas na implementacao foram confirmadas no mapa local, que pode divergir dos marcadores da wiki.

## Too Hot to Handle

A leitura direta do world.otbm, descompactado somente em memoria, mostrou destinos nativos nas seguintes passagens:

| Portal | Destino |
| --- | --- |
| 32630,31839,10 | 32660,31829,10 — hub |
| 32653,31816,10 | 32676,31787,10 — Warzone 7 |
| 32651,31823,10 | 32143,31448,14 — Warzone 8 |
| 32663,31819,10 | 32089,31453,11 — Warzone 9 |
| 32054,31461,15 | 32537,31122,15 — sala da alavanca do Brainstealer |

Esses portais nao tem action/unique id para exigir progresso de quest. Nao foi identificado script local de Crystal Splinters, Crystal Shield ou Protective Layer que bloqueie essas passagens. Assim, nao e necessario acrescentar storages artificiais ou substituir os teleports: o mapa ja libera os acessos solicitados. A alavanca do Brainstealer preserva level 250, cooldown e ocupacao, conforme seu script existente.

Nao foram implementadas tasks, combate do Mega Magmaoid, contadores de calor/escudo, entrega de splinters, NPCs ou recompensas. Ha portais de tasks sem destino configurado em outras partes da area; isso e conteudo separado da liberacao das areas de caca e nao foi alterado. Uma validacao em jogo ainda e necessaria para confirmar o percurso completo desde Kazordoon.

## Within the Tides

A entrada de Marapur, a rampa do templo, os teleports da Timira e a alavanca dela ja existem em scripts sem trava de progresso dessas missoes. Timira preserva level 250 e regras existentes de combate.

O que faltava eram as acoes nos quatro barcos de atalho. Implementadas em data-global/scripts/quests/within_the_tides/actions_naga_boats.lua:

| Barco no mapa | Cais de chegada | Sentido |
| --- | --- | --- |
| 33789,32868,7 | 33634,32770,7 | Silvertides para Fading Isles |
| 33633,32770,7 | 33778,32661,7 | Fading Isles para Naga Cemetery |
| 33777,32660,7 | 33904,32760,7 | Naga Cemetery para Emerald Gardens |
| 33903,32759,7 | 33790,32868,7 | Emerald Gardens para Silvertides |

O circuito segue o sentido horario descrito na referencia. O item real dos barcos e 39756. Os barcos sao solidos: o desembarque foi escolhido no cais adjacente, com ground e itens conferidos nos dados de aparencias. Em runtime, Tile:queryAdd verifica se o destino continua disponivel antes do transporte.

Somente esses quatro barcos recebem a viagem; barcos decorativos e itens no inventario nao sao aceitos. O acesso exige toggleFreeQuest habilitado e KV free-quests/within-the-tides-shortcuts, aplicado pelo evento de login. Sem a permissao, o barco informa que o jogador nao tem autorizacao dos nagas. Nao ha caminho de obtencao por missoes normais nesta implementacao, pois a cadeia completa nao faz parte do escopo.

## Aplicacao e validacao

- FREE_QUEST_REVISION passa de 3 para 4; com freeQuestStage=3, o marcador passa a 3004. Alterar o stage da configuracao continua funcionando.
- A permissao e concedida no proximo login apos carregar os scripts atualizados e concluir os lotes do FreeQuests. Progresso existente, cooldowns, niveis de Hazard, recompensas e quest log nao sao alterados por esse atalho.
- tests/lua/free_quest_access_test.lua passou, incluindo personagens novos, revisoes 3002/3003, idempotencia, toggle, quatro viagens reais do callback, destino bloqueado/ausente e exclusao de decoracoes/inventario. As verificacoes anteriores de Warzones 4–6 e MoTA continuam passando.
- Sintaxe Lua e git diff --check aprovados.
- Evidencia do mapa, com hash SHA-256 e tiles de desembarque: docs/evidencias/quests/access-map-audit.json.
- Sem alteracao do mapa, atualizacao direta de jogadores no banco, reinicio ou teste em jogo nesta tarefa.
