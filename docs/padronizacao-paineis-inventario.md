# Inventário e referência dos painéis laterais

Data: 2026-10-27. Solicitante: Strack. Fase 0 do plano
`docs/plan/padronizacao-paineis-site.md`.

## Configuração observada

O site público `https://strackot.com.br/` usa o template `tibiacom`, confirmado
pelas folhas e assets da resposta HTTP. `config.php` seleciona esse template e
impede a troca pelo visitante. `system/template.php` carrega o `config.ini` do
template (com cache próprio) e aplica suas opções à configuração.

A ordem configurada é `rank,discord,serversave,donate,searchchar,rashid,poll`.
Na home e em highscores, seis painéis apareceram, nessa ordem; enquete ausente.
`boxes/poll.php` só consulta e apresenta enquete em `PAGE === 'news'` e quando
existe registro em `z_polls` com `end > time()`, escolhendo o primeiro por término.
A ausência foi constatada no fluxo público; não houve consulta direta concluída
ao banco nesta etapa. Nenhum opcional (`highscores`, `newcomer`, `premium`,
`gallery`, `networks`) aparece na configuração ou nas capturas.

Os painéis iniciais não condicionam seu conteúdo à sessão autenticada. A
comparação visitante/autenticado foi limitada à inspeção das condições PHP;
não foi criada conta ou sessão de usuário para esta entrega.

## Referência visual e dimensões

O centro apresenta título verde ornamentado, corpo claro de pergaminho,
moldura cinza e texto marrom. A lateral inicial usa moldura escura, títulos
bege e botões cinza. A referência escolhida segue o centro: cabeçalho verde,
assets existentes em `images/content/`, corpo `#fff2db`, texto `#5a2800`,
altura natural, controles legíveis e espaçamento uniforme.

A coluna tem 180 px. A moldura e seus cantos devem caber nessa largura total;
o preenchimento deve deixar campo, botão, imagem e texto dentro da coluna.
O centro possui altura mínima própria que não deve ser copiada para a lateral.

| Viewport | Scroll horizontal total | X da lateral | Largura lateral | Y lateral |
| --- | --- | --- | --- | --- |
| 1440 × 1000 | 1440 px | 1165 px | 180 px | 160 px |
| 1024 × 1000 | 1024 px | 829 px | 180 px | 160 px |
| 390 × 1000 | 1000 px | 805 px | 180 px | 160 px |

Esses valores foram iguais na home e em highscores. No móvel, o site já exige
rolagem horizontal de 1000 px; a migração deve preservar esse limite sem criar
transbordamento adicional. A altura inicial da lateral é 1050 px.

Os nomes e vocações do ranking já aparecem cortados. As imagens externas de
outfit, criatura e boss podem falhar; no baseline há imagens ausentes na área
acima dos painéis e no ranking. A migração deve manter conteúdo textual e a
geometria utilizáveis mesmo nessas falhas, sem alterar a área da criatura/boss.

## Evidências anteriores à implementação

Capturas completas em Chromium headless, com viewport informado no nome:

- [Home 1440](evidencias/paineis-20261027/antes-home-1440.png)
- [Home 1024](evidencias/paineis-20261027/antes-home-1024.png)
- [Home 390](evidencias/paineis-20261027/antes-home-390.png)
- [Highscores 1440](evidencias/paineis-20261027/antes-highscores-1440.png)
- [Highscores 1024](evidencias/paineis-20261027/antes-highscores-1024.png)
- [Highscores 390](evidencias/paineis-20261027/antes-highscores-390.png)

O navegador registrou erros JavaScript preexistentes:
`Cannot read properties of null (reading 'lastIndexOf')` e, intermitentemente,
`FB_ForceReload is not defined`. Portanto, a revisão deve diferenciar esses
erros das eventuais regressões dos painéis.

Playwright, Node e Chromium foram provisionados apenas em `/tmp`, assim como
as bibliotecas ausentes extraídas de pacotes Ubuntu; nenhum pacote foi
instalado no sistema. HTML e métricas brutas ficaram em `/tmp`, fora do Git,
para evitar versionar tokens, sessões ou conteúdo variável desnecessário.
