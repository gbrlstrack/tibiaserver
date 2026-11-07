# Reinício automático do StrackOT

## Inicialização manual no screen

Para iniciar diretamente em uma sessão separada:

```bash
cd /home/tibiaserver/crystalserver
./start-screen.sh
```

O script usa a sessão `tibia`, executa `./crystalserver` no diretório correto
e registra a saída em `logs/screen-server.log`. Recusa iniciar se encontrar
o processo do jogo, a sessão `tibia` ou o serviço systemd ativo. Um lock
mantido pelo executável também impede duas partidas simultâneas pelo script.
Requer `screen`, `flock`, `pgrep`, `config.lua` e o binário executável.

Use `screen -r tibia` para acompanhar e Ctrl+A, depois D, para sair mantendo
o processo. Dentro do screen, Ctrl+C solicita o encerramento com salvamento.
O script não usa `start.sh` e não reinicia o jogo automaticamente depois da
parada; a sessão termina junto com o processo. A mensagem de inicialização
confirma o envio ao screen, não a conclusão do carregamento do jogo.

## Operação como serviço

O serviço `deploy/systemd/crystalserver.service` executa o jogo como
`tibiaserver`, no diretório `/home/tibiaserver/crystalserver`, dentro da sessão
screen `tibia`. O systemd aguarda
o processo terminar e tenta iniciá-lo novamente após 10 segundos, inclusive
quando o Server Save encerra o jogo normalmente. O tempo total fora do ar inclui
o desligamento, esses 10 segundos e o carregamento do jogo.

O serviço chama `start-screen.sh --service`, que usa `screen -D -m` sem criar
um processo supervisor separado. O PID principal do serviço é o screen; o
jogo é seu processo filho e mantém o mesmo lock usado pela partida manual.
Não execute `start.sh` ou outra cópia do jogo ao mesmo tempo. Antes da primeira ativação, confira com
`pgrep -a -x crystalserver`; se existir uma instância, encerre-a normalmente,
aguardando o salvamento e a saída completa antes de iniciar o serviço.

## Instalação e ativação

Execute na máquina que hospeda o jogo, com uma conta que possa usar `sudo`:

```bash
cd /home/tibiaserver/crystalserver
sudo install -o root -g root -m 0644 deploy/systemd/crystalserver.service /etc/systemd/system/crystalserver.service
sudo systemctl daemon-reload
sudo systemctl enable --now crystalserver.service
sudo systemctl status crystalserver.service --no-pager
```

Se o serviço já estiver rodando, `enable --now` não troca o processo existente.
Após instalar a nova unit e executar `daemon-reload`, use
`sudo systemctl restart crystalserver.service` para migrar para o screen.
Essa operação salva o jogo e desconecta os jogadores durante a reinicialização.

`enable` configura o início automático ao ligar a máquina. O serviço aguarda a
ordenação de rede e do MariaDB local; falhas de inicialização também geram nova
tentativa após 10 segundos. A máquina precisa permanecer ligada e conectada.

## Acompanhamento e operação

```bash
# Acompanhar o console (como tibiaserver)
screen -r tibia
# Sair mantendo o jogo: Ctrl+A, depois D

# Acompanhar o log do console sem entrar no screen
tail -f /home/tibiaserver/crystalserver/logs/screen-server.log

# Acompanhar eventos de início, parada e reinício do serviço
sudo journalctl -u crystalserver.service -f

# Conferir processo, resultado da execução anterior e reinícios automáticos
sudo systemctl show crystalserver.service -p ActiveState -p SubState -p MainPID -p Result -p ExecMainStatus -p NRestarts

# Parar para manutenção, salvando pelo manipulador SIGTERM do jogo
sudo systemctl stop crystalserver.service

# Voltar após a manutenção
sudo systemctl start crystalserver.service

# Parar e retirar o início automático no boot
sudo systemctl disable --now crystalserver.service
```

Uma parada por `systemctl stop` não dispara o reinício automático. O serviço
permite até cinco minutos para o processo terminar antes de forçar a parada;
acompanhe o log do console se um salvamento demorar além disso.
`ExecStop` usa `deploy/systemd/stop-screen-server.sh` para enviar SIGTERM
somente ao jogo filho do screen supervisionado e aguardar a conclusão do
salvamento antes de fechar o terminal. O helper também aceita o PID direto
do jogo para permitir a migração da unit anterior. `KillMode=mixed` preserva
esse encerramento e limita a limpeza forçada ao cgroup do serviço.

Dentro do screen, Ctrl+C encerra o jogo e o systemd volta a iniciá-lo após
10 segundos. Para manutenção sem reinício automático, use sempre
`sudo systemctl stop crystalserver.service`. Não use `screen -X quit` para
parar o jogo, pois isso fecha o terminal em vez de solicitar o salvamento.

## Server Save

A configuração inspecionada em 06/11/2026 usa
`globalServerSaveShutdown = true`, `globalServerSaveTime = "06:00:00"` e
`globalServerSaveNotifyDuration = 5`. O evento começa os avisos às 06:00, no
horário da máquina, e solicita o desligamento aproximadamente às 06:05.
Mantenha essas opções para preservar a manutenção diária com retorno automático.

Após o próximo Server Save, confira o journal e `NRestarts` para confirmar a saída
normal seguida de uma nova inicialização. Não é necessário simular um
desligamento com jogadores conectados.

## Verificação antes da instalação

```bash
systemd-analyze verify deploy/systemd/crystalserver.service
```

Referência: [documentação do systemd sobre Restart](https://www.freedesktop.org/software/systemd/man/latest/systemd.service.html#Restart=).
