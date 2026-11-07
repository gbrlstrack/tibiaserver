# Operação de pagamentos

## Estado atual

Em 2026-11-07, a apresentação da compra foi simplificada: os cartões destacam
quantidade original, selo do multiplicador da campanha (como ×2 ou ×1,5),
total em “Você recebe”, preço e botão Comprar. O selo e o total bonificado
aparecem somente em pacotes de coins com bônus; os dias VIP não são
multiplicados. A seção “Detalhes do pacote” foi removida dos cartões.
Os detalhes contratuais do pedido continuam acessíveis ao consultar o
histórico. Os ícones de coins ocupam uma área centralizada de 80 × 80 pixels;
os cartões usam espaçamentos uniformes e alinham preços e botões por linha.
Sem bônus ou restituição, a área de benefícios não é renderizada. Com
campanha, sua altura acompanha o conteúdo, sem reservar um espaço mínimo.
Campos de sessão, idempotência e revisão de oferta foram preservados.
Validação: verificações de interface Twig e prévia do catálogo no Chromium.
O catálogo possui abas Coins e VIP no topo, com troca por clique ou teclado.
As abas abrem a tela diretamente, sem título ou frase de introdução acima.
Coins abre por padrão; ao consultar um pedido VIP, a aba VIP fica selecionada.
Histórico e consulta do pedido ficam disponíveis abaixo das duas abas. Sem
JavaScript, os dois catálogos continuam acessíveis na página.

Em 2026-11-07, compras com campanha ativa eram recusadas com a mensagem
"A oferta mudou ou terminou" porque o Twig de produção conservava um
formulário compilado anterior às campanhas, sem o campo `offer_revision`.
A página de pagamentos agora habilita a verificação de atualização dos
templates antes de renderizar, inclusive pela entrada `donate`. A consulta
HTTPS pública confirmou 12 formulários com a revisão da oferta e a exibição
do bônus. A validação obrigatória da revisão foi preservada. O teste de
integração cobre o envio da revisão extraída do HTML, a criação do pedido com
bônus e a recusa de uma oferta antiga após mudança da campanha. A consulta
pública não criou pedido nem cobrança real.

Em 2026-10-26, os novos checkouts passaram a enviar nomes legiveis ao
Mercado Pago, como `100 Coins transferíveis — StrackOT` e
`30 dias de VIP — StrackOT`, com separador de milhares nos pacotes maiores.
A alteracao afeta apenas o titulo de novas preferencias; IDs, valores e
quantidades de entrega permanecem os mesmos. Preferencias ja criadas
conservam o titulo anterior. Validacao com transporte simulado para os
12 pacotes e 57 verificacoes do adapter passou, sem criar cobrancas reais.

Em 2026-10-26, a consulta de pedidos passou a usar explicitamente
`?subtopic=payments&order=...`: o formato anterior `?payments&order=...`
era interpretado como nome de pagina e retornava 404. Compras com checkout
pronto agora retornam HTTP 303 para a URL validada do provedor; consultar o
historico continua exibindo o pedido e o link de pagamento. Foram valificados
24 checks no banco isolado e HTTP 200 na consulta publica sem autenticacao.

Na mesma investigacao, a configuracao externa ja estava em `production`, com
vendas habilitadas. O pedido informado tinha checkout `uncertain` e uma unica
preferencia existente no Mercado Pago. A consulta GET autenticada confirmou
divergencia entre `receiver_id` configurado e o `collector_id` da preferencia,
que coincidia com a conta da credencial. A validacao de recebedor foi
preservada. Apos Strack reconhecer a conta, `receiver_id` foi corrigido para
`558858597` na configuracao privada externa. O arquivo foi substituido
atomicamente, com validacao de sintaxe, permissoes/ACL preservadas e backup
privado fora do webroot. Credenciais e configuracao privada nao foram
incluidas no Git.

