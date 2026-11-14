# Loja: cobrança antes da entrega e códigos de erro corretos

Repositórios: `tibiaserver` (servidor) e `CrystalOTC` (cliente). Análise: 2026-11-14.
Continuação de [store-hireling-apprentice.md](store-hireling-apprentice.md); contrato de pacotes em
[../store-protocol.md](../store-protocol.md).

## Legenda

| Marca | Status |
|-------|--------|
| `[ ]` | Pendente |
| `[~]` | Em progresso |
| `[x]` | Concluído |

**∥** = pode ser feito em paralelo com os outros itens ∥ da mesma fase. Itens sem ∥ seguem a ordem da trilha.

## Visão geral

| Fase | Objetivo | Status | Depende de |
|------|----------|--------|------------|
| 0 | Diagnóstico | `[x]` Concluído | — |
| 1 | Decisões de contrato (padrão de compra + códigos de erro) | `[x]` Concluído | 0 |
| 2 | Infraestrutura no servidor (cobrança, estorno, erros tipados) | `[x]` Concluído | 1 |
| 3 | Migrar cada tipo de oferta para o novo padrão | `[x]` Concluído | 2 |
| 4 | Cliente: tratar recusa definitiva × resultado incerto | `[~]` Em progresso (C1, C3 feitos; C2 aguarda deploy) | 1 (∥ Fases 2–3) |
| 5 | Testes automatizados | `[x]` Concluído | acompanha 2–4 |
| 6 | Validação no jogo e publicação | `[ ]` Pendente | 3, 4, 5 |

```
Fase 1   D1 → D2 (decisões, documento)
            │
            ├─► Trilha S (tibiaserver)  Fase 2: S1 → S2 → S3
            │                           Fase 3: S4 ∥ S5 ∥ S6 ∥ S7 ∥ S8 (um agente por vez no init.lua*)
            │                           Fase 5: T1 (junto com cada item S)
            │
            └─► Trilha C (CrystalOTC)   Fase 4: C1 → C2 ∥ C3
                                        Fase 5: T2
                                                     └─► Fase 6 (V1–V5)
```

\* S4–S8 são independentes entre si (funções diferentes), mas estão todos em
`data/modules/scripts/gamestore/init.lua`. Em paralelo só com worktrees separados e merge no fim;
num mesmo checkout, faça em sequência com um commit por item.

As trilhas S e C não dependem uma da outra depois da Fase 1: podem andar ao mesmo tempo.

---

## Fase 0 — Diagnóstico `[x]`

### Problema 1: entrega antes da cobrança

Em `parseBuyStoreOffer` (`data/modules/scripts/gamestore/init.lua`) o fluxo das ofertas comuns é:

1. `canPayForOffer` (só lê o saldo em memória);
2. `GameStore.process*Purchase` **entrega** (item no inbox, montaria, outfit, bênção, flag, teleporte…);
3. `player:makeCoinTransaction(offer)` **cobra**. Se falhar, só a Banking License é desfeita; o resto fica com o
   jogador e ele vê "Purchase transaction error".

A cobrança pode falhar depois do passo 1 porque o saldo é da **conta**, não do personagem: outro personagem da
mesma conta, o site, o worker de pagamentos (chargeback), uma transferência de coins ou uma falha de banco podem
mudar ou bloquear o saldo entre a leitura e o `UPDATE`. O débito em si já é atômico no banco
(`AccountRepositoryDB::adjustCoins` usa `SELECT … FOR UPDATE` numa transação), então **cobrar primeiro é seguro**;
o que falta é a ordem e o estorno.

Situação por tipo:

| Tipo de oferta | Função | Entrega antes de cobrar? | Como desfazer |
|----------------|--------|--------------------------|---------------|
| Item, item único | `processItemPurchase` | Sim, em laço (entrega parcial possível) | Remover itens criados |
| Stackable | `processStackablePurchase` | Sim, em laço; erro no meio deixa parte entregue | Remover itens criados |
| Charges | `processChargesPurchase` | Sim | Remover item |
| Casa / cama (decoration kits) | `processHouseRelatedPurchase` | Sim, em laço | Remover kits criados |
| Banking License | `prepareBankingLicensePurchase` | Sim, mas já remove o item se a cobrança falhar | Já existe |
| Outfit / addon | `processOutfitPurchase` | Sim (macho e fêmea) | `removeOutfitAddon` |
| Montaria | `processMountPurchase` | Sim | `removeMount` |
| Bênção única / todas | `process*BlessingPurchase` | Sim | `removeBlessing` |
| Charms, prey slot, hunting slot, weekly expansion | `process*` | Sim (flag) | Desligar a flag |
| Prey wildcards, Instant Reward | `process*` | Sim (contador) | Subtrair o que foi somado |
| XP Boost | `processExpBoostPurchase` | Sim | Restaurar tempo e percentual |
| Sex change | `processSexChangePurchase` | Sim | `toggleSex` de novo |
| Temple teleport | `processTempleTeleportPurchase` | Sim | Não dá para desfazer: só cobrar antes |
| Premium/VIP | `processPremiumPurchase` | **Não**: `purchaseStorePremium` cobra e entrega numa transação em C++ | Modelo a seguir |
| Name change | `processNameChangePurchase` | Cobra antes de `changeName`, mas envia o sucesso antes de renomear | Ajustar ordem |
| Hireling | `processHirelingPurchase` | Entrega → cobra → desfaz (feito em B1) | Migrar para o padrão novo |
| Hireling name/sex change | `HandleHireling*Change` | Altera `hireling.name` antes de cobrar; cobra depois do `0xFE` de sucesso | Cobrar antes de alterar |

