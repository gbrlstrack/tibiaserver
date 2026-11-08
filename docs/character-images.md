# Imagens da página de personagem

Os padrões de `outfit_images_url` e `item_images_url` em
`crystalserver-myacc/config.php` usam os mesmos serviços HTTPS já utilizados
pelos painéis de ranking e criaturas:

- Outfits animados: `https://outfit-images.ots.me/latest_walk/animoutfit.php`.
- Itens equipados: `https://item-images.ots.me/latest_otbr_anim/`.

A pasta local `images/items/` contém apenas os espaços vazios do inventário,
que continuam sendo usados. O diretório local `outfit/` não existe nesta
instalação. As duas configurações são compartilhadas pelas páginas do site e
podem ser sobrescritas em `config.local.php` para usar hospedagem própria.

Validação em 2026-11-08: páginas de Doomed e Aether Lunaris com HTTP 200,
outfit e dez slots de inventário em cada página. As quinze imagens distintas
retornaram HTTP 200, tipo de conteúdo de imagem e assinatura GIF/PNG válida.
O lint PHP da configuração e `git diff --check` também passaram.
