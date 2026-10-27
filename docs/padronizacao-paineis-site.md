# Painéis laterais do StrackOT

Implementação do plano [padronizacao-paineis-site.md](plan/padronizacao-paineis-site.md), em 2026-10-27.

A referência visual vigente, definida por Strack após a primeira entrega, é a
coluna esquerda: News, Library, My Account/Login e Download. Os painéis usam os
mesmos assets de pedra, correntes, molduras e botões azuis desses componentes.

## Contrato do componente

Os painéis do template `tibiacom` renderizam `boxes/templates/panel.html.twig`.
O parcial recebe `panel_id` (único na página) e `title` (texto), e disponibiliza
os blocos `panel_body` e `panel_action`. A ação é opcional; conteúdo vazio não
cria uma área de ação. Os valores dinâmicos passam pelo escape do Twig.

Cada PHP mantém a obtenção de dados e chama `$twig->display()` com um template
próprio. Esse template estende o parcial; consultas, configuração e regras de
exibição ficam no PHP. Não passe HTML concatenado ou use `raw` para dados.

`css/panels.css` é incluído uma vez, depois do Bootstrap e dos estilos globais.
Os seletores ficam sob `#Themeboxes .side-panel`, fora de `.Content`, e usam
`images/menu/button-background.gif` para o título de pedra, `images/general/chain.gif`
nas laterais e `images/general/box-top.gif`/`box-bottom.gif` para as molduras.
O corpo tem fundo verde `#0d2e2b` e texto claro, como os submenus da esquerda.
O painel tem 170 px e margens laterais de 5 px; as molduras de 180 px ocupam
a largura total da coluna. A altura acompanha o conteúdo. As ações usam
`images/global/buttons/mediumbutton.gif` e `mediumbutton-over.gif` (150 × 37 px),
os mesmos botões de My Account/Login e Download, com rótulos textuais acessíveis.
O site continua com a largura mínima original de 1000 px.

## Criar um painel

1. Adicione o PHP em `boxes/`, mantendo nele fontes de dados e condicionais.
2. Crie um template em `boxes/templates/` que estenda `panel.html.twig`.
3. Defina `title` e `panel_id`, e preencha `panel_body`/`panel_action`.
4. Use `side-panel__button` para links de ação ou botões, `side-panel__input`
   para campos e `side-panel__form` para formulários. Garanta rótulos acessíveis.
5. Para retratos/listas use `side-panel__player`, `side-panel__portrait` e
   `side-panel__player-text`. Não fixe altura do painel nem esconda texto longo.
6. Inclua o nome na configuração de painéis quando desejar ativá-lo e confira
   renderização, teclado, nomes longos, lista vazia e imagens indisponíveis.

Não copie molduras, blocos `<style>` ou botões dos painéis legados. Classes para
conteúdo específico devem entrar na folha compartilhada, com escopo do componente.

## Entrega e cache

A raiz servida em `/var/www/crystalserver-myacc` aponta para esta cópia do
repositório. Os PHP e CSS passam a ser servidos a partir dos arquivos alterados.
A folha usa versão na URL para renovar o cache do navegador. Os novos templates
usam nomes próprios, inclusive `poll-panel.html.twig`, evitando reutilizar o
cache compilado da enquete antiga. Não houve limpeza global de cache.

Em futuras alterações Twig em produção, onde `auto_reload` está desativado,
invalide somente os arquivos compilados correspondentes aos templates alterados
em `system/cache/twig-strackot/`, incluindo consumidores de um parcial modificado,
ou publique novos nomes de templates com os consumidores atualizados. Aumente a
versão da URL ao publicar mudanças na folha. Confira as páginas após a entrega.

`js/panels.js` é carregado no cabeçalho para capturar erros de carregamento de
imagens dos painéis. A imagem indisponível recebe `hidden`; texto e ações
continuam disponíveis. A regra `img[hidden]` vence o `display` das imagens de
conteúdo. Esse tratamento não altera criatura/boss acima dos painéis.

## Painéis opcionais

`highscores`, `newcomer`, `premium`, `gallery` e `networks` permanecem legados,
pois não integram a lista ativa. Seus estilos e assets foram preservados.
`premium.php` gera variantes diretamente, além de ter uma chamada Twig comentada;
ativá-lo exige migrar esse PHP, não apenas `premium.html.twig`.

## Validação

