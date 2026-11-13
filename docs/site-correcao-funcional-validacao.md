# Correção funcional do site — execução e validação

Execução iniciada em 13/11/2026, a pedido de Strack. Plano:
[site-correcao-funcional.md](plan/site-correcao-funcional.md).

## Preparação e evidências

- Checkout inicialmente limpo, revisão inicial `8e99bbbb`.
- Reproduzidos HTTP 500 em `/clientcreateaccount.php` e HTTP 200 no catálogo
  com campo de busca oculto e sem `.ec-content-creature-grid` no HTML.
- Confirmado cache compilado de `library/library.html.twig` de 26/10/2026,
  anterior ao ramo Eclipse do fonte. O Twig em produção não faz auto reload.
- Template do bazar contém três zeros literais e “Em breve”. As tabelas
  `player_mounts`, `player_outfits`, `player_items` e `player_depotitems`
  representam dados salvos atuais; `myaac_charbazaar` não registra snapshot
  desses dados. Títulos dependem do KV do servidor e regras de validade;
  não se pode deduzir contagem confiável de uma coluna simples.
- ZIP do client distribuído, versão 0.2.11: `init.lua` usa o cadastro do site
  (`Services.accountRegistration`); `Services.createAccount` para o endpoint
  legado está comentado. Não foi necessário alterar ou republicar o client.
- Testes de escrita usam MariaDB isolado em `/tmp/crystal-payments-test/`,
  sem porta de rede. O teste de cadastro cria um banco aleatório
  `site_functional_test_*`, importa `schema.sql`, adiciona campos auxiliares
  MyAAC e o remove em `finally`. Não inicializa a conexão de produção.
- Retorno de código: reverter exclusivamente o commit da frente afetada.
  Templates recompilados devem ser invalidados de forma direcionada após
  eventual retorno. Os dados sintéticos não são criados no site real.

## Frente A — Cadastro pelo client

- Removido erro de sintaxe. Endpoint reduzido a bootstrap, entrada JSON e
  resposta JSON; lógica extraída para `system/libs/ClientAccountCreation.php`
  para teste com as classes reais POT e CreateCharacter.
- Requisições inválidas, campos ausentes e ações desconhecidas produzem erro
  JSON. A opção `client_account_creation_enabled` passa a ser respeitada.
- Email, senha, nome, sexo, vocação e cidade são validados antes da gravação.
  Com várias vocações, o protocolo legado precisa fornecer `Vocation` com a
  chave numérica configurada; sem seleção retorna erro e não cria conta vazia.
  Com um único sample, a seleção é automática, preservando esse contrato.
- Conta, personagem, equipamento e logs são criados em uma transação. Erros
  restauram o buffer de saída e fazem rollback. Removida a consulta externa
  de geolocalização durante a transação e o log de respostas com senhas.
- Teste: `php tests/integration/site-client-account.php` aprovado. Exercita
  status, sugestões, validações, cadastro real via POT, hash/salt, vínculo e
  vocação do personagem, duplicidade de email/nome, seleção única/múltipla,
  serviço desabilitado e falha forçada por trigger ao copiar equipamento.
  Essa falha não deixa conta, personagem ou logs parciais.
- Lint dos arquivos PHP alterados aprovado. Envio real de email e integração
  do endpoint legado com um executável que o utilize não foram exercitados.

## Frente B — Criaturas

- Diagnóstico confirmado pelo caminho calculado pelo próprio Twig: fonte de
  11/11/2026 e compilado de 26/10/2026 para o mesmo catálogo.
- A tentativa de invalidar o arquivo pelo usuário web via sudo não foi
  executada: o ambiente exige senha. Nenhum cache foi apagado por essa tentativa.
- A página agora clona o ambiente Twig e ativa auto reload apenas nas
  renderizações de criaturas. O servidor web recompilou o catálogo ao servir
  a primeira consulta; não foi necessário apagar caches compartilhados.
