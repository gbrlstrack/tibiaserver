# Campanhas de compras do site

## Escopo e estado

Execução iniciada em 2026-11-05: fundação implementada e validada em isolamento; campanha ainda sem ativação. Strack solicitou campanhas configuráveis com datas de início/fim, encerramento manual para erros, possibilidade de beta sem data de término conhecida e multiplicador. Este plano amplia o [beta](beta-donate.md) e incorpora os controles da [revisão de riscos](../beta-donate-risk-review.md).

Requisitos confirmados:

- Administração de campanhas sem alterar código para mudar datas ou multiplicador.
- Data/hora de início e término configuráveis, com fim opcional. Uma campanha sem fim permanece disponível até encerramento manual.
- Possibilidade de encerramento manual antes da data programada, inclusive por erro.
- Multiplicador da quantidade de coins: beta em 1,50×, equivalente a 150% do pacote e 50% de bônus. O preço em reais permanece o contratado no pacote.
- Beta: restituição após reset da quantidade de coins já multiplicada e de 100% dos dias VIP comprados diretamente no site. VIP da Store continua excluído.
- Alterações/encerramento da campanha não apagam direitos de compras existentes.

As regras financeiras da F0 foram aprovadas por Strack em 2026-11-05. Os contratos técnicos serão consolidados na F1. Não existem datas reais de beta ou lançamento configuradas por este documento.

## Acompanhamento e legenda

- `[x]` Concluído, com evidência ou referência registrada.
- `[-]` Em andamento ou parcialmente concluído; pendências descritas na fase.
- `[ ]` Não iniciado.

`[-]` é a convenção textual de andamento deste plano; alguns visualizadores Markdown não a exibem como caixa interativa. Alterar o marcador no arquivo ao atualizar o progresso.

Na execução iniciada em 2026-11-05, planejamento, inspeção estática e decisões da F0 estão concluídos; F1 concluída com evidência externa de Strack; F2 em andamento. Não há implementação, migração, homologação ou ativação da campanha concluídas. Uma fase com itens concluídos e pendentes fica em andamento; só marcar a fase inteira como concluída após atender sua condição de saída. Registrar em cada conclusão a data, o commit e a evidência de validação; testes previstos não contam como executados.

## Configuração e exemplo para o beta

| Campo | Comportamento proposto | Configuração do beta |
| --- | --- | --- |
| Identificador e nome | Identidade estável; nome legível no checkout/histórico | Identidade própria para o beta |
| Ambiente | Produção/teste separados | Produção para compras reais |
| Início | Data e hora obrigatórias; pode iniciar agora ou agendar | Definir na ativação |
| Fim | Data e hora opcionais; quando presente deve ser posterior ao início | Sem data prevista |
| Fuso da edição | Nome de fuso exibido e validado; persistência em UTC | Definir antes de ativar |
| Produtos | Seleção explícita de pacotes coins/VIP do catálogo | Pacotes coins e VIP do site |
| Multiplicador de coins | Total entregue dividido pela quantidade original; sem alterar preço ou dias VIP | 1,50× |
| Restituição no lançamento | Opção separada do multiplicador, definida antes da primeira compra | Habilitada |
| Lançamento de destino | Identidade estável da restituição, distinta da campanha e de cada execução | Abertura oficial após o beta |
| Prazo de aprovação do pedido | Política versionada, registrada no pedido e divulgada | 24 horas, confirmado por Strack em 2026-11-05 |

Campanhas futuras podem multiplicar coins sem criar restituição. Incluir VIP numa campanha beta significa registrar a restituição dos dias contratados; não multiplicá-los. Uma promoção de dias VIP exigiria ampliação explícita do contrato.

## Administração e ciclo de vida

Tela proposta: **Admin → Campanhas**. Listagem com nome, ambiente, situação efetiva, período/fuso, multiplicador, produtos, restituição e quantidade de pedidos vinculados.