O inventário e as capturas originais estão em
[padronizacao-paineis-inventario.md](padronizacao-paineis-inventario.md).
Os testes com o Twig real cobriram lista vazia, nomes longos escapados,
`online_outfit=false`, pergunta longa, ausência de enquete e página interna.
Os PHP alterados passaram por lint; o contrato de busca preserva POST, campo
`name`, limite de 29 caracteres e destino, e os links mantêm suas fontes
configuradas. Server Save mantém `timerServerSave`, intervalo de um segundo e
mensagem ao terminar. A cidade do NPC continua sendo calculada no PHP original.

A validação de pagamentos termina na navegação para a página de pacotes;
nenhuma cobrança, conta, enquete ou dado de jogo foi criado para os testes.

O contador foi observado em dois valores consecutivos (`05:21:43` →
`05:21:42`). O foco do campo de busca exibe contorno de 2 px, atualizado para
amarelo sobre o fundo escuro da referência esquerda. Botão e
Enter enviam POST para `https://strackot.com.br/?characters` com `name=Doomed`.
**A busca não pôde ser validada até a exibição do personagem:** esses dois
envios retornam HTTP 500 vazio. Um formulário equivalente ao legado, com mesmo
action, método, campo e limite, apresentou o mesmo HTTP 500, confirmando a
falha na rota existente, independente da nova apresentação. O backend de
personagens não foi alterado. As visitas GET listadas abaixo continuam HTTP 200.

Os erros JavaScript globais observados vêm de `LoadMenu`/`InitializePage`
(acesso a `style` de elemento ausente) e da integração Facebook
(`lastIndexOf`/`FB_ForceReload`). A base e o piloto já registravam erros globais;
os stacks finais não apontam para `panels.js`. Não houve nova falha de script
atribuída aos painéis. A comparação com sessão autenticada ficou limitada à
inspeção das condições PHP, sem criação de conta, conforme o inventário.

As nove visitas públicas (home e highscores em 1440, 1024 e 390 px;
personagens, pagamentos e conta em 1440 px) retornaram HTTP 200. Os seis
painéis visíveis usam a mesma base e não apresentaram transbordamento interno.
A rolagem horizontal total permaneceu em 1440, 1024 e 1000 px, respectivamente,
igual à referência. A lateral permanece separada do centro e do rodapé,
inclusive nas páginas curtas. No celular continua sendo necessário rolar
horizontalmente para alcançar a lateral, como antes da alteração.

O ranking sem imagens externas falhas mantém nomes e vocações completos. As
imagens disponíveis de Coins/VIP e Rashid continuam visíveis. Os cenários
artificiais renderizados pelo Twig real incluem título longo, nome/vocação
longos, ranking vazio, imagem indisponível e enquete longa, sem gravação no banco.
A enquete ativa não existia no fluxo público; sua apresentação e condicionais
foram verificadas por fixture e stubs, conforme o inventário.

## Correção para a referência esquerda

A folha publicada usa `panels.css?v=7`. A revisão em paralelo confirmou por
estilos computados que os dois lados usam o mesmo cabeçalho de pedra, correntes,
topo/rodapé e botão azul de 150 × 37 px. O hover reutiliza `mediumbutton-over.gif`.
O fundo coincide em `rgb(13, 46, 43)`. O campo de busca mantém foco amarelo de 2 px.

Home e highscores foram conferidos em 1440, 1024 e 390 px. A largura total
permaneceu em 1440, 1024 e 1000 px. Molduras de 180 px e conteúdo ficaram dentro
da lateral; em desktop amplo o espaço até o centro é de 10 px, sem colisão.
O título longo, ranking vazio e enquete longa também foram renderizados com a
referência esquerda e não apresentaram transbordamento. As consultas, templates
de conteúdo e o tratamento de imagens indisponíveis permanecem os mesmos.

Capturas da referência vigente:

- [Home 1440](evidencias/paineis-20261027/esquerda-referencia-home-1440.png),
  [1024](evidencias/paineis-20261027/esquerda-referencia-home-1024.png) e
  [390](evidencias/paineis-20261027/esquerda-referencia-home-390.png).
- [Highscores 1440](evidencias/paineis-20261027/esquerda-referencia-highscores-1440.png),
  [1024](evidencias/paineis-20261027/esquerda-referencia-highscores-1024.png) e
  [390](evidencias/paineis-20261027/esquerda-referencia-highscores-390.png).
- [Textos longos, ranking vazio e enquete](evidencias/paineis-20261027/esquerda-referencia-fixtures-390.png).

Capturas históricas da primeira integração, que usava a referência central:

- [Home 1440](evidencias/paineis-20261027/depois-home-1440.png),
  [1024](evidencias/paineis-20261027/depois-home-1024.png) e
  [390](evidencias/paineis-20261027/depois-home-390.png).
