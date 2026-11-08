# Página pública de comandos

`/?commands` usa `system/pages/commands.php` e o template existente
`system/templates/commands.html.twig`. A instalação não tinha o arquivo de
página nem uma página personalizada correspondente, causando HTTP 404.

A página documenta os principais comandos de jogador a partir dos scripts
em `data/scripts/talkactions/player/`, incluindo a ordem dos parâmetros de
`!transfer name, amount`. O comando `!commands` consulta a lista disponível
ao personagem dentro do jogo. A referência do site não é uma descoberta
automática das talkactions: ao alterar comandos documentados, atualize o array
da página. Não publica preços fixos nem comandos administrativos.

O controlador apenas renderiza a referência, com `canEdit=false`, sem gravar
no banco ou executar ações recebidas pela URL. A consulta de páginas
personalizadas existente no MyAAC mantém sua precedência.

Validação em 2026-11-08: URL pública retornou HTTP 200 com a lista e sem links
de edição. Lint PHP e `git diff --check` passaram.
