# Campanhas de compras do site

## Escopo e estado

Planejamento de 2026-11-05, ainda sem implementação ou ativação. Strack solicitou campanhas configuráveis com datas de início/fim, encerramento manual para erros, possibilidade de beta sem data de término conhecida e multiplicador. Este plano amplia o [beta](beta-donate.md) e incorpora os controles da [revisão de riscos](../beta-donate-risk-review.md).

Requisitos confirmados:

- Administração de campanhas sem alterar código para mudar datas ou multiplicador.
- Data/hora de início e término configuráveis, com fim opcional. Uma campanha sem fim permanece disponível até encerramento manual.
- Possibilidade de encerramento manual antes da data programada, inclusive por erro.
- Multiplicador da quantidade de coins: beta em 1,50×, equivalente a 150% do pacote e 50% de bônus. O preço em reais permanece o contratado no pacote.
- Beta: restituição após reset da quantidade de coins já multiplicada e de 100% dos dias VIP comprados diretamente no site. VIP da Store continua excluído.
- Alterações/encerramento da campanha não apagam direitos de compras existentes.

As decisões técnicas abaixo são propostas para implementação. Não existem datas reais de beta ou lançamento configuradas por este documento.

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
| Prazo de aprovação do pedido | Política versionada, registrada no pedido e divulgada | Proposta inicial de 24 horas, a confirmar |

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
- Proposta de faixa operacional inicial: 1,00× a 10,00×; confirmar o limite antes da implementação. Rejeitar zero, negativos, formato ambíguo, valores fora da faixa, mais de duas casas e entradas não numéricas. Exibir o bônus derivado, sem um segundo campo de percentual independente.
- Validar limites numéricos, quantidade do pacote e crédito final. Antes de ativar, apresentar a tabela completa de pacotes e quantidades. Proposta para frações: impedir ativação de combinação pacote/multiplicador que produza fração de coin, em vez de arredondar silenciosamente. Os pacotes atuais e 1,50× geram inteiros exatos.
- Após a primeira compra, ambiente, política de restituição e lançamento de destino ficam fixos. Datas futuras permitidas, produtos e multiplicador mudam por nova revisão para pedidos futuros, com histórico. As revisões anteriores permanecem consultáveis.
- Pedido registra ID/revisão da campanha, pacote e quantidade originais, multiplicador exato, bônus, total contratado, preço/moeda, restituição prometida e prazo de aprovação. O webhook não consulta a campanha atual para recalcular esse pedido.
- Repetir a criação com a mesma chave idempotente retorna o pedido original, mesmo que a campanha já tenha terminado. Uma tentativa nova usa a oferta vigente e não reutiliza regras de pedido antigo.

## Elegibilidade e pagamentos após o encerramento

Proposta: selecionar a campanha ao criar o pedido no servidor, enquanto ela aceita novas adesões. O pagamento real aprovado confirma o direito; a chegada do webhook não determina a campanha. Isso protege pagamentos iniciados legitimamente antes do encerramento e evita usar indisponibilidade de notificação para retirar a oferta.

Gravar um prazo de aprovação por pedido, proposto inicialmente em 24 horas da criação, sem encurtá-lo por encerramento manual posterior. Preferências/links devem ter expiração compatível quando o provedor permitir. Antes de implementar essa integração, validar o suporte do provedor e definir a política pública. Expiração local não comprova que o provedor deixou de aceitar dinheiro.

Consultar a data de aprovação efetiva no provedor, além da data de última atualização já tratada hoje. Se a aprovação ocorreu dentro do prazo e a notificação chegou dias depois, cumprir o contrato original. Se o pagamento ocorreu fora do prazo, encaminhar para revisão com os termos e valores originais: não ignorar a cobrança, retirar silenciosamente o bônus ou obrigar nova compra. Decisão e eventual compensação devem ser explícitas e auditadas.

Criar um pedido com campanha não significa crédito imediato ou direito definitivo sem pagamento. Compras fora de período, testes e pendências não são entregas concluídas. Conciliação financeira e direitos seguem a revisão de riscos.

## Campanha comercial e transição do beta

