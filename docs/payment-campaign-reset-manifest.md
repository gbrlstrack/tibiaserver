# Manifesto de preparação do reset de campanhas

Inventário estático de 2026-11-05, complementar ao [roteiro operacional](payment-campaigns-operations.md), ao [contrato](payment-campaigns-contract.md) e ao [plano](plan/payment-campaigns.md). Este documento não executa limpeza, não contém comandos de exclusão e não autoriza reset, migração ou restituição reais. Nenhum ensaio integral de reset ou restauração representativa foi realizado nesta atividade. Os testes financeiros e de interface existentes não comprovam esses ensaios.

## Manifesto concreto ainda a preencher

Antes de produzir uma rotina executável, registrar ambiente, mundo(s), banco/socket, versão de código/schema, lançamento estável, operador, motivo, janela de manutenção e hash do manifesto aprovado. Configurações privadas e credenciais ficam fora do relatório compartilhável.

| Informação | Estado e critério |
| --- | --- |
| Personagens protegidos | Strack confirmou GOD, GM, MOD e samples, preservados com seus inventários, storages e casas integralmente. Pendente: lista explícita de IDs, nomes, conta e mundo conferida no banco alvo. Não inferir dos IDs do schema, de nomes contendo Sample ou proteger a conta inteira. |
| Contas | Preservar IDs, logins, credenciais, e-mails e permissões, inclusive contas sem personagem. Não apagar/recriar contas. |
| Saldos e VIP | Zerar `coins`, `coins_transferable`, `tournament_coins`, `premdays`, `lastday` e tratar `premdays_purchased`/estados derivados antes da restituição, conforme contrato. |
| Casas e inventários protegidos | Preservação integral aprovada para os personagens protegidos; demais personagens e progresso serão removidos. A rotina deve demonstrar que nenhuma cascade ou transferência automática prejudica o conteúdo preservado. |
| Histórico administrativo ligado a personagens removidos | Manter bans foi confirmado por Strack. Definir solução técnica que preserve autoria/retenção sem apagar bans ao excluir o autor. A auditoria financeira permanece integral; outras referências administrativas sem FK exigem inventário e regra técnica de retenção, sem presumir autorização para apagar logs. |
| Backup e exportação | Destino LOCAL aprovado por ora: `/home/tibiaserver/payment-campaign-artifacts`, fora do webroot, diretórios 0700 e arquivos 0600. Backups diários por 30 dias e mensais por 12 meses; auditoria sem exclusão automática. Capacidade, integridade e restauração ainda exigem validação. |
| Abertura e VIP | Registrar instante de abertura; VIP restituído começa na abertura ou na entrega, se posterior. Não consumir durante manutenção nem reiniciar em retry. |

Cada objeto deve ter entrada própria no manifesto concreto: tabela/arquivo e versão, chave, critério de seleção, ação proposta, regra dos protegidos, ordem, quantidade antes/depois, digest ou invariante, checkpoint, procedimento de retomada e evidência de revisão. Uma tabela desconhecida ou divergência de schema interrompe a preparação; não assumir que será limpa por cascade.

## Mapa do schema base

As FKs abaixo são as declaradas em `schema.sql`; migrações, plugins e o banco alvo podem acrescentar outras. Conferir nomes/colunas/engines/triggers efetivos em uma cópia autorizada. `ON DELETE CASCADE` descreve comportamento atual, não autorização para perder auditoria. Manter verificação de FKs habilitada.

### Identidade, dinheiro e configuração

| Tabela | Relação e tratamento proposto |
| --- | --- |
| `worlds` | Identidade de mundo referenciada por várias tabelas. Preservar; não apagar mundo como atalho de limpeza. |
| `server_config` | FK `world_id → worlds.id` com cascade. Preservar versão do banco/configuração; classificar recordes/marcos operacionais separadamente. |
| `accounts` | Preservar identidade/autenticação/permissões; mudar somente campos explicitamente contratados. `house_bid_id` é referência lógica sem FK a casas; classificar junto aos leilões. `recruiter` não tem FK no schema. |
| `coins_transactions` | FK `account_id → accounts.id`, cascade somente se conta for removida. Preservar integralmente o histórico; ele não substitui o livro de direitos. |
| `store_history` | FK `account_id → accounts.id` com cascade. Preservar histórico de consumo/auditoria; ele não cria restituição adicional de VIP comprado na Store. |
| `account_sessions` | `account_id` sem FK no schema. Definir invalidação operacional de sessões para manutenção sem apagar credenciais. |
| `global_storage` | Chave/valor sem FKs. Classificar progresso global, timers e configurações por chave; não limpar indiscriminadamente. |
| `boosted_boss`, `boosted_creature` | Estado diário/global sem FK de personagem. Decidir reinicialização operacional separada; não tratar como conta/direito. |
| `towns` | Definição estática do mundo. Preservar e conferir compatibilidade com mapa/configuração. |

