# Acesso aos comandos pela Store

- `!autoloot` exige carregar a Loot Pouch (item 23721), inclusive no Store
  Inbox. Usa `getAutoLootStatus().hasPouch`, a mesma verificação do motor.
  Executáveis antigos usam a busca recursiva pelo item como fallback.
- **Banking License**, em **Extras > Useful Things**, custa **100 coins**.
  A compra ativa permanentemente `features.bankingLicense` no KV do
  personagem. É uma licença virtual: não entrega item físico e não exige uso,
  espaço na mochila ou relog. Não libera outros personagens da conta.
- `!deposit amount`, `!deposit all`, `!withdraw amount` e
  `!transfer name, amount` exigem essa licença. `!balance` continua livre;
  operações feitas pelos NPCs bancários continuam com as regras existentes.
- A licença só é ativada após a confirmação de `makeCoinTransaction`.
  Recompra é bloqueada tanto na exibição quanto no processamento da compra.
- Valores bancários devem ser inteiros positivos abaixo de 2^53.

Implementação: tipo de oferta interno 29, ID de oferta 65004, ícone existente
`Hireling_Banker.png`. A apresentação usa o formato normal de serviço da
Store, sem mudança no protocolo nem recompilação do cliente.

Validação offline, a partir da raiz do repositório:

```sh
luajit tests/lua/store_command_access_test.lua
```

O teste cobre os comandos bloqueados e liberados, compra por 100 coins,
saldo insuficiente, falha no pagamento, oferta desativada, recompra,
persistência por personagem, valores inválidos e Loot Pouch com API atual
e fallback legado. A compra real e a apresentação no cliente precisam de
validação em jogo. Aplicar em produção exige publicar os scripts e reiniciar
o servidor; a referência do site é atualizada separadamente.
