# Protocolo da loja (Game Store)

Contrato entre o cliente (CrystalOTC) e o servidor (`data/modules/scripts/gamestore/init.lua`) para a loja do
jogo. Os opcodes ficam em `GameStore.RecivedPackets` (cliente → servidor) e `GameStore.SendingPackets`
(servidor → cliente). Todos os inteiros são little-endian; `string` é `u16` de tamanho seguido dos bytes.

## Regra principal

**Toda requisição de compra `0xFC` termina com exatamente uma resposta terminal**:

| Resposta | Significado | Função no servidor |
|----------|-------------|--------------------|
| `0xE0` StoreError | Compra recusada ou falhou; nada foi entregue nem cobrado | `sendStoreError` (via `queueSendStoreAlertToUser`) |
| `0xE1` RequestPurchaseData | Oferta configurável: o cliente deve pedir os dados (nome/sexo) e reenviar `0xFC` | `sendRequestPurchaseData` |
| `0xFE` CompletePurchase | Compra concluída | `sendStorePurchaseSuccessful` |

O cliente trava a compra (`pending`) até receber uma dessas respostas. Um caminho do servidor que não envia
nenhuma delas deixa a loja presa no cliente, então qualquer novo `return` em `onRecvbyte`/`parseBuyStoreOffer`
para o opcode `0xFC` precisa enviar `0xE0`. Isso vale também para as recusas antes do despacho:
Rookgaard sem categoria na loja, exhaust, oferta inexistente ou inválida, saldo insuficiente, erro tratado
(`GameStore.reject`/`GameStore.uncertain`) ou não tratado dentro do `pcall`, e falha de cobrança.

Mensagens auxiliares (`0xDF`/`0xF2` de saldo, `sendCancelMessage`, `showInfoModal`) podem acompanhar a resposta,
mas não a substituem.

## Pacotes cliente → servidor

| Opcode | Nome | Payload | Tratamento |
|--------|------|---------|------------|
| `0xFA` | OpenStore | ignorado pelo servidor | `parseOpenStore`: envia `0xFB` e, se houver categorias, as ofertas da primeira (`0xFC`) |
| `0xFB` | RequestStoreOffers | `u8 actionType` + dados do tipo (abaixo) | `parseRequestStoreOffers`: responde `0xFC` ou `0xE0` (busca sem resultado) |
| `0xFC` | BuyStoreOffer | `u32 offerId, u8 productType` + dados da etapa configurada (abaixo) | `parseBuyStoreOffer` |
| `0xFD` | OpenTransactionHistory | `u8 entriesPerPage` | `parseOpenTransactionHistory`: responde `0xFD` ou `0xE0` (histórico vazio) |
| `0xFE` | RequestTransactionHistory | `u32 page` (base 0) | `parseRequestTransactionHistory`: responde `0xFD` ou `0xE0` |
| `0xEF` | TransferCoins | `string receiver, u32 amount` | `parseTransferableCoins`: responde `0xFE` ou `0xE0` (`STORE_ERROR_TRANSFER`) |

`actionType` de `0xFB` (`GameStore.ActionType`): `0` home; `1` premium/boost + `u8 subAction`; `2` categoria +
`string nome`; `3` useful things + `u8 subAction`; `4` oferta + `u32 offerId`; `5` busca + `string texto`.
Clientes com versão < 1200 enviam `string categoria` direto.

### Payload de `0xFC`

```
0xFC, u32 offerId, u8 productType
se 0 < productType < 6: string name
se productType == 3 ou 5: u8 sex
```

`productType` (`GameStore.ClientOfferTypes`): `0` compra normal / etapa 1 de oferta configurável, `1` name
change (personagem ou hireling), `3` hireling. O servidor só lê `name`/`sex` quando `productType` corresponde à
etapa configurada da oferta; na etapa 1 nada além de `offerId` e `productType` é lido.

`sex` do hireling: `1` masculino, `2` feminino (`HIRELING_SEX`). Qualquer outro valor vira masculino.

## Pacotes servidor → cliente

| Opcode | Nome | Conteúdo resumido |
|--------|------|-------------------|
| `0xDF` | CoinBalance | saldo total utilizável e transferível (e reservado, em clientes ≥ 1200) |
| `0xE0` | StoreError | `u8 errorType, string message` — terminal |
| `0xE1` | RequestPurchaseData | `u32 offerId, u8 productType` — terminal (pede a etapa 2) |
| `0xF2` | CoinBalanceUpdating | `u8` (0 = atualizando; 1 seguido de `0xDF` no mesmo pacote) |
| `0xFB` | OpenStore | lista de categorias |
| `0xFC` | StoreOffers | ofertas de uma categoria |
| `0xFD` | OpenTransactionHistory | `u32 página, u32 total, u8 n` + entradas |
| `0xFE` | CompletePurchase | `u8 0, string message` (+ saldos em clientes < 1200) — terminal |

`errorType` (`GameStore.StoreErrors`): `0` purchase, `1` network, `2` history, `3` transfer, `4` information.
`queueSendStoreAlertToUser` não tem código padrão: toda chamada informa o seu.

### Códigos de erro (D2)