A tentativa de recuperacao padrao recusou o pedido informado antes de gravar
alteracoes: ele pertence ao ambiente `test`, enquanto o runtime atual esta
em `production`. O pedido de teste foi preservado, sem converter ambiente
ou reutilizar seu checkout para vendas reais. Uma consulta GET ao provedor
validou um pedido de producao ja existente com checkout `ready`: recebedor,
referencia e URL de pagamento correspondiam ao registro local. Os timers
de worker e reconciliacao estavam ativos. Nenhuma cobranca foi criada,
nenhum pedido foi alterado e nenhum beneficio foi concedido nesta correcao.

Implementação local em 2026-10-07. Vendas desabilitadas por padrão. Strack
confirmou premium como VIP, bloqueio de compra para ilimitados, aprovação
tardia válida e tratamento manual de estornos/contestações/excedentes.
Em 2026-10-24, HTTPS e a simulacao Webhook foram validados em
`https://eclipsaot.duckdns.org`. A configuracao privada esta em ambiente `test`,
com checkout habilitado para homologacao. Isso nao habilita pagamentos reais.

Código do servidor e do site estão no repositório principal; o MyAAC está em
`crystalserver-myacc/`. A integração preservou a árvore antiga local em
`crystalserver-myacc-original/`. O clone de trabalho `build/payments-site`
continua apontando para `zimbadev/crystalserver-myacc` e não deve ser usado
para publicar. O destino correto do repositório principal é
`git@github.com:gbrlstrack/tibiaserver.git` (`origin`).

O patch consolidado do site integrado está em
`build/payments-artifacts/site-payments-monorepo.patch` para revisão. O bundle
antigo foi criado para o clone independente e não representa a integração no
repositório principal.

## Preparação de homologação

1. Usar banco, aplicação Mercado Pago, credenciais e contas de teste separados
   de produção. Pedidos também registram o ambiente; isso não substitui bancos
   separados. Nunca apontar os scripts de teste para produção.
2. Criar configuração fora do webroot/Git, com permissão restrita, a partir de
   `payments/config.example.php`. Definir `PAYMENT_CONFIG_FILE` no PHP/worker.
   Manter `sales_enabled=false` até validar servidor, workers e contrato.
3. Fazer backup transacional e ensaiar restauração. Confirmar engines InnoDB
   em accounts, coins_transactions e nas tabelas de pagamentos.
4. Aplicar explicitamente `php payments/bin/migrate.php --apply`. A migração é
   independente de DATABASE_VERSION=36; visitas ao site não a executam.
   Ela suporta repetição e retomada de DDL parcialmente concluído. Não aplicar
   SQL de versões isoladas sobre bancos existentes; usar o comando de migração.
5. Disponibilizar o servidor recompilado com os escritores seguros e o evento
   `PaymentAccountUpdates`. Validar coins/VIP no cliente real e em cada mundo
   antes de abrir checkout. O build de validação fica em `build/payments-test`.
6. Configurar aplicação Mercado Pago Checkout Pro via Preferences, recebedor,
   segredo Webhooks e URL HTTPS `/payments/webhook.php`. Guardar credenciais
   fora da conversa. Retornos apontam para a página `payments` do próprio site.
7. Homologar cartão e Pix com os recursos oficiais da aplicação. Testes internos
   com transport simulado não comprovam comunicação externa ou pagamento real.

## Workers e recuperação

### Configuracao inicial do PHP-FPM no servidor atual

Em 2026-10-24, o POST publico ao webhook retornou 503. A configuracao do pool
`www` nao definia `PAYMENT_CONFIG_FILE`, e `www-data` nao conseguia atravessar
`/home/tibiaserver` nem ler `payments.php` (permissoes 750 e 600). Uma consulta
somente de leitura confirmou a conexao MySQL e a ausencia da tabela
`myaac_payment_events`. O painel Mercado Pago mostrou 400; esse codigo ainda
nao foi correlacionado com um acesso no Nginx, portanto nao se pode atribui-lo
diretamente ao 503 observado.

