# Loja: correção do Hireling Apprentice e revisão das requisições

Data da análise: 2026-11-14. Repositórios: `tibiaserver` (servidor) e `CrystalOTC` (cliente).

## Sintoma

Ao comprar **Hireling Apprentice** a loja trava: aparece "Processing purchase", nada acontece, e depois
de ~10 s a janela some, mas nenhum botão Buy/Configure volta a funcionar até relogar.

## Causa raiz

A compra do hireling é uma oferta "configurável" em duas etapas:

| # | Quem | O que acontece | Onde |
|---|------|----------------|------|
| 1 | Cliente | Clica em **Configure** → envia `0xFC` (offerId, action=0) e abre o modal de processamento; estado da compra = `pending/configure` | `CrystalOTC/modules/game_store/game_store.lua` (`sendStorePurchase`, botão `btnBuy`) |
| 2 | Servidor | `parseBuyStoreOffer` → `processHirelingPurchase` com productType 0 → responde `0xE1 S_RequestPurchaseData` (offerId, type=3) pedindo o nome | `tibiaserver/data/modules/scripts/gamestore/init.lua:533`, `:1919`, `:1304` |
| 3 | Cliente C++ | `ProtocolGame::parseRequestPurchaseData` **lê os 5 bytes e descarta**. Nunca chama `g_game.onParseStoreRequestPurchaseData` | `CrystalOTC/src/client/protocolgameparse.cpp:874` |
| 4 | Cliente Lua | `onParseStoreRequestPurchaseData` (que abriria `displayHirelingName`) nunca é chamado. Após 10 s o `StoreRequests:tick` marca a compra como `unknown` | `store_requests.lua` (`tick`, `markPurchaseUnknown`) |
| 5 | Cliente Lua | O estado `unknown` nunca volta a `idle` (só `setSession`, no login). Todo clique em Buy exige `state == "idle"` → **loja travada** | `game_store.lua` (`btnBuy.onClick`), `resetStoreSessionFlags` |

O mesmo caminho é usado por **Character Name Change** e **Hireling Name Change** (ambos dependem do `0xE1`),
então esses produtos devem estar quebrados do mesmo jeito.

## Outros problemas encontrados no fluxo de compra

### Servidor (`data/modules/scripts/gamestore/init.lua`, `data/libs/systems/hireling.lua`)

1. **Entrega antes de cobrar, cobrança sem verificação** — `processHirelingPurchase` chama `addNewHireling`
   (grava no banco e entrega a lâmpada) e só depois `makeCoinTransaction`, ignorando o retorno. Se a transação
   falhar, o jogador recebe o hireling de graça.
2. **Limite de 10 hirelings só é checado na etapa 1** — um pacote da etapa 2 (action=3 + nome) enviado direto
   ignora o limite.
3. **Hireling órfão** — `addNewHireling` persiste o hireling antes de adicionar a lâmpada; se `inbox:addItem`
   falhar, fica um registro no banco sem lâmpada.
4. **Leitura de bytes inexistentes na etapa 1** — o ramo do hireling faz `msg:getString()`/`msg:getByte()` mesmo
   quando productType = 0 (pacote só tem id + type), gerando `error` no log a cada tentativa. Ler o payload só
   quando `productType == CLIENT_STORE_OFFER_HIRELING` (idem name change).
5. **Sexo inválido** — o cliente envia sempre `0`; `HIRELING_SEX` é 1/2. Funciona por cair no `else` (masculino),
   mas o jogador nunca escolhe. Validar o byte e, no cliente, enviar a escolha.
6. **Respostas silenciosas** — `onRecvbyte` retorna sem responder à loja quando há exhaust (`"You are exhausted."`
   como cancel message) ou quando é Rook sem categorias; `parseBuyStoreOffer` retorna `false` quando a oferta não
   existe. Em todos esses casos o cliente fica esperando até o timeout e entra em `unknown`. Toda requisição
   `0xFC` precisa terminar com `S_StoreError` (0xE0), `S_RequestPurchaseData` (0xE1) ou `S_CompletePurchase` (0xFE).