Separar o estado da promoção (aceitar novos pedidos) da fase do jogo/restituição (`beta`, `reset_em_manutencao`, `lancamento`). Encerrar a promoção não altera a fase do jogo nem autoriza devolver benefícios.

- Durante o beta, um pagamento elegível entrega o benefício contratado e registra a promessa do lançamento.
- Na manutenção, os escritores não devem conceder benefício que será imediatamente apagado; manter pagamentos em processamento pendente, com fila durável e estado verdadeiro para o jogador.
- Após o reset, cada aprovação legítima de pedido do beta é encaminhada para o destino correto e recebe no máximo o benefício devido no lançamento. Não conceder uma entrega do beta sobre a base limpa e depois mais uma restituição do mesmo benefício.
- A restituição usa a quantidade final contratada do pedido, sem multiplicá-la novamente, e mantém a mesma identidade estável mesmo que campanha seja encerrada ou uma execução seja repetida.

## Componentes e execução proposta

1. Migração explícita e versionada: campanhas, revisões/ações administrativas, vínculo/snapshot dos pedidos, direitos e entregas por fase. Preservar pedidos antigos com regra original; não atribuir promoção retroativamente.
2. Serviço único de seleção/cálculo, validação de sobreposição e ações administrativas transacionais. Não alterar o catálogo fixo para representar um bônus temporário.
3. Tela administrativa com formulário de período/fuso e fim opcional, seleção de produtos, multiplicador, restituição, prévia e histórico. Indicador visível **Sem data de término — encerre manualmente**.
4. Catálogo/checkout/histórico do jogador exibem oferta, quantidade base/final, período e restituição prometida; tratar oferta desatualizada antes de criar cobrança.
5. Integrar snapshots e fase às confirmações, reconciliação, atualização online, livros de direitos e revisão manual. Preservar o preço validado pelo provedor.
6. Homologar em banco isolado; documentar evidências e operação; somente depois configurar campanha real. Este plano não autoriza execução de reset ou ativação de campanha em produção.

## Critérios de aceitação adicionais

- Agendamento futuro, início exato, fim exato, fuso escolhido, fim nulo e mudança do fim futuro produzem a oferta correta sem depender de cron.
- Pausa, retomada e encerramento manual funcionam; finalização repetida não cria efeitos adicionais; campanha encerrada não pode ser retomada.
- Corrida entre pedido/encerramento/alteração e duas ativações simultâneas não cria regras ambíguas; oferta antiga não gera checkout com benefício reduzido sem nova confirmação.
- Sobreposição com fim nulo e produto compartilhado é bloqueada; produtos/ambientes distintos podem ter campanhas independentes, sem acumular bônus.
- Alterar 1,50× para 2,00× mantém pedidos anteriores em 1,50×. Repetir a chave de um pedido anterior não cria outro pedido nem troca sua regra.
- Pedido anterior ao início não ganha campanha após aprovação; pedido elegível aprovado antes do prazo e notificado após encerramento mantém seus direitos; dinheiro recebido fora do prazo gera caso de revisão rastreável.
- Valores inválidos, fracionários, fora de limite e adulterados pelo navegador são recusados; subtotal, checkout, entrega e restituição concordam com o snapshot.
- Normalizar configurações em UTC e validar parâmetros do servidor; relógio do navegador não altera preço, elegibilidade ou benefício.
- Compras normais sem campanha permanecem iguais ao comportamento atual. Uma campanha comum sem restituição não gera direitos ao lançamento.
- Executar também toda a homologação de duplicação, falhas, restituição, autorização, auditoria e restauração da revisão de riscos.

## Pontos a fechar antes da implementação/ativação

- Aprovar limite operacional do multiplicador e rejeição de frações como propostos.
- Definir política pública e prazo de aprovação; proposta de 24 horas, sem prejudicar notificações atrasadas de pagamentos aprovados no prazo.
- Escolher fuso de edição, instante real de início e identidade/marco do lançamento. A data final pode continuar vazia, conforme solicitado.
- Fechar as pendências financeiras/operacionais restantes do plano do beta e responsáveis pelos alertas/revisão manual.
