# Diagnóstico da listagem StrackOT

Inspeção em 2026-11-16, referente a https://otservlist.org/ots/1666883.

O `config.lua` local declara IP `45.146.81.173`, login `7171`, jogo `7172`
e status `7171`. Entretanto, `Game::start()` registra `ProtocolStatus` na
porta `worlds.port_status` do banco. Alterar apenas `statusProtocolPort`
não muda a porta de status de um mundo existente.

Há também um defeito na criação inicial: `IOLoginData::createFirstWorld()`
concatena `9` à porta do jogo para formar `port_status`. Com jogo `7172`,
isso gera `97172`, fora do intervalo TCP. Isso é uma possibilidade a
verificar no banco, não um diagnóstico confirmado do mundo de produção.

Execute no host do jogo:

```sh
cd /home/tibiaserver/crystalserver
php deploy/diagnose-status.php
ss -lntp
```

O script só lê `worlds` e consulta o protocolo XML TSQP nas portas `7171`
e `port_status`, via loopback e IP do mundo. Não mostra credenciais nem
altera banco ou serviço. Requer a configuração local `../payments.php`
e as extensões PHP PDO e SimpleXML usadas pelo site. Aguarde pelo menos
cinco segundos antes de repetir, devido ao limite de consultas do status.

Compare IP e porta cadastrados na listagem com a porta que responde
`STATUS OK`. Se houver resposta local e falha externa, verifique firewall
do host/provedor e encaminhamento TCP. Uma consulta ao IP público feita
do próprio host não comprova acesso externo: repita a consulta de outra
rede antes de concluir que o monitor consegue acessar.

Se `port_status` divergir da porta cadastrada, defina a porta correta
considerando os outros mundos e listeners. A mudança no banco exige
reinício do jogo para atualizar o listener. Não houve alteração de porta,
firewall, cadastro ou reinício nesta inspeção.

A sessão de inspeção não tinha rede utilizável: DNS falhou, a consulta
ao banco retornou erro de conexão e a inspeção de sockets foi negada.
A página específica da listagem também não pôde ser lida pela ferramenta
web. Portanto, o estado real do cadastro e a resposta de produção ainda
precisam ser confirmados.