| Ação | Efeito em novos pedidos | Efeito em pedidos já criados |
| --- | --- | --- |
| Salvar rascunho | Nenhuma promoção | Nenhum |
| Ativar/agendar | Habilita aplicação dentro do período | Nenhum recálculo |
| Pausar por erro | Interrompe novas adesões, mesmo dentro do período | Preserva regra, consultas, pagamentos e direitos existentes |
| Retomar | Permite novas adesões se ainda estiver no período | Não recalcula nem reaplica benefícios |
| Encerrar manualmente | Encerra definitivamente novas adesões dessa campanha | Preserva regra e direitos existentes |
| Fim programado alcançado | Encerra automaticamente novas adesões | Preserva regra e direitos existentes |

Estados administrativos persistidos: `draft`, `enabled`, `paused`, `closed`. Situações efetivas derivadas do horário: agendada, ativa ou expirada. Pausa é reversível antes do fim; encerramento é definitivo. Para outra campanha, criar novo identificador sem duplicar os direitos da anterior. Não oferecer exclusão de campanha com pedidos.

Uma campanha ativa sem término pode receber uma data futura ou ser encerrada imediatamente. Datas passadas não podem ser usadas para remover retrospectivamente a elegibilidade de pedidos. Estender campanha expirada/encerrada exige nova campanha; não reabrir silenciosamente a anterior.

Sem campanha aplicável, as vendas seguem o catálogo normal, com total de coins 1,00× e sem direito ao reset. A interface deve deixar claro que **pausar/encerrar campanha não pausa pagamentos**. Em caso de incidente financeiro, disponibilizar controle independente de novas vendas e procedimento de suspensão das entregas/transição de fase. Não transformar o botão de campanha em comando de reset ou restituição.

Permissões verificadas no servidor para visualizar, criar/editar, ativar/pausar/encerrar e homologar restituições. Mutações somente por POST autenticado, CSRF, motivo obrigatório e chave de ação para repetição segura. Registrar autor, data, antes/depois e revisão. Confirmação deve mostrar o efeito concreto: novos pedidos passam ao catálogo normal; compras anteriores mantêm seus direitos.

## Datas, concorrência e seleção

- Intervalo com início inclusivo e fim exclusivo: `inicio <= agora < fim`. Fim nulo não impõe limite temporal. A ordem de encerramento manual também é persistida com instante e revisão.
- Usar relógio UTC do banco como referência transacional. O encerramento por horário é verificado em cada criação de pedido e independe de cron, navegador ou cache da página. Cron pode atualizar a apresentação, nunca ser a única proteção.
- Bloquear a configuração correspondente durante a seleção/criação do pedido e durante ações administrativas. O pedido e o encerramento concorrentes têm ordem determinada pela transação: quem contratou a promoção conserva o snapshot; quem chegou depois vê a regra atual antes de contratar.
- Para evitar janela de cache, a tela envia a revisão da oferta exibida. Se datas/estado/produtos/multiplicador mudaram ou o período expirou, interromper a criação do checkout e apresentar a oferta atual para nova confirmação. Não cobrar silenciosamente com quantidade menor do que a apresentada.
- Não acumular multiplicadores. Impedir campanhas habilitadas ou pausadas com produtos/ambiente e períodos sobrepostos, inclusive intervalos sem fim. Serializar publicação/alteração usando bloqueio comum por ambiente; conferir apenas por SELECT sem bloqueio não evita duas ativações simultâneas.
- Campanha pausada mantém a reserva de seu período; encerrar libera o futuro, sem modificar pedidos anteriores. Se houver conflito inesperado em execução, não escolher arbitrariamente nem usar multiplicador normal: impedir novo checkout afetado e gerar alerta.
- Todos os caminhos de criação de pedido, inclusive chamadas internas/administrativas, passam pelo mesmo seletor; validações não ficam somente no frontend.

## Multiplicador e revisão da oferta

