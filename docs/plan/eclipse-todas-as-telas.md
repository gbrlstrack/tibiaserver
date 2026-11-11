# StrackOT — melhoria de todas as telas com componentes Eclipse

Data: 10/11/2026. A implementação foi consolidada na branch de integração local. Consulte [eclipse-execucao.md](eclipse-execucao.md) para cobertura e pendências. As seções abaixo registram o plano original para o site MyAAC e sua administração.

## Resultado esperado

Migrar cada tela para a linguagem visual aprovada, com revisão individual e entregas pequenas. Reutilizar texturas rubi, prata, tipografia e componentes Eclipse. Preservar rotas, nomes de campos, permissões, validações, estados e regras do sistema. Não considerar uma tela pronta só porque recebeu o CSS escuro.

A base visual de partida é `192fff1a`, que corrige os headers para compartilhar a moldura do container. Trabalho anterior `06c94eed` integrou o shell. A implantação pública dessas mudanças não foi verificada nesta etapa. Usar o checkout e o ambiente real como fonte de verdade durante a execução.

## 1. Inventário e limites da inspeção

Inventário reproduzível: [inventario-telas-eclipse.json](inventario-telas-eclipse.json). Gerar novamente com `node docs/plan/inventario-eclipse.cjs`, a partir do repositório. O script lê fontes, não acessa banco nem configurações privadas.

| Encontrado no código | Quantidade | Interpretação |
|---|---:|---|
| Fontes PHP públicas, incluindo subações/includes | 97 | Não são 97 telas independentes |
| Fontes PHP administrativas, incluindo módulos | 30 | Incluem ferramentas e operações sem uma tela própria |
| Fontes com HTML inline detectado | 42 | Extração da apresentação pode ser necessária |
| Templates compartilhados Twig | 688 | Incluem partials, emails e conteúdo de biblioteca |
| Templates de conteúdo em `system/templates/library/` | 554 | Não criar 554 tarefas de redesign; migrar o renderer comum e amostrar tipos de conteúdo |
| Definições explícitas de aliases no router | 47 | Não equivalem ao total de rotas ativas |

O JSON contém cada fonte, frente sugerida, referências Twig literais, existência de override no tema e indicadores de HTML inline/includes dinâmicos. É um mapa estático: pode omitir templates cujo nome é construído dinamicamente. A classificação é inicial e precisa da confirmação da tela, ação ou utilitário correspondente.

Complementar antes de declarar cobertura completa: menus e páginas personalizados do banco MyAAC; configuração e hooks dos plugins `account-create-hint`, `email-confirmed-reward` e `pagseguro`; páginas de loja ativas; conteúdo de notícias armazenado; destinos externos e retornos de pagamento. Não expor secrets nem copiar configurações pessoais para documentação.

## 2. Antes de paralelizar: transformar o kit em biblioteca

Hoje há assets, shell, login e estilos globais de adaptação. Ainda não há um contrato completo de componentes para todas as telas. Criar esta fundação primeiro, em uma entrega curta e revisável; depois congelar a API inicial.

| Componente | Responsabilidade e contrato |
|---|---|
| Panel / SectionHeading | Uma moldura externa; header só com miolo rubi; uma junção inferior. Variantes página, seção e widget; headings h1/h2/h3 conforme contexto |
| Button / ActionLink | Primário rubi e secundário prata; hover, pressed, disabled, busy e foco. Link para navegação; button para ação. HTML recebe o rótulo, não a imagem |
| Field / FormRow | Label associado, descrição, obrigatório, valor preservado, erro por campo, autocomplete; nomes e limites vêm do controller atual |
| Alert / ErrorSummary | Erro, aviso, sucesso e informação; links para campos inválidos; conteúdo escapado por padrão |
| DataTable / Pagination / Filters | Cabeçalhos semânticos, ordenação real, filtros preservados, paginação e estados vazio/erro; rolagem localizada quando necessário |
| Stat / Badge / EmptyState | Saldo, status online, VIP e indicadores; não depender só de cor nem inventar números |
| Character / Outfit / Item | Avatar e thumbnail com dimensões reservadas, fallback legível e nome real; preservar providers configurados |
| ActionBar / Confirmation | Ações agrupadas, confirmar exclusão/transferência, cancelar e retornar mantendo contexto; não criar novos endpoints |
| Tabs / Stepper | Abas e etapas que reflitam estados reais. Links acessíveis; indicador visual não substitui fluxo do backend |
| Article / DefinitionList | Conteúdo editorial, características de criatura/item e descrições; estilo consistente sem modificar dados |

