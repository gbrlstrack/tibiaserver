# StrackOT — implementação do portal Eclipse

Data: 10/11/2026. Estado: implementação local no template concluída; publicação e integração com ambiente real pendentes. Detalhes e evidências em [site-eclipse.md](../site-eclipse.md).

### Correção de direção visual — 10/11/2026

Strack rejeitou o acabamento do kit SVG inicial por se afastar do mockup aprovado. Os SVGs e a prancha em `docs/design/eclipse/` ficam apenas como histórico técnico; não são assets visualmente aprovados nem a referência para implementar o acabamento. A nova geração usa a ferramenta integrada imagegen com a captura aprovada como referência direta, em `docs/design/eclipse-raster-v2/`. Aprovar os novos masters raster antes de recortar, definir slices e integrar ao template. Preservar a textura rubi, o metal prateado fino, os cantos discretos e a junção imediatamente abaixo dos títulos. O plano estrutural e a proposta de tipografia continuam documentados; isso não significa aprovação do kit anterior.

## Objetivo e referência

Implementar a direção aprovada: atmosfera da proposta Eclipse com a estrutura da captura enviada por Strack. Logo central no topo; três colunas; menus agrupados e acesso à esquerda; barra social, atualizações compactas e notícia completa ao centro; webshop, enquete, boosted, Discord e Wiki à direita. Carvão, prata e rubi; referências a MMORPG clássico sem pixel art forçada.

Mockup aprovado: `output/imagegen/layouts-strackot/02-eclipse-portal-v2.png`, na raiz do workspace StrackOT. É referência visual: os textos, datas, criaturas, métricas e emblemas nele são ilustrativos. A imagem não determina a família tipográfica real; as fontes abaixo são uma escolha de implementação para reproduzir seu caráter.

## Base técnica inspecionada

- `crystalserver-myacc/config.php`: template selecionado `tibiacom`, troca pelo usuário desabilitada.
- `templates/tibiacom/index.php`: estrutura PHP, hooks, conteúdo dinâmico, CSS e scripts legados; já há carregamento de Bootstrap e Font Awesome. Evitar adicionar framework global ou mais uma biblioteca de ícones.
- `templates/tibiacom/config.php`: categorias existentes do menu e provedores de imagens de outfits/itens para boosted. Reutilizar dados e rotas reais; não derivar funcionalidades do texto gerado no mockup.
- Twig de login, conta, tickers, notícias e botões também precisa ser inventariado na etapa de integração. O kit é independente e não muda esses arquivos.
- Caminho Linux indicado nas instruções do repositório: `/home/tibiaserver/crystalserver`. Trabalho atual feito no checkout Windows fornecido; nenhum acesso à VPS ou deploy realizado.

## Tipografia fechada para a primeira implementação

| Elemento | Família / peso | Desktop | Mobile | Regras |
|---|---|---|---|---|
| Título de página | Cinzel 600 | 32px / 1,25 | 26px / 1,3 | Máximo de duas linhas quando possível |
| Título de notícia | Cinzel 600 | 28px / 1,3 | 23px / 1,3 | Caixa normal; sem caixa alta no artigo inteiro |
| Títulos de painel: Notícias, Conta, Biblioteca etc. | Cinzel 600 | 17px / 1,25 | 16px / 1,25 | Letter-spacing 0,025em; uppercase só por CSS, se desejado |
| Subtítulos de artigo | Cinzel 600 | 21px / 1,35 | 20px / 1,35 | Espaçamento superior 24px |
| Botões principais: Entrar, Jogar, Download, Coins | Cinzel 600 | 16px / 1,25 | 16px / 1,25 | Sem texto gravado no asset; permitir quebra |
| Menu lateral e botões utilitários | Source Sans 3 600 | 15px / 1,4 | 16px / 1,4 | Área clicável mínima 44px |
| Texto, formulários e descrições | Source Sans 3 400 | 16px / 1,6 | 16px / 1,6 | Negritos 600; evitar texto justificado |
| Labels de formulário | Source Sans 3 600 | 15px / 1,4 | 15px / 1,4 | Label persistente; placeholder não substitui label |
| Datas e metadados | Source Sans 3 400 | 13px / 1,45 | 14px / 1,45 | Cor cinza clara; não usar rubi escuro em texto pequeno |
| Atualizações compactas e tabelas | Source Sans 3 400/600 | 14px / 1,45 | 15px / 1,45 | Algarismos tabulares para rankings e status |