- Campo com rótulo explícito: **Multiplicador de coins (total)**. Exemplo ao lado: `1,50× → pacote de 1.000 entrega 1.500; bônus 500; preço inalterado`.
- Representar exatamente como inteiro em centésimos, por exemplo `150/100`, com precisão de duas casas. Não usar float para calcular coins ou aceitar percentual enviado pelo navegador.
- Faixa operacional aprovada por Strack em 2026-11-05: 1,00× a 10,00×. Rejeitar zero, negativos, formato ambíguo, valores fora da faixa, mais de duas casas e entradas não numéricas. Exibir o bônus derivado, sem um segundo campo de percentual independente.
- Validar limites numéricos, quantidade do pacote e crédito final. Antes de ativar, apresentar a tabela completa de pacotes e quantidades. Regra para frações aprovada por Strack em 2026-11-05: impedir ativação de combinação pacote/multiplicador que produza fração de coin, em vez de arredondar silenciosamente. Os pacotes atuais e 1,50× geram inteiros exatos.
- Após a primeira compra, ambiente, política de restituição e lançamento de destino ficam fixos. Datas futuras permitidas, produtos e multiplicador mudam por nova revisão para pedidos futuros, com histórico. As revisões anteriores permanecem consultáveis.
- Pedido registra ID/revisão da campanha, pacote e quantidade originais, multiplicador exato, bônus, total contratado, preço/moeda, restituição prometida e prazo de aprovação. O webhook não consulta a campanha atual para recalcular esse pedido.
- Repetir a criação com a mesma chave idempotente retorna o pedido original, mesmo que a campanha já tenha terminado. Uma tentativa nova usa a oferta vigente e não reutiliza regras de pedido antigo.

## Elegibilidade e pagamentos após o encerramento

Regra aprovada por Strack em 2026-11-05: selecionar a campanha ao criar o pedido no servidor, enquanto ela aceita novas adesões. O pagamento real aprovado confirma o direito; a chegada do webhook não determina a campanha. Isso protege pagamentos iniciados legitimamente antes do encerramento e evita usar indisponibilidade de notificação para retirar a oferta.

Gravar um prazo de aprovação por pedido, confirmado em 24 horas da criação, sem encurtá-lo por encerramento manual posterior. Preferências/links devem ter expiração compatível quando o provedor permitir. Antes de implementar essa integração, validar o suporte do provedor e definir a política pública. Expiração local não comprova que o provedor deixou de aceitar dinheiro.

Consultar a data de aprovação efetiva no provedor, além da data de última atualização já tratada hoje. Se a aprovação ocorreu dentro do prazo e a notificação chegou dias depois, cumprir o contrato original. Se o pagamento ocorreu fora do prazo, encaminhar para revisão com os termos e valores originais: não ignorar a cobrança, retirar silenciosamente o bônus ou obrigar nova compra. Decisão e eventual compensação devem ser explícitas e auditadas.

Criar um pedido com campanha não significa crédito imediato ou direito definitivo sem pagamento. Compras fora de período, testes e pendências não são entregas concluídas. Conciliação financeira e direitos seguem a revisão de riscos.

## Campanha comercial e transição do beta

Separar o estado da promoção (aceitar novos pedidos) da fase do jogo/restituição (`beta`, `reset_em_manutencao`, `lancamento`). Encerrar a promoção não altera a fase do jogo nem autoriza devolver benefícios.

- Durante o beta, um pagamento elegível entrega o benefício contratado e registra a promessa do lançamento.
- Na manutenção, os escritores não devem conceder benefício que será imediatamente apagado; manter pagamentos em processamento pendente, com fila durável e estado verdadeiro para o jogador.
- Após o reset, cada aprovação legítima de pedido do beta é encaminhada para o destino correto e recebe no máximo o benefício devido no lançamento. Não conceder uma entrega do beta sobre a base limpa e depois mais uma restituição do mesmo benefício.
- A restituição usa a quantidade final contratada do pedido, sem multiplicá-la novamente, e mantém a mesma identidade estável mesmo que campanha seja encerrada ou uma execução seja repetida.

## Fases de execução

### F0 — Planejamento e fechamento das regras

