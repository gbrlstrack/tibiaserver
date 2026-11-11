# Admin Eclipse — shell, acesso e dashboard

Entrega F01/F13 em 10/11/2026, branch `feat/eclipse-conteudo-next`.

O administrativo usa `admin/template/eclipse.css`, escopado a `.eclipse-admin`. A skin aplica Cinzel/Source Sans 3 e os assets rubi/prata aprovados. Os wrappers AdminLTE continuam fornecendo navegação, sidebar e modal. As tabelas dos módulos ficam em regiões de rolagem locais.

## Configuração

`admin/template/eclipse/config.php` resolve a opção `$config['eclipse_admin_enabled']`. O valor explícito em `config.local.php` tem prioridade. Quando ausente, a skin acompanha o template público `tibiacom` e a opção `eclipse_enabled`, cujo default é true nesse template. Outros templates permanecem com o administrativo legado. Definir `eclipse_admin_enabled=false` restaura o shell, login, dashboard e módulos legados. Ajustes de marcação e responsividade nos editores e listagens compartilhados continuam ativos.

Login, dashboard e shell carregam esse bootstrap próprio porque o admin não carrega o config do template público. Controllers de outras telas que precisem escolher um template Eclipse antes do shell devem carregar o mesmo arquivo.

## Contrato de classes

| Componente | Classes |
|---|---|
| Painel | `ea-panel`, `ea-heading`, `ea-body` |
| Ações | `ea-button`, `ea-button--silver`, `ea-actions` |
| Formulário | `ea-form`, `ea-field`, `ea-help` |
| Tabela | `ea-table-scroll`, `ea-table` |
| Feedback | `ea-alert`, `ea-alert--error`, `ea-alert--success`, `ea-alert--warning` |
| Indicadores | `ea-stats`, `ea-stat` |
| Conteúdo de logs | `ea-log-content` |
| Compatibilidade das frentes paralelas | `ec-admin-page`, `ec-admin-actions`, `ec-admin-filters` |

`@eclipse_admin` aponta para `admin/template/eclipse/templates/` nas páginas login/dashboard. Macros de botão/campo em `ui.html.twig` e os templates de login, statistics, dashboard e module compõem as telas. O renderer de módulos recebe `kind`, `heading`, `rows` e, quando aplicável, `account_column`/`balance_column`.

## Cobertura

F01 preserva POST de acesso, campos `account_login`, `password_login`, `remember_me` e `admin=1`. Dashboard mantém ações de manutenção, mensagem de até 255 caracteres e modal de confirmação de limpeza de cache. Os controllers existentes continuam processando essas operações.

F13 reutiliza as queries dos módulos de coins, coins transferíveis, doações e logins. Conta por nome/ID acompanha `USE_ACCOUNT_NAME`. Módulos com fonte indisponível exibem feedback legível.

## Verificação

`tests/integration/eclipse-admin-shell.php` renderiza controllers e shell reais com banco double que rejeita escrita. Passaram login/dashboard Eclipse, login/dashboard legados e login com outro tema. O teste verifica os campos, valores de manutenção, módulos e ausência de folhas CSS públicas.

`tests/integration/eclipse-admin-browser.cjs` passou em 390, 768, 1024 e 1440px nas fixtures login/dashboard, com fontes carregadas, sem overflow global e sem exceções JS. Capturas desktop/mobile e relatórios ficam em `docs/evidencias/eclipse/admin-shell/`. Renderizar o HTML com `php tests/integration/eclipse-admin-shell.php dashboard --html` ou `login --html`, e passar o arquivo ao teste Node.

PHP lint passou no shell, config, login, dashboard e quatro módulos. A revisão visual foi feita nas capturas desktop/mobile. Login real, persistência de manutenção e limpeza efetiva de cache dependem da validação no ambiente de staging.