- [Highscores 1440](evidencias/paineis-20261027/depois-highscores-1440.png),
  [1024](evidencias/paineis-20261027/depois-highscores-1024.png) e
  [390](evidencias/paineis-20261027/depois-highscores-390.png).
- [Piloto Discord](evidencias/paineis-20261027/piloto-discord-1440.png).
- [Textos longos, ranking vazio e enquete](evidencias/paineis-20261027/fixtures-390.png).

## Miniaturas do ranking

O painel Highscores mostra uma miniatura de 48 × 48 px à esquerda das
informações. A imagem usa `looktype`, addons e as cores de cabeça, corpo,
pernas e pés do personagem, com direção 3. A regra de tamanho é exclusiva
do ranking; o retrato de Rashid mantém seu tamanho original.

O alinhamento considera a transparência do canvas de origem: os outfits
ocupam principalmente seu canto inferior direito. `translate(-10px, -12px)`
no retrato do ranking compensa as margens transparentes à esquerda e acima.
O espaço entre as colunas passa de 4 para 8 px; o deslocamento da imagem
acrescenta outros 10 px de respiro visual até o texto.
O canvas de 48 px permanece no fluxo e não recebe recorte, preservando addons.

A URL global apontava para `./outfit/animoutfit.php`, cujo diretório não existe
nesta instalação. O ranking usa agora `rank_outfit_images_url`, com padrão
`https://outfit-images.ots.me/latest_walk/animoutfit.php` definido em
`templates/tibiacom/config.php`. É possível sobrescrever essa chave em
`config.local.php` com um renderer próprio, sem query na URL base.
As outras páginas mantêm sua configuração de imagens.