Famílias baixadas no kit em TTF variável, com licença OFL individual. Na integração, exportar WOFF2 preservando português, acentos, cedilha, pontuação e símbolos necessários; manter os TTF como fontes de origem. Usar `font-display: swap`, hospedar localmente e carregar apenas pesos efetivamente usados. Preload apenas das fontes críticas após medição. Fallbacks: Cinzel → Georgia → serif; Source Sans 3 → Arial → sans-serif. O wordmark final continua sendo asset de marca, não uma tentativa de recriar o logo com texto comum.

Fontes oficiais: [Cinzel / Google Fonts](https://github.com/google/fonts/tree/main/ofl/cinzel) e [Source Sans / Adobe](https://github.com/adobe-fonts/source-sans). Downloads do kit: diretórios OFL do Google Fonts, licenças adjacentes.

## Tokens e layout

Fundo `#101114`; painel `#191b20`; superfície elevada `#24262b`; texto `#ecebee`; secundário `#b8bbc3`; prata `#c7c9cf`; rubi de destaque `#8f1c39`; foco `#f3becb`. São tokens de partida; confirmar contraste no navegador, inclusive hover, campos e mensagens de erro.

Container até 1400px, margens externas de 24px. Desktop: `240px minmax(0,1fr) 240px`, gaps 16px. Em 1440px isso deixa cerca de 880px centrais. Topo ilustrado de 180–220px, sem enorme hero comercial. Logo centralizado sobre a coluna de conteúdo. As três colunas começam na mesma linha.

Entre 1024 e 1199px: duas colunas (220px + conteúdo); widgets abaixo do artigo em grade. Abaixo de 768px: coluna única, menu expansível com botão e `aria-expanded`; manter ordem de leitura: acesso/navegação, conteúdo, widgets. O menu não deve empurrar dezenas de links abertos antes das notícias. No kit, os breakpoints são apenas demonstrativos; a integração deverá aplicar os valores deste plano e testar as transições. Sem largura fixa no artigo, sem scroll horizontal global. Tabelas largas podem ter rolagem local. Zoom 200% e conteúdo longo devem continuar utilizáveis.

## Assets de interface criados

Kit: `docs/design/eclipse/`. Contém SVGs originais, `manifest.json`, fontes com licenças, CSS demonstrativo, `preview.html` e gerador reproduzível `build-kit.cjs`.

| Asset | Dimensão de origem | Aplicação e redimensionamento |
|---|---|---|
| `surfaces/title-bar.svg` | 480 × 40 | Fundo rubi dos títulos. Reutilizar para todas as seções; `border-image: … 14 20 fill stretch`, preservando cantos |
| `surfaces/container-frame.svg` | 128 × 128 | Moldura prateada externa, centro transparente. Slice 20; largura visual 10px; preencher o corpo com CSS |
| `surfaces/title-divider.svg` | 480 × 12 | Junção sob a barra do título: trilhos metálicos duplos e conectores inclinados nas extremidades. Slice lateral 16; altura 12px |
| `surfaces/article-divider.svg` | 480 × 24 | Separação ornamental dentro de notícia, com pequeno rubi central; não usar entre todos os links |
| `surfaces/button-ruby-{default,hover,pressed,disabled}.svg` | 320 × 48 cada | Botão principal rubi; slice 14/20; largura guiada pelo texto |
| `surfaces/button-silver-{default,hover,pressed,disabled}.svg` | 320 × 48 cada | Botão secundário prata; mesmas medidas e estados |

Total: 12 imagens de superfície. SVG é o arquivo final de interface escalável, não um recorte do mockup. Não há rótulos ou ícones embutidos nas barras/botões. Estado focus usa outline CSS de 2px com offset 4px; não depende de imagem. Disabled também usa o atributo HTML `disabled` quando aplicável. Loading mantém largura e rótulo acessível, usa `aria-busy`; respeitar `prefers-reduced-motion`.

### Composição exata das bordas

1. Moldura externa envolve o painel inteiro, inclusive o topo.
2. Barra rubi é o fundo próprio do heading, com chanfros e filete interno.
3. Junção de 12px fica imediatamente abaixo do heading: não é a borda inferior simples da barra e não é o divisor de artigo.
4. Corpo é carvão por CSS; linhas entre links são hairlines discretas. Não repetir a junção ornamental em cada item.
5. Divider rubi de artigo só aparece entre blocos editoriais quando fizer sentido.

Usar elementos dedicados ou pseudoelementos sem papel semântico para decoração, `pointer-events:none` nas sobreposições e espaço reservado para não cobrir texto. Em painéis adjacentes, evitar sobreposição de molduras que duplique a espessura. Verificar cantos em larguras 220, 240, 320, 640 e 880px e alturas variáveis. Não esticar a imagem inteira como `background-size:100% 100%`: deformaria cantos e bevels. O CSS do kit demonstra o nine-slice por `border-image`.

## Inventário e mapa de ícones

Todos os 33 SVGs foram criados como desenhos genéricos originais, viewBox 24 × 24, stroke 1,6, pontas arredondadas. Tamanho visual padrão 20px; 16px em metadados e 24px em CTAs. SVG individual usa prata; sprite usa `currentColor`. Não misturar com estilos preenchidos pesados na mesma navegação.

| Uso | Arquivo / símbolo |
|---|---|
| Notícias, últimas atualizações | `news` |
| Conta / personagem | `account` |
| Criar conta | `user-plus` |
| Recuperação de acesso | `key` |
| Biblioteca / Wiki | `book` |
| Comunidade / jogadores | `users` |
| Rankings | `trophy` |
| Últimas mortes | `skull` |
| Guildas | `shield` |
| Enquete | `vote` |
| Calendário de eventos | `calendar` |
| Changelog | `history` |
| Informações do servidor | `info` |
| Guia para iniciantes | `graduation` |
| Vocações / combate / boosted | `swords` |
| Webshop | `cart` |
| Strack Coins | `coins` |
| Download | `download` |
| Jogar / Entrar | `play` |
| Link da comunidade / Discord | `chat` |
| Link do Instagram | `camera` |
| Idioma / mundo | `globe` |
| Abrir item, expandir e recolher | `chevron-right`, `chevron-down`, `chevron-up` |
| Fechar menu e abrir menu mobile | `close`, `menu` |
| Busca de personagem | `search` |
| Sucesso e erro/alerta | `check`, `warning` |
| Sair da conta | `logout` |
| Rubi / promoção visual | `gem` |
| Campo senha / área restrita | `lock` |

Discord e Instagram usam pictogramas genéricos acompanhados de texto; não são logotipos oficiais. Se for necessário usar os logos de plataforma, obtê-los das marcas e registrar a origem separadamente. Bandeiras são outro inventário: usar PT/EN/ES como opções de idioma com nome acessível, sem usar país como único identificador.

Ícones decorativos recebem `aria-hidden=true` ou `alt=""`. Botão só com ícone precisa de nome acessível. Estado online não é comunicado só por ponto verde: incluir Online/Offline/Indisponível. Todos os símbolos foram criados; não dependem de CDN nem da biblioteca Lucide consultada na pesquisa.

## Arte de cenário e conteúdo visual

O kit atende às peças de interface solicitadas. Assets ilustrativos de produção ainda precisam de etapa própria: background do castelo/eclipse sem UI ou logo (desktop e recorte mobile), logo oficial StrackOT transparente, banner Webshop e imagens de conteúdo. Não usar a screenshot como background final: ela contém texto e interface. Não copiar logos, cenário ou criaturas do RubinOT. Preservar o logo oficial disponível no projeto; qualquer mudança de marca deve ser tratada à parte.

Background de produção: gerar arte original com base na atmosfera aprovada, exportar AVIF/WebP e fallback quando necessário, definir ponto focal, overlay escuro e orçamento inicial até 450KB desktop/180KB mobile (metas a verificar na exportação, não valores já medidos). Hero não será carregado em lazy. Thumbnails de notícia abaixo da dobra podem usar lazy. Boosted deve usar criaturas reais vindas dos dados e provedores já existentes, com dimensões reservadas e fallback quando indisponível. Nenhum valor ilustrativo do mockup deve ir para produção.

## Plano de implementação por entrega

### 1. Fechar kit e prova de componente

- [x] Identificar o template atual e seus pontos de entrada.
- [x] Definir tipografia, tokens, medidas e mapa de ícones.
- [x] Criar 12 superfícies SVG e 33 ícones + sprite.
- [x] Baixar fontes e licenças para uso local.
- [x] Criar prancha HTML/CSS que exercita largura variável, junção sob títulos e botões.
- [x] Renderizar e inspecionar a prancha desktop em Edge headless (1440 × 2000), com fontes locais: barras, junções e ícones legíveis, sem cortes visíveis. Evidência: `docs/design/eclipse/preview-desktop.png`. XML de todos os SVGs e sintaxe do gerador verificados.
- [ ] Revisar interação por teclado/mouse e fidelidade fina; o kit atual é uma primeira versão vetorial, não uma reprodução pixel a pixel do mockup. A conferência desktop não substitui a validação responsiva da integração.

### 2. Integrar shell sem substituir regras do MyAAC

- Inventariar hooks, rotas, categorias, sessões, proteção CSRF, mensagens e formulários realmente usados. Mapear cada bloco antes de alterar markup.
- Criar branch de implementação e manter o novo CSS sob raiz `.strackot-eclipse`; evitar seletores globais sobre Bootstrap e páginas administrativas.
- Integrar inicialmente em ambiente local/staging no template `tibiacom`, usando novos includes/partials para painel, heading, botão e ícone. Escolha inicial: manter o identificador do template para preservar os overrides Twig existentes. Caso o inventário indique acoplamento inviável, reavaliar clone para template independente antes da migração, não no meio da implantação.
- Arquivos prováveis: `index.php`, `basic.css`, `css/panels.css`, `config.php`, templates `news.*`, `account.*`, `buttons.*`. Criar stylesheet dedicado e remover estilos antigos por componente após comparar, sem empilhar correções indiscriminadas.
- Entregar primeiro sidebar, título/junção/moldura, botão e um artigo; conferir junto ao mockup antes de propagar para todo o site.

### 3. Conectar conteúdo real

- Esquerda: login/logout conforme sessão, criação e recuperação de conta, download e menus existentes. Preservar regras de visibilidade e links atuais.
- Centro: redes e idiomas configuráveis, status vindo do servidor, tickers/notícias via estruturas MyAAC; campos de data e conteúdo reais. Sem hardcode de números online ou anúncios.
- Direita: Webshop conectado à loja existente, enquete real se houver provider, boosted com dados reais, Discord e Wiki com URLs oficiais configuradas. Bloco sem dados deve ter estado vazio ou ser ocultado por configuração, nunca inventar atividade.
- Confirmar se o identificador comercial exibido deve ser Strack Coins em todos os fluxos existentes antes de substituir nomes em transações; o mockup não altera produto, saldo ou preços.

### 4. Responsividade e acessibilidade

- Verificar 360, 390, 768, 1024, 1280, 1440 e 1920px; zoom 200%; títulos longos; texto sem thumbnail; valores grandes em rankings.
- Contraste alvo WCAG AA: texto normal 4,5:1, texto grande 3:1, controles/foco 3:1. Medir combinações finais em vez de assumir que prata sobre rubi sempre passa.
- Testar navegação Tab, foco visível, skip link, menu expansível e retorno de foco, labels, mensagens de erro, reduced motion. Uso de headings h1/h2/h3 conforme hierarquia, não apenas por tamanho.
- Preferir links para navegação e botões para ações. Imagens decorativas não alteram leitura de tela.

### 5. Aceitação, implantação e rollback

- Visual: comparar lado a lado com `02-eclipse-portal-v2.png`, com ênfase em proporções e na diferença entre moldura, barra e junção inferior.
- Funcional: últimas notícias, arquivo de notícia, login válido/inválido, logout, criação/recuperação de conta, personagens, rankings, guildas, loja e download; preservar sessão e CSRF.
- Técnico: PHP lint dos arquivos alterados, validação HTML/CSS relevante e checagem de assets 404. Não criar testes que apenas confirmem que SVG tem a string desenhada; priorizar integração e comportamento.
- Performance: fontes locais, evitar carregamento duplo de ícones, dimensões reservadas para imagens, medir LCP/CLS em staging. Meta inicial LCP ≤2,5s e CLS ≤0,1 em condições de teste registradas; não afirmar cumprimento sem medir.
- Publicar apenas após integração validada e autorização de deploy. Versionar assets e preservar pacote/commit anterior para reversão; alinhar invalidação de cache de CSS e imagens. Este pedido prepara o plano/kit, não publica o site.

## Como revisar agora

Abrir `docs/design/eclipse/preview.html` no navegador. Conferir títulos em larguras diferentes; comparar a junção sob Notícias/Conta/Biblioteca; usar mouse, Tab e clique nos botões. `manifest.json` documenta slices e dimensões. `node docs/design/eclipse/build-kit.cjs` recria os SVGs, manifesto, CSS e prancha; não baixa fontes nem altera o site. Alterações permanentes nesses arquivos gerados devem ser feitas no gerador.

## Limites desta entrega

Kit inicial determinístico em SVG, sem uso de imagegen nesta etapa de geometria de interface. Não contém novos backgrounds ilustrativos, ícones oficiais de redes, thumbnails de criaturas, integração MyAAC, deploy ou garantia de fidelidade pixel a pixel. As duas fontes propostas estão incluídas; sua renderização e todos os estados precisam da validação visual de navegador indicada acima.
