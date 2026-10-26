# Identidade do servidor: StrackOT

Alteração solicitada por Strack em 2026-10-26 para adotar StrackOT no site
e nas referências ao nome do servidor.

## Fontes atualizadas

- `config.lua` local: `serverName = "StrackOT"` e
  `serverMotd = "Bem-vindo ao StrackOT!"`. O arquivo contém configuração
  privada, é ignorado pelo Git e teve backup local com permissão 600.
  `config.lua.dist` registra os mesmos valores para futuras configurações.
- Mundo 1 em `worlds`: nome e mensagem atualizados em transação, com backup
  prévio das linhas afetadas. Os registros `status_server` e `status_motd`
  de `myaac_config` também foram atualizados. O `schema.sql` e o exemplo de
  configuração multiworld acompanham a nova identidade.
- Títulos das páginas, mensagens de conta, e-mails, regras e listagens de
  mundos usam o nome da configuração ou do banco. O template de logout foi
  corrigido para consultar `config.lua.serverName`.
- O painel administrativo e o rodapé passaram a usar o nome configurado.
  O rodapé tinha `Crystal Server` embutido em Base64; agora a atribuição ao
  MyAAC é legível e o nome do servidor é escapado antes da exibição.
- A referência fixa a `Global Nova Era` nas regras foi substituída pelo nome
  configurado.
- O cabeçalho usa um logo SVG local com o texto StrackOT. O logo tem as mesmas
  dimensões do espaço anterior e texto alternativo com o nome configurado.
  A sobreposição gráfica antiga foi retirada do cabeçalho.
- Novas preferências Mercado Pago recebem nomes como
  `100 Coins transferíveis — StrackOT` e `30 dias de VIP — StrackOT`.
  Preferências já criadas conservam o título enviado anteriormente.

## Implantação e cache

O cache Twig usa agora `system/cache/twig-strackot/`, criado pelo próprio
PHP-FPM. Isso recompila os templates com a identidade atual sem depender de
remover os arquivos antigos, que pertencem a outro usuário. A tentativa de
limpeza por sudo não executou porque exigia senha. A nova pasta foi validada
pelas respostas HTTP normais das páginas de produção. O cache antigo pode
ser removido em manutenção posterior; não contém a configuração efetiva.

A alteração não exige migração das tabelas de pagamentos. A configuração
do jogo será lida na próxima inicialização/releitura apropriada; esta ação
não iniciou nem reiniciou o servidor do jogo.

URLs de infraestrutura continuam usando o domínio atualmente configurado.
Diretórios, banco, namespaces PHP, classes e referências ao software upstream
mantêm seus identificadores técnicos. A menção ao upstream em uma notícia
era um link de projeto, e não o nome público do servidor.

## Validação

- Lint dos arquivos PHP alterados e `git diff --check` passaram.
- As 57 verificações puras do adapter de pagamentos passaram.
- Os 12 pacotes foram exercitados com transporte simulado e enviaram
  StrackOT no título, sem criar cobranças reais.
- O novo SVG foi validado como XML e servido pela URL pública.
- Páginas públicas foram consultadas por GET para verificar HTTP 200,
  StrackOT no título e ausência de `Crystal Server`, `Global Nova Era` e
  `Eclipsa OT` no HTML: regras, pagamentos, online e páginas complementares
  de notícias, informações, equipe, cadastro, conta, guildas, downloads,
  mortes e bazaar.
- Nome e mensagem do mundo foram conferidos no banco após a alteração.

Não foram modificados pedidos, entregas, personagens, saldos ou credenciais.
