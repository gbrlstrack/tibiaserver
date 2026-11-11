# Portal Eclipse — integração no MyAAC

Implementação local em 10/11/2026. O template continua identificado como `tibiacom`; regras, banco, URLs e processamento de pagamentos/contas não foram substituídos. Nenhum deploy ou push executado nesta entrega.

## O que foi integrado

- Shell em três colunas, marca oficial existente centralizada, cenário original de castelo/eclipse gerado sem UI, acesso/menus à esquerda, conteúdo central e widgets à direita.
- 49 recortes PNG sem perdas feitos a partir das quatro pranchas raster aprovadas: barras, oito estados de botão, moldura, divisórias e 36 ícones. Coordenadas em `templates/tibiacom/images/eclipse/slices.json`; geração repetível por `docs/design/eclipse-raster-v2/prepare-assets.ps1`.
- Cinzel e Source Sans 3 locais, com licenças OFL junto aos arquivos; sem dependência de CDN de fontes.
- Painéis, botões e títulos usam as imagens raster; rótulos permanecem HTML. Moldura externa, barra rubi e junção inferior são peças separadas. O divisor de artigo é aplicado a `hr` do conteúdo editorial; não foi inserido em todas as notícias do banco.
- O menu compacto do Eclipse organiza os links nas seções Notícias, Conta, Biblioteca, Comunidade, Custom, Suporte e Bazar de Chars. Itens sem rota nativa aparecem quando o menu do MyAAC tem um link cadastrado com o mesmo nome. Seções vazias ficam ocultas. Para mostrar o menu completo novamente, defina `$config['eclipse_compact_menu'] = false;` em `config.local.php`.
- Notícias e featured article mantêm seus providers. Tickers usam `details/summary` acessível, com ações administrativas existentes. Nenhum anúncio ou número ilustrativo foi inserido no conteúdo real.
- Login Eclipse com labels, autocomplete e os mesmos campos/nomes do formulário anterior (`account_login`, `password_login`, `remember_me`, `redirect`, `page=overview`), mesma rota e POST. Processamento de autenticação não alterado. Template de login antigo mantido no ramo de rollback.
- A coluna direita mostra a enquete quando ativa, os destaques Boosted e os demais widgets configurados para o Eclipse. O item `donate` da configuração é ignorado nessa coluna.
- Wiki só aparece se houver URL configurada; não foi inventado um destino. Contagem online continua usando status real. Não foram adicionadas bandeiras sem um fluxo real de tradução.
- Responsividade: desktop em três colunas, intermediário em duas com widgets abaixo, mobile em uma com menu expansível. Sem JavaScript o menu permanece acessível.

## Pontos de entrada

`templates/tibiacom/config.php` habilita a skin por padrão. `index.php` carrega `css/eclipse.css` e `eclipse/layout.php` quando ativa; caso contrário, executa o markup anterior. Novo CSS fica sob `.eclipse-site` para não afetar a administração ou a skin anterior. Hooks de head/body/conteúdo continuam chamados.

`eclipse/helpers.php` concentra escape, URLs, mapa de ícones e leitura de boosted. `js/eclipse.js` trata somente menu mobile e falha de thumbnail. Twig de tickers, featured, login e painéis preserva ramos legados.

## Configuração e rollback

Em `config.local.php` do ambiente:

```php
$config['eclipse_enabled'] = true;
$config['eclipse_wiki_url'] = ''; // preencher somente com a URL oficial existente
```

Para voltar à apresentação anterior, definir `eclipse_enabled` como `false`. Não há migração de banco associada à skin. Fazer backup/versionamento do template e do config local antes de publicar. Subir o template completo, incluindo fontes, imagens, PHP, Twig, CSS e JS; não apenas o CSS. Invalidar o cache Twig (`cache/twig-strackot/`) pelo procedimento operacional do ambiente, pois produção usa `auto_reload=false`; não apagar outras áreas de cache indiscriminadamente. O CSS/JS novo usa versão `20261110` nos links.

