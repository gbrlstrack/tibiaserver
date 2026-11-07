# Pixel art de tempo VIP

Arte gerada com a ferramenta integrada `image_gen`: ampulheta dourada com
coroa vermelha, fundo transparente, sem números ou texto. O PNG original
foi copiado sem edição para
`crystalserver-myacc/templates/tibiacom/images/vip/strackot/vip-time-hourglass.png`.

Os quatro pacotes VIP reutilizam a arte em uma área de 80 × 80 pixels, com
`object-fit: contain`, alinhada como os ícones de coins. Os dias continuam
exibidos em texto no card. A imagem é decorativa, com `alt=""`.

Validação: 42 verificações Twig e prévia no Chromium em 1280, 768 e 390
pixels, com e sem campanha. Conferidos os quatro ícones carregados,
dimensões de 80 × 80, alfa transparente e navegação das abas.

## Prompt final

```text
Use case: stylized-concept. Asset type: a single transparent PNG pixel-art item icon for the VIP time packages in a classic fantasy MMORPG shop called StrackOT. Primary request: an ornate small golden hourglass with a small red velvet royal crown resting on top, clearly suggesting premium membership time. Style: authentic hand-placed 32-bit fantasy RPG inventory pixel art, crisp square pixels, compact 64x64 sprite aesthetic, strong dark brown pixel outlines, restrained stepped highlights, gold and warm bronze metal, ivory sand, ruby red crown detail. Composition: ONE isolated centered item, fully visible, compact square composition, tight but safe transparent margins, equally legible when displayed at 80 by 80 CSS pixels. Background must be genuinely transparent with alpha. No ground, no backdrop, no checkerboard, no text, no numbers, no lettering, no watermark, no blur, no photorealism, no UI card. Icon should suit cream and brown shop cards and existing red-and-silver coin artwork.
```
