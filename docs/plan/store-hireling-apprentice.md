# Loja: correção do Hireling Apprentice e melhoria das requisições

Repositórios: `tibiaserver` (servidor) e `CrystalOTC` (cliente). Análise inicial: 2026-11-14.

## Legenda

| Marca | Status |
|-------|--------|
| `[ ]` | Pendente |
| `[~]` | Em progresso |
| `[x]` | Concluído |

**∥** = pode ser feito em paralelo com os outros itens marcados com ∥ na mesma fase (repositórios ou arquivos
diferentes, sem dependência entre si). Itens sem ∥ dependem dos anteriores da mesma trilha.

## Visão geral

| Fase | Objetivo | Status | Depende de |
|------|----------|--------|------------|
| 0 | Diagnóstico | `[x]` Concluído | — |
| 1 | Destravar a loja (cliente) e cobrança segura (servidor) | `[x]` Concluído (código; validação na Fase 4) | 0 |
| 2 | Contrato de requisições da loja | `[x]` Concluído (código; validação na Fase 4) | 1 |
| 3 | UX do hireling | `[x]` Concluído (layout não conferido no jogo) | 1 (trilha cliente) |
| 4 | Validação integrada e publicação | `[ ]` Pendente | 1, 2 (3 opcional) |

```
Fase 1   Trilha A (CrystalOTC)  A1 ∥ A2 ─┐
         Trilha B (tibiaserver) B1 ∥ B2 ─┤
Fase 2   Trilha B: B3 → B4               ├─► Fase 4 (validação + publicação)
         Trilha A: A3 (após B3)          │
Fase 3   Trilha A: A4 → A5 (∥ Fase 2) ───┘
```

As trilhas A e B rodam em paralelo durante as Fases 1–3; só a Fase 4 exige as duas juntas.

---

## Fase 0 — Diagnóstico `[x]`

- [x] Mapear o fluxo de compra em duas etapas (Configure → `0xE1` → nome → `0xFC` action=3).
- [x] Identificar a causa raiz do travamento (ver abaixo).
- [x] Levantar os demais problemas do fluxo de compra.

### Causa raiz

| # | Quem | O que acontece | Onde |
|---|------|----------------|------|
| 1 | Cliente | **Configure** envia `0xFC` (offerId, action=0) e abre o modal; compra = `pending/configure` | `CrystalOTC/modules/game_store/game_store.lua` (`sendStorePurchase`) |
| 2 | Servidor | `processHirelingPurchase` com productType 0 responde `0xE1` pedindo o nome | `data/modules/scripts/gamestore/init.lua:1919`, `:1304` |
| 3 | Cliente C++ | `parseRequestPurchaseData` lê os bytes e **descarta**, sem chamar `onParseStoreRequestPurchaseData` | `CrystalOTC/src/client/protocolgameparse.cpp:874` |
| 4 | Cliente Lua | Após 10 s, `StoreRequests:tick` marca a compra como `unknown` | `store_requests.lua` |
| 5 | Cliente Lua | `unknown` só volta a `idle` ao relogar; Buy exige `idle` → **loja travada** | `game_store.lua` (`btnBuy.onClick`) |

Character Name Change e Hireling Name Change usam o mesmo `0xE1` e devem falhar igual.

### Problemas encontrados

| ID | Lado | Problema |
|----|------|----------|
| P1 | Cliente | `parseRequestPurchaseData` sem callback para Lua (causa raiz) |
| P2 | Cliente | Estado `unknown` sem saída até relogar |
| P3 | Servidor | Hireling entregue antes de cobrar; retorno de `makeCoinTransaction` ignorado (hireling de graça) |
| P4 | Servidor | Limite de 10 hirelings só checado na etapa 1 |
| P5 | Servidor | `addNewHireling` persiste antes da lâmpada → hireling órfão se a lâmpada falhar |
| P6 | Servidor | Etapa 1 lê nome/sexo de pacote vazio (erros no log) |
| P7 | Ambos | Sexo sempre `0`; jogador não escolhe |
| P8 | Servidor | Requisições sem resposta (exhaust, Rook, oferta inexistente) → cliente cai em `unknown` |
| P9 | Servidor | Exhaust aplicado duas vezes (`parseBuyStoreOffer` e `onRecvbyte`) |
| P10 | Servidor | Condições mortas/fora de ordem na guarda de `parseBuyStoreOffer` |

---

## Fase 1 — Destravar a loja e cobrança segura `[x]`

### Trilha A — Cliente (CrystalOTC)

- [x] **A1 ∥** (P1) Em `ProtocolGame::parseRequestPurchaseData`, chamar
      `g_lua.callGlobalField("g_game", "onParseStoreRequestPurchaseData", offerId, productType)`.
      Arquivo: `src/client/protocolgameparse.cpp`. Exige recompilar o cliente.
- [x] **A2 ∥** (P2) Em `onPurchaseState`, ao receber `unknown`: fechar o modal, chamar `finishPurchase("unknown")`
      e avisar "Não foi possível confirmar a compra; verifique o histórico". Garantir que `hide()` também libere
      `pending`/`unknown`. Arquivos: `modules/game_store/game_store.lua`, `store_requests.lua`.

### Trilha B — Servidor (tibiaserver)

