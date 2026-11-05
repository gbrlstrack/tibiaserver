# Identidade do servidor: StrackOT

## Logo em pixel art — 2026-11-05

O cabeçalho do template `tibiacom` usa agora
`images/header/strackot-logo-pixelart.png`, copiado de
`pixelart-transparentes/strackot-logo.png` do pacote `strackot-site-assets`
fornecido por Strack. A imagem completa tem 1254 × 1254 pixels e fundo
transparente. `object-fit: contain` preserva sua proporção dentro do espaço
de 196 × 158 pixels do cabeçalho. O link para notícias e o texto alternativo
com o nome configurado permanecem no elemento da logo.

A referência a `basic.css` inclui uma versão para atualizar o CSS em cache.
Esta alteração foi preparada na cópia local do repositório; sua publicação
em `/home/tibiaserver/crystalserver` ainda depende da implantação no servidor.

## Histórico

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


## Revisão complementar em 2026-10-28

A revisão dos arquivos versionados encontrou referências públicas restantes
no quadro de boas-vindas do mapa, na identificação do executável, em mensagens
de inicialização/compilação e no exemplo de configuração Docker.

- O quadro do jogo consulta `serverName` e `url` da configuração ao ser usado.
  As mensagens de boas-vindas, doação e suporte apontam para o site do servidor;
  a doação usa `/?payments`.
- `SOFTWARE_NAME`, a mensagem de falha de inicialização e os textos dos scripts
  de operação/instalação usam StrackOT. Os nomes dos binários, diretórios,
  classes e alvos CMake continuam compatíveis com a infraestrutura existente.
- `config.lua.dist` e o `config.lua` local ignorado pelo Git usam
  `https://strackot.com.br/` no campo `url`. O nome e a mensagem de boas-vindas
  já estavam corretos.
- `docker/.env.dist` define `SERVER_NAME=StrackOT`; o exemplo multiworld antigo
  também passou a usar StrackOT. Os títulos dos READMEs identificam esta
  instalação e conservam a atribuição ao projeto original.
- O banco confirmou o mundo 1 como StrackOT, mas `status_server` ainda continha
  o nome do motor. O site agora usa `getName()` em vez de `getServer()` ao
  atualizar esse campo. A linha foi corrigida em transação, com backup em
  `/tmp/strackot-status-branding-before-20261028150336.json`, e conferida após
  a gravação. O cache em memória do site pode durar até 120 segundos.

Foram preservados créditos/licenças, links do projeto original, identificadores
técnicos e registros históricos da documentação. Os arquivos preexistentes
não versionados `crystalserver-myacc-original/` e `crystalserver.problematico`
não fazem parte desta revisão da instalação ativa.

Validação: sintaxe Bash; leitura das configurações com LuaJIT; execução simulada
do quadro verificando mensagens, endereço de doação, item inválido e releitura
da configuração; compilação de uma unidade mínima C++ com a identificação
StrackOT; lint PHP e execução simulada da atualização de status; conferência
do nome, MOTD e cache no banco; `git diff --check`. A busca textual classificou
as referências restantes como créditos, links do projeto original,
identificadores técnicos ou documentação histórica. A busca nos mapas OTBM
não encontrou as variantes antigas pesquisadas.

Esta revisão não recompilou o executável completo nem reiniciou o jogo.
As alterações C++ dependem de recompilação e execução da nova versão;
as configurações e os scripts Lua serão aplicados na próxima carga apropriada.
