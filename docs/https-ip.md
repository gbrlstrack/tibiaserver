# HTTPS no IP do servidor

O site usa Nginx no Ubuntu e atende em `45.146.81.173`. O arquivo ativo
`/etc/nginx/sites-enabled/crystalserver` aponta para
`/etc/nginx/sites-available/crystalserver`; o webroot configurado e
`/var/www/crystalserver-myacc`. A configuracao privada de payments fica em
`/home/tibiaserver/payments.php` e nao deve ser versionada.

## Aplicacao

O script precisa ser executado no servidor por um administrador:

```bash
sudo bash /home/tibiaserver/crystalserver/docs/setup-https-ip.sh
```

Ele instala Certbot pelo Snap, aceita os termos da Let's Encrypt e registra
a conta ACME sem e-mail. Usa validacao HTTP na porta 80, primeiro no ambiente
de testes e depois em producao, sem interromper o Nginx. O certificado
publicamente confiavel para IP tem validade de seis dias.

O script guarda copias privadas do Nginx e de payments em
`/root/crystalserver-https.*`, habilita TLS 1.2/1.3 na porta 443 e redireciona
HTTP para HTTPS, mantendo a rota ACME acessivel por HTTP. Se UFW estiver ativo,
adiciona a permissao de entrada TCP/443, sem habilitar o firewall.
Firewalls externos do provedor tambem precisam permitir TCP/80 e TCP/443.

A renovacao usa `snap.certbot.renew.timer` e um deploy hook que valida e
recarrega Nginx. O script testa a confianca do certificado com curl, testa a
renovacao com `--dry-run --run-deploy-hooks` e so depois atualiza
`public_base_url` para `https://45.146.81.173`. Nenhuma credencial, ambiente de
payments ou flag de vendas e alterada.

Em caso de falha, o script tenta restaurar Nginx e payments do backup. A
instalacao do Certbot, certificados emitidos, timer, hook e eventual regra de
firewall permanecem. Se ja existir uma configuracao TLS/ACME no site, o script
interrompe antes de altera-la; nao e um instalador para executar repetidamente.

## Conferencia posterior

```bash
curl --noproxy '*' -I https://45.146.81.173/
sudo systemctl status snap.certbot.renew.timer
sudo /snap/bin/certbot certificates
```

Confirmar tambem o acesso HTTPS a partir de uma conexao externa e os links,
login e checkout no navegador. Configurar as URLs de retorno e webhook no
Mercado Pago antes de habilitar vendas.

## Migracao para dominio

Apontar o DNS para o servidor, emitir um certificado para o dominio, ajustar
Nginx e `public_base_url` e atualizar as URLs cadastradas no Mercado Pago.
Manter as URLs antigas acessiveis enquanto houver integracoes em uso.

### Dominio strackot.com.br

Em 2026-10-26, o registro A de `strackot.com.br` apontava para
`45.146.81.173`. O HTTP retornava 308 para o HTTPS do IP, e o HTTPS do
dominio falhava por incompatibilidade do nome no certificado. O Nginx ainda
nao tinha um virtual host para o dominio novo.

Para cadastrar o dominio, executar no terminal da VPS:

```bash
sudo bash /home/tibiaserver/crystalserver/docs/setup-https-domain.sh strackot.com.br
```

O script agora aceita um dominio como argumento. Para `strackot.com.br`,
cria o virtual host `crystalserver-strackot.com.br`, solicita certificado
proprio e redireciona HTTP para `https://strackot.com.br`, conservando o
dominio na barra. Os virtual hosts do IP e do DuckDNS continuam disponiveis.
O MyAAC monta seus links com o hostname da requisicao; nao exige uma URL
fixa adicional para a navegacao.

Depois das validacoes HTTPS e renovacao, o script atualiza `public_base_url`
da configuracao privada de pagamentos para `https://strackot.com.br`.
Preferencias antigas conservam as URLs enviadas ao provedor. Novas
preferencias usam o dominio novo para retorno e webhook. Atualizar tambem
a URL de Webhooks no painel Mercado Pago para:

```text
https://strackot.com.br/payments/webhook.php
```

O comando precisa de sudo e nao foi executado nesta preparacao. Nao cadastrar
`www.strackot.com.br` no certificado sem antes apontar e validar seu DNS;
este comando configura apenas `strackot.com.br`.

Na primeira tentativa, o certificado foi emitido com validade ate 2027-01-24,
mas o teste HTTPS imediato recebeu um certificado sem o dominio. O script
desativou o novo virtual host e restaurou payments; o certificado emitido
permanece instalado. Backup relatado por Strack:
`/root/crystalserver-domain.fdgKGfoG`.

