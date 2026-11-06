# Validação de campanhas de compras

Evidência externa recebida de Strack em 2026-11-06. Ele executou `docs/test-payment-campaigns.sh` no terminal da VPS, fora do sandbox. O runner concluiu `Campanhas: componentes e integração SQL passaram.` A rodada inclui a correção de identidade de pagamento `778f001e` e a extensão operacional v4 `b71ada17`.

| Suíte / cenário | Resultado enviado |
| --- | --- |
| Migração de campanhas, incluindo retomada da v4 | 58 verificações aprovadas |
| Regressão de migração, contas legadas e engine insegura | Aprovada |
| Adaptador Mercado Pago | 68 verificações aprovadas |
| UI pura | 34 verificações aprovadas |
| Configuração de acesso administrativo | 15 verificações aprovadas |
| Motor de campanhas | 77 verificações aprovadas |
| Administração SQL | 13 verificações aprovadas |
| Serviço legado, ledger e entrega/consumo concorrentes | Aprovados |
| Página do comprador / Twig | 24 verificações aprovadas |
| Recovery SQL | 15 verificações aprovadas |
| Reconciliação paginada e preservação de revisão | Aprovada, com 606 tentativas sintéticas |
| Pagamentos de campanhas | 57 verificações aprovadas |
| Fila, equidade, retries, leases, autorização e estornos | 47 verificações aprovadas |
| Quarentena, compensação, paginação, alertas e reconciliação | 36 verificações aprovadas |
| Commit sem resposta, rollback, corrida manual/automática/webhook e limites de horário | 140 verificações aprovadas |
| Arquivamento local, dump/restore financeiro, FK e exportação filtrada | 66 verificações aprovadas |
| Consumidor Lua | Aprovado: três fontes/cursors, BIGINT exato, lotes capturados, isolamento de falhas, schema antigo, sessões, replay e VIP |

A evidência é do terminal de Strack; o agente não executou SQL pelo sandbox. Os testes usam configurações e bancos sintéticos próprios, sem cobrança, reset de produção ou ativação de campanha. A restauração compara dados financeiros sintéticos e não comprova recuperação integral de um mundo real.

## Acesso administrativo

A inspeção anterior confirmou falta de `campaign_admin_account_id`. Strack executou `configure-campaign-admin.php` em 2026-11-06, recebeu vínculo por ID único e o agente confirmou esse inteiro na configuração privada. Nenhum ID foi presumido ou autorizado apenas pelo e-mail da sessão. A cópia anterior ficou no arquivo privado adjacente, sem entrar no Git. Flags de vendas/campanhas permaneceram iguais.

O comando informou schema de campanhas ainda ausente no banco real. Portanto autorização da conta e instalação do módulo são etapas distintas. Nenhuma migração real foi executada por esses testes ou pelo configurador de acesso.

Na nova rodada externa de 2026-11-06, Strack confirmou as 15 verificações de acesso e 66 de arquivamento, incluindo bootstrap sem auditoria, preparação em v2, recusa de backup corrompido, instalação sintética em v4, configuração/saldos preservados, auditoria adiada e remoção das credenciais temporárias. Todas as demais suítes da tabela voltaram a passar. Essa rodada inclui o instalador `3092f9ab`.

## Backup real preparado

Strack executou `install-campaign-panel.php --prepare` em 2026-11-06 às 00:57:29 UTC: origem v2, destino v4, administrador ID 2, campanhas desativadas, sem migração/reset. Contagens: 4 contas, 9 pedidos, 2 pagamentos do provedor, 2 entregas e 2 eventos de outbox.

- Dump privado: `/home/tibiaserver/payment-campaign-artifacts/backups/daily/20261106T005729Z-6fde46397ad71b77/database.sql`.
- SHA256: `a7a11de915c9c4087ee8f4a8a5514d033dddc65f8471c92a54bbe2c9e853e880`.
- Tamanho: 362325 bytes; tamanho e hash conferidos pelo agente em leitura local, sem abrir o dump na conversa.
- Plano: `/home/tibiaserver/payment-campaign-artifacts/panel-install/latest.json`; plano/dump com modo 0600.
- Auditoria adiada até existir o schema; restauração real continua `not_verified`.

Nenhum artefato privado entra no Git. O plano vence após uma hora; a validação do instalador continua obrigatória no momento da aplicação.

## Instalação real concluída

Após autorizar “Vamos instalar o painel”, Strack executou `install-campaign-panel.php --apply` na VPS e enviou sucesso em 2026-11-06: `Payments schema v4 applied`, `installed=true`, `schema_version=4`, `admin_account_id=2`, `campaigns_enabled=false`, `sales_enabled=true`, `reset=false`. Foi utilizado o backup real identificado acima. O sucesso do instalador inclui as verificações programadas de versão, contagens sem redução, leitura administrativa e registro transacional da instalação/auditoria adiada. Essa evidência vem da execução externa; a tentativa do agente havia falhado na conexão antes de DDL.

A instalação administrativa está concluída. A navegação autenticada pelo navegador de Strack ainda precisa de confirmação; restauração real e ativação de campanha continuam fora desta conclusão.

## Pendências antes da ativação

- Reset integral de mundo/personagens, preservando a lista real de GOD/GM/MOD/samples, seus itens/storages/casas e bans. O manifesto existe; a limpeza completa não foi executada.
- Conferir todos os escritores e saves, cliente real, login/logout/Store/reinício e VIP no ambiente representativo.
- Ensaiar falta de espaço e recuperação/restore representativos, além das falhas transacionais já testadas.
- Confirmação da navegação administrativa, supervisão/agendamento, regras públicas e configuração concreta de período/fuso/lançamento. O backup real foi preparado; sua restauração representativa ainda precisa de ensaio.

O PASS financeiro não encerra sozinho F3/F4, não autoriza reset e não ativa promoção. O [plano](plan/payment-campaigns.md) mantém essas pendências separadas.


## Homologação externa da correção do beta

Strack enviou rodada completa do runner acionado pelo roteiro privado. Todas as suítes passaram; novas evidências: 237 verificações de compensação de bônus, 30 de ativação, administração com 15 e interface com 42. Nenhuma ativação/compensação produtiva decorreu do PASS: o preflight real posterior bloqueou `other_launch_configured`, com destino atual ID 1 e identidade esperada ainda não encontrada. Detalhes e consulta somente leitura em [correção do beta](payment-campaigns-beta-correction.md).


## Correção aplicada e campanha liberada

Na rodada externa seguinte, todas as suítes voltaram a passar, com 36 verificações de ativação cobrindo reutilização do destino já existente. Strack enviou recibos de compensação única de 100 coins (saldo 200→300, conta ID 2) e ativação da campanha `beta-2026` revisão 3 com 2×, restituição e lançamento ID 1. Inspetor final confirmou flag geral/vendas habilitadas, entrega antiga de 100 preservada, uma compensação de 100 e caso resolvido, sem direito retroativo. O agente conferiu localmente flags, hash da configuração e backup privado 0600. A execução financeira foi feita por Strack na VPS; nenhum SQL produtivo foi executado pelo sandbox.

A conclusão é dessas duas ações autorizadas. VIP continua fora da seleção, e mundo/reset/primeiro pedido futuro com snapshot não são considerados homologados por esse recibo. Ver [comprovantes e limites](payment-campaigns-beta-correction.md).