- [x] F0 concluída em 2026-11-05: regras financeiras aprovadas explicitamente por Strack nesta sessão. Evidência documental: commit `800cdb60` e commit que introduz o fechamento abaixo; nenhuma implementação ou ativação é atestada pela F0.
- [x] Registrar regras confirmadas de coins, VIP do site, preservação das contas e exceções do reset. Evidência: [plano do beta](beta-donate.md), commits `3d4866dc`, `028a004f`, `b1a526c4` e `f7dfc4c5`.
- [x] Inspecionar o fluxo existente e documentar riscos, auditoria e homologação manual. Evidência: [revisão estática](../beta-donate-risk-review.md), commit `f560fad5`; não inclui testes de produção.
- [x] Especificar campanhas com datas, fim opcional, pausa/encerramento e multiplicador. Evidência: este plano, commit `e62bd4c1`.
- [x] Organizar fases, dependências, marcadores e frentes paralelas. Evidência: esta revisão documental de 2026-11-05.
- [x] Fechar faixa do multiplicador e tratamento de frações. Strack aprovou em 2026-11-05: 1,00×–10,00×, duas casas decimais e bloqueio de combinações que gerem fração. Evidência: resposta explícita nesta sessão; registro no commit que introduz esta atualização.
- [x] Elegibilidade e prazo aprovados por Strack em 2026-11-05: seleção na criação, aprovação em até 24 horas, notificação atrasada preserva aprovação no prazo e aprovação fora do prazo segue para revisão com termos originais. Evidência: resposta explícita nesta sessão; registro no commit que introduz esta atualização. Estornos parciais/totais e contestações bloqueiam benefícios pendentes para revisão, sem débito nem punição automática. Strack decide sozinho os casos, inclusive exceções; exigir motivo, evidência e auditoria, sem segunda aprovação.
- [x] VIP restituído contado desde a abertura oficial; se aprovação ou restituição ocorrer depois, dias integrais a partir da entrega, sem perda por atraso. Administração de campanhas, homologação, atendimento e alertas inicialmente sob responsabilidade exclusiva de Strack. Sua identidade será configurada por ID de conta e validada antes da ativação, sem presumir ID por nome. Evidência: respostas explícitas de Strack em 2026-11-05; commit que introduz esta atualização.

Condição de saída: regras que afetam o contrato financeiro decididas e registradas. Datas reais e fuso de operação podem ser escolhidos na F5; não é necessário conhecer o fim do beta. A ausência desses valores não bloqueia desenvolver e testar com configurações sintéticas.

### F1 — Contratos técnicos, banco e fundação

- [x] F1 concluída em 2026-11-05. Strack executou o runner `e9e00515` fora do sandbox e enviou PASS de 43 verificações de campanhas e da regressão de migração. Fundação: commit `3ef7544f`; evidência completa no contrato técnico. Nenhuma migração de produção.
- [x] Contratos de entrada/saída e códigos definidos em [contrato técnico](../payment-campaigns-contract.md), commit `3ef7544f`, em 2026-11-05. Revisão estática por coordenador e agentes; integração ainda não implementada.
- [x] Identidades, restrições e ordem comum de bloqueios definidas no contrato técnico e schema v3, commit `3ef7544f`, em 2026-11-05. Concorrência real continua pendente de implementação e homologação.
- [x] Migração v3, retomada e preservação de legados validadas nos testes sintéticos executados por Strack, em 2026-11-05; commit `3ef7544f`, runner `e9e00515`. Lint e diff check também passaram.
- [x] Contrato/schema de atualização online definidos com outboxes/consumidores próprios para restituição e compensação, preservando unicidades originais; fixture validada por Strack em 2026-11-05 (commits `3ef7544f`, `e9e00515`). Implementação e teste do consumidor ficam na F2/F3.
- [x] Fixtures de base nova/existente/parcial, replay, identidades e FK passaram: 43 verificações no teste de campanhas e regressão de migração incluindo rejeição de engine insegura. Execução externa reportada por Strack em 2026-11-05, runner `e9e00515`; nenhum teste SQL executado dentro do sandbox.
- [x] Mapa e propriedade registrados no contrato técnico, commit `3ef7544f`, em 2026-11-05: foundation/A, B/C, E e coordenador/D; schema com responsável único.

