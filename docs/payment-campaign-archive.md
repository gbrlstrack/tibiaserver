# Backup local e exportação de auditoria de campanhas

Strack autorizou armazenamento LOCAL por ora. O destino padrão é `/home/tibiaserver/payment-campaign-artifacts`, fora do webroot. A classe `CampaignArchive` e o comando CLI `payments/bin/archive.php` geram artefatos locais; não enviam dados para serviços externos, não apagam histórico financeiro e não executam reset. A implementação não significa que um backup real foi criado ou restaurado.

## Artefatos e privacidade

- `backups/daily/<instante-UTC-e-aleatório>/database.sql` e `manifest.json`: dump do banco inteiro, com `--single-transaction --routines --triggers --events --hex-blob`. Cada execução tem identidade própria; não sobrescreve outro backup do mesmo dia.
- `backups/monthly/<instante-UTC-e-aleatório>/`: cópia do primeiro backup válido do mês para o mesmo banco/ambiente. Backups mensais e diários têm arquivos independentes.
- `audit/<instante-UTC-e-aleatório>/audit.jsonl` e `manifest.json`: snapshot transacional de eventos financeiros do ambiente configurado, tentativas e, quando instalada, tabela de observações financeiras.

Diretórios são privados, 0700; arquivos, 0600. Caminhos relativos, symlinks e diretório dentro do webroot são recusados. A configuração opcional `archive_root` permite uma raiz privada distinta para fixtures; não vem de parâmetros HTTP. O DSN precisa informar socket absoluto ou host/porta explicitamente; `host=localhost` é fixado no socket informado pelo servidor PDO para evitar mudar de instância ao executar o dump. Credenciais do cliente ficam num arquivo temporário 0600, fora do webroot, removido após o processo. O comando usa vetor de argumentos, sem shell, e não imprime credenciais ou erros completos da infraestrutura. `--defaults-file` é o primeiro argumento: o help do MariaDB 10.6.23 instalado confirma leitura somente desse arquivo, evitando opções globais ou de `~/.my.cnf`.

O dump integral contém os dados privados do banco, incluindo credenciais armazenadas nas contas, e deve permanecer restrito. A exportação JSONL decodifica campos JSON e aplica `CampaignAudit::filtered` recursivamente, removendo chaves sensíveis e redigindo valores secretos conhecidos da configuração. Não incluir payloads integrais ou segredos em textos de auditoria na origem: filtragem por chave não reconhece qualquer segredo arbitrário escrito em texto livre. O histórico original no banco não é modificado.

Cada diretório é preparado com nome `.partial-...` e publicado por rename somente depois de concluir os arquivos e o manifesto. Artefato incompleto não aparece como backup concluído. O manifesto contém SHA256, tamanho, instante e ambiente; backup registra banco/tabelas/engines, exportação registra contagem e último ID por tabela. O hash detecta alterações do arquivo em relação ao manifesto, mas não comprova independência contra alteração simultânea de ambos.

Após a publicação, eventos `archive_backup_created` e `archive_audit_created` registram no banco somente metadados sanitizados do artefato: caminho, hash, tamanho e `restore_status=not_verified`. O painel pode consultar esses eventos sem ler diretórios privados do operador. Falha ao registrar o evento faz o CLI falhar, mas preserva o arquivo já publicado para inspeção; repetir gera uma nova identidade segura. A exportação não contém o evento de sua própria conclusão, registrado depois do snapshot, mas uma exportação posterior o inclui.

Para preparar o backup **antes** da instalação inicial do schema de campanhas, o instalador pode passar a opção transitória `archive_bootstrap_without_audit=true` (booleano estrito). Somente o evento `archive_backup_created` pode ficar pendente, e somente quando uma consulta direta comprova ausência de `myaac_payment_audit` pelo erro MySQL 1146/SQLSTATE 42S02. O resultado informa `audit_pending=true`; o instalador deve conservar os metadados no plano privado e registrá-los após a migração autorizada. A opção não cria tabelas, não executa migração e não suprime falhas de permissão/conexão. Se a tabela já existe, o registro continua obrigatório. O padrão permanece sem essa exceção, e `exportAudit()` continua exigindo a tabela de auditoria.

## Consistência e restauração

`--single-transaction` oferece snapshot de tabelas transacionais. DDL deve estar congelado; tabelas não InnoDB, arquivos externos, KV em cache e saves do jogo exigem procedimento de manutenção para uma restauração integral coerente. O manifesto lista tabelas não transacionais e mantém `restore_status=not_verified`. Não tratar esse campo como aprovação do reset. Hash e rename também não comprovam resistência a queda de energia: durabilidade do dump/diretório e armazenamento exigem ensaio próprio.

O teste `payments/tests/campaign-archive.php` prepara bancos sintéticos aleatórios no socket isolado, faz dump e restaura em outro banco sintético, conferindo totais financeiros, auditoria/outbox e FK RESTRICT. Esse cenário, quando executado com sucesso, comprova somente a fixture; a cópia representativa e os ensaios do [manifesto de reset](payment-campaign-reset-manifest.md) continuam necessários. O comando operacional não restaura banco automaticamente.

## Execução explícita e acompanhamento

O CLI exige modo e `--run`, além de `PAYMENT_CONFIG_FILE` apontando para configuração privada fora do webroot. Modos disponíveis: `backup`, `audit`, `all`, `status` e `prune`. O modo `all` faz backup, exporta auditoria e depois aplica retenção. Sem `--run`, nenhuma operação é executada. Usar configuração/DSN sintéticos nos testes; não usar os scripts de teste em produção.

`CampaignArchive(PDO,array)` oferece `backup():array`, `exportAudit():array`, `status():array` e `prune():array`. `status()` informa a raiz, manifestos, datas e retenção. Ele confere estrutura/tamanho/permissões, mas informa `integrity=not_checked`, pois não recalcula o hash de dumps grandes numa consulta de painel. A criação registra o hash; a retenção recalcula SHA256 antes de remover qualquer backup.

Retenção aprovada: diários por 30 dias; mensais por 12 meses. A rotina só remove bundles próprios, com formato/manifesto/arquivos esperados, tamanho e hash conferidos, preservando sempre o backup válido mais recente de cada banco/ambiente em cada coleção, mesmo antigo. Diretórios desconhecidos, extras, parciais ou corrompidos ficam para inspeção; exportações de auditoria nunca são apagadas automaticamente.

Antes de automatizar, configurar horário, espaço disponível, supervisão e alertas de erro/idade do backup. Um erro ao gerar o mensal pode ocorrer após publicar o diário; consultar o status antes de repetir. Um arquivo antigo ou inválido deve gerar investigação, não falsa indicação de backup restaurável. Exportação/backup locais na mesma VPS ainda compartilham o risco de perda do servidor; registrar essa limitação enquanto o destino continuar somente local.
