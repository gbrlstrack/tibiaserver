# Instalação do painel com campanhas desativadas

A conta de Strack já foi vinculada por ID na configuração privada. A mensagem seguinte do configurador informa que as tabelas de campanhas ainda não existem no banco real. Autorização da conta e instalação do módulo são passos distintos.

O runner financeiro/operacional completo foi aprovado externamente em 2026-11-06; veja [validação](payment-campaigns-validation.md). Isso não encerra os ensaios de mundo/cliente/reset da F4 nem autoriza ativar promoção. Este procedimento prepara uma instalação administrativa com `campaigns_enabled=false`; não cria campanha, altera preço, credita benefício ou executa reset. A execução de `--apply` deve ser uma decisão explícita sobre a instalação concreta preparada.

## Preparar, sem migrar

Na VPS, como o proprietário da configuração privada:

```sh
cd /home/tibiaserver/crystalserver/crystalserver-myacc
php payments/bin/install-campaign-panel.php --prepare
```

`PAYMENT_CONFIG_FILE` seleciona a configuração externa; padrão `/home/tibiaserver/payments.php`. O comando verifica o ID administrativo existente, flags e engines financeiras e faz backup consistente do banco usando a implementação de arquivamento local. Diretórios privados padrão em `/home/tibiaserver/payment-campaign-artifacts/`; o resultado mostra o caminho/hash do dump e o plano `panel-install/latest.json`, sem credenciais.

Para DSN TCP sem porta explícita, o instalador fixa no dump a mesma porta padrão 3306 usada pelo [PDO MySQL](https://github.com/php/php-src/blob/PHP-8.1/ext/pdo_mysql/mysql_driver.c), sem reescrever a configuração. Socket e porta explícita são preservados.

O backup anterior ao schema pode usar o opt-in estrito `archive_bootstrap_without_audit=true`, apenas para a tabela de auditoria ainda inexistente. Nesse caso retorna `audit_pending=true`; não cria tabela ou simula registro de auditoria. Falhas de permissão/conexão continuam fatais. O evento do backup será registrado depois da instalação. Um dump gerado não é prova de restauração real: `restore_status=not_verified` é preservado.

## Instalar somente depois da conferência

O comando separado é:

```sh
php payments/bin/install-campaign-panel.php --apply
```

Antes de executar DDL, ele exige plano privado recente (até uma hora), mesma configuração/instância/ambiente/conta e backup com caminho, permissões, tamanho e SHA256 conferidos. Planos de outra configuração ou backups corrompidos são recusados. Mantém lock de instalação e impede sobreposição com o arquivador padrão durante a migração. Não executar outro DDL ou outra forma de backup simultaneamente.

Tabelas financeiras existentes devem ser InnoDB; a instalação recusa qualquer versão anterior à v2, que exige revisão e migração separadas para preservar o ambiente dos pedidos. O backup é conferido sob lock do arquivador. O processo de migração recebe uma cópia temporária privada apenas da conexão validada, removida ao terminar, para que uma troca simultânea da configuração não redirecione o DDL.

A instalação chama o CLI de migração já testado, confere versão 4, contagens que não podem diminuir e leitura administrativa. Não reescreve configuração, não ativa campanha nem suspende vendas existentes. Registra a instalação e, quando necessário, a auditoria adiada do backup. As tabelas de campanhas começam sem campanha ativa; a flag externa continua desativada.

DDL pode ficar parcialmente aplicado se houver erro; as migrações são retomáveis. Não restaurar automaticamente um backup antigo sobre pagamentos mais recentes. Uma falha exige conferir o estado, o plano e o histórico antes de repetir. O procedimento não promete backup integral coerente de arquivos/memória do jogo ou tabelas não transacionais; o manifesto do dump informa essas limitações.

## Evidência desta preparação

Lint do instalador e as verificações puras de arquivamento passaram. O teste `campaign-archive.php` foi ampliado para testar preparação em schema v2, recusa de dump corrompido antes de DDL, instalação em banco sintético, preservação de flags/saldos e auditoria adiada. Strack executou a rodada externa completa em 2026-11-06: 66 verificações de arquivamento/instalação e todas as demais suítes passaram. O agente não executou SQL pelo sandbox. Strack também gerou o backup real v2 com `--prepare`; o agente conferiu permissões, tamanho e hash locais. Veja os caminhos e a evidência em [validação](payment-campaigns-validation.md). Após autorização explícita, Strack executou `--apply` na VPS em 2026-11-06: instalação v4 concluída para o administrador ID 2, campanhas desativadas, vendas habilitadas e nenhum reset. O instalador confirmou sucesso; confirmação visual do painel autenticado ainda pendente.