Condição de saída: contratos e schema versionados, migração validada em isolamento e fixtures disponíveis. Alterações posteriores de contrato devem ser coordenadas antes de prosseguir nas frentes dependentes. Esta fase antecede a implementação paralela; não dividir migrations concorrentes entre frentes.

### F2 — Implementação em frentes paralelas

- [-] F2 iniciada em 2026-11-05 após evidência F1: agentes A (motor), B/C (interfaces), E (direitos/auditoria/revisão) e coordenador D (pagamentos/integração). Testes SQL novos ainda exigem execução externa por restrição do sandbox.

| Frente | Responsabilidade e limite | Pode executar em paralelo com | Integração necessária |
| --- | --- | --- | --- |
| A — Motor de campanhas | Serviço próprio de seleção, datas, cálculo exato, revisões e sobreposição. Não editar a entrega financeira | B, C, D, E e F após F1 | D chama seus contratos; B usa suas mutações |
| B — Administração de campanhas | Rotas/templates próprios de configuração e ações administrativas; protótipo com fixtures até A estar disponível | A, C, D, E e F após F1 | Permissões e ações reais de A/E na F3 |
| C — Interface do comprador | Templates e estados de catálogo/checkout/histórico com fixtures; sem alterar preços ou gravar saldo | A, B, D, E e F após F1 | D integra dados/controllers e valida revisão da oferta |
| D — Pagamentos e direitos | Integração de pedidos, provedor, workers e livros de direitos/entregas; dono das alterações em `PaymentService`, `PageController`, `RecoveryWorker` e adaptador | A, B, C, E e F após F1, usando contratos/fixtures | Depende de A e E reais antes de validar ponta a ponta |
| E — Auditoria e revisão manual | Serviço/trilha de eventos e tela própria de casos, com decisões pelo mesmo contrato de entrega de D | A, B, C, D e F após F1 | Integração de gravações com D e ações com B na F3 |
| F — Operação e ensaios | Alertas, backup/restauração, roteiro de reset e preparação de cenários de falha em ambiente isolado | A–E após F1; inventário somente leitura pode antecipar | Ensaios completos dependem de F3; sem reset real |

- [x] A implementada no commit `09258e06` e validada externamente por Strack em 2026-11-05: 77 verificações incluindo cálculo, datas, autorização, sobreposição, idempotência, revisão da oferta, snapshots e ciclo de vida passaram. Integração financeira aprovada também no runner externo sobre `9058f608`.
- [x] B implementada no commit `54602ce0` e integração `4aeb9a23`: administração com rascunho, período/fuso, ações, prévia, histórico, autorização e CSRF. Strack reportou 13 verificações SQL administrativas e 34 de UI puras aprovadas em 2026-11-05.
- [x] C implementada nos commits `54602ce0`/`4aeb9a23` e validada por Strack em 2026-11-05: UI 34, página SQL 24 e fluxo de oferta desatualizada sem checkout passaram no runner completo sobre `9058f608`.
- [x] D integrada e validada externamente por Strack em 2026-11-06 após correção `778f001e`: campanhas 57, recovery 47, operação 36, falhas 140 e regressões aprovadas. ID/metadados do input não substituem registro persistido. Não equivale a reset integral ou cliente real.
- [x] E validada externamente por Strack em 2026-11-06: quarentena, revisão/compensação, fila persistente, paginação/alertas, proteção do estado entregue e concorrência passaram nas suítes recovery 47, operação 36 e falhas 140. Evidências no relatório de validação.
- [-] F implementada inicialmente: manifesto (`c5822e25`), backup/exportação local (`5eaf340b`), painel/relatórios e testes isolados de dump/restore. Strack confirmou preservar GOD, GM, MOD e samples com inventários/storages/casas íntegros e manter bans. Destino local `/home/tibiaserver/payment-campaign-artifacts`. Dump/restore financeiro sintético aprovado por Strack em 2026-11-06 (52 verificações); alertas/relatórios também aprovados (36). Reset integral, IDs reais protegidos e configuração/agendamento reais continuam pendentes.
- [-] A–E e componentes operacionais implementados passaram no runner externo completo de Strack em 2026-11-06; [evidências](../payment-campaigns-validation.md). A conclusão integral continua dependente das pendências de mundo/escritores/ambiente representativo e operação real, sem confundir fixture financeira com reset completo.