### Personagens e dependências diretas

`players.account_id → accounts.id` e `players.world_id → worlds.id` têm cascade no sentido de remover o pai. Isso reforça a proibição de apagar contas/mundos. O próprio personagem contém progresso, saldo de gold em `balance`, condições e referências lógicas como `marriage_spouse`, sem FK ao cônjuge; revisar referências dos protegidos a personagens removidos.

Todas as tabelas abaixo possuem FK `player_id → players.id` com `ON DELETE CASCADE`. Para personagens removidos, são dependências de limpeza; para protegidos, a política de conteúdo/progresso precisa estar explícita.

| Grupo | Tabelas e dados |
| --- | --- |
| Itens e depósitos | `player_items`, `player_depotitems`, `player_inboxitems`, `player_rewards`, `player_stash`; árvores de itens e blobs podem conter conteúdo recuperável. |
| Hirelings e dados serializados | `player_hirelings`, `player_wheeldata`; revisar blobs e vínculos de conteúdo. |
| Poderes e aparência | `player_charms`, `player_spells`, `player_outfits`, `player_mounts`. |
| Missões e progresso | `player_storage`, `player_prey`, `player_taskhunt`, `player_bounty_tasks`, `player_weekly_tasks`, `player_bosstiary`. |
| Eventos/história | `daily_reward_history`, `forge_history`, `player_deaths`, `player_kills`, `player_statements`. Definir arquivamento se necessário antes de cascade. |

Casos que exigem tratamento próprio:

| Tabela | Relações e atenção |
| --- | --- |
| `player_oldnames` | `player_id` apenas indexado, sem FK. Nomes antigos podem permanecer órfãos ou afetar pesquisas/reuso de nome. |
| `players_online` | `player_id` sem FK a personagem; FK somente a mundo. Engine `MEMORY`, portanto não coberta como estado transacional InnoDB e recriada/vazia após reinício. Conferir zero jogadores e sessões antes da limpeza. |
| `player_namelocks` | FKs tanto `player_id` quanto `namelocked_by` para `players.id`, ambas cascade. Remover o autor pode apagar o registro de outro personagem. Política administrativa pendente. |
| `player_deaths` | FK protege o morto; `killed_by` e `mostdamage_by` são nomes, sem vínculo referencial ao autor. Tratar histórico textual dos protegidos conforme política. |

### Relações, bans e guilds

| Tabela | Relações e atenção |
| --- | --- |
| `account_bans`, `account_ban_history` | FKs `account_id → accounts.id` e `banned_by → players.id`, com cascade. Excluir personagem autor pode apagar ban/histórico de conta preservada. Preservação dos bans confirmada; bloquear rotina até implementar retenção/autoria sem essa perda. |
| `ip_bans` | FK `banned_by → players.id`, cascade. Mesmo risco de perda de histórico administrativo por autoria. |
| `account_viplist` | FKs para conta, personagem e mundo, com cascade. É lista social, não tempo VIP; referências a personagens excluídos caem pelo FK. |
| `account_vipgroups` | FK somente `account_id → accounts.id`, cascade. Grupos sobrevivem com contas; decidir se manter grupos vazios é desejado. |
| `account_vipgrouplist` | FKs `player_id → players.id` e `vipgroup_id → account_vipgroups.id`, cascade. Conferir relação social dos protegidos. |
| `guilds` | FKs `ownerid → players.id` e `world_id → worlds.id`, cascade. Excluir dono pode remover guild inteira, inclusive relações dos protegidos. Inclui `balance`, `residence` e progresso. |
| `guild_ranks` | FK `guild_id → guilds.id`, cascade. |
| `guild_membership` | FKs para personagem, guild e rank, cascade. A remoção de guild/rank afeta membros protegidos. |
| `guild_invites` | FKs para personagem e guild, cascade. |
| `guild_wars` | `guild1`/`guild2` são IDs sem FKs; `name1`/`name2` são texto. Não desaparece automaticamente ao remover guild. |
| `guildwar_kills` | FK `warid → guild_wars.id`, cascade; `killerguild`/`targetguild` são IDs sem FKs e `killer`/`target` são nomes. Conferir guerras órfãs e auditoria. |