O [renderer documenta os parâmetros de outfit e cores](https://outfit-images.ots.me/latest/).
Os cinco outfits atuais foram verificados por HTTP e no navegador: origem
64 × 64 px, exibição de 48 px, imagens visíveis à esquerda do texto nas
larguras 1440, 1024 e 390 px, sem transbordamento. A exibição continua
respeitando `online_outfit`; se a fonte externa ficar indisponível, o tratamento
existente oculta a imagem e mantém nome, nível, vocação e links.

Evidências: [1440 px](evidencias/paineis-20261027/ranking-sprites-1440.png),
[1024 px](evidencias/paineis-20261027/ranking-sprites-1024.png) e
[390 px](evidencias/paineis-20261027/ranking-sprites-390.png).

Alinhamento revisado em 1440 e 390 px, com cinco sprites carregados e addon
maior íntegro: [recorte do ranking](evidencias/paineis-20261027/ranking-alinhamento-1440.png),
[home ampla](evidencias/paineis-20261027/ranking-alinhamento-home-1440.png) e
[home móvel](evidencias/paineis-20261027/ranking-alinhamento-home-390.png).

## Imagens da boosted creature e do boosted boss

A inspeção identificou HTTP 404 nas duas URLs locais de
`/outfit/animoutfit.php`: o diretório não existe nesta instalação. Os dados
estavam presentes no HTML: Radiant Templar (`looktype=1965`) e Tazhadur
(`looktype=947`, addons 3 e cores 24/119/19/95). O pedestal já retornava HTTP 200.

O template passa a usar duas fontes específicas, configuráveis em
`config.local.php`, com padrões em `templates/tibiacom/config.php`:

- `boosted_outfit_images_url`: `https://outfit-images.ots.me/latest_walk/animoutfit.php`,
  para criatura e bosses com outfit; mantém ID, cores, addons e mount, com direção 3.
- `boosted_item_images_url`: `https://item-images.ots.me/latest_otbr_anim/`,
  para bosses com `looktypeEx`. A biblioteca local `images/items/` contém apenas
  placeholders e não disponibilizava essas imagens numéricas.

O [renderer de outfits](https://outfit-images.ots.me/latest/) e o
[serviço de itens](https://item-images.ots.me/) documentam os respectivos formatos.
O ramo de item não estava ativo no dia; a fonte foi verificada com os IDs 3043
e 36928, este último utilizado por Megasylvan Yselda nos dados do servidor.
Foi escolhido o endpoint animado, pois o estático principal retornou 404 para 36928.
Nenhuma tabela, seleção diária ou configuração global de imagens foi alterada.
As fontes são externas e podem ser substituídas por renderers hospedados localmente.

Após a correção, criatura e boss retornaram HTTP 200 `image/gif`, com 64 × 64 px
e pixels visíveis. No navegador, ambos carregaram em 1440, 1024 e 390 px,
preservando os títulos, a posição sobre o pedestal e o espaço antes de Highscores.
O pedestal continuou carregando em 161 × 85 px. A rolagem horizontal total
permaneceu em 1440, 1024 e 1000 px, respectivamente. PHP lint e diff check passaram.

Evidências: [detalhe corrigido](evidencias/paineis-20261027/boosted-corrigido-1440.png),
[home ampla](evidencias/paineis-20261027/boosted-corrigido-home-1440.png) e
[home móvel](evidencias/paineis-20261027/boosted-corrigido-home-390.png).

### Animação e nomes visíveis

Os boosteds usam agora a versão animada. Para os IDs atuais 1965 e 947,
as URLs efetivas retornaram GIFs de 64 × 64 px com oito quadros distintos de
100 ms cada (ciclo de 800 ms). A validação contou os blocos GIF e decodificou
os quadros no Chromium, comparando os pixels; não inferiu animação apenas
pela extensão do arquivo. As miniaturas do ranking também usam agora a fonte animada.

Uma legenda em duas linhas abaixo do pedestal mostra `Criatura` e `Boss` com
os nomes do banco. O card tem 170 px e segue o fundo verde da lateral.
Os nomes passam por escape HTML e também aparecem no `alt` e `title` das
imagens. A legenda ocupa espaço no fluxo da coluna, deslocando Highscores
para baixo conforme a altura necessária, inclusive com nomes longos.

Em 1440, 1024 e 390 px os dois GIFs carregaram, os nomes ficaram visíveis e
não houve cortes ou colisões. A largura total continuou em 1440, 1024 e
1000 px. O teste de nomes longos e caracteres especiais usou `textContent`
no navegador, exclusivamente para conferir o layout, sem alterações no banco.
O escape PHP foi conferido no código. Lint PHP e diff check passaram.

Evidências: [detalhe com nomes](evidencias/paineis-20261027/boosted-animados-nomes-1440.png),
[outro momento da animação](evidencias/paineis-20261027/boosted-animados-nomes-frame2-1440.png),
[home ampla](evidencias/paineis-20261027/boosted-animados-nomes-home-1440.png) e
[home móvel](evidencias/paineis-20261027/boosted-animados-nomes-home-390.png).
O [cenário de nomes longos](evidencias/paineis-20261027/boosted-nomes-longos-390.png)
registra a expansão da legenda sem sobreposição.

### Sprites animadas no Highscores

`rank_outfit_images_url` também usa `latest_walk/animoutfit.php`. Os cinco
personagens mantêm os IDs, cores, addons e direção 3 enviados anteriormente.
Tamanho de 48 px, alinhamento vertical de −12 px e espaço de 4 px até o texto
permanecem iguais à versão anterior.

As cinco imagens retornaram HTTP 200 `image/gif`, com oito quadros de 100 ms.
A decodificação no Chromium encontrou movimento real em todas: dois quadros
de pixels distintos para Doomed e oito para os outros quatro personagens.
As três larguras (1440, 1024 e 390 px) mantiveram as cinco imagens carregadas
e nenhum transbordamento adicional. PHP lint e diff check passaram.

Evidências: [ranking animado](evidencias/paineis-20261027/ranking-animado-1440.png)
e [home móvel](evidencias/paineis-20261027/ranking-animado-home-390.png).

### Espaçamento e enquadramento do Highscores

O ajuste horizontal de −10 px compensa o desenho concentrado no canto inferior
direito do canvas, mantendo a correção vertical de −12 px e a imagem sem recorte.
Com o gap de 8 px, a distância entre o canvas deslocado e o texto é de 18 px
(antes, 4 px). A folha passou à versão `v=8` para renovar o cache do navegador.

Validação no site em Chromium, nas larguras de 1440, 1024 e 390 px: cinco
imagens carregadas, distância de 18 px em todas as linhas e nenhum conteúdo
transbordando no painel. O retrato de Rashid mantém `transform: none`.
PHP lint e `git diff --check` passaram.

Evidências: [1440 px](evidencias/paineis-20261027/ranking-espacamento-1440.png),
[1024 px](evidencias/paineis-20261027/ranking-espacamento-1024.png) e
[390 px](evidencias/paineis-20261027/ranking-espacamento-390.png).

Commits de implementação: `a76f67d2`, `3b671663`, `32994a5b`, `a47d338c`,
`c220b444` e `c9dc004f`; inventário e referência em `f8781867`. As frentes foram
executadas em paralelo, com janelas exclusivas para stage/commit e revisão
independente por agente após a integração.
