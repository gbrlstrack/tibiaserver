# Plano de implementação — tema retrô StrackOT em prata e rubi

Data: 2026-11-10
Solicitante: Strack
Status: direção visual acordada; implementação não iniciada.
Referência aprovada: estrutura clássica em três colunas, mesclando a área de notícias clara da opção 1 com a atmosfera de lua rubra e fortaleza da opção 5, com textura reduzida.

Legenda: [x] feito · [~] em progresso · [ ] pendente

## Objetivo e limites

Atualizar o tema público do MyAAC para a identidade StrackOT, preservando a organização familiar do portal Tibia: navegação e conta à esquerda, conteúdo principal ao centro e módulos de servidor à direita. Modernizar a leitura e a consistência entre páginas sem alterar consultas, rotas, formulários, permissões, pagamentos ou regras do jogo.

A identidade deve combinar moldura externa escura e metálica com painéis centrais claros para leitura. A textura será discreta; a hierarquia, espaçamento e contraste farão o trabalho visual. O screenshot gerado é referência de direção, não deve ser usado como imagem de página inteira nem como substituto dos componentes reais.

## Estado do trabalho

- [x] Confirmada a estrutura atual em tibiacom: MenuColumn, ContentColumn e ThemeboxesColumn.
- [x] Identificado o CSS global em templates/tibiacom/basic.css e a folha de painéis laterais css/panels.css.
- [x] Confirmada a identidade atual StrackOT e o logo local pixel-art usado pelo cabeçalho.
- [x] Strack aprovou a composição escura, metal prateado, rubi e conteúdo central claro; pediu redução de textura e poluição visual.
- [ ] Inventariar rotas públicas ativas, configuração efetiva dos painéis e variações autenticadas antes de editar.
- [ ] Implementar, migrar e validar o padrão em todas as áreas listadas neste plano.

## Especificação visual

### Cores propostas

Os valores abaixo são tokens de partida para implementação; ajustar por contraste em navegador antes de consolidar.

| Token | Valor | Uso |
| --- | --- | --- |
| Fundo da página | #111316 | fundo geral, sem textura dominante |
| Fundo de estrutura | #191B1E | área sob as três colunas e masthead |
| Painel lateral | #202226 | menu, login, status, widgets e ações |
| Painel central | #D9D2C5 | corpo de notícia e conteúdo longo |
| Papel claro | #E7E0D3 | destaque da notícia principal |
| Texto em painel claro | #292724 | parágrafos, tabelas e formulários centrais |
| Texto em fundo escuro | #E1DDD5 | títulos, menu e widgets |
| Texto secundário claro | #AAA69E | datas, descrições curtas e metadados |
| Prata de borda | #85888C | moldura principal |
| Prata de brilho | #C9C9C5 | chanfro superior, ícones e separadores |
| Prata de sombra | #414348 | chanfro inferior e linhas recuadas |
| Rubi escuro | #67151F | base de títulos ativos e botões |
| Rubi | #9D202D | ação principal, aba ativa, indicadores |
| Rubi claro | #C5434D | hover e pequeno reflexo |
| Estado online | #9BB77B | indicador online acompanhado de texto |

Rubi deve aparecer em pontos de decisão, não como preenchimento de todos os módulos. Manter prata neutra, sem dominante azul ou dourada. Links e foco precisam continuar legíveis em ambas as superfícies.

### Tipografia

- Títulos de página, notícias e nomes de módulo: Georgia, com serifas e peso moderado; avaliar a fonte local Martel somente após conferir leitura e tamanho dos arquivos.
- Texto, formulários, menus, tabelas, datas e botões: Tahoma ou Verdana com fallback sans-serif. Isso conserva o caráter de portal clássico e melhora a leitura em telas pequenas.
- A fonte pixel-art fica restrita a pequenos selos ou ornamentos decorativos; nunca usar em parágrafos, formulários ou tabelas.
- Preservar tamanhos confortáveis: corpo de 14–15 px no desktop, controles e metadados nunca abaixo de 12 px. Não converter títulos essenciais em imagens.

### Espaçamento e grade