Triggers existentes: `oncreate_accounts` cria grupos sociais e `oncreate_guilds` cria ranks; não apagar/recriar pais para facilitar limpeza. Registrar definições no backup e conferir que o restore não duplica efeitos de seed ou dispara criação indevida.

### Casas, market e leilões

| Objeto | Relações e atenção |
| --- | --- |
| `houses` | PK `(id,world_id)` e FK somente a mundo. `owner`, `new_owner`, `bidder`, `guildid` são referências lógicas sem FKs correspondentes. Classificar `paid`, warnings, bids, preços, estado e transferências. |
| Trigger `ondelete_players` | Antes de excluir personagem, zera apenas `houses.owner` no mesmo mundo. Não limpa `new_owner`, bidder, listas, itens, guilda, pagamento ou transferência. Não confiar nele como reset de casa. |
| `house_lists` | FKs para casa e mundo, cascade. `list` contém texto com nomes/regras de acesso, sem FKs aos personagens citados. A FK da casa não basta para conferir isolamento por mundo. |
| `tile_store` | FK `house_id → houses.id` e FK a mundo, cascade. Blob de itens persistidos; itens não desaparecem ao zerar dono. Conferir chave/mundo e política para casas protegidas. |
| `market_offers`, `market_history` | FKs a personagem e mundo, cascade. Inventariar ofertas, itens/quantidades e qualquer efeito de cancelamento antes de zerar; não deixar rotina posterior reembolsar o beta. |
| `market_web_orders` | Sem FKs declaradas: `offer_id`, `buyer_id`, `seller_id`, contas e mundo são referências lógicas. Estados PENDING/PROCESSING podem reativar benefício após reset; resolver ou congelar explicitamente. Preservar evidências financeiras necessárias. |
| Bazaar MyAAC | `myaac_charbazaar` é usado nos fluxos `system/pages/char_bazaar/` e `createcharacterauction.php`; não está no `schema.sql` base. Inspecionar schema efetivo, conta antiga/nova, bidder, personagem, locks e estados. Fixtures existentes não comprovam schema real. |

O servidor pode transferir conteúdo de casas ao depot quando resolve abandono/transferência no reinício. Conferir `togglehouseTransferOnRestart` e o estado persistido; iniciar o jogo antes de validar casas pode recriar itens que deveriam ter sido eliminados.

### Site e extensões fora do schema base

Catalogar todas as tabelas MyAAC/plugins no banco alvo, não somente as listadas neste arquivo. Páginas/notícias/fórum/relatórios/logs podem guardar `player_id`, autoria, destinatário, nome ou ID em texto/JSON sem FK. Migrações PHP e usos de runtime precisam integrar esse levantamento. Preservar bans, autenticação, permissões, trilha financeira e atendimento; definir retenção/autoria técnica para outras referências sem apagar evidências por conveniência.

Não assumir que qualquer prefixo `myaac_` pode ser apagado, nem que todos os registros relacionados ao personagem são progresso descartável. Arquivo de auditoria deve continuar consultável por identidade antiga sem criar personagem substituto ou reutilizar um ID.

## Livro financeiro fora da limpeza

Preservar tabelas de `payments/schema/001.sql`–`003.sql`, inclusive suas FKs RESTRICT e unicidades. A lista compreende:

