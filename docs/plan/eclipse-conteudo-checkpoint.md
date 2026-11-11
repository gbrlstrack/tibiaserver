# Frente G — Conteúdo Eclipse

Atualização em 10/11/2026. Branch de implementação `feat/eclipse-conteudo-next`, iniciada sobre os commits já salvos da frente Conteúdo. As telas G01–G16 têm apresentação Eclipse com componentes e ramos de fallback.

| Tela | Entrega |
|---|---|
| G01 Notícias/destaque | Artigo semântico, metadados, comentários e painel compartilhado para destaque |
| G02 Arquivo | Tabela de datas e links, retorno POST preservado |
| G03 Changelog | Tabela e paginação |
| G04 Download | URL configurada, estado sem link e acordo original com POST de continuidade |
| G05 Informações | Seleção de mundo, rates, stages e condições de combate/habitação |
| G06 Regras | Conteúdo bilíngue existente, seletor rotulado e leitura Eclipse |
| G07 FAQ | Disclosures nativos e formulário com campos originais |
| G08 Comandos | Referência em tabela, conforme controller de leitura |
| G09 Criaturas | Renderer comum, catálogo responsivo, pesquisa local progressiva e detalhe existente |
| G10 Magias | Filtros POST, tabela, detalhe e informações de runa |
| G11 Experiência | Tabelas por coluna configurada |
| G12 Calendário | Mesma fonte XML, mês completo, datas inclusivas e descrição acessível |
| G13 Enquetes | Lista, voto, resultados, inelegível e formulários de controle |
| G14 Galeria | Lista, detalhe, navegação e editor |
| G15 Relatos | Acesso, lista, detalhe, resposta, criação e controle por permissão |
| G16 404 | Status HTTP e retorno para o portal |

O renderer de criaturas envolve os templates de conteúdo existentes. O CSS de regras adapta seu HTML legado e mantém a tradução original. Notícias possuem chave de cache por skin e invalidação seletiva das duas apresentações. A apresentação usa a biblioteca central, com extensões de domínio em `eclipse-content.css` e pesquisa progressiva em `eclipse-content.js`.

## Verificações realizadas

- `tests/integration/eclipse-content.php` passou em 27 casos Twig e 15 fallbacks legados.
- `tests/integration/eclipse-content-controllers.php` passou para download configurado/ausente, acordo POST, tema alternativo e calendário XML. Executar também `--legacy-calendar` em processo separado para comparar o intervalo inclusivo de dois dias.
- `tests/integration/eclipse-content-access.php` passou nos cenários `poll-visitor`, `poll-eligible`, `poll-voted`, `poll-blocked`, `poll-closed`, `poll-admin`, `bug-visitor`, `bug-list`, `bug-detail`, `bug-add` e `bug-admin`. O double de banco rejeita qualquer query de escrita nesses cenários.
- `tests/integration/eclipse-content-cache.php` passou na separação de HTML por skin e na invalidação seletiva.
- Lint PHP dos controllers alterados e sintaxe JS conferidos.

As renderizações locais precisam de mbstring, como a instalação de produção. No PHP portátil, habilitar `-d extension_dir=<php>/ext -d extension=mbstring`.

## Pendências de aceitação

Conferir screenshots desktop/mobile no shell integrado e conteúdo do banco de staging. Execução de voto, resposta, criação/edição de conteúdo e respectivas permissões de escrita requer ambiente de teste real. Os fixtures de renderização e acesso conferem campos e gates, mas não exercitam gravações no banco ou envio de emails. Conteúdo editorial antigo com HTML inline continua exigindo amostragem visual.

G12 também exibe meses que ocupam seis linhas de calendário, completando o mês atual. A lista de eventos vem do mesmo XML e mantém a comparação inclusiva das datas. O acordo de download mantém o texto atual do site.