Contratos propostos para partials Twig em `templates/tibiacom/eclipse/components/`: painel recebe título, nível de heading e bloco de conteúdo; botão recebe rótulo, variante, tipo ou URL e disabled; campo recebe id, name, label, tipo, valor permitido e errors; tabela recebe cabeçalhos, linhas e paginação real. Definir na fundação o uso de macros versus includes/`embed`, suportado pela versão Twig vendorizada. Evitar uma camada genérica que aceite HTML arbitrário em todos os parâmetros.

CSS de componentes: `templates/tibiacom/css/eclipse-components.css`. JS só se necessário para comportamento reutilizável: `js/eclipse-components.js`. Criar uma prancha técnica local e fixtures que renderizem a biblioteca real. Esses caminhos são propostos; ainda não existem nesta entrega.

Critério de saída da fundação: migrar o login já implementado para os novos componentes como piloto; comprovar formulários, tabela e confirmação com dados de fixture; garantir o header compartilhado; registrar contrato e screenshots. Não começar migrando todos os botões/Twig globais de uma vez.

## 3. Método: uma tela por entrega

Para cada item da fila abaixo, abrir uma ficha com ID, rota e parâmetros reais, perfis autorizados, controller, template efetivamente resolvido e estados esperados. Toda ficha segue:

1. Capturar a tela atual com dados representativos e identificar se a apresentação está em Twig, PHP inline ou plugin.
2. Mapear campos POST/GET, hidden fields, redirect, validações, limites, permissões, mensagens e efeitos colaterais que precisam permanecer.
3. Compor com os componentes existentes. Se houver componente faltante, pedir mudança ao dono da fundação; não inventar uma versão local da moldura ou do formulário.
4. Extrair apenas apresentação do PHP quando necessário, mantendo consultas e regras no lugar. Fazer primeiro uma extração equivalente e depois a alteração visual, para revisão clara.
5. Validar estado normal, vazio, erro, sucesso e sem permissão quando aplicáveis. Em operação destrutiva incluir confirmação e cancelamento.
6. Capturar desktop/mobile, executar verificações do fluxo e entregar commit/PR limitado àquela tela ou subfluxo pequeno.
7. Integrar na branch de integração e verificar novamente ali. Revisão visual individual com Strack, sem exigir aprovação para cada tarefa técnica reversível.

Estados de acompanhamento: inventariada → contrato mapeado → implementação → validação local → revisão visual → integrada → validada em staging. Registrar explicitamente quando um estado não se aplica. Uma operação interna sem UI recebe “sem tela” com evidência; não é redesenhada.

## 4. Fila tela a tela

As ordens são internas a cada frente. IDs agrupam o fluxo visual; o inventário JSON fornece os arquivos subordinados que não devem ser esquecidos. Onde há várias ações, cada uma recebe sua própria ficha/commit durante a execução.

### Frente A — conta e personagens da conta

Base de fontes: `system/pages/accountmanagement.php`, `account.php`, `createaccount.php`, `lostaccount.php`, diretórios `account/` e `lostaccount/`. Templates `account.*`; atenção ao override já existente `templates/tibiacom/account.management.html.twig`, que precede o template compartilhado.

