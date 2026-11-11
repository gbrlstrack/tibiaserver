# Execução Eclipse

Atualizado em 11/11/2026. Branch consolidada em `feat/eclipse-integration-next`, worktree `tibiaserver/.eclipse-worktrees/integration`.

## Coordenação e decisões

Três agentes trabalham em worktrees exclusivas. O integrador revisa os arquivos e contratos antes de incorporar cada lote por merge, preservando os commits de implementação por tela ou subfluxo.

O workspace passou a permitir escrita apenas dentro de `tibiaserver`. A tentativa de mover as worktrees antigas falhou por permissão do sistema. As worktrees de continuação foram criadas em `.eclipse-worktrees/` a partir dos commits salvos. As branches originais e os arquivos anteriores continuam disponíveis. O diretório interno foi excluído localmente pelo Git.

Strack escolheu manter D10, guerras de guildas, pendente nesta migração. Os handlers existentes precisam validar autorização antes de gravações para que a tela possa ser concluída com seus controles de ação.

## Cobertura da integração

| Frente | Código e verificação local | Aceitação pendente |
|---|---|---|
| A01–A16 Conta | Integrada em `0422851b`, com formulários, dashboard, recuperação e retorno. [Ficha](eclipse-conta-execucao.md) | Plugins, CAPTCHA, email e gravações em staging, capturas do portal |
| B01–B11 Comunidade | Integrada em `a08f9ff6`, com testes dos 11 grupos. [Ficha](eclipse-comunidade-checkpoint.md) | Dados reais, visual integrado e permissões em staging |
| C01–C05 Comércio | Catálogo/pedidos `a0467640`, retorno `431fbd19`, boxes opcionais `273e7aec` | Configuração ativa, retorno do provedor e entrega em sandbox/staging |
| D01–D09 Guildas | Lista, perfil, criação, convites, descrição/MOTD, brasão, ranks, membros/liderança e exclusão integrados | Fluxos de persistência e upload em staging, capturas integradas |
| D10 Guerras | Pendente por decisão de Strack | Correção de autorização fora desta migração |
| D11–D14 Fórum | Índice, seção, tópico e editores integrados. Revisão corrigiu paginação, contraste de citações/código e controles de edição e movimentação | Gravações e autorização real em staging, captura integrada |
| E01–E10 Bazaar | Integrado em `369cfc5c`, com listagem, lance, criação, cancelamento e saldo. [Ficha](eclipse-bazaar-checkpoint.md) | Inspeção visual e staging de lances, criação e liquidação concorrente |
| F01/F13 Admin | Shell, login, dashboard e módulos integrados em `2e21f4f1`. [Ficha](eclipse-admin-shell-checkpoint.md) | Autenticação e operações reais em staging |
| F02–F05 Admin financeiro | Integrado em `641dd6d7`. [Ficha](eclipse-admin-financeiro-execucao.md) | Writes e permissões reais em staging |
| F06–F12 Admin conteúdo/ferramentas | Painéis de notícias, páginas e menus, tabelas com rolagem local, Mailer/Notepad, plugins/visitantes, itens/modificadores, logs/relatórios, changelog e verificação de versão. O dispatcher legado `tools.php` fica fora da adaptação por não ter links internos ou handlers no checkout | Revisão visual das telas com seus plugins e dados reais |
| F14 Operações técnicas | Classificadas como handlers de manutenção e diagnóstico. O iframe PHP Info recebeu dimensões responsivas | Rotinas de manutenção exigem seu próprio ambiente de teste |
| G01–G16 Conteúdo | Integrado em `d5396e08`. [Ficha](eclipse-conteudo-checkpoint.md) | Conteúdo editorial do banco, plugins, capturas integradas e writes em staging |

## Verificações locais

- Sintaxe de 82 arquivos PHP e 6 scripts JavaScript.
- Twig real da biblioteca, Conta, Comunidade, Conteúdo, Comércio e Guildas/Fórum.
- 14 cenários de recuperação com controllers e doubles.
- 27 casos Twig de Conteúdo e 15 fallbacks, 11 cenários de acesso de enquetes/bugtracker e variantes de cache de notícias.
- 19 verificações de catálogo/pedido, contratos de boxes e retorno em ambas as skins.
- 13 cenários Twig de Bazaar, incluindo formulários, visibilidade, valores e saldos. A frente validou também quatro cenários de controllers com banco simulado.
- Paginação do fórum com limites diferentes para tópicos e posts. Acesso de não moderador bloqueado antes de consulta de movimentação. Leitura de logs confinada à raiz configurada e renderização como texto.
- GET dos editores administrativos com doubles que rejeitam gravações, tokens financeiros e 42 verificações existentes de campanhas.
- Shell administrativo com login/dashboard Eclipse e legados e outro tema. Capturas e relatórios de 390/768/1024/1440px entregues pela frente do shell em `docs/evidencias/eclipse/admin-shell/`. O integrador inspecionou as capturas de dashboard de 390/1440px.

O navegador local do integrador está desabilitado nas configurações do Work. O preview estático do portal e Minha Conta foi gerado com dados sintéticos e o servidor restrito a localhost respondeu HTTP 200. A revisão visual completa do portal permanece pendente.

## Limites da entrega local

O branch principal continua como ponto de partida do plano. A consolidação foi feita na branch de integração para preservar a revisão antes de publicação. Não há evidência de deploy desta migração.

As fixtures exercitam os contratos indicados com dados sintéticos. Banco/configuração de staging, serviços de email/pagamento, extensões e conteúdo do banco continuam necessários para a aceitação dos fluxos mutáveis.
