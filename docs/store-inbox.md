# Movimentação de itens do Store Inbox

Itens móveis da Store podem ser retirados do Store Inbox para bags e para o
chão. Também podem ser movidos entre bags depois da retirada. Uma bag que
contenha itens da Store pode ser movida normalmente.

A Gold Pouch continua fixa no Store Inbox, com a possibilidade de reordenação
interna já existente. As restrições de entrada no Store Inbox e na Gold Pouch
continuam em vigor; retirar um item não autoriza colocá-lo novamente no inbox.
O atributo de item da Store é preservado, assim como as regras de propriedade,
acesso às casas, capacidade, distância e itens imóveis.

## Verificação no jogo

Após compilar e reiniciar o servidor com o novo executável:

1. Retirar um item móvel da Store para uma bag com espaço e capacidade livre.
2. Mover esse item entre bags, colocá-lo no chão fora de uma casa e recolhê-lo.
3. Repetir a retirada do inbox diretamente para o chão.
4. Mover uma bag contendo esse item para outra bag e para o chão.
5. Confirmar que falta de capacidade e bags cheias continuam bloqueando a ação.
6. Confirmar que a Gold Pouch não pode sair do inbox, mas pode ser reordenada.
7. Confirmar que itens externos continuam sem poder entrar no Store Inbox.
8. Confirmar que as restrições de propriedade e movimentação em casas continuam
   sendo respeitadas.

Esses cenários requerem um cliente conectado e não são substituídos pela
validação de compilação.