- `tools/refresh-twig-template.php` permite inspecionar os caminhos reais sem
  banco. A opção `--apply` faz backup privado em `/tmp` e invalida somente os
  templates nomeados; exige execução por usuário com permissão no cache.
  Após publicação ou retorno de um template, usar essa ferramenta como seu
  proprietário, ou o auto reload localizado nas páginas que o habilitam.
- `tests/integration/site-creatures.cjs` aprovado no site servido em 1280 e
  390 px: 553 criaturas, busca com resultado, nenhum resultado, limpar busca,
  foco por teclado, imagens, link de detalhes e ausência de erros JavaScript
  ou overflow horizontal. Nenhuma conta ou dado de jogo foi alterado.

## Frente C — Bazar

- `BazaarSummary.php` consulta montarias/outfits salvos e agrupa itens de
  equipamento/mochila e depot, com quatro consultas de dados, sem consulta
  por item. Saída limitada a 250 tipos por local, com aviso de truncamento.
- A tabela mostra itens ou pilhas, sem confundir o subtipo persistido
  (quantidade, cargas ou tipo de fluido) com a quantidade de objetos.
  Inbox/recompensas e atributos individuais ficam explicitamente fora do resumo.
- Zero só aparece após consulta que confirma coleção vazia. Fonte ausente
  aparece como indisponível. Títulos continuam indisponíveis: falta integrar
  KV, regras de validade e definições do servidor; nenhuma contagem foi inventada.
- Leilão encerrado/cancelado ou rota histórica não consulta as coleções/itens
  atuais como se fossem históricos. Informa a ausência de snapshot; outros
  dados legados do personagem são identificados como atuais. Implementar um
  retrato completo no momento do leilão exigirá uma evolução própria de schema
  e captura; não há como reconstruir retroativamente snapshots inexistentes.
- Durante a revisão foram corrigidos três erros adjacentes de exibição:
  incremento de blessings que se anulava, expansão de charm não selecionada
  na consulta e runas marcadas disponíveis pela comparação de texto com número.
  As 25 runas agora seguem `UnlockedRunesBit` e `charmRune_t`; runas em uso
  são a contagem dos bits de `UsedRunesBit`, não pontos de charm disponíveis.
- Auto reload localizado também aplicado ao template de detalhes, evitando
  servir o layout compilado antigo após essa correção.
- `php tests/integration/site-bazaar.php`: aprovado com consultas reais em
  banco descartável, isolamento de personagens, grupos de itens, coleções
  vazias/ausentes, histórico sem consultas atuais, limite de saída, bits de
  runas e renderização Twig real com escape de nomes.
- Inspeção somente de schema confirmou em produção todas as colunas usadas.
  Existem zero leilões no banco real; detalhes foram validados com fixtures,
  sem criar leilões fictícios no site.

## Frente D — Recuperação e autenticação

- Corrigido o nome do campo de confirmação (`passor2`) no formulário Eclipse
  e no formulário legado de recovery key. Ambos enviavam duas vezes `passor`.
- Recuperação por chave e por código agora rejeita confirmação ausente ou
  diferente no servidor, mesmo sem JavaScript, antes de alterar a conta.
- Preservado o nome da conta na recuperação por chave: `getAccount()` a carrega
  por ID sem o campo `name`; salvar sem repô-lo poderia apagar esse identificador.
- O botão Entrar após recuperação usa email/nome/número conforme a configuração
  efetiva de login, em vez de sempre usar o ID numérico da conta.
- O teste de cadastro foi ampliado com controllers reais: chave incorreta,
  código incorreto, confirmação ausente/diferente, preservação do nome, nova
  senha/email, identidade do botão Entrar, rejeição da senha antiga, login com
  a nova senha e restauração da sessão. Tudo em banco sintético, sem envio de email.
- Auto reload localizado na recuperação atualiza o formulário servido sem
  apagar o cache compartilhado. Logout, redirecionamento HTTP completo e
  entrega real dos emails continuam fora desses testes CLI.

## Ajuste de layout da recovery key — 13/11/2026

- A pedido de Strack, padronizados os retornos de geração de chave e de
  solicitação de nova chave, que ainda utilizavam `success.html.twig` legado
  ou mensagens soltas. Agora usam painel, alertas e botões Eclipse compartilhados.