### Problema 2: toda recusa chega como "erro de rede"

O servidor tem `GameStore.StoreErrors`: `PURCHASE = 0`, `NETWORK = 1`, `HISTORY = 2`, `TRANSFER = 3`,
`INFORMATION = 4`. Mas:

- `queueSendStoreAlertToUser` usa **`NETWORK` (1) como padrão**, e o `pcall` de `parseBuyStoreOffer` não passa
  código nenhum. Quase todas as recusas (saldo, inbox cheio, já tem a montaria, nome inválido) saem com `1`.
- O `code` dentro de `error({ code = 0|1, … })` hoje só diz "erro tratado" — `0` e `1` são usados sem critério
  (12 × `code = 0`, 22 × `code = 1`) e não viram o código enviado ao cliente.

No cliente (`modules/game_store/game_store.lua`, `onParseStoreError`):

- `0` → recusa definitiva, libera a compra;
- `1` → "resultado incerto" (`markPurchaseUnknown`): o cliente não sabe se cobrou;
- `3` → só para transferência;
- `2` e `4` → só mostram a mensagem; na etapa `buy` a compra **fica presa até o timeout de 10 s** e então
  aparece "The purchase could not be confirmed". Isso já acontece hoje com o "You are exhausted." e o
  "Store don't have offers for rookgaard citizen." da B3, que usam `INFORMATION` (4).
- Existe um remendo que compara o texto "Please make sure you have enough free capacity…" para tratar como
  recusa: sinal de que o código certo não chega.

Consequência: o jogador vê erro certo, mas o cliente trata como "talvez cobrou", recarrega catálogo/saldo à toa e,
nos casos `2`/`4`, ainda espera 10 s e mostra uma segunda mensagem.

---

## Fase 1 — Decisões de contrato `[x]`

- [x] **D1** Padrão único de compra: **validar → cobrar → entregar → estornar se a entrega falhar**.
      - Validar: tudo que pode recusar a compra (saldo, capacidade, inbox, já possui, limites, PZ, sexo) roda
        **antes** de cobrar e só lê estado.
      - Cobrar: `makeCoinTransaction`. Falhou → recusa definitiva, nada foi entregue.
      - Entregar: só efeitos; se algo falhar, desfazer o que foi entregue parcialmente e estornar.
      - Estornar falhou → logar com `logger.error`, registrar no `store_history` e responder "incerto".
      - Motivo de cobrar antes: o débito é atômico no banco; o estorno também (`adjustCoins`). O pior caso vira
        "cobrou e não entregou", que aparece no histórico e o suporte resolve; hoje o pior caso é "entregou de
        graça", que é invisível e explorável.
      - Exceções: Premium/VIP continua em `purchaseStorePremium` (já é atômico). Temple teleport: validar e cobrar
        antes, a entrega não falha.
- [x] **D2** Tabela de códigos enviados ao cliente:

      | Situação | Código | Cliente |
      |----------|--------|---------|
      | Recusa antes de cobrar (validação, saldo, cobrança recusada) | `PURCHASE` (0) | Libera, mostra a mensagem |
      | Entrega falhou e o estorno deu certo | `PURCHASE` (0) | Libera, "nada foi cobrado" |
      | Estorno falhou, erro não tratado (script) depois de cobrar | `NETWORK` (1) | Incerto, aponta para o histórico |
      | Aviso sem compra em andamento (exhaust, Rook) | `INFORMATION` (4) | Libera se houver compra pendente |
      | Histórico / transferência | `HISTORY` (2) / `TRANSFER` (3) | Sem mudança |

      Registrar a tabela em `docs/store-protocol.md`.

---

## Fase 2 — Infraestrutura no servidor `[x]` (trilha S)

Arquivo: `data/modules/scripts/gamestore/init.lua`.

