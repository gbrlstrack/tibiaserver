# Limpeza de arquivos locais da VPS

O site público `/var/www/crystalserver-myacc` já é um link simbólico para
`/home/tibiaserver/crystalserver/crystalserver-myacc`. Não existe uma segunda
cópia nesse caminho. Preserve esse link para manter o endereço configurado
no servidor web e concentrar o código no repositório Git.

## Prévia

```bash
cd /home/tibiaserver/crystalserver
bash docs/cleanup-vps.sh
```

O script lista o tamanho dos caminhos existentes, sem apagar nada:

- `build/`: compilações, dependências, testes, clone antigo de homologação e backups.
- `crystalserver.old`: executável anterior.
- `crystalserver.problematico`: executável alternativo antigo.

Na inspeção de 08/11/2026, esses caminhos ocupavam aproximadamente 8 GB.
O executável usado pelo serviço está na raiz do repositório e suas bibliotecas
dinâmicas são fornecidas pelo sistema. A limpeza não exige reiniciar o jogo.
Depois dela, uma nova compilação precisará regenerar a árvore de build e
reinstalar as dependências de compilação. Os backups removidos deixam de
estar disponíveis para recuperação. Não compile nem publique alterações
durante a limpeza.

## Execução

```bash
sudo bash docs/cleanup-vps.sh --apply
```

A cópia `crystalserver-myacc-original/` ocupa mais 218 MB e contém alterações
locais. Ela não é o site público atual. Para também descartá-la deliberadamente,
inclua a opção correspondente na prévia e na execução:

```bash
bash docs/cleanup-vps.sh --remove-old-site
sudo bash docs/cleanup-vps.sh --apply --remove-old-site
```

O script preserva `.git/`, fontes, documentação, configurações, chaves, o
executável atual, as pastas de dados do jogo, logs e o site atual. Não limpa
`/srv/strackot-updates`, bancos de dados ou arquivos fora dos alvos listados.
Ele recusa alvos versionados ou links inesperados e, antes da exclusão,
verifica processos comuns de compilação e pontos de montagem. Se o caminho
do site público deixar de ser o link esperado, cancela a operação para revisão.
