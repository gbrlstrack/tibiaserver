# Revisão de riscos da promoção do beta

Revisão estática de 2026-11-05 solicitada por Strack. Contrato: [plano](plan/beta-donate.md). A campanha e sua restituição ainda não estão implementadas. Nenhum reset, migração ou teste financeiro em produção foi executado nesta revisão. A conexão com o banco real não foi validada; a existência de testes no repositório não equivale à sua execução nesta revisão.

O [plano de campanhas configuráveis](plan/payment-campaigns.md) acrescenta datas, fim opcional, pausa/encerramento manual, multiplicador exato e snapshots versionados, incluindo controle de sobreposição e concorrência com criação de pedidos. Esses requisitos complementam os controles abaixo, sem substituir a validação da restituição.

## Proteções existentes observadas no código

- `PaymentService::applyVerifiedPayment` bloqueia o pedido; `AccountWriter` bloqueia a conta. Alteração do benefício, entrega, histórico de coins e evento de atualização são gravados na mesma transação.
- O schema exige uma entrega original por pedido e por pagamento e identidade única do pagamento por provedor/ambiente/ID externo.
- O adaptador consulta o provedor e verifica recebedor, ambiente, referência, moeda e valor. A conta e o pacote não são determinados pelo corpo do webhook nem por valores monetários do navegador.
- A leitura de pedidos é restrita à conta autenticada. O webhook tem assinatura e dispara consulta ao provedor. Webhook repetido pode gerar outra tentativa de trabalho, mas não autoriza por si uma nova entrega.
- Reembolsos, contestações e pagamentos excedentes entram em revisão; não há débito ou punição automática após consumo.
- Há reconciliação de pedidos, inclusive já entregues, e testes existentes de duplicação, concorrência, rollback, consumo simultâneo e recuperação. A nova restituição exigirá cobertura própria.

Esses controles são uma base, não prova de ausência de exploração. Eles não implementam ainda o direito, a transição de fases ou a entrega do lançamento.

## Falhas e abusos a impedir antes da ativação

| Prioridade | Cenário | Requisito |
| --- | --- | --- |
| Crítica | Dois processos, clique repetido ou comando repetido entregam a restituição duas vezes | Chave única durável por direito/pedido e lançamento de destino estável; bloqueio de conta/direito; benefício, marca da entrega e auditoria na mesma transação. Um novo ID de execução não pode criar um novo lançamento nem liberar outra entrega. |
| Crítica | Admin concede manualmente e worker concede depois | Ação manual usa o mesmo serviço, direito e chave de entrega automática. Não resolver casos por edição direta de saldo ou apagando a marca de entrega. |
| Crítica | Crash entre creditar e marcar como entregue | Transação única. Se a resposta ao commit for perdida, reconectar e consultar a chave existente antes de tentar novamente. Repetição retorna resultado persistido. |
| Crítica | Worker aprova uma compra enquanto o reset zera o saldo, ou confirma compra antiga após o lançamento | Estado persistido da campanha e barreira de transição verificada por todos os escritores; pausar servidor, entregas e escritas do site; receber notificações em fila durável ou permitir retry. Direcionar cada aprovação para a fase correta. `sales_enabled=false` sozinho não interrompe entregas já iniciadas. |
| Crítica | Comprador pagou, mas a entrega do beta falhou e uma consulta filtra somente `delivered` | Reconciliação deve partir das compras/pagamentos elegíveis, não do saldo nem exclusivamente de entregas bem-sucedidas. Pagamento aprovado sem entrega exige direito/pendência rastreável e resolução, sem desaparecimento do relatório. |
| Crítica | Restore antigo apaga entregas registradas, e a execução credita novamente | Backup/restauração consistentes de contas, pedidos, pagamentos, direitos, entregas, auditoria e estado do reset. Não restaurar só uma dessas partes nem sobrepor pagamentos novos. Reconciliar com evidências externas antes de reabrir escritas. |
| Alta | Reiniciar o processo repete o reset e apaga benefícios já restituídos | Etapas persistidas e protegidas contra concorrência; retomada nunca executa a limpeza após o início das entregas. Não depender de arquivo local temporário como única marca. |
| Alta | Estorno/contestação após a geração de uma prévia ainda recebe benefício | Reconciliar com o provedor, versionar a evidência financeira e revalidar o direito ao executar. Pendências ficam bloqueadas e visíveis para revisão. Estorno posterior ao crédito gera caso auditável, sem punição/débito automático. Não há consulta remota e commit local atomicamente: detectar mudanças posteriores por reconciliação contínua. |
| Alta | Dois pagamentos reais para o mesmo pedido são tratados como uma compra sem explicar o segundo valor | Preservar ambos e encaminhar o excedente à revisão com resolução explícita. O código atual evita segunda entrega automática, mas o dinheiro excedente não pode desaparecer do atendimento. |
| Alta | Alterar preço/pacote, reativar campanha ou executar fase aplica bônus novamente | Guardar quantidade base, bônus, quantidade final e regra no pedido; aplicar 1,5 uma vez. Separar identidade de campanha/lançamento da identidade de tentativa. Checkout e histórico devem informar o mesmo benefício contratado. |
| Alta | VIP da Store ou concessão gratuita entra na restituição | Usar somente pedidos pagos do site e tipo `vip`; não usar saldo VIP atual, `premdays_purchased`, login, transferência ou uso da Store como prova de compra. |
| Alta | Logs e banco ficam sem espaço durante pagamento/entrega | Auditoria financeira no mesmo commit do benefício: se falha a auditoria, não creditar parcialmente. Falha de logs operacionais não perde a fila durável. Monitorar disco, capacidade do banco, backup e idade das pendências; rotação de logs operacionais não remove a trilha financeira. |
| Alta | Um pedido com erro prende o reconciliador e atrasa todos os demais | O wrapper atual repete um segmento quando há retry. Medir idade do pedido mais antigo, avanço do cursor e falhas; implementar isolamento de casos persistentes com fila de revisão sem abandonar o pedido afetado ou bloquear os demais. |
| Média | Histórico/caixa de moedas diverge no jogo, ou save antigo sobrescreve benefício | Reutilizar escritores seguros e conferir integração real com login/save/logout, Store, múltiplas sessões e reinício. Créditos do lançamento precisam gerar nova atualização de conta. |
| Média | VIP começa durante manutenção e jogador perde dias | Registrar marco de abertura e início/fim concedidos. Entrega repetida não muda o vencimento. Definir a regra para aprovação tardia após a abertura e não consumir dias por atraso operacional na restituição. |
| Média | IDs de personagens/contas ou permissões mudam no reset | Preservar IDs das contas e permissões; lista explícita do GOD/samples; excluir dados dependentes sem apagar histórico financeiro ou dados de autenticação. |

