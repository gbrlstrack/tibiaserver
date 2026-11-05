# Promoção de coins e devolução de VIP do beta

## Regra confirmada por Strack

Confirmada em 2026-11-05. Este documento é um plano; a campanha ainda não foi implementada ou ativada.

Requisitos de segurança, auditoria financeira, homologação manual e testes de falhas estão na [revisão de riscos](../beta-donate-risk-review.md). Strack exige logs suficientes para investigar e resolver casos extremos, com proteção contra prejuízo e crédito duplicado. A ativação depende da implementação e validação desses controles.

O [sistema de campanhas](payment-campaigns.md) define a configuração administrativa: início/fim com fuso explícito, fim opcional para o beta, pausa e encerramento manual, multiplicador e revisão da oferta preservada em cada pedido. Não haverá necessidade de alterar código para encerrar o beta ou ajustar o multiplicador para novas compras. O encerramento da campanha não executa reset ou restituição.

- Cada compra elegível de coins entrega 150% da quantidade do pacote durante o beta: quantidade original mais 50% de bônus.
- Após o reset, a conta compradora recebe novamente esse mesmo total no lançamento.
- Gastos durante o beta não reduzem o direito ao crédito no lançamento.
- Somente compras realizadas no site e com pagamento real aprovado são elegíveis para restituição em coins ou dias VIP. A restituição é de benefícios no lançamento, sem devolução automática de dinheiro pelo provedor.
- Devolver também o tempo VIP comprado diretamente no site durante o beta, integralmente, mesmo que já tenha sido utilizado. Somar os dias de cada pagamento elegível e concedê-los novamente após a limpeza.
- VIP comprado dentro do jogo com coins não gera restituição separada de dias VIP: sua compensação está nas coins devolvidas pela compra original no site. Não rastrear o gasto das coins para conceder novamente o produto adquirido na Store.
- O multiplicador de 150% é exclusivo das coins. VIP terá devolução de 100% dos dias comprados, sem bônus adicional confirmado.
- Exemplo de VIP: compras de 30 e 90 dias durante o beta geram 120 dias para o lançamento, independentemente do tempo restante antes do reset.
- O cálculo usa a quantidade de coins do pacote comprado, incluindo as vantagens de quantidade já existentes no catálogo; não converte novamente o preço em reais.
- Exemplo: pacote de 1.000 coins entrega 1.500 no beta e 1.500 após o reset. Não são 2.500 coins por entrega nem mais 50% sobre as 1.500.

| Quantidade do pacote atual | Entrega no beta | Crédito no lançamento |
| ---: | ---: | ---: |
| 100 | 150 | 150 |
| 300 | 450 | 450 |
| 500 | 750 | 750 |
| 1.000 | 1.500 | 1.500 |
| 3.200 | 4.800 | 4.800 |
| 5.400 | 8.100 | 8.100 |
| 10.900 | 16.350 | 16.350 |
| 27.500 | 41.250 | 41.250 |

## Base existente

- O catálogo está em `crystalserver-myacc/payments/src/Catalog.php`.
- `PaymentService.php` registra a quantidade contratada no pedido e entrega compras aprovadas por transação, com proteção contra notificações repetidas.
- `AccountWriter.php` altera coins transferíveis, registra o movimento e bloqueia a conta durante a operação.
- `myaac_payment_orders`, `myaac_provider_payments` e `myaac_payment_deliveries` preservam a relação compra/pagamento/entrega. Pedidos têm vínculo obrigatório com `accounts`, com `ON DELETE RESTRICT`.
- Essa proteção existente cobre a entrega original. É necessário um registro separado para o crédito do lançamento, sem apagar as entregas do beta.

## Implementação proposta