- Formulários preservam rotas e nomes dos campos. Erros usam os alertas da
  área de conta; a exibição inicial, o sucesso, a falha de email e o estado
  indisponível seguem o mesmo padrão visual.
- A chave gerada aparece em bloco selecionável, com quebra de texto em celular.
  A mensagem distingue chave gerada com falha no envio de email de falha na
  substituição da chave. Não foram alteradas as regras de geração ou cobrança.
- Twig atualizado apenas nessas renderizações, e versão dos assets de conta
  alterada para `20261113-recovery-key` para atualizar o CSS no navegador.
- Lint aprovado nos dois controllers e no template PHP principal.
- Renderização dos controllers com conta e chave fictícias: formulário inicial,
  chave gerada, falha de envio, senha incorreta, formulário de substituição,
  substituição bem-sucedida, substituição com falha e solicitação indisponível.
  Conferidos nomes dos campos e preservação da chave quando o envio falha.
- Oito estados conferidos em Chromium a 1280 e 390 px e capturas de sucesso
  inspecionadas visualmente: painéis/botões compartilhados, sem layout legado,
  overflow horizontal ou exceções JavaScript. Nenhuma chave real foi gerada,
  substituída ou capturada, e nenhum email foi enviado nessa validação visual.

## Confirmação de criação de leilão — etapa 5 — 13/11/2026

- URL relatada por Strack: `?subtopic=createcharacterauction&step=5`.
  Sem sessão, respondeu HTTP 200 com login. A falha de confirmação dependia
  de sessão e POST; não foram usados personagens reais para reproduzi-la.
- Inspeção somente de schema/configuração identificou `bazaar_accountid=1`,
  mas a conta 1 não existia. A confirmação transferia o personagem para esse
  ID e não tratava exceções de transação. Reproduzido com banco descartável.
- Criada a conta técnica comum `myaac_bazaar_escrow`, ID 8, tipo 1, sem email,
  sem privilégios e com senha aleatória não divulgada. O override local
  `bazaar_accountid=8` foi aplicado em `config.local.php`, arquivo ignorado
  pelo Git. Não foram movidos personagens existentes nem alterados coins.
  Backup privado anterior: `/tmp/strack-bazaar-config-flZRDS`.
- A confirmação verifica a existência da conta de custódia e trata falhas
  com rollback e mensagem Eclipse. Sucesso só é indicado após commit.
  O saldo exatamente igual à taxa de criação passa a ser aceito.
- Rejeitados preço/duração/ID fracionários ou fora dos limites e personagem
  inexistente sem warnings. Mantida a verificação de proprietário sob lock.
- Removido do Eclipse o CSS legado que alterava todos os formulários;
  auto reload localizado garante os templates atuais nas etapas do wizard.
- `php tests/integration/site-auction-create.php`: aprovado com o controller
  real, schema real do servidor e tabela de leilões sintética. Cobre GET sem
  POST, entrada inválida, personagem alheio/inexistente, custódia ausente,
  transferência forçada a falhar, rollback de taxa/ledger/leilão/personagem,
  saldo insuficiente, saldo exato, sucesso e confirmação repetida sem cobrança
  ou leilão duplicado. Cada execução remove seu banco em `finally`.
- `php tests/integration/eclipse-bazaar.php`: regressão dos templates aprovada.
- Estados de acesso direto, falha, saldo insuficiente e sucesso conferidos em
  Chromium a 1280 e 390 px: painel/alerta/botão Eclipse, sem markup legado,
  overflow horizontal ou exceções JavaScript. Lint PHP e diff check aprovados.
- URL pública voltou a ser consultada: HTTP 200, sem o override global de
  estilos. Confirmada a existência da custódia configurada. Nenhum leilão
  real foi criado para testar a confirmação.
- Em outro ambiente, `bazaar_accountid` deve apontar para uma conta de custódia
  existente, de uso técnico. Não copiar o ID 8 sem conferir a base de destino.
  A conta técnica pode passar a custodiar personagens reais após o uso do
  bazar; não a excluir ou restaurar o override antigo sem verificar leilões.