| Situação | Código | Cliente |
|----------|--------|---------|
| Recusa antes de cobrar (validação, saldo, cobrança recusada) | `PURCHASE` (0) | Libera, mostra a mensagem |
| Entrega falhou e o estorno deu certo | `PURCHASE` (0) | Libera, "nada foi cobrado" |
| Estorno falhou, erro não tratado (script) depois de cobrar | `NETWORK` (1) | Incerto, aponta para o histórico |
| Aviso sem compra em andamento (exhaust, Rook) | `INFORMATION` (4) | Libera se houver compra pendente |
| Histórico / transferência | `HISTORY` (2) / `TRANSFER` (3) | Sem mudança |

No servidor, `GameStore.reject(message)` lança uma recusa (`PURCHASE`) e `GameStore.uncertain(message)` um
resultado incerto (`NETWORK`), ambos como `error({ storeError = código, message = ... })`. O `pcall` de
`parseBuyStoreOffer` envia o `storeError` recebido; um erro sem `storeError` (script quebrou) sai como `NETWORK`
e é logado.

## Compra configurável em duas etapas

Ofertas com `ConfigureOffers.SHOW_CONFIGURE` (`useOfferConfigure`): Character Name Change, Hireling Apprentice,
Hireling Name Change e Hireling Sex Change. As três primeiras usam duas etapas:

```
Cliente                                    Servidor
  0xFC offerId, productType=0  ───────►    valida oferta, saldo, limites
                               ◄───────    0xE1 offerId, productType (1 ou 3)     (ou 0xE0)
  [diálogo de nome / sexo]
  0xFC offerId, productType, name[, sex] ► valida tudo de novo, entrega e cobra
                               ◄───────    0xFE mensagem                          (ou 0xE0)
```

- **Hireling Apprentice** (`OFFER_TYPE_HIRELING`): etapa 1 checa versão do cliente e limite de 10 hirelings e
  responde `0xE1` com `productType = 3`. Na etapa 2 (`productType = 3`, `name`, `sex`) o servidor revalida versão,
  limite, saldo e nome, cobra e entrega (lâmpada no Store Inbox + registro em `player_hirelings`) via
  `GameStore.runPurchase`; se a entrega falhar, ela é desfeita (lâmpada removida, registro apagado), a cobrança é
  estornada e o cliente recebe `0xE0`.
- **Character Name Change** (`OFFER_TYPE_NAMECHANGE`): etapa 1 responde `0xE1` com `productType = 1`; a etapa 2
  (`productType = 1`, `name`) valida zona de proteção e nome, cobra, renomeia e só então responde `0xFE`; se o
  nome não mudar, estorna (personagem com namelock renomeia de graça). O `changeName` desconecta o jogador, então
  o `0xFE` pode não chegar ao cliente.
- **Hireling Name Change** (`OFFER_TYPE_HIRELING_NAMECHANGE`): etapa 1 responde `0xE1` com `productType = 1`; a
  etapa 2 valida o nome, responde `0xFE` e abre o modal de escolha do hireling; a cobrança acontece na escolha.
- **Hireling Sex Change**: uma etapa só; responde `0xFE` e abre o modal de escolha do hireling.

Nas duas trocas de hireling o `0xFE` sai **antes** da cobrança: o cliente espera uma resposta terminal por `0xFC`
(com timeout) e o modal de escolha só aparece com a loja fechada, então o `0xFE` não pode esperar a escolha. Na
escolha o servidor cobra primeiro e só então altera o hireling; se a alteração falhar, restaura nome/sexo e
estorna. O resultado da escolha (erro de cobrança, estorno ou estorno que falhou) é mostrado num info modal.

### Exhaust

O exhaust de UI (`UI_ACTIONS_DELAY_INTERVAL`) é armado só em `onRecvbyte`, depois de despachar o pacote. Um pacote
recebido durante o exhaust é recusado com `sendCancelMessage`; no caso de `0xFC` com `productType = 0` o
servidor também envia `0xE0`. A etapa 2 de uma compra configurável (`productType > 0`) não é bloqueada pelo
exhaust, porque continua uma compra já iniciada.

### Cobrança e entrega (D1)

Toda compra segue **validar → cobrar → entregar → estornar se a entrega falhar**
(`GameStore.runPurchase(player, offer, { validate, deliver, undo })`):

1. **Validar**: tudo que pode recusar a compra (saldo, capacidade, inbox, já possui, limites, PZ, sexo) roda antes
   de cobrar e só lê estado. Recusa → `0xE0` `PURCHASE`.
2. **Cobrar**: `makeCoinTransaction`. O débito é atômico no banco (`SELECT … FOR UPDATE`). Falhou → `0xE0`
   `PURCHASE`; nada foi entregue.
3. **Entregar**: só efeitos; `deliver` registra o que criou (itens, flags) para `undo` desfazer uma entrega parcial.
4. **Estornar**: se a entrega falhar, `undo` desfaz o que foi entregue e `refundCoinTransaction` devolve as coins
   pelo mesmo tipo da cobrança e grava `store_history` com `HISTORY_TYPE_REFUND`. Estorno ok → `0xE0` `PURCHASE`
   ("nothing was charged"). Estorno falhou → `logger.error` e `0xE0` `NETWORK` (resultado incerto, conferir o
   histórico).

Mensagem de sucesso (`0xFE`), saldo atualizado e resumo de transação só saem depois da entrega completa. O pior caso
passa a ser "cobrou e não entregou", visível no histórico; nunca "entregou de graça".

Exceções: Premium/VIP usa `purchaseStorePremium`, que cobra e entrega numa transação em C++. Temple teleport valida
e cobra antes; a entrega não falha.