Condição de saída: componentes implementados e verificados localmente, sem contratos divergentes. Trabalhar em paralelo não autoriza várias frentes a editar o mesmo arquivo: reservar propriedade ou integrar essas alterações sequencialmente. Schema/contratos continuam com um único responsável. Commits incluem apenas o escopo de cada frente.

### F3 — Integração sequencial dos fluxos financeiros

- [-] F3: integração financeira inicial aprovada no runner completo externo por Strack em 2026-11-05, após correção `9058f608`. A/B/C/D/E e consumidor Lua validados nos cenários implementados. Frente F, procedimentos completos/barreiras dos demais escritores e homologação integral ainda pendentes; não marcar F2/F3 completas.
- [x] A + D + E integradas e validadas em isolamento por Strack, runner `9058f608`, em 2026-11-05: benefício, direito/entrega, evento e auditoria compartilham transação; concorrência de restituição corrigida e aprovada.
- [x] B + C usam serviços reais; autorização, sessão/CSRF e oferta desatualizada sem checkout passaram no runner completo externo `9058f608`, em 2026-11-05.
- [x] Restituição/compensação/manual integradas e testadas em SQL sintético; consumidor online testado com harness Lua. Runner completo `9058f608` aprovado por Strack em 2026-11-05. Cliente real continua pendência F4.
- [ ] Integrar o estado comercial com a fase do jogo e o procedimento de reset; pausar/encerrar campanha não executa limpeza nem perde pagamentos.
- [x] Regressões sem campanha/legadas e promoção sem restituição passaram externamente em 2026-11-06, incluindo 140 verificações de falhas/limites e a suíte legada. Evidência registrada no relatório de validação.

Condição de saída: fluxo integrado disponível para homologação isolada, sem alteração no ambiente real. Serializar mudanças/merges em arquivos compartilhados, migrations, ativação de flags e estado de fase. Não testar corridas financeiras sobre código parcialmente integrado.

### F4 — Homologação de segurança, recuperação e operação

- [-] F4 financeira e de restauração sintética aprovada externamente por Strack em 2026-11-06: falhas 140, recovery 47, operação 36, arquivo 52 e demais suítes. Homologação integral de mundo, cliente, capacidade/restore representativo e escritores ainda pendente; não marcar a fase completa.
- [ ] Executar os critérios de aceitação abaixo e toda a matriz da revisão de riscos, com resultados registrados.
- [-] Concorrência de restituição, manual/automático/webhook, 100 replays e resposta perdida após commit aprovadas externamente em 2026-11-06. Encerramento/alteração/criação têm seletor serializado e testes de oferta desatualizada; conferir a matriz completa antes de fechar o item.
- [ ] Validar aprovação tardia, duplicidade de pagamento real, estorno parcial/total e histórico completo de decisões.
- [ ] Ensaiar reset e restituição completos numa cópia isolada: contas preservadas, somente GOD/GM/MOD/samples da lista explícita mantidos, limpeza de dados dependentes e VIP/coins corretos.
- [ ] Ensaiar falha e retomada de cada etapa, falta de espaço e restauração consistente; verificar que retomada não repete reset nem restituição.
- [ ] Validar cliente online/offline, login/save/logout/reinício e dias VIP sem perda durante manutenção.
- [-] Relatórios, direitos/entregas, quarentena, exportação filtrada, alertas e decisão manual aprovados nas fixtures (operação 36, recovery 47, arquivo 52 em 2026-11-06). Conferência representativa e supervisão/agendamento reais ainda pendentes.
- [ ] Corrigir falhas encontradas e repetir somente os testes afetados e verificações necessárias para fechar os riscos.