Para preparar o runtime e aplicar a migracao necessaria:

```bash
sudo bash /home/tibiaserver/crystalserver/docs/setup-payments-runtime.sh
```

O script guarda backup privado de configuracao, ACLs e banco em
`/root/crystalserver-payments.*`. A copia SQL usa `mysqldump --single-transaction`
e preserva os triggers padrao; nao inclui rotinas e eventos agendados. A senha
passa por arquivo temporario privado, nunca pela linha de comando. Se o dump
falhar, a migracao nao e executada. Esse backup nao substitui o ensaio de
restauracao exigido antes de habilitar vendas.

Depois do backup, o script aplica `payments/bin/migrate.php --apply`, concede
ACL de travessia na home e leitura no arquivo somente para `www-data`, define
o caminho externo em `zz-crystal-payments.conf`, valida e recarrega PHP-FPM.
Testa um POST sem assinatura, que deve retornar 401. O script nao habilita
vendas, nao inicia workers e nao concede beneficios. A migracao DDL permanece
aplicada se etapas posteriores falharem; nao restaurar o banco automaticamente.

Se ainda houver erro no simulador, correlacionar a tentativa com os registros
do Nginx, conferir a assinatura `x-signature`, `x-request-id`, o parametro
`data.id` na URL e o segredo Webhooks da mesma aplicacao. Nunca desabilitar a
assinatura para fazer o simulador passar. Nao registrar credenciais ou o corpo
integral da notificacao em arquivos publicos.

Executar `php payments/bin/worker.php 50` continuamente sob supervisão, com
intervalo inicial de um segundo entre execuções e reinício após falha. Ajustar
lote/paralelismo conforme limites da API e medição da fila. O lease evita que
workers confirmem resultados de tentativas já substituídas; entrega permanece
idempotente mesmo quando processamento simultâneo acontece.

Para instalar os timers no servidor atual, executar:

```bash
sudo bash /home/tibiaserver/crystalserver/docs/setup-payments-workers.sh
```

O instalador cria servicos oneshot como `www-data`, com configuracao privada
externa, worker a cada segundo e reconciliacao a cada cinco segundos apos o
fim de cada execucao. O reconciliador processa ate 20 pedidos por ciclo e
persiste o cursor em `/var/lib/crystalserver-payments/reconcile-cursor`, com
lock exclusivo e gravacao atomica. Falhas transitorias repetem o segmento;
ao chegar ao fim, o cursor volta a zero. Um segmento com falha persistente
exige investigacao para nao impedir o avanco da varredura. Consultar
`journalctl -u crystal-payments-worker -u crystal-payments-reconcile`.

Os servicos oneshot desabilitam o limite de partidas do systemd com
`StartLimitIntervalSec=0`, pois execucoes frequentes e bem-sucedidas tambem
contam nesse limite. Se uma instalacao anterior apresentar `start-limit-hit`,
executar novamente o instalador atualizado: ele recarrega as unidades e limpa
o estado de falha antes de ativar os timers. O retry dos eventos continua
controlado pelo worker.

O primeiro pagamento aprovado de homologacao (pedido local 7) nao foi entregue
porque nao havia workers nem evento Webhook correspondente, e o adaptador
rejeitava `live_mode=true` em pedidos `test`. A API autenticada confirmou a
tag `test_user` do vendedor. Apos corrigir essa classificacao com validacao
da conta autenticada, a reconciliacao do pedido registrou aprovado/entregue,
100 coins transferiveis, saldo 0 -> 100 e uma unica entrega. A instalacao
dos timers ainda depende da execucao com sudo por Strack. A notificacao real
desse pagamento nao foi observada no banco; a reconciliacao cobre a ausencia,
mas a configuracao do Webhook da conta/aplicacao de teste precisa ser revisada.

