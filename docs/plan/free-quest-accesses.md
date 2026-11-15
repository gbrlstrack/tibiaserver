# Acessos gratuitos das quests solicitadas

Validacao e implementacao: 2026-11-15, apos merge upstream `dae0508b`.
Datapack ativo: data-global. FreeQuests revisao 4; com freeQuestStage=3, marcador 3004. Ver complemento em [too-hot-within-tides-accesses.md](too-hot-within-tides-accesses.md).

## Aplicacao

O evento de login aplica os storages em lotes. Personagens novos e personagens com marcador antigo recebem a revisao ao entrar novamente, apos carregar os scripts atualizados. O marcador so e gravado ao terminar. ToggleFreeQuest deve estar habilitado. Nao houve alteracao direta no banco, recarga ou reinicio do servidor nesta tarefa.

Storages numericos apenas aumentam; cooldowns existentes nao sao reduzidos. Contadores KV de Soul War agora tambem apenas aumentam. Acesso nao equivale a entrega de recompensas, conclusao de toda a narrativa ou remocao de exigencias de level, sala, horarios e cooldowns de bosses.

## Matriz da lista de Strack

| Quest / etapa solicitada | Tratamento |
| --- | --- |
| A Pirate's Tail / Hidden Treasures | Mantidos TentuglyKilled=1 (Captain Jack Rat), TentuglyDoor e RascacoonShortcut. Nao ha storage separado de Hidden Treasures na implementacao. |
| Barbarian Test / testes 1–3 | Mantidos Questline=8 e Mission01/02/03=3. |
| Bigfoot's Burden / Warzones 1–3 | Mantidos os tres acessos e rank 1440. |
| Cults / Barkless | Mantidos acessos; acrescentado SulphurAccessDoor=1, ausente na tabela. |
| Cults / Misguided, Orc Idol, Minotaurs | Mantidos storages de missoes e portas; Orc Idol aparece uma vez na implementacao. |
| Dangerous Depths | Permissao permanente KV free-quests/dangerous-depths-access para entradas das Warzones 4–6, condicionada ao toggle. Valores da tabela das bombas corrigidos para 1; valores antigos maiores nao sao reduzidos. A permissao evita consumir bombas ou alterar timers. Regras de bosses continuam normais. |
| Dark Trails / Hideout | DoorQuandon=1 e DoorHideout=1 ja aplicados. Sem completar missoes posteriores. |
| Forgotten Knowledge | Acrescentados AccessLast=1, BabyDragon=1, PlantCounter=5, BirdCounter=3, GoldenServantCounter=5 e DiamondServantCounter=5, conforme gates reais. Acessos elementais ja estavam aplicados. |
| Grimvale / Ancient Feud | AncientFeudDoors e AncientFeudShortcut ja aplicados. |
| Grimvale / Rhargu's Demand e Curse Spreads | Sem nova trava de progresso identificada nos portais examinados; cooldown e ocupacao das salas permanecem. |
| In Service of Yalahar / missoes 1–9 | Preservada tabela existente; nao adicionado encerramento da missao 10. |
| Kilmaresh / Fafnar's Wrath | Acrescentado Sixth.Favor=12, usado pelas portas de estatuas e estado final da sequencia no NPC Kallimae; AccessDoor e CatacombDoors ja aplicados. Nao se marca toda a cadeia de NPCs, nem missoes posteriores, como concluida. |
| Primal Ordeal / Hazards e Magmaggedon | Mantidos QuestLine=1 e MagmaBubbleKilled=1. Por decisao de Strack, manter progressao normal de Hazard. Nao alterar max-level/current-level nem entregar Primal Bag ou montaria. Alavanca de Primal Menace continua exigindo level 500. |
| Rathleton / Squire | Nao encontrado gate que exija esse titulo. Mantidos os acessos HeroRathleton existentes; nao inventado rank adicional. |
| Soul War / cinco areas | Mantidos teleport-access, contagem de phantoms, shrines, apparitions e tres andares de Furious Crater. Contadores maiores agora sao preservados na reaplicacao. Bosses/cooldowns nao sao concluidos por essa mudanca. |
| Ape City / Hairycle | Preservado Questline=18. |
| Cradle of Monsters | Preservados acessos Ingol, LowerIngol, Monster e MutatedAbomination. |
| Dream Courts / Haunted House, Dream Courts, Seven Keys, Unsafe Release | Preservados nexus, ward stones, DreamScar e etapas existentes. Acrescentados DoorMedusa=1, MushRoom=2 e SequenceSkulls=3 para portas internas de Seven Keys. Nao alterada a mecanica de chaves fisicas ou portas de sentido inverso da Haunted House. |
| Explorer Society / completo | Preservada tabela existente. |
| Ice Islands / completo | Preservada tabela existente. |
| Inquisition / missoes 1–7 | Questline=25 e Mission07=5 ja aplicados. Acrescentado EnterTeleport=6 para atalhos internos. Saidas de salas de bosses ainda dependem da mecanica global de derrotar o boss. Recompensa nao marcada como coletada. |
| New Frontier / completo | Preservada tabela existente. |
| Order of the Lions | Preservados os acessos leste/sul, AugustinDoor e progresso de tarefas existentes. |
| Secret Library / Asuri, Liquid Death e Falcon | Preservados acessos e etapas existentes; gates consultados usam os storages ja presentes. |
| Secret Library / High and Dry | Acrescentado BoatStages=3 para passagem da jangada. |
| Secret Library / Path of Defiances | Acrescentado ColorPuzzle=1 para passagem apos puzzle de cores. Combate final e seu cooldown permanecem. |
| Secret Library / Veiled Hoard | Alem de MoTA.Questline=8 e LibraryPermission=7 existentes, acrescentados LeverPermission, YellowGem, GreenGem, RedGem, FinalBasin e SkullSample=1, liberando cinco portas e passagem de gemas. |
| Shattered Isles / etapas listadas | Preservados storages existentes. |
| Travelling Trader / missoes 1–6 | Ja configuradas nos estados finais; Mission07=1 existente preservado para comercio com Rashid. |
| Threatened Dreams / Troubled Animals | Preservado Mission01.TroubledAnimals=16. |
| Too Hot to Handle / etapas listadas | Cadeia de missoes ausente. Auditoria posterior do mapa confirmou hub, Warzones 7–9 e passagem para alavanca do Brainstealer com destinos nativos livres; nao precisam de storages adicionais. Tasks/escudo/calor nao implementados. Ver documento complementar. |
| Within the Tides / quatro etapas | Cadeia de missoes ausente; entrada, templo e Timira ja acessiveis pelos scripts existentes. Implementadas viagens nos quatro barcos de atalho, com permissao concedida no FreeQuests revisao 4. Ver documento complementar. |
| Wrath of the Emperor / missoes 1–9 | Preservados storages e teleports existentes. |

## Verificacao

Teste tests/lua/free_quest_access_test.lua executa o evento real de login com storages reais do datapack e engine simulada. Cobre jogador novo, revisao antiga, idempotencia, toggle desligado, preservacao de progresso e timers, contadores Soul War maiores, ausencia de concessao de Hazard, tres entradas reais de Warzone com repeticao, cinco portas reais MoTA e passagem das tres gemas.

Sintaxe Lua e git diff --check aprovados. Nao houve teste em jogo/mapa; passagens dependentes de mapa, consumiveis e estado global precisam de verificacao em jogo. Os itens marcados como preservados nao receberam uma nova auditoria exaustiva de cada NPC ou recompensa nesta tarefa.