7. **Exhaust aplicado duas vezes** — `setNextExAction` é chamado dentro de `parseBuyStoreOffer` e de novo no fim de
   `onRecvbyte`. Com `uiActionsDelay = 500` a etapa 2 pode cair no exhaust se o jogador digitar rápido.
8. **Guarda com condição morta** — `or not offer` dentro do `if` de validação já foi garantido antes; e o
   `not player` está depois de `player:getVocation()` só por short-circuit. Limpeza de legibilidade.

### Cliente (`CrystalOTC`)

9. **`parseRequestPurchaseData` sem callback** (causa raiz). Também deve ler o payload extra que versões novas
   enviam para world transfer, se for usado.
10. **Estado `unknown` sem saída** — depois do timeout a loja deveria voltar a `idle` (ou permitir reabrir a loja
    para resetar), mostrando "Não foi possível confirmar a compra; verifique o histórico".
11. **Diálogo de hireling reaproveita `style/changename`** — não oferece escolha de sexo; envia `extra = 0`.

## Plano de ação

### Fase 1 — Destravar a loja (crítico)

- [ ] **Cliente C++**: em `parseRequestPurchaseData`, chamar
      `g_lua.callGlobalField("g_game", "onParseStoreRequestPurchaseData", offerId, productType)`.
      Recompilar o cliente e publicar a atualização.
- [ ] **Cliente Lua**: em `onPurchaseState`, quando `state == "unknown"`, chamar `finishPurchase("unknown")` após
      fechar o modal e exibir mensagem; garantir que `hide()` também libere `pending/unknown`.
- [ ] Validar manualmente: Hireling Apprentice, Character Name Change, Hireling Name Change.

### Fase 2 — Corrigir a compra no servidor (crítico, dinheiro)

- [ ] `processHirelingPurchase` (etapa 2): revalidar limite de hirelings, client version e saldo; cobrar
      (`makeCoinTransaction`) **antes** de entregar e abortar com `error({code=1,...})` se falhar; se a entrega
      falhar depois da cobrança, estornar (ou inverter: entregar dentro de uma rotina que desfaz a lâmpada e o
      registro se a cobrança falhar — escolher um padrão único para a loja).
- [ ] `addNewHireling`: adicionar a lâmpada antes de persistir, ou remover o registro se a lâmpada falhar.
- [ ] `parseBuyStoreOffer`: ler nome/sexo só quando `productType` indicar etapa de configuração.
- [ ] Validar `chosenSex ∈ {1, 2}`; default masculino.

### Fase 3 — Contrato das requisições da loja (robustez)

- [ ] Regra: toda requisição `0xFC` recebe exatamente uma resposta terminal (`0xE0`, `0xE1` ou `0xFE`).
      Trocar `return false`/`sendCancelMessage` em `onRecvbyte`/`parseBuyStoreOffer` por `queueSendStoreAlertToUser`.
- [ ] Centralizar o exhaust em `onRecvbyte` (remover os `setNextExAction` duplicados) e não aplicá-lo à etapa 2
      de uma compra configurável.
- [ ] Documentar o contrato em `docs/` (pacotes, etapas, respostas) para servidor e cliente.

### Fase 4 — UX (opcional)

- [ ] Diálogo próprio para hireling com escolha de sexo, enviando o byte correto.
- [ ] Mensagem de sucesso única: hoje a etapa 2 já envia `sendStorePurchaseSuccessful`; conferir que o cliente sai
      do estado `pending/complete`.

## Como validar

1. Conta com coins suficientes e casa própria, cliente 13.x/14.x.
2. Comprar Hireling Apprentice → deve abrir o diálogo de nome → confirmar → mensagem de sucesso, saldo debitado
   uma vez, lâmpada no Store Inbox.
3. Repetir com saldo insuficiente, nome inválido, inbox cheio e com 10 hirelings: cada caso deve exibir erro e a
   loja continuar utilizável sem relogar.
4. Conferir no log do servidor que não há `not enough data to read` durante a compra.