O reload do servico sinaliza o processo master; aplicar a configuracao e
iniciar novos workers ocorre depois. A verificacao imediata podia correr
antes da troca, uma causa compativel com o relato. Isso nao foi confirmado
pelos logs privilegiados da tentativa. A sequencia de reload e descrita na
[documentacao do Nginx](https://nginx.org/en/docs/control.html#reconfiguration).
O script agora aguarda ate 15 tentativas HTTPS com validacao de nome e
confianca, reutiliza certificado existente valido e coleta logs privados em
caso de falha persistente. A reexecucao usa o mesmo comando acima; nao apagar
o certificado nem usar `curl -k`. A conclusao da instalacao continua pendente
da reexecucao com sudo e das verificacoes HTTPS reais.

Validacao local da correcao: `bash -n` e `git diff --check` passaram;
transporte simulado confirmou recuperacao apos duas falhas TLS, limite de
15 tentativas e coleta de diagnosticos em falha persistente. Um certificado
sintetico confirmou aceitacao do hostname correto, rejeicao de outro hostname
e verificacao do prazo minimo de validade. A reutilizacao verifica a cadeia
com `openssl verify`: `openssl x509 -checkhost` sozinho nao fornece codigo
de saida de falha para hostname divergente nesta versao do OpenSSL.
A tentativa de executar a correcao com `sudo -n` nao alterou o servidor:
o sudo exigiu senha no terminal de Strack.

A reexecucao por Strack em 2026-10-26 concluiu com sucesso e reutilizou o
certificado existente. Backup privado: `/root/crystalserver-domain.QUuLW8Pd`.
O HTTPS retornou 200, a renovacao simulada passou com deploy hook e o webhook
sem assinatura retornou 401. `public_base_url` foi atualizado para
`https://strackot.com.br` e a sintaxe da configuracao privada foi validada.
A conferencia publica posterior confirmou HTTP 308 para o mesmo dominio
em HTTPS e HTTPS 200 em `https://strackot.com.br/`, sem redirecionar ao IP.
A mensagem do deploy hook mostra a saida normal de `nginx -t` em stderr;
o resultado de renovacao informado foi sucesso. Resta salvar/testar a URL
nova no painel Mercado Pago; essa operacao externa nao foi realizada aqui.

### Dominio eclipsaot.duckdns.org

Em 2026-10-24, Strack criou `eclipsaot.duckdns.org`. A consulta DNS confirmou
`45.146.81.173`, e HTTP ainda redirecionava para o HTTPS do IP. Strack executou
a configuracao do dominio com sucesso nesse mesmo dia:

```bash
sudo bash /home/tibiaserver/crystalserver/docs/setup-https-domain.sh
```

O script confirma DNS, faz backup privado de Nginx e payments, valida a emissao
em staging e solicita certificado proprio para o dominio pelo webroot ACME
existente. Cria `crystalserver-domain` em `sites-available` e `sites-enabled`,
copiando as diretivas PHP e do site a partir do virtual host TLS do IP.
Preserva a configuracao original e o certificado do IP, testa ambos os acessos
HTTPS e a renovacao automatica do certificado do dominio com o hook existente.

Depois de confirmar HTTP 401 no webhook sem assinatura, muda somente
`public_base_url` para `https://eclipsaot.duckdns.org` e recarrega PHP-FPM.
Mantem ACLs e credenciais do arquivo privado. Em falha, tenta desabilitar o
novo virtual host e restaurar payments; certificados emitidos e timer
permanecem. Nao executar novamente se o virtual host do dominio ja existir.

Depois da execucao, salvar a nova URL no painel Webhooks do Mercado Pago e
repetir a simulacao:

```text
https://eclipsaot.duckdns.org/payments/webhook.php
```

Essa comparacao verifica se um hostname muda o resultado do simulador; nao
comprova previamente que certificados para IP sejam a causa do HTTP 400.
Os testes locais anteriores chegaram ao Nginx (503 antes da configuracao do
runtime e 401 depois). As tentativas relatadas do painel nao apareceram no
access.log do endpoint, e a busca por erros TLS no error.log retornou vazia.

A execucao em 2026-10-24 emitiu o certificado do dominio, com vencimento
inicial em 2027-01-22, e validou a renovacao simulada com deploy hook. Dominio
e IP responderam 200 OK, e o webhook sem assinatura retornou 401. A conferencia
posterior confirmou o HTTPS publico do dominio com certificado confiavel e
`public_base_url=https://eclipsaot.duckdns.org`. Backup privado:
`/root/crystalserver-domain.YL0swI9N`. Falta repetir a simulacao no Mercado Pago
usando a URL do dominio para verificar se o erro 400 persiste.

## Referencias

- [Let's Encrypt: certificados de IP no Certbot](https://letsencrypt.org/2026/03/11/shorter-certs-certbot)
- [Certbot: instalacao pelo Snap](https://certbot.eff.org/instructions?ws=nginx&os=snap)

## Estado da execucao

Executado por Strack em 2026-10-24 com Certbot 5.8.0. Certificado emitido para
`45.146.81.173`, com vencimento inicial em 2026-10-31. A simulacao de renovacao
com deploy hook passou e a sintaxe de payments foi validada. O texto
`Hook 'deploy-hook' ran with error output` neste resultado acompanha as
mensagens normais de sucesso de `nginx -t` em stderr; nao indica falha do hook.

A verificacao posterior confirmou HTTPS com certificado confiavel e resposta
200 OK, redirecionamento HTTP 308 para HTTPS e `public_base_url` igual a
`https://45.146.81.173`. Backup privado criado em
`/root/crystalserver-https.AinxWCJ8`.