## Frente E — Regressão de pagamentos e liquidação

- `payments/tests/service.php`: aprovado no MariaDB sintético. Cobre catálogo,
  autorização, idempotência, confirmação pendente/aprovada, entrega, ledger,
  reembolso, VIP, rollback e concorrência de entrega/gasto.
- `payments/tests/page.php`: 24 verificações aprovadas, incluindo sessão exigida,
  preço/benefício definidos no servidor, CSRF, pedido alheio, duplo envio,
  retorno forjado sem crédito, checkout pronto/incerto e escape do HTML.
- A primeira execução de `page.php` falhou por um teste desatualizado que
  contava a palavra `disabled` dentro do CSS junto com os atributos HTML.
  Corrigido para contar os botões desabilitados dos formulários via DOM/XPath;
  não houve mudança na lógica de compras para resolver esse teste.
- `payments/tests/bazaar-writers.php`: aprovado, dois workers sintéticos
  concorrentes liquidam venda/reembolso uma única vez e transferem o vencedor.
- Nenhum provedor foi acionado, nenhuma cobrança real foi feita e não foram
  usados saldos reais. Criação e lance completos via HTTP e retorno real do
  provedor ainda não foram exercitados nesta execução.

## Conferência final do site servido

- As alterações estão no checkout servido pelo nginx em
  `/var/www/crystalserver-myacc`; esse caminho aponta para este repositório.
  Não houve push nem deploy para outro host.
- Lint completo: **1.651 arquivos PHP, zero erros**. As alterações posteriores
  de recuperação e do teste de pagamentos também passaram por lint direcionado.
- 33 rotas públicas válidas responderam HTTP 200; 623 recursos locais
  responderam HTTP 200. A sonda adicional `?downloadclient&step=...` deu 404
  por usar formato de rota incorreto; a rota correta
  `?subtopic=downloadclient&step=downloadagreement` foi conferida e respondeu 200.
- Endpoint legado: entrada vazia retorna erro JSON com HTTP 200; consulta
  `getaccountcreationstatus` retorna mundo StrackOT e formato JSON válido.
- Download mantém o redirecionamento 302 para o instalador publicado; o
  instalador já havia respondido 200 na auditoria inicial.
- Oito páginas conferidas novamente em navegador: notícias, cadastro,
  recuperação, criaturas, ranking, calendário, pagamentos e personagem.
  Sem exceções JavaScript, imagens quebradas ou overflow horizontal em
  1280/390 px; busca de criaturas visível e filtrando as 553 entradas.
- Nenhum leilão ou conta fictícia foi criado em produção para validar detalhes.
  Não foi declarada análise dos logs privados do nginx/PHP-FPM.

## Commits das ações

- `1b89e07c`: cadastro legado, transação e testes reais em banco sintético.
- `0cdb4b72`: atualização localizada do catálogo e busca de criaturas.
- `728cf7ec`: coleções, itens e correções de dados exibidos no bazar.
- `6e11539d`: confirmação de senha e identidade na recuperação.
- `a82128f6`: regressão de pagamentos contando botões pelo DOM.

## Pendências explícitas

- Títulos e snapshots de coleções/itens históricos exigem suporte adicional.
  A interface informa indisponibilidade; o resumo atual de equipamento,
  mochila e depot está implementado e testado.
- Cadastro pelo site, logout e redirecionamentos HTTP completos não foram
  exercitados de ponta a ponta nesta execução. Login e restauração da sessão
  foram exercitados com os controllers reais em banco descartável.
- Recuperação por chave foi testada com alteração de senha/email; confirmação
  inválida e código inválido também foram testados. Entrega real de email e
  ciclo completo por código recebido em uma caixa postal continuam pendentes.
- Pagamentos foram testados por serviços/controllers e respostas sintéticas,
  sem cobranças. O ciclo com provedor externo e criação/lance de leilão por
  HTTP em ambiente isolado continuam pendentes.
- Por essas limitações, as fases 2 e 3 do plano não são marcadas como
  finalizadas, mesmo com as correções A/B/C aplicadas e verificadas.