| Ordem | ID / tela | Melhoria principal |
|---:|---|---|
| 1 | A01 Login, logout e redirecionamento | Migrar o login Eclipse para os componentes; manter contratos de autenticação e destino de retorno |
| 2 | A02 Criar conta | Formulário agrupado, ajuda e erros; manter hints, CAPTCHA/validação e plugins presentes |
| 3 | A03 Recuperar conta | Passos de `lostaccount/step1.php` a `step3.php`, erros e confirmação; não alterar prova de posse |
| 4 | A04 Painel Minha conta | Resumo de conta, personagens, saldos reais e ações; evitar tabela única excessivamente longa |
| 5 | A05 Alterar senha | Campos, regras, erro e confirmação |
| 6 | A06 Alterar email | Email atual/novo conforme backend; estados pendente/confirmado |
| 7 | A07 Confirmar email e reenviar verificação | Resultado do token, expirado, já confirmado e reenvio |
| 8 | A08 Registrar conta / novo registro | `register.php`, `register_new.php`; não fundir fluxos sem confirmar finalidade |
| 9 | A09 Dados da conta | `change_info.php`; campos e ajuda |
| 10 | A10 Criar personagem | Nome, vocação, sexo/mundo conforme opções reais; validação e sucesso |
| 11 | A11 Alterar nome | Custo/limites reais e confirmação |
| 12 | A12 Alterar sexo | Opções e confirmação |
| 13 | A13 Personagem principal | Escolha e estado atual |
| 14 | A14 Comentário do personagem | Editor simples, limite e preview seguro quando houver |
| 15 | A15 Excluir personagem | Confirmação explícita, bloqueios, cancelamento e resultado |
| 16 | A16 Recovery key e histórico de ações | Mapear templates/ações realmente alcançáveis; não exibir segredo em screenshots ou logs |

### Frente B — comunidade e consultas

Fontes: arquivos de mesmo nome em `system/pages/`; templates `characters*`, `character.search*`, `highscores*` e demais correspondentes. Uma mesma tela pode estar implementada diretamente no PHP.

| Ordem | ID / tela | Melhoria principal |
|---:|---|---|
| 1 | B01 Busca de personagens | Campo, loading quando aplicável, não encontrado e link ao perfil |
| 2 | B02 Perfil do personagem | Resumo, outfit, estatísticas, conquistas/mortes e ações autorizadas |
| 3 | B03 Highscores | Filtros de vocação/mundo/skill, tabela e paginação |
| 4 | B04 Online | Contagem real e filtros; estado offline/vazio |
| 5 | B05 Últimas mortes | Relação vítima/autor, datas e links |
| 6 | B06 Recordes | Métricas e histórico com datas legíveis |
| 7 | B07 Mundos | Lista/detalhes, status e população |
| 8 | B08 Casas | Listagem, filtros e detalhe/estado do imóvel quando existente |
| 9 | B09 Banimentos | Lista/detalhes públicos, sem expor informação privada |
| 10 | B10 Equipe | Perfis e cargos reais |
| 11 | B11 Achievements | Lista e apresentação de conquistas |

### Frente G — notícias, biblioteca e suporte

| Ordem | ID / tela | Fontes e melhoria principal |
|---:|---|---|
| 1 | G01 Notícias e destaque | `news.php`, override de featured/tickers e `news.html.twig`; artigo, datas, mídia e ações administrativas |
| 2 | G02 Arquivo de notícias | `newsarchive.php`; busca/paginação e detalhe |
| 3 | G03 Changelog | `changelog.php`; lista por data e paginação |
| 4 | G04 Download | `downloadclient.php`; opções e passos de acordo/download, plataforma e ações reais |
| 5 | G05 Informações do servidor | `serverinfo.php`; definições, rates e tabelas reais |
| 6 | G06 Regras | `rules.php`; índice e leitura |
| 7 | G07 FAQ | `faq.php`; perguntas e estados de gestão quando autorizados |
| 8 | G08 Comandos | `commands.php`; busca, categorias e formulários de gestão existentes |
| 9 | G09 Criaturas | `creatures.php` + `system/templates/library/`; lista, pesquisa e renderer de detalhe comum |
| 10 | G10 Magias | `spells.php`; filtros, tabela e detalhes |
| 11 | G11 Experiência | `experiencetable.php`; tabela/cálculo e navegação |
| 12 | G12 Calendário | `eventcalendar.php`; meses, eventos e leitura mobile |
| 13 | G13 Enquetes | `polls.php`; lista, detalhe, voto, resultado e bloqueios reais |
| 14 | G14 Galeria | `gallery.php`; miniaturas, detalhe e formulários de gestão existentes |
| 15 | G15 Bugtracker | `bugtracker.php`; lista/detalhe/envio conforme configuração |
| 16 | G16 Não encontrado | `404.php`; orientação e retorno ao site |