## Validação local realizada

- PHP 8.3 portátil oficial, com SHA-256 do arquivo de distribuição verificado: lint dos arquivos PHP alterados e renderização do template PHP real com Twig real do projeto.
- Fixture CLI, sem banco: visitante, conta conectada, ausência de dados, login e rollback. Verifica campos do login, estados vazios, presença dos componentes, escape e rejeição de esquema de URL inseguro. HTML de exemplo fica em `output/eclipse-site/` na raiz do workspace; não é rota pública.
- Edge headless: 360, 390, 768, 1024, 1280, 1440 e 1920px, tanto notícias quanto login. Sem overflow horizontal global, fontes locais carregadas, imagens locais válidas e sem exceções JS. Menu mobile abre, Escape fecha e retorna foco; ticker abre por disclosure nativo.
- Screenshots desktop/mobile e relatórios em `docs/evidencias/eclipse/` e subdiretório `form/`. Dados, nomes e indicadores desses screenshots são de teste; thumbnails boosted foram substituídas apenas na fixture por imagem local, sem acessar serviço externo.
- Inspeção visual de desktop/mobile e formulário. Marca oficial foi preservada, portanto difere do wordmark provisório inventado pelo mockup.

Execução a partir da raiz do repositório (PHP deve estar disponível no PATH):

```powershell
php tests/fixture/eclipse-site.php > ../output/eclipse-site/desktop.html
php tests/fixture/eclipse-site.php --form > ../output/eclipse-site/form.html
php tests/fixture/eclipse-site.php --logged > ../output/eclipse-site/logged.html
php tests/fixture/eclipse-site.php --empty > ../output/eclipse-site/empty.html
php tests/fixture/eclipse-site.php --legacy > ../output/eclipse-site/legacy.html
node tests/integration/eclipse-browser.cjs ../output/eclipse-site/desktop.html docs/evidencias/eclipse
node tests/integration/eclipse-browser.cjs ../output/eclipse-site/form.html docs/evidencias/eclipse/form
```

O teste de navegador requer Windows, Edge e Node com WebSocket global. Usa perfil temporário isolado e conexão de debugging apenas com 127.0.0.1. Não opera o perfil pessoal do navegador.

### Correção dos headers — 10/11/2026

A composição inicial desenhava três acabamentos sobrepostos: moldura externa do painel, perímetro metálico da imagem de título e junção adicional. Corrigido em `css/eclipse.css`: o container reserva 8px e sua única moldura é desenhada por `::before`, sobre o preenchimento do header, preservando os cantos. O heading usa somente o slice central rubi da imagem (`border-width:0` com `border-image ... fill`), sem pintar seu perímetro embutido. Seu `::after` desenha a única junção entre título e corpo. Assim topo e laterais são compartilhados, sem uma segunda caixa dentro do painel. O mesmo tratamento vale para menus, widgets, notícias e featured article.

Não foi necessário regenerar imagens: a causa era a montagem das camadas. CSS versionado como `20261110-headers2`. Capturas atualizadas e detalhe de Biblioteca/Comunidade em `docs/evidencias/eclipse/headers-v2/`; evidências anteriores permanecem para comparação. A conferência por navegador foi repetida nas sete larguras.

## Validação que depende do ambiente real

Ainda necessária em staging: autenticação real, criação/recuperação de conta, redirecionamentos após login, compra e retorno de pagamento, permissões dos menus reais, enquete ativa, imagens de criaturas externas e conteúdo editorial existente (especialmente HTML antigo com cores/larguras inline). Fixture e renderização não equivalem a testes com contas ou transações reais. Medir performance/contraste final no conteúdo real; não foi declarado cumprimento de LCP/CLS ou auditoria WCAG completa.

As fontes de origem foram mantidas em TTF variável; converter para WOFF2 é uma otimização futura, não pré-requisito funcional. A arte background de produção já está em JPEG; não é screenshot do layout.
