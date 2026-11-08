# Acesso aos comandos pela Store

- `!autoloot` exige carregar a Loot Pouch (item 23721), inclusive no Store
  Inbox. Usa `getAutoLootStatus().hasPouch`, a mesma verificação do motor.
  Executáveis antigos usam a busca recursiva pelo item como fallback.
- **Banking License**, em **Extras > Useful Things**, custa **100 coins**.
  A compra entrega um certificado físico chamado `banking license` no Store
  Inbox. O personagem deve carregar esse item (equipado, em mochila, inclusive
  dentro de outras mochilas, ou no Store Inbox). Não exige uso nem tem cargas.
  Guardar o item fora do inventário remove o acesso aos comandos.
- `!deposit amount`, `!deposit all`, `!withdraw amount` e
  `!transfer name, amount` exigem essa licença. `!balance` continua livre;
  operações feitas pelos NPCs bancários continuam com as regras existentes.
- O certificado é vinculado ao personagem comprador e protegido pelas regras
  de item de Store. Não pode ser negociado nem usado por outro personagem.
  A marca interna que libera os comandos só é ativada após a confirmação de
  `makeCoinTransaction`. Se o pagamento falhar, o item preparado é removido.
  Criação/entrega sem sucesso não cobra coins. A compra exige espaço no Store
  Inbox e capacidade. Recompra é bloqueada enquanto carrega seu certificado.
- O antigo KV `features.bankingLicense` não libera comandos sem o item físico.
- Valores bancários devem ser inteiros positivos abaixo de 2^53.

Implementação: tipo de oferta interno 29, ID de oferta 65004. A Store usa a
apresentação de item (`SHOW_ITEM`) com a aparência existente do certificado
6498. Nome e descrição são atributos da instância comprada; os certificados
de quests permanecem intactos e não liberam os comandos. A verificação exige
o atributo customizado `store.bankingLicense = 1` e o GUID do proprietário.
Não há mudança no protocolo nem recompilação do servidor ou cliente.

Validação offline, a partir da raiz do repositório:

```sh
luajit tests/lua/store_command_access_test.lua
```

O teste cobre comandos bloqueados e liberados, compra por 100 coins, entrega
do certificado, saldo insuficiente, falha no pagamento com remoção do item,
Store Inbox cheio, falha de criação/entrega, oferta desativada, recompra,
vínculo ao proprietário, certificado comum de quest, remoção do inventário,
mochilas aninhadas, valores inválidos e Loot Pouch com API atual e fallback
legado. A compra real e a apresentação no cliente precisam de validação em
jogo. Aplicar em produção exige publicar os scripts (incluindo a nova lib e
`data/libs/systems/load.lua`) e reiniciar o servidor. Depois, fechar e reabrir
a Store em Extras > Useful Things; a referência do site é publicada
separadamente. Commits locais não atualizam automaticamente o servidor.

## Diagnóstico de carregamento de Useful Things

Em 08/11/2026, Strack relatou `Could not load offers. Select this category
to retry.` somente em Useful Things. O teste foi ampliado para executar
`sendShowStoreOffers` sobre a categoria completa e conferir todos os campos
da resposta, incluindo o certificado, preço, aparência e bloqueio de recompra,
com e sem a licença no inventário. Ambos os cenários passaram localmente.
O diagnóstico adicionado ao cliente confirmou `reason=timeout` em Useful
Things após duas tentativas, enquanto Home e outras categorias receberam
respostas. A inspeção do binding nativo identificou um erro na nova lib:
`Item:getContainer()` retorna userdata sem metatable, e a lib tentava chamar
`getItems(true)` nesse retorno. O mock antigo devolvia uma tabela com métodos
e escondia essa incompatibilidade. Com um retorno equivalente ao nativo, o
teste reproduziu `attempt to index local 'container' (a userdata value)`.

A lib agora usa `item:isContainer()` e `item:getItems(true)` no objeto de
`getSlotItem()`, que recebe a metatable correta pelo motor. O teste corrigido
passou, inclusive a resposta completa de Useful Things. Não exige recompilar:
publicar `data/libs/systems/banking_license.lua` e reiniciar o servidor.
O acesso SSH remoto foi recusado; não houve publicação nem confirmação em
jogo após a correção.