Biblioteca: trabalhar no renderer compartilhado e amostrar criatura com descrição curta/longa, sem imagem e imagem grande; identificar templates com HTML próprio. Não editar indiscriminadamente os 554 arquivos de conteúdo nem converter todo conteúdo do banco para a nova linguagem em uma etapa.

### Frente C — comércio e pagamentos

| Ordem | ID / tela | Escopo |
|---:|---|---|
| 1 | C01 Catálogo de pacotes | `payments.php` e `payments.html.twig`; cards, preços/benefícios e vendas desabilitadas |
| 2 | C02 Compra e confirmação | Subestados de `PageController`; preservar identificadores, tokens, revisão de oferta/campanha e campos enviados |
| 3 | C03 Pedido / checkout / retorno | Pendente, aprovado, rejeitado, expirado, indisponível e login necessário conforme estados do serviço |
| 4 | C04 Fluxos de donate legados | `donate.php`, `pagsegurodonate.php`, `pagsegurobuybox.php`; verificar quais estão ativos antes de migrar ou declarar não usados |
| 5 | C05 Boxes | `boxes.php`, templates de compra e retorno; validar dados reais e configuração |

Os estados de pedido não são novas páginas presumidas: confirmar no `payments/src/PageController.php` e no serviço durante a ficha. A rota de payments já possui tratamento especial para `?subtopic=payments`; preservar o contrato existente. `payments/webhook.php`, jobs e APIs não recebem layout. Executar os testes relevantes já presentes em `payments/tests/`; não fazer compras reais nem alterar cálculos, saldos ou descontos para provar uma mudança visual.

### Frente D — guildas e fórum

| Ordem | ID / tela ou subfluxo | Melhoria principal |
|---:|---|---|
| 1 | D01 Guildas: lista | `guilds.php` e `guilds/list_of_guilds.php`; cards/tabela e estado vazio |
| 2 | D02 Perfil da guilda | `guilds/show.php`; logo, descrição, membros e ranks |
| 3 | D03 Criar guilda | `guilds/create.php`; requisitos, formulário e sucesso |
| 4 | D04 Gerenciar guilda | `guilds/manager.php`; ações por permissão |
| 5 | D05 Convidar, aceitar e remover convite | `invite`, `accept_invite`, `delete_invite`; fichas individuais |
| 6 | D06 Editar descrição, logo e MOTD | `change_description`, `change_logo`, `change_motd`; fichas individuais, upload preservado |
| 7 | D07 Ranks e apelidos | `add_rank`, `change_rank`, `delete_rank`, `save_ranks`, `change_nick`; separar ações de persistência sem UI |
| 8 | D08 Membros e liderança | `kick_player`, `leave_guild`, `pass_leadership`; permissões, confirmação e resultado |
| 9 | D09 Excluir guilda / exclusão admin | `delete_guild`, `delete_by_admin`; confirmar antes da ação |
| 10 | D10 Guerras | `guildwars`, `guildwars_declare`; lista, declaração e estado real |
| 11 | D11 Fórum: índice e seção | `forum.php`, `forum/show_board.php`; boards, tópicos e paginação |
| 12 | D12 Tópico | `forum/show_thread.php`; posts, autor, datas e ações permitidas |
| 13 | D13 Novo tópico e resposta | `new_thread`, `new_post`; editor e validação |
| 14 | D14 Editar, remover e mover | `edit_post`, `remove_post`, `move_thread`; moderação, confirmação e permissões |

`guilds/cleanup_guilds.php` e `cleanup_players.php` devem ser classificados como rotinas/ações técnicas antes de qualquer mudança. Não transformá-los em novas telas só por estarem no diretório.

### Frente E — Character Bazaar

| Ordem | ID / tela ou subfluxo | Fontes / foco |
|---:|---|---|
| 1 | E01 Leilões atuais | `currentcharactertrades.php`, `char_bazaar/list_auctions.php`; lista, filtros e paginação |
| 2 | E02 Detalhe do leilão | `char_bazaar/details.php`; personagem, atributos, prazo e lance |
| 3 | E03 Histórico de leilões | `pastcharactertrades.php`; filtros e encerrados |
| 4 | E04 Meus leilões | `owncharactertrades.php`; status e ações possíveis |
| 5 | E05 Meus lances | `ownbids.php`; status e navegação |
| 6 | E06 Criar leilão — etapa 1 | `createcharacterauction.php`, `create_step1.php`; seleção e elegibilidade |
| 7 | E07 Criar leilão — etapa 2 | `create_step2.php`; dados da oferta |
| 8 | E08 Criar leilão — etapa 3 | `create_step3.php`; revisão e valores reais |
| 9 | E09 Criar leilão — etapa 4 | `create_step4.php`; confirmação/resultado conforme implementação |
| 10 | E10 Finalização e saldo | `semifinishauction.php`, `coins_balance.php`; distinguir componente/ação de tela e preservar o contrato de saldo |