### Compatibilidade que precisa de alteração explícita

`myaac_payment_deliveries` e `myaac_payment_outbox` têm unicidade por `order_id`. Tentar registrar a restituição reutilizando cegamente o INSERT da entrega original viola essas chaves e pode reverter todo o crédito. Não remover as restrições atuais nem apagar a entrega do beta para contornar o problema. Criar um caminho próprio para a restituição e sua notificação, com identidade por fase e proteção equivalente.

## Trilha de auditoria exigida por Strack

### Livro de direitos e entregas

Manter registros persistentes por compra e benefício, independentes dos personagens e do saldo operacional:

- ID da conta, pedido público, pagamento externo, provedor e ambiente.
- Campanha e lançamento de destino estáveis; produto, tipo de benefício e versão da regra.
- Valor pago em centavos/moeda, quantidade original, bônus, total contratado para cada fase.
- Estado financeiro observado, valor estornado, versão/data informada pelo provedor e instante UTC da consulta. Guardar a aprovação original separadamente do estado mais recente.
- Direito previsto, bloqueado para revisão, liberado ou entregue; motivo e vínculos com a entrega original e a restituição.
- Na entrega: identificador único, saldo anterior/posterior para coins; para VIP, dias concedidos, valores anteriores/posteriores dos campos relevantes e início/vencimento do benefício.
- Autor da ação (serviço ou admin identificado), correlação com tentativa, execução e caso de suporte; instantes UTC de solicitação, processamento e confirmação.

A quantidade contratada não pode ser reescrita silenciosamente. Correções geram eventos e lançamentos compensatórios vinculados, mantendo o original. Proteger contra UPDATE/DELETE pelas credenciais de operação sempre que viável; exportar a auditoria para armazenamento separado com acesso restrito. Hash sem cópia independente não comprova integridade contra alguém que possa alterar o banco e o hash.

### Tentativas e transições

Os registros atuais de eventos contêm estado, número de tentativas e `last_error`, e pagamentos sobrescrevem o estado observado. Não preservam, por si só, toda a sequência de decisões necessária à nova campanha. `RecoveryWorker` reduz causas distintas a códigos como `payment_verification_failed`; os comandos também têm erros globais genéricos. O painel administrativo atual é uma listagem de pedidos, não uma ferramenta completa de homologação manual.

Adicionar histórico de eventos sem sobrescrita contendo: estado anterior/novo, código sanitizado específico da causa, origem da notificação/reconciliação/admin, request/correlation ID, pagamento/pedido envolvidos, tentativa, duração e resultado. Distinguir timeout, API indisponível, deadlock, limite, conta inexistente, divergência de valor/recebedor/ambiente e revisão financeira. Quando a transação falhar, o registro da tentativa deve sobreviver por um canal separado; nunca registrar uma entrega como concluída antes do commit.