Condição de saída: evidências revisadas e nenhum risco financeiro crítico/alto sem resolução. Cenários independentes podem rodar em paralelo somente em bancos/fixtures próprios; reset e restore não compartilham banco com outros testes.

### F5 — Preparação e ativação controlada do beta

- [-] F5 parcialmente executada por autorização expressa de Strack: campanha de coins ativada em 2026-11-06 após testes isolados e compensação auditada da compra anterior. Pendências de mundo/reset da F4 permanecem abertas; a liberação financeira não comprova esses ensaios.
- [x] Início da campanha configurado, horário de Brasília fixado, fim vazio e destino oficial ID 1 já cadastrado preservado; revisão 3 ativa em 2× com restituição para os oito pacotes de coins selecionados. VIP não participa dessa configuração.
- [ ] Publicar regras finais de coins, VIP, prazo de aprovação, pendências financeiras e restituição no site.
- [ ] Preparar backup verificado, permissões, alertas, workers e configuração; aplicar migração com campanha desativada e preservar compras existentes.
- [ ] Conferir prévia dos pacotes e plano de contingência; registrar a decisão de ativação para a configuração concreta.
- [-] Campanha ativada em produção por Strack na configuração autorizada; complemento anterior de 100 coins auditado e conferido. Primeira entrega futura com snapshot/direito e acompanhamento operacional ainda aguardam evidência. Qualquer pagamento real de homologação exige combinação específica de valor, conta e finalidade.

Condição de saída: campanha real ativa conforme autorizado, monitorada e com relatório conferido. Preparação de comunicação e operação pode ocorrer em paralelo após contratos estáveis; migrations e ativação são sequenciais. Este checklist não autoriza por si só ativação, cobrança de homologação ou operações reais; a ativação de coins autorizada está registrada em [correção do beta](../payment-campaigns-beta-correction.md), sem encerrar as demais pendências.

### F6 — Encerramento, reset e restituição no lançamento

- [ ] F6 não iniciada. Fase futura, após o beta; depende de F4 e da operação de F5.
- [ ] Encerrar campanha manualmente ou pela data, mantendo direitos e acompanhamento de pagamentos anteriores.
- [ ] Reconciliar compras, separar casos pendentes, gerar prévia por conta e conferir os totais de coins/dias VIP.
- [ ] Confirmar lista final de GOD/samples, backup e configuração real do reset; executar o procedimento concreto apenas no momento autorizado.
- [ ] Entrar em manutenção com barreira de escrita e fase persistida; realizar limpeza conforme roteiro ensaiado e marcar sua conclusão.
- [ ] Restituir coins e dias VIP pelas identidades originais de direito/lançamento, com auditoria; retomar sem duplicação em caso de falha.
- [ ] Conferir totais e pendências, abrir o servidor com VIP contado conforme regra definida e acompanhar pagamentos tardios/casos manuais.

Condição de saída: compras elegíveis conciliadas em entregas ou pendências identificadas com responsável, nunca descartadas. Encerramento, transição, reset e restituição são sequenciais; a resolução de casos independentes só pode ocorrer em paralelo usando as mesmas proteções contra duplicação da entrega automática.

## Dependências e ondas de trabalho

| Onda | Trabalho liberado | Condição para avançar |
| --- | --- | --- |
| 0 | F0; em paralelo, inventário somente leitura e preparação de cenários/documentação de F | Decisões financeiras registradas |
| 1 | F1 com responsável único por contrato/schema | Contratos, migration e fixtures validados |
| 2 | F2-A, F2-B, F2-C, F2-D, F2-E e F2-F em paralelo, com fronteiras da tabela | Componentes verificados e dependências reais disponíveis |
| 3 | F3 integra os fluxos de maneira sequencial | Ponta a ponta pronto para homologação |
| 4 | F4 com testes independentes em bancos isolados; operações destrutivas serializadas por banco | Evidências e riscos fechados |
| 5 | F5 prepara e ativa o beta; acompanhar operação | Configuração real autorizada e conferida |
| 6 | F6 em momento posterior, após encerramento do beta | Limpeza concluída antes de qualquer restituição |