- [x] **S1** Erros tipados: helpers `GameStore.reject(message)` (recusa antes de cobrar → `PURCHASE`) e
      `GameStore.uncertain(message)` (→ `NETWORK`). `error({ storeError = <código>, message = … })`. No `pcall` de
      `parseBuyStoreOffer`, enviar `pcallError.storeError`; erro sem `storeError` (script quebrou) → `NETWORK` +
      log. Tornar o código **obrigatório** em `queueSendStoreAlertToUser` (sem padrão) e revisar as 16 chamadas.
      Manter compatibilidade temporária: `error({ code = … })` antigo vira `PURCHASE` até a Fase 3 terminar.
- [x] **S2** `Player:refundCoinTransaction(offer, charge)` (o `charge` é o 2º retorno de `makeCoinTransaction`): devolve as coins pelo mesmo tipo usado na
      cobrança (normal, transferível ou combinado — o combinado precisa saber quanto saiu de cada tipo; ver
      `removeTransferableAndTibiaCoins`/`AccountRepositoryDB::removeCoins`, que já calculam isso) e grava
      `store_history` com `HISTORY_TYPE_REFUND`. Retorna sucesso/falha.
- [x] **S3** `GameStore.runPurchase(player, offer, { validate = fn, deliver = fn, undo = fn })`: executa D1.
      `deliver` registra o que criou (itens, flags) para `undo` desfazer entrega parcial. Mensagem de sucesso,
      `sendUpdatedStoreBalances` e `insertPlayerTransactionSummary` só depois da entrega completa.
      `parseBuyStoreOffer` passa a usar `runPurchase` para ofertas migradas e o caminho antigo para as que ainda
      não foram (migração incremental, sem big bang).

## Fase 3 — Migração por tipo de oferta `[x]` (trilha S)

Cada item = separar validação de entrega, escrever `undo`, plugar em `runPurchase`, um commit por item.

- [x] **S4 ∥** Itens: item, item único, stackable, charges, casa/cama, Banking License. Entrega coleta os itens
      criados; `undo` remove todos. Revisar o laço de `processItemPurchase` (chama `addItemStoreInbox(offerId,
      offerCount)` `offerCount` vezes) e confirmar a quantidade entregue. *(Revisado: para itens não empilháveis
      cada chamada cria 1 item, então entrega `count` itens — correto. Com item empilhável entregaria `count²`,
      mas o catálogo não tem `OFFER_TYPE_ITEM`/`ITEM_UNIQUE` empilhável; semântica mantida.)*
- [x] **S5 ∥** Conta/personagem: outfit/addon, montaria, bênçãos, charms, prey slot, hunting slot, weekly
      expansion, prey wildcards, instant reward, XP boost, sex change.
- [x] **S6 ∥** Name change: cobrar e renomear antes de enviar o sucesso; se `changeName` falhar, estornar.
      *(O binding `changeName` não retorna resultado: a falha é detectada relendo o nome.)*
- [x] **S7 ∥** Hireling: trocar o "entregar → cobrar → desfazer" de B1 por `runPurchase`.
- [~] **S8 ∥** Hireling name/sex change: cobrar dentro do callback **antes** de alterar o hireling; restaurar o
      nome/sexo se algo falhar; enviar o sucesso só depois da cobrança (hoje o `0xFE` sai antes da seleção).
      *(Cobrança antes da alteração, restauração e estorno feitos. O `0xFE` continua antes do modal de seleção: o
      cliente espera uma resposta terminal por `0xFC` com timeout e o modal só aparece com a loja fechada; o
      resultado da escolha é mostrado em info modal. Ver `docs/store-protocol.md`.)*
- [x] **S9** Remover a compatibilidade de S1 (`code` antigo) quando S4–S8 estiverem prontos. Temple teleport e
      Premium só ganham validação antes da cobrança/ficam como estão.

## Fase 4 — Cliente `[~]` (trilha C, ∥ com Fases 2–3)

Arquivo: `modules/game_store/game_store.lua` (`onParseStoreError`).

- [x] **C1** Com compra pendente (`buy`/`configure`/`complete`, fora de `transfer`): `0` e `4` → recusa definitiva
      (`finishPurchase("error")`, fecha diálogos, restaura a loja, uma mensagem só); `1` → incerto (como hoje).
      Isso já corrige a espera de 10 s do exhaust/Rook, mesmo antes da Fase 3.
- [~] **C2 ∥** Remover o remendo por texto "Please make sure you have enough free capacity…" quando o servidor
      enviar `0` nesse caso (depende de S4 estar publicado; até lá, manter).
- [x] **C3 ∥** Mensagem do caso incerto: "Não foi possível confirmar a compra. Confira o histórico; se foi
      cobrado e não entregue, contate o suporte." (seguir o idioma da UI via `tr`).