- `myaac_payment_orders`, `myaac_provider_payments`, `myaac_payment_deliveries`, `myaac_payment_events`, `myaac_payment_outbox`, `myaac_payment_consumers`, `myaac_payment_schema`.
- `myaac_payment_launches`, `myaac_payment_reset_steps`, `myaac_payment_campaign_environments`, `myaac_payment_campaigns`, `myaac_payment_campaign_revisions`, `myaac_payment_campaign_products`, `myaac_payment_campaign_order_snapshots`.
- `myaac_payment_rights`, `myaac_payment_restitutions`, `myaac_payment_restitution_outbox`, `myaac_payment_restitution_consumers`, `myaac_payment_review_cases`, `myaac_payment_actions`, `myaac_payment_audit`, `myaac_payment_attempts`.
- `myaac_payment_compensations`, `myaac_payment_compensation_outbox`, `myaac_payment_compensation_consumers`; preservar também filas/cursors de recuperação e observações financeiras de migrações posteriores.

Identidades de conta/pedido/pagamento/direito/lançamento devem sobreviver integralmente. Checkpoints não são apagados para repetir uma execução. Restituição usa o total contratado, nunca saldo operacional nem multiplicação adicional. Pagamento excedente/estornado/tardio permanece rastreável; não criar novos direitos a partir de transferências ou consumo da Store.

## KV, memória e arquivos

`src/kv/kv_sql.cpp` persiste valores protobuf em `kv_store`; não são simples strings JSON. O backend mantém cache e `saveAll()` pode gravar valores antigos depois de uma limpeza SQL. Fechar servidor e confirmar save final antes do backup; não permitir que processo com cache antigo retome sobre a base limpa.

`Player::kv()` em `src/creatures/players/player.cpp` usa escopo `player.<GUID>`. `ScopedKV::buildKey()` em `src/kv/kv.hpp` concatena com ponto. Portanto `player:kv():scoped("account"):set("vip-system", ...)`, usado em `data/libs/systems/vip.lua`, corresponde a `player.<GUID>.account.vip-system`, não a uma chave global por ID da conta. Classificar essas marcas inclusive nos personagens preservados; obter prefixes reais pela implementação, não por correspondência aproximada com um número. Evitar que personagem novo com ID reutilizado herde KV órfão.

Separar KV de personagens removidos, KV dos protegidos, progresso global/eventos e configuração persistente. `global_storage` tem inventário próprio. A rotina futura deve provar que dados limpos não podem reaparecer por load, save, scripts de login, jobs ou restore parcial.

| Dependência | Inventário e verificação |
| --- | --- |
| Mapa/data pack | Resolver `dataPackDirectory`, `mapName`, arquivos de mapa/casas/spawns e overrides efetivos. Registrar caminhos/digests; não presumir que todos os itens persistem no mapa ou todos no banco. |
| Save do jogo | `src/game/scheduling/save_manager.cpp`, `src/io/iomapserialize.cpp`, `src/kv/kv_sql.cpp`. Confirmar finalização de saves assíncronos e ausência de processo que volte a gravar. |
| Casas em memória | `src/map/house/house.cpp`, serialização de listas/itens. Conferir transferência/depot no primeiro boot da fixture limpa. |
| Scripts ativos | Store, timers, recompensas, market, bazaar, admin e tarefas do site: inventariar jobs que concedem itens, gold, coins ou VIP no próximo login/tick. |
| Configuração e supervisão | Config privada de pagamento, flags de campanha/vendas/entregas, serviços/workers/cron, binário e versão. Guardar configuração sanitizada e cópia privada recuperável. |
| Logs e exportações | Preservar evidências financeiras/administrativas conforme política; guardar em destino separado, sem tokens ou payloads sensíveis. Logs não substituem checkpoints transacionais. |

## Checkpoints exigidos da futura rotina

`myaac_payment_reset_steps` oferece identidade por lançamento/etapa, hash do manifesto, autor, motivo e resultado. A existência da tabela não comprova implementação ou execução da limpeza. Cada etapa deve recusar hash diferente, concorrência e regressão de estado. O checkpoint só é concluído depois de conferir a gravação correspondente; se houver operações em lotes, persistir cursores/contagens de retomada por lote.