As frentes são divisões de trabalho, não exigência de seis agentes simultâneos. Mudança de contrato ou schema interrompe apenas os trabalhos dependentes até atualizar o acordo; não prosseguir com versões divergentes. Testes, evidências e revisão podem ser preparados em paralelo, mas conclusões dependem do código real integrado.

## Critérios de aceitação adicionais

- [ ] Agendamento futuro, início exato, fim exato, fuso escolhido, fim nulo e mudança do fim futuro produzem a oferta correta sem depender de cron.
- [ ] Pausa, retomada e encerramento manual funcionam; finalização repetida não cria efeitos adicionais; campanha encerrada não pode ser retomada.
- [ ] Corrida entre pedido/encerramento/alteração e duas ativações simultâneas não cria regras ambíguas; oferta antiga não gera checkout com benefício reduzido sem nova confirmação.
- [ ] Sobreposição com fim nulo e produto compartilhado é bloqueada; produtos/ambientes distintos podem ter campanhas independentes, sem acumular bônus.
- [ ] Alterar 1,50× para 2,00× mantém pedidos anteriores em 1,50×. Repetir a chave de um pedido anterior não cria outro pedido nem troca sua regra.
- [ ] Pedido anterior ao início não ganha campanha após aprovação; pedido elegível aprovado antes do prazo e notificado após encerramento mantém seus direitos; dinheiro recebido fora do prazo gera caso de revisão rastreável.
- [ ] Valores inválidos, fracionários, fora de limite e adulterados pelo navegador são recusados; subtotal, checkout, entrega e restituição concordam com o snapshot.
- [ ] Normalizar configurações em UTC e validar parâmetros do servidor; relógio do navegador não altera preço, elegibilidade ou benefício.
- [ ] Compras normais sem campanha permanecem iguais ao comportamento atual. Uma campanha comum sem restituição não gera direitos ao lançamento.
- [ ] Executar também toda a homologação de duplicação, falhas, restituição, autorização, auditoria e restauração da revisão de riscos.

## Pontos a fechar antes da implementação/ativação

- [x] F0: limite operacional e rejeição de frações aprovados por Strack em 2026-11-05, conforme registro da F0.
- [x] F0: prazo de 24 horas, seleção na criação e revisão de aprovação fora do prazo aprovados por Strack em 2026-11-05; notificações atrasadas de pagamentos aprovados no prazo mantêm os direitos. Publicação do texto final continua na F5.
- [ ] F5: escolher fuso de edição, instante real de início e identidade/marco do lançamento. A data final pode continuar vazia, conforme solicitado.
- [x] F0: regras financeiras fechadas; Strack responsável por alertas e revisão manual, inclusive exceções julgadas sozinho.
- [-] F5: Strack indicou sua conta nesta sessão; resolver e conferir ID sem publicar credenciais. Em 2026-11-05 aprovou alertas somente no painel por ora, sinalização imediata de falhas críticas, revisão em até 24h, backup externo diário por 30 dias e mensal por 12 meses, exportação diária da auditoria sem exclusão automática. Strack autorizou armazenamento LOCAL por ora em 2026-11-05; raiz preparada no código: `/home/tibiaserver/payment-campaign-artifacts`. ID administrativo confirmado e configurado por Strack em 2026-11-06. Instalação administrativa real v4 autorizada e concluída por Strack em 2026-11-06, após backup conferido: administrador ID 2, campanhas desativadas, vendas habilitadas, sem reset. Navegação autenticada, agendamento e ativação/operação de campanhas continuam pendentes; isso não encerra F4 nem ativa o beta.
