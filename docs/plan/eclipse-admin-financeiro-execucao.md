# Eclipse na administração de contas e pagamentos

## Entregas por tela

| ID | Tela | Implementação |
|---|---|---|
| F02 | Editor de contas | Layout responsivo de editor e busca, título do painel, nome acessível da busca e tabela de personagens com rolagem localizada |
| F02 | Editor de jogadores | Colunas responsivas por grupo, navegação de abas identificada, ações agrupadas, busca identificada e tabela com rolagem localizada |
| F03 | Crédito coletivo | View Twig `admin.coin-grants.html.twig`, formulário com labels, quantidade e tipo de Coin, tabela de saldos escapada e estado sem permissão ou sem contas |
| F03 | Crédito por personagem | Mesma view, incluindo campo de personagem e ação específica `add_coins_to_player` |
| F04 | Transações | Filtro de ambiente e paginação com classes de layout, status financeiro, de entrega e checkout legíveis, tabela identificada para teclado |
| F04 | Revisão financeira | Tabelas largas com rolagem localizada, formulários de decisão e operação usando classes da biblioteca administrativa |
| F05 | Campanhas | Editor, ações e tabelas com classes administrativas e identificação de cada ação para leitura assistiva |

As telas usam os componentes AdminLTE/Bootstrap adaptados pelo shell Eclipse administrativo, com `ec-admin-page`, `ec-admin-actions`, `ec-admin-filters` e `ea-form` quando aplicável. O shell e sua folha de estilos são entregues pela frente Conteúdo e integrados pelo responsável pela branch de integração.

O editor de conta mantém o token `financial_edit_token` e seu snapshot em sessão. Os formulários de revisão e campanha mantêm `csrf`, `action_key`, `expected_revision`, campos de confirmação e motivos. Os controllers `pag_transactions.php`, `payment_reviews.php` e `payment_campaigns.php` continuam com o comportamento de consulta e autorização existente. As rotinas de crédito continuam chamando `AccountWriter` com as mesmas quantidades, tipos e permissões.

## Validação

Executar da raiz do repositório com PHP disponível.

```powershell
php tests/integration/eclipse-admin-finance.php
php crystalserver-myacc/payments/tests/campaign-ui.php
php tests/fixture/eclipse/admin-editors.php accounts
php tests/fixture/eclipse/admin-editors.php players
php tests/fixture/eclipse/admin-editors.php add_account_coins
php tests/fixture/eclipse/admin-editors.php add_player_coins
```

O teste financeiro verifica os campos de crédito e as permissões dos controles, filtro/paginação e valores do relatório, tokens e estados de revisão aberto/fechado/indisponível, além do escape de dados sintéticos. Os 42 checks existentes de campanhas passaram com as alterações visuais. As quatro fixtures executam os controllers GET reais com dados sintéticos. O banco de teste em memória rejeita comandos diferentes de SELECT. Os objetos de conta e jogador rejeitam mutações, verificando que a montagem das telas preserva o snapshot de edição e os controles necessários.

As capturas desktop/mobile e a revisão de contraste dependem da integração com o shell administrativo. As verificações com banco e permissões reais, e os testes de gravação financeira em staging, continuam na etapa de aceitação da integração.