Não redesenhar o fluxo inteiro em um commit nem alterar writers/regras de lance. Reutilizar testes relacionados a bazaar existentes; validar dados com personagem elegível, inelegível, leilão ativo e encerrado em ambiente de teste.

### Frente F — administração (última onda)

O admin tem seu próprio shell em `admin/template/template.php` e `style.css`; não recebe automaticamente `.eclipse-site`. Reutilizar tokens, texturas e componentes de forma explícita, mantendo densidade de ferramenta administrativa, permissões e separação do portal. Não importar o CSS global da vitrine nem o cenário inteiro como fundo de tabelas operacionais.

| Ordem | ID / telas | Fontes principais em `admin/pages/` |
|---:|---|---|
| 1 | F01 Login e dashboard | `login.php`, `dashboard.php` |
| 2 | F02 Contas e jogadores | `accounts.php`, `players.php` |
| 3 | F03 Crédito de coins | `add_account_coins.php`, `add_player_coins.php`; não alterar ledger/transações |
| 4 | F04 Transações e revisões | `pag_transactions.php`, `payment_reviews.php` |
| 5 | F05 Campanhas de pagamento | `payment_campaigns.php`; estados, revisão e ativação existentes |
| 6 | F06 Notícias e changelog | `news.php`, `changelog.php` |
| 7 | F07 Páginas e menus | `pages.php`, `menus.php` |
| 8 | F08 Itens e modificadores | `items.php`, `modifiers.php` |
| 9 | F09 Reports e logs | `reports.php`, `logs.php` |
| 10 | F10 Mailer e notepad | `mailer.php`, `notepad.php`; emails de teste não enviados automaticamente |
| 11 | F11 Plugins e visitantes | `plugins.php`, `visitors.php` |
| 12 | F12 Ferramentas e versão | `tools.php`, `version.php`; classificar ações antes de expor controles |
| 13 | F13 Módulos de dashboard | `modules/coins.php`, `coinstransferable.php`, `donates.php`, `lastlogin.php` |
| 14 | F14 Operações técnicas | `fixvippremiumnewsystem.php`, `premiumvipupdater.php`, `phpinfo.php`; confirmar se há UI ativa e necessidade. Sem executar manutenção como teste visual |

Os templates compartilhados `admin.*` também entram no inventário da frente; JS e endpoints usados por eles devem ser mapeados. Emails, callback financeiro e ferramentas internas sem UI ficam fora de redesign de tela, mas continuam com seus contratos preservados.

## 5. Paralelismo recomendado

Trabalhar com **até três frentes de implementação e um integrador**. Cada frente pode ter um agente/desenvolvedor e uma worktree própria. Não criar uma frente por arquivo nem compartilhar uma mesma worktree entre agentes que editam simultaneamente.

| Onda | Integrador / base | Frente 1 | Frente 2 | Frente 3 | Condição para avançar |
|---|---|---|---|---|---|
| 0 | Contratos, componentes e piloto de login | — | — | — | API inicial e prova visual integradas |
| 1 | Revisão/merge e testes cruzados | A — Conta | B — Comunidade | G — Conteúdo | Entregas pequenas, independentes, sobre a mesma base |
| 2 | Revisão/merge; contratos compartilhados | D — Guildas/fórum | E — Bazaar | C — Comércio | Componentes usados na frente disponíveis; não exige finalizar toda a onda 1 |
| 3 | Validação final do portal | F — Admin shell e acesso | F — Admin conteúdo | F — Admin financeiro | Shell/adapter admin integrado antes das páginas; subfrentes com arquivos exclusivos |
| 4 | Aceitação em staging e publicação planejada | Correções por domínio | Correções por domínio | Correções por domínio | Gates funcionais/visuais e escopo de deploy confirmado |