- [x] **B1 ∥** (P3, P4, P6) Em `init.lua`:
  - [x] Ler nome/sexo só quando `productType == CLIENT_STORE_OFFER_HIRELING` (idem name change).
  - [x] Na etapa 2, revalidar client version, limite de hirelings e saldo.
  - [x] Cobrar antes de entregar e abortar com `error({code=1,...})` se a cobrança falhar; se a entrega falhar
        depois, estornar. Definir esse padrão como único da loja.
        Implementado como entregar → `makeCoinTransaction` → desfazer a entrega (lâmpada + registro) e
        `error({code=1,...})` se a cobrança falhar, porque cobrar antes não pode ser atômico. A versão do cliente já
        era checada nas duas etapas.
  - [x] Validar `chosenSex ∈ {1, 2}`, com masculino como padrão.
- [x] **B2 ∥** (P5) Em `data/libs/systems/hireling.lua`, `addNewHireling`: entregar a lâmpada antes de persistir,
      ou remover o registro se a lâmpada falhar.

**Critério de saída:** compra do hireling abre o diálogo de nome, conclui, debita uma vez e a loja continua utilizável.
Pode ser testado de forma parcial: A1+A2 com o servidor atual, e B1+B2 com um cliente já corrigido.

---

## Fase 2 — Contrato de requisições da loja `[x]`

### Trilha B — Servidor

- [x] **B3** (P8) Toda requisição `0xFC` termina com exatamente uma resposta: `0xE0`, `0xE1` ou `0xFE`. Trocar
      `return false`/`sendCancelMessage` em `onRecvbyte`/`parseBuyStoreOffer` por `queueSendStoreAlertToUser`.
- [x] **B4** (P9, P10) Aplicar o exhaust num lugar só, em `onRecvbyte`, e não aplicá-lo à etapa 2 de uma compra
      configurável. Limpar a guarda de `parseBuyStoreOffer`.

### Trilha A — Cliente

- [x] **A3** (após B3) Tratar `0xE0` recebido em estado `configure`/`configuring` fechando diálogos e voltando a `idle`.

### Documentação (∥ com B3/B4/A3)

- [x] **D1 ∥** Documentar o contrato (pacotes, etapas, respostas terminais) em `docs/store-protocol.md`.

---

## Fase 3 — UX do hireling `[x]` (∥ com a Fase 2)

Só toca a trilha do cliente, então pode andar junto com B3/B4.

- [x] **A4** (P7) Diálogo próprio de hireling com nome e escolha de sexo, no lugar de `style/changename`.
- [x] **A5** Enviar o byte de sexo escolhido (1 = masculino, 2 = feminino) em `sendStorePurchase`; conferir que a
      mensagem de sucesso tira a compra de `pending/complete`.

---

## Fase 4 — Validação integrada e publicação `[ ]`

Exige as trilhas A e B juntas (cliente recompilado + servidor atualizado).

- [ ] **V1** Hireling Apprentice: diálogo de nome → sucesso, saldo debitado uma vez, lâmpada no Store Inbox.
- [ ] **V2** Casos de erro, um por vez: saldo insuficiente, nome inválido, inbox cheio, 10 hirelings, exhaust.
      Em todos, a loja deve mostrar erro e continuar utilizável sem relogar.
- [ ] **V3** Character Name Change e Hireling Name Change funcionando.
- [ ] **V4** Log do servidor sem `not enough data to read` durante a compra.
- [ ] **V5** Publicar a atualização do cliente e fazer o deploy do servidor.

---

## Registro de andamento

| Data | Item | Status | Nota |
|------|------|--------|------|
| 2026-11-14 | Fase 0 | `[x]` | Diagnóstico e plano iniciais |
| 2026-11-14 | B2 | `[x]` | Lâmpada criada antes de persistir e removida se persistir falhar; `DeleteHireling` para estorno; `addNewHireling` retorna `hireling, lamp` |
| 2026-11-14 | B1 | `[x]` | Payload lido só na etapa configurada; etapa 2 revalida limite e saldo; sexo inválido vira masculino; estorno da entrega se a cobrança falhar |
| 2026-11-14 | B3 | `[x]` | `0xE0` para Rook sem loja, exhaust, oferta inexistente e falha de cobrança em `0xFC` |
| 2026-11-14 | B4 | `[x]` | Exhaust armado só em `onRecvbyte`; etapa 2 (`productType > 0`) não é bloqueada; guarda de `parseBuyStoreOffer` limpa |
| 2026-11-14 | D1 | `[x]` | `docs/store-protocol.md`. Validação no jogo (Fase 4) pendente |
| 2026-11-14 | A1 | `[x]` | CrystalOTC `ac249a0`: `parseRequestPurchaseData` chama `onParseStoreRequestPurchaseData`. Arquivo compilado isolado (`cl /Zs`); executável não gerado |
| 2026-11-14 | A2 | `[x]` | CrystalOTC `5dbda59`: `unknown` volta a `idle` com aviso; `hide()` libera `pending`/`unknown`; teste em `store_requests_test.lua` |
| 2026-11-14 | A3 | `[x]` | CrystalOTC `eaf483b`: qualquer `0xE0` na etapa `configure` libera a compra |
| 2026-11-14 | A4 | `[x]` | CrystalOTC `03e4662`: `style/hirelingname.otui` com escolha de sexo (padrão masculino) |
| 2026-11-14 | A5 | `[x]` | CrystalOTC `96544dc`: envia sexo 1/2 na etapa 2 |
