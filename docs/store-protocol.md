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
(`error({ code = ..., message = ... })`) ou não tratado dentro do `pcall`, e falha de cobrança.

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

`errorType` (`GameStore.StoreErrors`): `0` purchase, `1` network (padrão de `queueSendStoreAlertToUser`),
`2` history, `3` transfer, `4` information.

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
  limite e saldo, valida o nome, entrega (lâmpada no Store Inbox + registro em `player_hirelings`) e só então
  cobra; se a cobrança falhar, a entrega é desfeita (lâmpada removida, registro apagado) e o cliente recebe `0xE0`.
- **Character Name Change** (`OFFER_TYPE_NAMECHANGE`): etapa 1 responde `0xE1` com `productType = 1`; a etapa 2
  (`productType = 1`, `name`) valida zona de proteção e nome, cobra e renomeia.
- **Hireling Name Change** (`OFFER_TYPE_HIRELING_NAMECHANGE`): etapa 1 responde `0xE1` com `productType = 1`; a
  etapa 2 valida o nome, responde `0xFE` e abre o modal de escolha do hireling; a cobrança acontece na escolha.
- **Hireling Sex Change**: uma etapa só; responde `0xFE` e abre o modal de escolha do hireling.

### Exhaust

O exhaust de UI (`UI_ACTIONS_DELAY_INTERVAL`) é armado só em `onRecvbyte`, depois de despachar o pacote. Um pacote
recebido durante o exhaust é recusado com `sendCancelMessage`; no caso de `0xFC` com `productType = 0` o
servidor também envia `0xE0`. A etapa 2 de uma compra configurável (`productType > 0`) não é bloqueada pelo
exhaust, porque continua uma compra já iniciada.

### Entrega e cobrança

Entrega e cobrança não são atômicas. O padrão da loja é: validar (incluindo `canPayForOffer`), entregar, chamar
`makeCoinTransaction` e, se ela retornar falso, desfazer a entrega e responder `0xE0`
(`error({ code = 1, message = ... })` dentro do `pcall`). Em falha não se cria resumo de transação nem mensagem
de sucesso.