As ondas são um limite de concorrência, não promessa de duração. C pode começar antes se houver capacidade e Button/Form/Alert/Stepper prontos. D depende de Table/Avatar/Confirmation; E depende também de Stat e Stepper. As mudanças de componentes que nascerem em uma frente retornam ao integrador e precisam chegar às outras antes do uso.

## 6. Propriedade dos arquivos e prevenção de conflitos

| Dono | Escrita exclusiva |
|---|---|
| Integrador/base | `css/eclipse.css`, `css/eclipse-components.css`, `js/eclipse*.js`, `eclipse/components/**`, `eclipse/layout.php`, `eclipse/helpers.php`, `index.php` do tema, config do tema, assets/fonts, loader Twig e testes de shell compartilhados |
| A | `eclipse/pages/account/**`, `css/eclipse-account.css`, `js/eclipse-account.js`, overrides `account.*`, markup em `system/pages/account/**`, `createaccount.php`, `lostaccount*`, `accountmanagement.php`, `account.php` |
| B | `eclipse/pages/community/**`, `css/eclipse-community.css`, overrides/markup apenas das fontes B |
| G | `eclipse/pages/content/**`, `css/eclipse-content.css`, overrides de notícias e fontes G; renderer de library coordenado com base |
| C | `eclipse/pages/commerce/**`, `css/eclipse-commerce.css`, `payments.html.twig` via override e markup das fontes C; serviços financeiros não entram como efeito colateral |
| D | `eclipse/pages/social/**`, `css/eclipse-social.css`, markup/controllers e templates de guildas/fórum |
| E | `eclipse/pages/bazaar/**`, `css/eclipse-bazaar.css`, markup nas fontes E |
| F | `admin/template/**`, markup em `admin/pages/**` e `admin.*`; subdividir por telas antes da onda 3 |

Todos os caminhos relativos de páginas/CSS acima partem de `templates/tibiacom/`, salvo quando `system/` ou `admin/` são explícitos. Os diretórios de domínio são propostas a criar na execução. Cada frente tem `tests/fixture/eclipse/<dominio>/`, `tests/integration/eclipse-<dominio>.*`, `docs/evidencias/eclipse/<dominio>/<tela>/` e checkpoints próprios. Só o integrador altera o índice global do plano e o carregamento dos CSS de domínio.

Preferir overrides no tema para que o fallback legado continue utilizável. O loader atual já prioriza `templates/tibiacom/`; confirmar a resolução antes de editar `system/templates/`. Se um controller tem HTML inline, a frente pode extrair seu markup para Twig mantendo o ramo anterior quando a skin está desabilitada; não introduzir SQL ou regra de domínio no componente. Regras/backend que realmente precisem mudar viram tarefa separada.

Não resolver conflito em CSS compartilhado “pegando os dois lados”. Mudanças de contrato são feitas em uma entrega de base e as frentes a incorporam. Um merge sem conflito textual ainda exige teste visual: CSS e templates podem conflitar semanticamente.

## 7. Worktrees: preparação operacional

Estado observado: checkout principal em `main` e worktree antiga `C:/Users/gbrls/.codex/worktrees/strackot-home-redesign/tibiaserver`, branch `feat/site-theme-ruby-silver-home`, em `b8449ed9`. Ela não é a base Eclipse atual. Não remover, reutilizar ou fazer merge dessa worktree sem inspecionar seu trabalho. Há `tools/` não rastreado no checkout principal; não incluir em commits do redesign.

Nesta etapa não criamos novas worktrees: o pedido é o planejamento. Na execução, fixar o commit de base, confirmar nomes disponíveis e criar a integração a partir do `main` atual que contenha o Eclipse e este plano. Exemplo PowerShell, executado da raiz `StrackOT`:

```powershell
git -C tibiaserver worktree add -b feat/eclipse-integration ../worktrees/eclipse/integration main
git -C tibiaserver worktree add -b feat/eclipse-base ../worktrees/eclipse/base feat/eclipse-integration
# Implementar e testar a fundação; commitar na worktree base.
git -C worktrees/eclipse/integration merge --no-ff feat/eclipse-base
# Só após a fundação integrada, abrir as três frentes da onda 1:
git -C tibiaserver worktree add -b feat/eclipse-conta ../worktrees/eclipse/conta feat/eclipse-integration
git -C tibiaserver worktree add -b feat/eclipse-comunidade ../worktrees/eclipse/comunidade feat/eclipse-integration
git -C tibiaserver worktree add -b feat/eclipse-conteudo ../worktrees/eclipse/conteudo feat/eclipse-integration
```