Executar `php payments/bin/reconcile.php 100 0` periodicamente. O argumento 1
limita páginas de pedidos por execução; o argumento 2 é o cursor de pedidos.
Persistir `next_id` retornado quando `complete=false`; reiniciar em zero após
`complete=true`. A reconciliação também visita pedidos já entregues para
detectar alterações financeiras posteriores. Cada pedido conserva seu cursor
de tentativas de pagamento no banco, permitindo avançar além de 500 tentativas
entre execuções limitadas. Falha em um pagamento não bloqueia os demais.

Timeout na criação de preferência não autoriza uma segunda criação. Recuperar
a preferência existente por referência. Ausência ou multiplicidade mantém
checkout em revisão; uma aprovação válida posterior ainda pode conceder o
benefício. Nunca editar saldo ou conceder dias manualmente para "destravar"
uma entrega antes de consultar os registros duráveis do pedido.

Revisar eventos `manual_review`, idade de eventos pendentes, tentativas,
`last_error`, pedidos com `review_reason`, pagamentos excedentes e atraso do
cursor de cada mundo. Logs guardam códigos sanitizados, sem tokens/payloads.
Para suporte, usar `public_id` do pedido e consultar status financeiro e entrega
separadamente. Nenhum estorno retira benefício ou aplica banimento automático
na integração nova.

A busca do provedor impõe limite de offset. O código audita o caso acima de
10.000, sem afirmar cobertura ilimitada. Volume e limites precisam ser medidos
antes de produção. A ordenação e paginação usadas seguem a
[referência oficial de busca de pagamentos](https://www.mercadopago.com.br/developers/pt/reference/online-payments/subscriptions/search-payments/get).

## Ativação, desligamento e rollback

Habilitar produção somente depois dos checkpoints CP3/CP4. Qualquer compra real
de validação precisa de valor, conta e finalidade combinados com Strack.
Desabilitar `sales_enabled` interrompe novas vendas, preservando consulta,
webhooks e processamento de pedidos já iniciados.

Antes de substituir o legado PagSeguro, inventariar cobranças pendentes e
encerrar novos checkouts legados de forma controlada. Seu callback antigo não
foi reescrito e mantém entrega/histórico separados e regras próprias de
estorno. Não deixá-lo ativo indiscriminadamente junto da nova integração nem
interromper notificações de compras existentes sem plano de resolução.

Em 2026-10-24, o formulario legado de `?donate` ainda enviava o botao Finalizar
para `?pagsegurodonate`, exibindo erro de autorizacao do PagSeguro. A entrada
`donate` passou a carregar o catalogo atual de payments; a acao `final`
continua mostrando o retorno legado. O endpoint de criacao `pagsegurodonate`
agora apresenta um link para escolher novamente o pacote no fluxo atual, sem
reaproveitar os campos do POST antigo ou criar cobranca. O callback
`payments/donate.php` permanece disponivel para notificacoes de cobrancas
existentes. A flag `sales_enabled` continua controlando o novo checkout.

Rollback preserva pedidos, pagamentos, entregas, eventos e outbox. Não apagar
tabelas, restaurar backup antigo sobre pagamentos novos ou reinstalar binário
com escritores de saldo/premium inseguros enquanto entregas continuam. Em
falha, parar novas vendas e reparar para a frente; manter pedidos recuperáveis.

## Validações ainda necessárias

- Navegador real, cliente do jogo, múltiplas sessões/mundos e login/logout/restart.
- Medição dos 5 segundos de entrega e 5 segundos adicionais online sob carga.
  O refresh atual faz consultas por jogador a cada dois segundos.
- Homologação Mercado Pago/HTTPS, supervisão/alertas reais e ensaio de deploy.
- Fluxos completos do bazaar e recuperação de falhas de persistência de ofertas
  do Market. A correção do saldo não torna oferta e escrow uma única transação.
- Produtos comuns da Store ainda têm a sequência anterior de concessão antes
  de débito; validar falhas entre objetos do jogo e persistência. Premium da
  Store e transferência de coins usam a nova operação transacional.
- Backup/restauração representativos de produção e revisão das permissões para
  integrar os commits do site original.