- Escala base de 4 px: 4, 8, 12, 16, 24 e 32 px.
- Desktop: shell central de até 1240 px; laterais de aproximadamente 180–190 px; intervalo de 12–16 px entre colunas; coluna central flexível com largura mínima legível. Partir dos atuais 180 px laterais e do limite de 1280 px, ajustando após capturas reais.
- Painéis laterais: 8–12 px de preenchimento interno; 10–14 px entre módulos.
- Painéis centrais: 16–20 px de preenchimento; 12–16 px entre notícia, título e conteúdo; 8–12 px entre linhas de notícias.
- Formulários: rótulo a 4 px do campo; 8 px entre campos; ação principal a 12 px do último controle.
- Masthead: faixa larga e baixa acima do conteúdo, com área para o logo e arte de fundo; altura final definida com o recorte real do logo.
- Evitar alturas fixas para painéis com conteúdo dinâmico. Permitir que nomes longos, avisos e listas cresçam sem sobreposição.

### Molduras, textura e padrões

- Usar contorno externo prateado, linha interna escura e chanfro discreto para sugerir metal trabalhado. Cantos quadrados ou chanfrados pequenos, sem aparência de dashboard arredondado.
- Títulos de módulo podem usar faixa grafite ou rubi profundo com filetes prata. Reservar a faixa rubi forte para módulo ativo e ação primária.
- Textura de pedra e metal no máximo como grão quase imperceptível em grandes superfícies. Papel central com grão muito leve. Nenhum ruído repetido de alto contraste atrás do texto.
- Separadores finos, pequenos rebites e gemas somente em cabeçalho, cantos e transições importantes; eliminar correntes repetidas, banners grandes dentro de cada módulo e brilho/glow contínuo.
- Estados interativos: hover altera brilho/borda levemente; foco de teclado tem contorno visível de prata clara ou rubi com contraste suficiente; ativo não depende apenas da cor.

### Imagens e identidade

- Reutilizar o logo oficial local StrackOT já integrado ao cabeçalho; manter proporção, transparência e texto alternativo configurado.
- Criar uma única arte original de masthead sem texto embutido: cenário noturno de fortaleza e lua rubra em contraste baixo, recorte desktop panorâmico, com variação/corte responsivo. O logo permanece elemento HTML/imagem separado.
- Priorizar sprites e retratos do jogo nos módulos de criatura, boss e ranking, preservando os endpoints/configuração existentes, tamanhos, alternativas textuais e tratamento de falha.
- Para notícias, usar as imagens cadastradas no conteúdo e enquadrá-las com moldura simples. Não acrescentar imagem genérica se a notícia não tiver mídia.
- Criar apenas pequenos assets locais necessários, como textura leve ou divisor heráldico; preferir CSS para molduras, chanfros, ícones simples e estados. Otimizar arte grande em WebP e fornecer fundo sólido se a imagem não carregar.
- Não gravar texto de navegação, status, notícias, datas ou botões na imagem. Não aplicar o screenshot completo como background de produção.

## Arquitetura de migração: antigo para novo

A estrutura atual já separa as três colunas e a maioria das páginas é renderizada no mesmo shell. A primeira escolha de implementação deve ser manter IDs e ganchos JavaScript usados atualmente e mudar a apresentação em camadas, evitando substituir a lógica de template de uma vez.

1. Inventariar seletores, assets e ganchos JS de MenuColumn, ContentColumn, ThemeboxesColumn, Loginbox, DownloadBox, ContentHelper, Box, FeaturedArticle, NewsTicker e RightArtwork.
2. Criar tokens de tema e folha dedicada do novo visual, carregada depois de basic.css, Bootstrap e panels.css. Substituir estilos por escopo e componente, sem regras globais que afetem o admin ou ferramentas.
3. Migrar primeiro o shell: fundo, masthead, menu esquerdo, contêiner central, lateral direita e rodapé. Preservar links, configuração de menu, área de login, download, status e ordem dos painéis.
4. Construir componentes compartilhados de título, moldura, corpo claro/escuro, notícia, formulário, botão, tabela e aviso. Aplicá-los aos boxes e páginas antes de remover os estilos antigos.
5. Migrar famílias de páginas em lotes pequenos. Manter PHP responsável por dados e Twig por estrutura visual; não mover consultas, condicionais ou regras de negócio para CSS/Twig.
6. Remover seletor, imagem e regra legada somente após busca de consumidores e validação da última tela que os usa. Versionar URL dos CSS para cache.
7. Atualizar/inutilizar apenas os arquivos Twig compilados que correspondem aos templates alterados, conforme o procedimento já documentado para auto_reload desativado. Validar a publicação depois do esvaziamento seletivo.

## Etapas e checks

### Fase 0 — inventário de rotas e contratos