## Fase 5 — Testes automatizados `[x]`

- [x] **T1** (servidor, junto com cada S) Teste em `tests/lua/` com mocks, no estilo de
      `store_command_access_test.lua`: para cada grupo, (a) validação recusa → nada cobrado, nada entregue,
      código `0`; (b) cobrança falha → nada entregue, código `0`; (c) entrega falha no meio → itens removidos,
      estorno gravado, código `0`; (d) estorno falha → log + código `1`; (e) sucesso → um débito, uma entrega,
      um `0xFE`. *(`tests/lua/store_purchase_flow_test.lua`, carrega o `init.lua` real; também cobre
      exhaust/Rook → `4`.)*
- [x] **T2** (cliente) Em `tests/lua/`: `onParseStoreError` com `0`, `1`, `4` em cada estágio deixa a compra em
      `idle`/`unknown` conforme D2 e mostra uma mensagem só.

## Fase 6 — Validação no jogo e publicação `[ ]`

- [ ] **V1** Para um item, uma montaria, um outfit e uma bênção: compra normal debita uma vez e entrega.
- [ ] **V2** Forçar falha de cobrança (zerar coins pelo site/banco entre abrir a loja e comprar): nada entregue,
      uma mensagem, loja livre.
- [ ] **V3** Forçar falha de entrega (inbox cheio após validar, ou mock): estorno no histórico, saldo intacto.
- [ ] **V4** Exhaust e Rook: mensagem imediata, sem a espera de 10 s.
- [ ] **V5** Deploy do servidor e publicação do cliente (C2 só depois do servidor com S4 no ar).

---

## Registro de andamento

| Data | Item | Status | Nota |
|------|------|--------|------|
| 2026-11-14 | Fase 0 | `[x]` | Diagnóstico e plano |
| 2026-11-14 | D1, D2 | `[x]` | Padrão de compra e tabela de códigos em `docs/store-protocol.md` (174fe3ae) |
| 2026-11-14 | S1 | `[x]` | `GameStore.reject`/`uncertain`; código obrigatório em `queueSendStoreAlertToUser` (bcfef071) |
| 2026-11-14 | S2 | `[x]` | `refundCoinTransaction` devolve por tipo (combinado: transferível primeiro, como no C++); só Lua (bae6ce80) |
| 2026-11-14 | S3 | `[x]` | `GameStore.runPurchase` + `GameStore.PurchaseHandlers` (c928a556) |
| 2026-11-14 | S4 | `[x]` | Itens, stackable, charges, casa/cama, Banking License; `addItemStoreInbox` retorna os itens criados (2d151178) |
| 2026-11-14 | S5 | `[x]` | Outfit, montaria, bênçãos, flags, wildcards, tokens, XP boost, sex change, temple (9967b5f7) |
| 2026-11-14 | S6 | `[x]` | Name change cobra, renomeia e só então confirma; estorna se o nome não mudar (eb0425b9) |
| 2026-11-14 | S7 | `[x]` | Hireling via `runPurchase` (ff22fc83) |
| 2026-11-14 | S8 | `[~]` | Cobra antes de alterar, restaura e estorna; `0xFE` segue antes do modal (f66d7bdb) |
| 2026-11-14 | S9 | `[x]` | Sem `error({ code })` na loja; compatibilidade removida (6fda93b8) |
| 2026-11-14 | T1 | `[x]` | `tests/lua/store_purchase_flow_test.lua` (junto com cada item S) |
| 2026-11-14 | Pendência | `[x]` | Hireling skill/outfit (`OFFER_TYPE_HIRELING_SKILL`/`OUTFIT`) migrados para `runPurchase` em `41c56501` |
| 2026-11-14 | C1 | `[x]` | CrystalOTC `c36a8b2`: `0` e `4` liberam compra pendente; fim da espera de 10 s |
| 2026-11-14 | C2 | `[~]` | CrystalOTC `bd3ed7e`: só comentário TODO; remover o remendo após o deploy do servidor com S4 |
| 2026-11-14 | C3 | `[x]` | CrystalOTC `524f16b`: mensagem do caso incerto cita histórico e suporte |
| 2026-11-14 | T2 | `[x]` | CrystalOTC `e2c0241`: `tests/lua/store_error_codes_test.lua` |
| 2026-11-14 | Revisão | `[x]` | Coordenador rodou de novo todos os `tests/lua/store*_test.lua` nos dois repositórios: todos PASS |
| 2026-11-14 | S10 | `[x]` | Hireling skill/outfit: valida versão, hireling e desbloqueio antes de cobrar; desfaz e estorna falha (`41c56501`, teste em `store_purchase_flow_test.lua`) |