O prefixo `../worktrees` é resolvido a partir do repositório indicado por `git -C tibiaserver`, resultando em `StrackOT/worktrees/`. Esses são exemplos para a execução futura, não comandos já executados. A pasta de integração tem sua própria branch; não tentar usar `main` em duas worktrees. Depois de cada entrega, merge da branch da frente para integração; para atualizar uma frente já em andamento, fazer merge de `feat/eclipse-integration` nela com worktree limpa. Evitar rebase/force-push em branches que outro executor está usando. Branches da onda 2 saem da integração atualizada.

Usar fixtures offline por frente sempre que possível. Se for necessário servidor local: portas distintas (ex.: 8101/8102/8103), diretórios de cache Twig/saída por worktree e perfis de navegador separados. Portas diferentes não isolam cookies nem banco. Não compartilhar a base de produção para testes de escrita. Cada frente de fluxos mutáveis precisa de banco de teste isolado/resetável e contas próprias; serviços de email/pagamento usam doubles/sandbox. Não symlinkar `config.local.php`, sessões ou caches entre worktrees.

Antes de cada merge: registrar commit de origem, exigir worktree limpa da frente, revisar lista de arquivos e executar checks relevantes. Integrar por merge **ou** por cherry-pick conforme estratégia escolhida, sem aplicar a mesma mudança duas vezes. Recomendação inicial: merges de branches curtas com commits por tela. Não publicar branches de frente diretamente na VPS.

## 8. Critérios de entrega e controle de qualidade

- Visual: usar a biblioteca aprovada, sem bordas duplicadas; tipografia, espaçamento e estados coerentes. Screenshot da tela real em desktop e mobile, não apenas da prancha de componentes.
- Funcional: mesmos nomes de campos, método, rota, hidden fields, tokens, redirect e permissões; erros mantêm valores permitidos. Não preservar/expor senha ou segredo no HTML de erro.
- Responsivo: teste concentrado em 390 e 1440px por tela, mais 360, 768, 1024, 1280 e 1920px quando houver tabela/layout novo ou na integração de cada lote. Sem overflow global, truncamento de ações ou labels.
- Acessibilidade: labels, headings, foco, Tab/Escape, feedback de erro e contraste medido nas combinações finais. Não afirmar conformidade completa por um screenshot.
- Testes: PHP lint dos arquivos alterados; renderização real Twig; casos de fluxo significativos e testes existentes de domínio (especialmente pagamentos/bazaar). Não criar testes que só espelham o HTML desenhado.
- Isolamento: rollback Eclipse desabilitado verificado quando houver alteração em override/controller; admin e emails sem vazamento de CSS do portal.
- Aceitação real: banco/configuração de staging para integração de autenticação, compras, enquetes, guildas e leilões. Fixture comprova renderização, não uma transação real.
- Registro por tela: ID, arquivos, componentes, cenários, comandos/resultados, screenshots, commit e pendências. Não marcar como integrada/validada enquanto depender de outra branch ou de staging não executado.

## 9. Próxima entrega recomendada

Começar pela onda 0: contratos Panel/Button/Field/Alert/Table, reaproveitar o login como piloto e estabilizar a biblioteca. Em seguida abrir Conta, Comunidade e Conteúdo em três worktrees. As primeiras telas serão A02 Criar conta, B01/B02 Busca e perfil e G04 Download, podendo priorizar G01 Notícias se houver conteúdo real que precise de correção imediata. A fila interna registra a sequência completa; a prioridade de entrada pode seguir esse piloto sem migrar vários fluxos em um mesmo commit.

Não estimar “número de dias por tela” só pelo inventário. Após os três primeiros pilotos, medir o esforço de uma tela de leitura, uma de formulário e uma de PHP inline, e então dimensionar os próximos lotes. Isso permite paralelizar com uma biblioteca estável e revisar cada resultado com clareza.