- [ ] Levantar configuração efetiva de template, menus e boxes, além dos módulos PHP/Twig usados na instalação.
- [ ] Montar uma matriz de telas: visitante/autenticado, listas/detalhes, estado vazio, mensagem de erro, sucesso e conteúdo longo.
- [ ] Registrar capturas atuais em desktop amplo, desktop estreito e viewport móvel.
- [ ] Identificar CSS carregado por páginas de pagamento, administração, formulários e conteúdo editorial, anotando conflitos e estilos inline.
- [ ] Confirmar assets locais disponíveis, imagens externas, fonte Martel, tamanho e licença/uso do logo e da arte atual.
- [x] Estrutura geral e pontos de entrada do tema tibiacom localizados por inspeção de código.

**Saída:** inventário executável, rotas representativas e linha de base visual.

### Fase 1 — fundação visual e shell compartilhado

- [ ] Definir tokens CSS para paleta, tipografia, espaçamento, borda, foco e níveis de painel.
- [ ] Implementar o novo masthead e grade mantendo MenuColumn, ContentColumn e ThemeboxesColumn ou adaptando seus wrappers sem perder os IDs requeridos por scripts.
- [ ] Restilizar menu, login, download, status online, RightArtwork e rodapé.
- [ ] Criar componentes reutilizáveis para painel escuro lateral e painel claro central; alinhar o contrato com panel.html.twig e panels.css existentes, sem quebrar painéis configurados.
- [ ] Validar o shell com a home e uma página interna antes de migrar o restante.

**Saída:** shell consistente e contrato de componentes estável. Fase bloqueadora das migrações paralelas.

### Fase 2 — páginas centrais e conteúdo

- [ ] Migrar FeaturedArticle, ticker e lista de notícias; preservar conteúdo HTML editorial, imagens, edição e links.
- [ ] Migrar arquivo de notícias, detalhes, regras, biblioteca, informações, equipe e demais páginas informativas para o mesmo contêiner central.
- [ ] Definir aparência consistente para conteúdo sem imagem, tabelas, listas, citações e avisos.
- [ ] Garantir que HTML salvo pelo editor administrativo herde o painel sem estilos externos incompatíveis.

### Fase 3 — conta, personagens e comunidade

- [ ] Migrar login/cadastro, recuperação, gestão de conta, troca de senha/e-mail, personagens e criação/edição/exclusão.
- [ ] Migrar busca de personagens, páginas de personagem, ranking/highscores, guildas e páginas de comunidade.
- [ ] Uniformizar campos, labels, botões, tabelas, paginação, badges de status e erros/sucesso.
- [ ] Preservar POST, nomes de campos, validações e destinos atuais; o plano visual não altera operações existentes.

### Fase 4 — loja, pagamentos e aquisição do client

- [ ] Migrar páginas de pagamentos, pacote de Coins, VIP/doações, checkout, retorno e histórico para painéis claros legíveis dentro do shell.
- [ ] Migrar download, requisitos do client e instruções de instalação; destacar a ação principal sem criar nova rota.
- [ ] Harmonizar estados pendente, aprovado, recusado, expirado e falha do provedor com texto e ícone além da cor.
- [ ] Manter integração, comportamento financeiro, preços, links e validações fora do escopo visual.

### Fase 5 — boxes e estados compartilhados

- [ ] Aplicar componentes compartilhados a Server Save, Rashid, Ranking, Discord, Donate, busca, enquete e outros boxes ativos.
- [ ] Inventariar e migrar opcionais quando estiverem ativos: Highscores, Newcomer, Premium, Gallery e Networks.
- [ ] Manter altura ditada pelo conteúdo, nomes compridos, imagens indisponíveis, lista vazia, enquete ausente e widgets sem dados.
- [ ] Retirar molduras e CSS duplicados só depois de confirmar que nenhum módulo ativo ainda depende deles.

### Fase 6 — área administrativa

- [ ] Aplicar os tokens de marca às páginas de administração em adaptação separada, usando admin/template/style.css e os estilos AdminLTE como limites técnicos.
- [ ] Harmonizar cabeçalho, navegação, painéis, formulários, tabelas, botões e alertas com prata/rubi, sem transformar tabelas de trabalho em painéis de notícias.
- [ ] Preservar densidade, acessos, permissões e fluxos do admin; não aplicar a grade pública de três colunas por cima do AdminLTE.
- [ ] Conferir notícias/editor, contas, personagens, pagamento e relatórios com dados existentes de teste, sem operações financeiras reais.

