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