1. Implementar o sistema de campanhas configuráveis conforme o plano vinculado. Para o beta, configurar multiplicador 1,50× e restituição, com início definido na ativação e fim inicialmente vazio. Gravar no pedido a campanha, quantidade original, bônus e total de cada fase antes do checkout. Alterações posteriores no catálogo ou campanha não recalculam pedidos existentes.
2. Manter o preço contratado. Aplicar o bônus apenas no benefício, preservando a validação do valor pago ao provedor. Evitar multiplicar a quantidade em mais de um ponto do fluxo.
3. Na confirmação de um pagamento real elegível de compra do site, entregar o total do beta e registrar o direito ao lançamento de maneira atômica. Pagamentos de ambiente de teste não geram direitos reais. Operações da Store dentro do jogo não criam direitos de restituição de VIP ou itens.
4. Vincular o direito à conta compradora e ao pedido/pagamento de origem. Transferências, recompensas e créditos administrativos não criam novos direitos; a conta que recebe coins transferidas não herda a devolução.
5. Criar entregas por fase, com chave única para campanha, pedido e lançamento de destino. Registrar conta de destino, quantidade, saldo anterior/posterior e data. Gravar o crédito e sua marca de conclusão na mesma transação para permitir retomada sem duplicação.
6. Reutilizar a escrita transacional e o mecanismo de atualização de saldo online do sistema existente. O crédito do lançamento terá histórico próprio e não será apresentado como nova cobrança.
7. No site, mostrar quantidade original, bônus, total entregue no beta e crédito previsto/entregue no lançamento. No administrativo, disponibilizar prévia por conta, totais, pendências financeiras e relatório de execução.
8. Registrar direitos de VIP separados dos direitos de coins, usando exclusivamente pedidos elegíveis de pacotes VIP comprados no site e seus dias contratados. Não calcular a restituição a partir de `premdays`, `lastday` ou `premdays_purchased`, pois representam estado operacional e podem incluir tempo consumido ou concedido por outras origens. A restituição de VIP deve usar a mesma proteção transacional contra duplicação e respeitar os limites e o tratamento de VIP ilimitado já existentes.
9. Mostrar no site e no administrativo os dias VIP previstos e efetivamente devolvidos, separados das coins. Proposta: iniciar a contagem dos dias restituídos na abertura oficial do servidor, com instante de ativação registrado; uma preparação antecipada da base não deve consumir dias durante a manutenção. A rotina deve retomar entregas sem reiniciar ou estender indevidamente prazos já concedidos.

## Reset e preservação da identidade

A devolução deriva das compras elegíveis, nunca do saldo de coins ou do tempo VIP restante antes do reset.

Escopo confirmado por Strack em 2026-11-05:

- Preservar todas as contas, com os mesmos IDs, logins, senhas, e-mails e permissões.
- Zerar o tempo VIP das contas.
- Zerar os saldos de coins antes de conceder os créditos do lançamento.
- Decisão ampliada de Strack em 2026-11-05: apagar os demais personagens/progresso e preservar GOD, GM, MOD e samples, com inventários, storages e casas integralmente; manter bans. Conferir lista explícita de IDs antes do reset.
- Creditar os 150% de cada compra elegível na mesma conta compradora após o reset; não exigir novo cadastro nem depender da existência de um personagem.
- Depois de zerar o VIP antigo, devolver integralmente os dias VIP comprados diretamente no site durante o beta na conta compradora, com entrega registrada separadamente da entrega original do beta. Excluir dias adquiridos com coins dentro do jogo.
- Preservar pedidos, pagamentos, entregas do beta, histórico financeiro e direitos ao lançamento.

Preparação técnica do reset:

1. Produzir uma lista explícita dos IDs e nomes do GOD e dos samples que serão preservados, validada contra o banco em uso. Não usar somente nome contendo `Sample` ou proteger todos os personagens da conta do GOD: a exceção é por personagem. O schema contém Rook, Sorcerer, Druid, Paladin, Knight e Monk Sample; a lista real ainda precisa ser conferida. A consulta de inspeção em 2026-11-05 não conseguiu conectar ao banco deste ambiente; nenhum ID de produção foi validado.
2. Inventariar dependências dos personagens, incluindo itens, depósitos, inbox/Store, guilds, casas, leilões/bazaar, market, relacionamentos e dados persistidos fora das tabelas. Preparar a limpeza para não deixar itens/progresso recuperáveis nem referências a personagens apagados, preservando os dados necessários ao GOD e aos samples.
3. Abranger `coins`, `coins_transferable` e `tournament_coins` no inventário de saldos. Zerar os campos de duração VIP (`premdays` e `lastday`) e tratar os contadores/estados derivados de VIP de forma consistente, incluindo `premdays_purchased` e a marca `account/vip-system`. Manter as compras no histórico financeiro, independentemente desses campos operacionais.
4. Não desabilitar chaves estrangeiras nem apagar/recriar contas para facilitar a limpeza. Operar com servidor, workers e escritas do site pausados, seguindo um roteiro ensaiado com restauração de backup.
5. Marcar o reset como uma etapa concluída antes da restituição. A retomada do processo deve executar somente etapas pendentes, sem zerar coins ou tempo VIP que já tenham sido devolvidos.