### Fase 7 — responsividade, revisão e entrega

- [ ] Desktop amplo: três colunas completas, proporções e respiro consistentes.
- [ ] Desktop estreito: reduzir gaps e largura de sidebars sem espremer conteúdo; manter atalhos e status acessíveis.
- [ ] Tablet: reorganizar a coluna direita abaixo do conteúdo ou junto da navegação, sem duplicar informação.
- [ ] Celular: uma coluna; menu/acesso no início, conteúdo central em seguida e widgets depois; tabelas com rolagem local ou colunas reduzidas sem rolagem horizontal da página.
- [ ] Validar teclado, foco, zoom, contraste, texto longo, RTL se suportado e imagens sem carregar.
- [ ] Conferir páginas públicas e administrativas da matriz, console e logs, formulários e links.
- [ ] Rodar lint PHP nos PHP alterados, validação Twig/rotas disponível no projeto, revisão de diff e revisão visual; não afirmar validação de produção sem observar produção.
- [ ] Atualizar versão de cache, invalidar apenas caches Twig pertinentes, registrar evidências e instruções de publicação/rollback em docs.

## Frentes paralelizáveis

Iniciar apenas depois que a Fase 1 congelar nomes de tokens, classes dos componentes, contrato dos painéis e shell.

| Frente | Pode trabalhar em paralelo | Arquivos predominantes |
| --- | --- | --- |
| A — Notícias e páginas informativas | Home, arquivo/detalhe, regras e biblioteca | templates/tibiacom/index.php, news templates, templates de página e CSS próprio |
| B — Conta/personagens/comunidade | Login, conta, personagens, guildas, highscores | templates de conta, páginas de módulos, CSS das respectivas telas |
| C — Loja e download | Packages/Coins, doações, pagamentos, download do client | crystalserver-myacc/payments, templates de pagamento e download |
| D — Boxes laterais | Boxes ativos/opcionais, Twig de painel, estados sem dados | templates/tibiacom/boxes, boxes/templates e panels.css |
| E — Administração | Tema das páginas administrativas, após tokens de marca | admin/template/style.css, admin/template e páginas admin |
| Integração — responsável único | Shell, tokens, revisão final e arquivos compartilhados | basic.css, index.php, nova folha global e parcial compartilhado |

As frentes A–E podem atuar simultaneamente quando não editarem o shell ou a folha de tokens. Mudanças no contrato compartilhado passam pelo integrador. A Fase 7 é integrada e não pode ser encerrada por validações isoladas das frentes.

## Dependências

```mermaid
flowchart TD
    F0[Fase 0: inventário e capturas] --> F1[Fase 1: tokens, shell e piloto]
    F1 --> A[A: notícias e informativas]
    F1 --> B[B: conta, personagens e comunidade]
    F1 --> C[C: loja, pagamentos e download]
    F1 --> D[D: boxes]
    F1 --> E[E: administração]
    A --> F7[Fase 7: responsividade, revisão e entrega]
    B --> F7
    C --> F7
    D --> F7
    E --> F7
```

## Critérios de conclusão

- Todas as rotas públicas usam o mesmo shell e componentes da paleta; as páginas administrativas usam os tokens de marca em layout administrativo próprio.
- A home conserva a hierarquia de notícia destacada e lista; conta, loja, ranking, páginas informativas e estados do usuário não retornam ao visual antigo.
- Fundo escuro, painéis centrais claros, prata e rubi têm uso consistente; textura não compete com leitura nem com dados.
- Logo e sprites permanecem com aspecto nítido e escala apropriada; carregamento falho mantém texto e controles funcionais.
- Rotas, formulários, pagamentos e operações de conta preservam o comportamento anterior.
- Layout é utilizável nas larguras previstas, sem corte ou rolagem horizontal global inesperada.
- Arquivos e assets antigos só são removidos com evidência de que não têm consumidores.
- Capturas, limitações, versão de cache, passos de publicação e rollback ficam documentados.

## Referências internas

- docs/padronizacao-paineis-site.md — contrato e histórico dos painéis laterais existentes.
- docs/branding-strackot.md — identidade, logo e regras de nomenclatura atuais.
- crystalserver-myacc/templates/tibiacom/index.php e basic.css — shell e estilos do tema atual.
- crystalserver-myacc/templates/tibiacom/css/panels.css e boxes/templates/panel.html.twig — implementação atual dos painéis laterais.