Nunca gravar tokens, senhas, dados de cartão, assinatura secreta ou payloads integrais sem filtragem. Limitar dados pessoais e acesso aos relatórios. Falhas de infraestrutura devem permitir correlação sem expor exceções ou credenciais ao jogador.

### Homologação manual

- Caso com número, conta, pedido, pagamento, evidência consultada no provedor e motivo da abertura. Print isolado do jogador não autoriza crédito.
- Tela mostra o que foi comprado, entregue no beta, previsto no lançamento, efetivamente restituído e o que está pendente ou estornado.
- Ações autenticadas e autorizadas no servidor, com proteção CSRF, motivo obrigatório, chave única e bloqueio do direito; mesma rotina transacional da entrega automática.
- Registrar admin, decisão, justificativa, evidências, valores anteriores/posteriores e horário. Decisão de Strack em 2026-11-05: ele julgará sozinho os casos, inclusive exceções que aumentem o benefício contratado ou mudem destinatário. Essa decisão substitui a proposta anterior de aprovação independente. Exigir sua autorização explícita, motivo, evidências e lançamento compensatório próprio, sem reabrir a identidade original nem duplicar a restituição.
- Se já entregue, exibir o comprovante interno em vez de oferecer outra entrega. Correção adicional é um lançamento compensatório explícito, com limite e autorização próprios, sem reabrir a compra original.
- Falha técnica não encerra caso como resolvido. O jogador vê pendência e número de atendimento, não precisa pagar novamente.

## Reconciliação e monitoramento

- Cada compra paga elegível deve resultar em direito entregue, pendente ou sob revisão identificada. Não pode haver diferença sem explicação entre o relatório financeiro e o livro de direitos.
- Conferir quantidade contratada = quantidade entregue + quantidade pendente/revisão para cada benefício, considerando ajustes auditáveis. Separar produção/teste e coins/dias; não usar saldo atual como total devolvido, pois o jogador pode gastar após a abertura.
- Conferir também o sentido inverso: toda entrega possui compra elegível e nenhuma identidade de direito/lançamento está duplicada. Compras fora da campanha e pagamentos excedentes devem ter destino explícito.
- Alertar atraso de entrega, pedidos aprovados sem direito, fila parada, retries esgotados, casos manuais, avanço do reconciliador, indisponibilidade do provedor, falta de espaço e falhas de backup/exportação. Definir responsável e tempo de resposta antes de ativar.
- Registrar resumo por execução, totais por conta/benefício, casos bloqueados e checkpoints. A prévia não é autorização permanente: revalidar a situação ao executar.

## Homologação mínima antes de aceitar a campanha

Usar banco isolado. Exigir evidências de:

1. Duas entregas simultâneas e 100 repetições da mesma operação produzem um único crédito; troca de ID da tentativa não muda esse resultado.
2. Corrida entre operador manual, webhook, reconciliador e restituidor produz no máximo a entrega devida por fase.
3. Falha antes/depois de cada gravação, queda antes/depois do commit e resposta perdida permitem retomada sem perder nem duplicar benefícios, com trilha de tentativas.
4. Compra paga sem entrega no beta, pagamento duplicado real, aprovação após encerramento, notificação fora de ordem e refund parcial/total têm destino verificável.
5. Compra e aprovação em todos os limites de fase, relógio/fuso e períodos de manutenção não entregam na fase errada. Criar novo pedido de produção no lançamento não cria direito retroativo ao beta.
6. VIP consumido integralmente e várias compras do site voltam corretamente; VIP gratuito/da Store não volta. Tempo restituído não é perdido pela manutenção ou por retry.
7. Reset retomado não apaga entregas do lançamento, histórico ou contas. Backup/restauração completa e reconciliação posterior são ensaiados.
8. Acesso de outra conta, troca de parâmetros, retorno de checkout forjado, pagamento de teste, admin sem permissão e revisão repetida não autorizam crédito.
9. Falta de espaço, banco/API fora do ar, overflow, deadlock, fila longa e pedido problemático geram alertas e pendências recuperáveis, sem bloquear silenciosamente todas as compras.
10. Prévia e execução reconciliam pagamentos, direitos, entregas e logs; comprovantes de casos manuais permitem reconstruir a decisão sem credenciais ou dados excessivos.

## Decisões ainda abertas

Instante de início e fuso da campanha (fim opcional confirmado); política de aprovação tardia proposta no plano de campanhas; início do VIP e compensação de atraso operacional; tratamento de revisão financeira e exceções; responsáveis, alertas, tempo de atendimento e retenção/exportação da auditoria. Registrar e divulgar antes da abertura. Nenhuma compra paga deve ser descartada apenas por ter chegado uma notificação atrasada.