As entregas originais e os identificadores dos pagamentos devem sobreviver ao reset. Uma notificação antiga não pode entregar novamente a compra do beta na base do lançamento. O roteamento de aprovações tardias deve considerar a fase atual e conceder cada benefício apenas no destino correto.

## Pendências para fechar antes da ativação

- Instante de início e fuso horário; fim opcional confirmado, sem exigir conhecer a duração do beta. Fechar a política de aprovação dos pedidos conforme proposta do sistema de campanhas.
- Lista real de IDs do GOD e samples, dependências da limpeza e tratamento dos estados derivados de VIP; preservar as contas já está confirmado.
- Compras anteriores à campanha: não incluir retroativamente sem decisão explícita.
- Regra aprovada em 2026-11-05: VIP restituído começa na abertura oficial; aprovação ou restituição posterior concede dias integrais a partir da entrega, sem perda por atraso operacional.
- Regra aprovada em 2026-11-05 para cancelamentos, reembolsos parciais/totais e contestações: bloquear o crédito afetado pendente para revisão manual e registrar a decisão; manter a política existente de não debitar nem punir automaticamente após consumo.
- Validar a faixa e precisão do multiplicador e a proposta de bloquear combinações que geram fração de coin, conforme sistema de campanhas. O beta de 1,50× nos pacotes atuais gera inteiros exatos.

## Sequência de entrega e validação

1. Implementar migração, serviço e painel de campanhas, cálculo exato e registro dos direitos em ambiente isolado, seguindo os critérios de aceitação do plano de campanhas.
2. Integrar catálogo, checkout, confirmação e telas, com campanha desativada por padrão.
3. Testar compra aprovada, compra fora do período, pagamento de teste, repetição de notificações, falha antes/depois do commit, aprovação tardia e revisão financeira.
4. Ensaiar o reset numa cópia do banco: contas e credenciais permanecem; somente os personagens explicitamente protegidos sobrevivem; demais personagens e seus dados são removidos; VIP e saldos são zerados; comprador que gastou tudo recebe o total; destinatário de transferência não ganha direito; execução repetida/concorrente não duplica saldo; falha parcial permite retomada sem repetir o reset; conta sem personagem recebe corretamente.
5. Testar que notificações antigas e workers reiniciados após o reset não reentregam benefícios do beta. Conferir saldos online/offline e os limites numéricos existentes.
   Para VIP, testar tempo totalmente consumido, múltiplas compras somadas, conta sem personagem, execução repetida/concorrente, recuperação de falha, início na abertura, aprovação tardia, limites de duração e conta com VIP ilimitado. Conferir que tempo gratuito e VIP comprado com coins na Store não geram restituição de dias. Em conta com VIP das duas origens, restituir somente os dias comprados no site e as coins das compras elegíveis, sem duplicar benefícios da Store. Conferir que restituições não são perdidas por login/save do servidor.
6. Antes da ativação, fechar pendências e publicar regras e exemplo no site.
7. Antes do reset real, pausar operações que alteram saldos, reconciliar pagamentos e pendências, gerar relatório e backup verificado no destino local aprovado por Strack por ora. Ensaiar restauração.
8. Executar o reset planejado, conferir a associação das contas, simular os créditos, comparar totais com o histórico e só então executar a entrega do lançamento. Retomar serviços após conferir resultados e pagamentos tardios.

## Texto proposto para divulgação

Durante o beta, compre Tibia Coins e receba 50% de bônus. Após o reset, no lançamento oficial, a conta compradora receberá novamente todas as coins das compras elegíveis, incluindo o bônus, mesmo que tenham sido utilizadas no beta. Exemplo: compre 1.000 coins, receba 1.500 no beta e receba novamente 1.500 no lançamento. O tempo comprado diretamente em pacotes VIP durante o beta também será devolvido integralmente, mesmo que tenha sido utilizado: comprou 30 dias, recebe novamente 30 dias no lançamento. As contas serão mantidas; personagens de jogadores, progresso, tempo VIP e saldos do beta serão apagados. As coins da promoção e os dias VIP elegíveis serão restituídos após essa limpeza.

Somente compras feitas no site participam da restituição. VIP adquirido com coins dentro do jogo não terá devolução separada de dias VIP, pois as coins da compra elegível no site já serão restituídas.

Complementar o anúncio com período, regras de aprovação tardia e condições financeiras depois que essas decisões forem fechadas.
