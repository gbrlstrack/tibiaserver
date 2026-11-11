# Eclipse na comunidade

| Tela | Entrega | Cobertura local |
|---|---|---|
| B01 Busca | `3e1edceb` | Formulário POST, campo `name`, limite de 29 caracteres, autofocus e fallback |
| B02 Perfil | `022257c8` | Perfil público e oculto, saldo privado, personagens visíveis, exclusões e ações administrativas |
| B03 Highscores | `c3222f92`, `71b02335` | Controller com banco simulado, escopo por mundo, limite e offset, promoção, estado online e filtros preservados no pager |
| B04 Online | `ed1ab7f4` | Seletor de mundo, status online e offline, lista vazia, recorde e link de personagem |
| B05 Mortes | `da1a709b` | Link da vítima e lista vazia |
| B06 Recordes | `709e1e8f` | Mundo selecionado, valor do recorde e data |
| B07 Mundos | `3be203f5` | Lista com total e link, detalhes com estado offline e tipo PvP |
| B08 Casas | `a3a97746` | Filtros, POST de detalhes e imóvel desocupado sem aluguel |
| B09 Banimentos | `c5f17d8c` | Controller com banco simulado, personagem público, Autoban, motivo escapado e omissão de IDs internos na skin Eclipse |
| B10 Equipe | `872a36c9` | Grupos da lista pública, estado offline e personagem com link |
| B11 Achievements | `a19e6e5b` | Navegação por grau, descrição pública e sigilo dos nomes de achievements secretos |

A skin reutiliza os componentes Eclipse. Os templates específicos entram pelo loader do tema e remetem ao template legado quando Eclipse está desabilitado. Highscores, recordes e banimentos acionam a visualização nova apenas no tema `tibiacom` com a configuração ativa. No perfil, a assinatura pode ser copiada pela API de clipboard ou selecionada para cópia manual. O catálogo agrupa achievements públicos pelo grau informado nos dados.

`php tests/integration/eclipse-community.php` executa as 11 verificações em Twig com dados sintéticos. Highscores e banimentos também exercitam o controller com um banco simulado. `php -l` passou em `highscores.php`, `records.php`, `houses.php` e `bans.php`. `node --check` passou no JS de cópia da assinatura.

A comparação visual, o cache Twig em staging e os cenários com dados reais ficam pendentes de validação integrada. A paginação de banimentos segue o comportamento existente. O controller já calculava um offset sem aplicá-lo à consulta e esse comportamento requer uma correção própria.