| Etapa lógica | Evidência necessária antes de avançar |
| --- | --- |
| 1. Manifesto aprovado | Identidade do lançamento/ambiente/mundos, versões, lista protegida, decisões pendentes fechadas, assinatura/digest registrado. |
| 2. Escritas congeladas | Manutenção persistida; transações drenadas; jogo/Store/market/site/admin/jobs bloqueados; fila de pagamentos durável; nenhum save pendente. Desligar vendas sozinho não atende. |
| 3. Backup restaurável | Snapshot consistente concluído, arquivos correspondentes, manifestos/contagens/digests e restauração validada em fixture distinta. |
| 4. Pendências conciliadas | Compras/direitos e operações market/bazaar identificados; sem tarefa antiga capaz de reintroduzir progresso ou saldo. |
| 5. Dependências limpas | Cada grupo do manifesto concluído com contagens/orfandade verificadas; protegidos e históricos conforme política. |
| 6. Saldos/VIP zerados | Campos contratados e marcas derivadas conferidos, sem tocar direitos ou credenciais. Essa etapa fica proibida depois do início das restituições. |
| 7. Reset concluído | Invariantes completas aprovadas e marca durável de conclusão do lançamento antes de qualquer restituição. |
| 8. Restituições e pendências | Cada concessão pelo serviço financeiro comum e identidade única; prova de saldo/VIP, auditoria e notificação no mesmo commit. |
| 9. Abertura | Instante registrado, online/offline conferido, contas preservadas, relatório conciliado, jobs retomados sem efeitos antigos e alertas ativos. |

Não implementar rollback de reset como restore isolado de saldos. Falha antes da restituição pode exigir restauração integral conforme ensaio; depois de haver novas gravações financeiras, restaurar backup antigo exige reconciliação para não perder pagamentos/direitos nem duplicar créditos. Repetir um ID de execução diferente não cria novo lançamento nem libera limpeza novamente.

## Ensaios ainda necessários para reset integral

Todos os itens abaixo estão **não executados para reset integral** neste inventário. Criar fixtures próprias; não compartilhar banco do ensaio destrutivo com os testes financeiros em andamento.

1. Schema completo com todas as tabelas/engines/triggers do mundo e extensões MyAAC, múltiplos mundos, personagens protegidos sintéticos e conta compradora sem personagem.
2. Personagem removido dono de guild/casa, autor de ban/namelock e referido por nome/ID sem FK; provar política de preservação administrativa e inexistência de órfãos.
3. Itens em inventory/depot/inbox/rewards/stash/tile_store, casas com leilões/transferência e KV de progresso; nenhum reaparecimento no primeiro boot/login/save.
4. Operações PENDING/PROCESSING de market/bazaar e workers interrompidos; retomada não reembolsa ou entrega valores do beta após a zeragem.
5. Pausa em cada etapa/lote, falha antes/depois do checkpoint e resposta perdida; retomada conclui somente etapas pendentes e nunca zera benefício restituído.
6. Dois operadores concorrentes, manifesto alterado e tentativa de reutilizar lançamento; identidade e barreira impedem corrida, divergência ou reset repetido.
7. Aprovação durante congelamento e depois do reset, notificação antiga, crédito original que falhou e casos financeiros bloqueados; nenhum dinheiro desaparece nem entrega vai para a fase errada.
8. VIP consumido, comprado na Store, gratuito, somado, ilimitado e entregue após abertura; respeitar dias integrais, limites e contagem sem perda durante manutenção.
9. Backup consistente do conjunto completo, restore numa segunda fixture, schema/triggers/contagens/digests e correspondência de arquivos; não tratar `players_online` MEMORY como snapshot financeiro.
10. Falta de espaço no backup/banco/log, processo morto, arquivo ausente e restore incompleto; não avançar fase, alertar e manter retomada rastreável.
11. Cliente real online/offline, várias sessões, login/logout/save/reinício: sem snapshot antigo sobrescrevendo coins/VIP, sem estado VIP residual e sem concessão duplicada pela notificação.
12. Conferência integral de IDs/credenciais/permissões preservados, lista exclusiva de personagens sobreviventes e relatório contratado = entregue + pendente/revisão por benefício/ambiente.

A evidência de cada ensaio deve registrar commit/schema, fixture, manifesto, expectativa, resultado observado, falha injetada, contagens/totais e procedimento de retomada/restauração. Aprovação financeira de componentes não encerra F4 operacional enquanto esses riscos permanecerem abertos.
