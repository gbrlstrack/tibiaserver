# Promoção de coins do beta

## Regra confirmada por Strack

Confirmada em 2026-11-05. Este documento é um plano; a campanha ainda não foi implementada ou ativada.

- Cada compra elegível de coins entrega 150% da quantidade do pacote durante o beta: quantidade original mais 50% de bônus.
- Após o reset, a conta compradora recebe novamente esse mesmo total no lançamento.
- Gastos durante o beta não reduzem o direito ao crédito no lançamento.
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

1. Definir uma campanha com identificador, período, fuso horário e regra versionada. Gravar no pedido a campanha, quantidade original, bônus e total de cada fase antes do checkout. Alterações posteriores no catálogo ou campanha não recalculam pedidos existentes.
2. Manter o preço contratado. Aplicar o bônus apenas no benefício, preservando a validação do valor pago ao provedor. Evitar multiplicar a quantidade em mais de um ponto do fluxo.
3. Na confirmação de um pagamento real elegível, entregar o total do beta e registrar o direito ao lançamento de maneira atômica. Pagamentos de ambiente de teste não geram direitos reais.
4. Vincular o direito à conta compradora e ao pedido/pagamento de origem. Transferências, recompensas e créditos administrativos não criam novos direitos; a conta que recebe coins transferidas não herda a devolução.
5. Criar entregas por fase, com chave única para campanha, pedido e lançamento de destino. Registrar conta de destino, quantidade, saldo anterior/posterior e data. Gravar o crédito e sua marca de conclusão na mesma transação para permitir retomada sem duplicação.
6. Reutilizar a escrita transacional e o mecanismo de atualização de saldo online do sistema existente. O crédito do lançamento terá histórico próprio e não será apresentado como nova cobrança.
7. No site, mostrar quantidade original, bônus, total entregue no beta e crédito previsto/entregue no lançamento. No administrativo, disponibilizar prévia por conta, totais, pendências financeiras e relatório de execução.

## Reset e preservação da identidade

A devolução deriva das compras elegíveis, nunca do saldo restante antes do reset.

Escopo confirmado por Strack em 2026-11-05:

- Preservar todas as contas, com os mesmos IDs, logins, senhas, e-mails e permissões.
- Zerar o tempo VIP das contas.
- Zerar os saldos de coins antes de conceder os créditos do lançamento.
- Apagar todos os personagens, exceto o GOD e os personagens sample usados como modelos de criação.
- Creditar os 150% de cada compra elegível na mesma conta compradora após o reset; não exigir novo cadastro nem depender da existência de um personagem.
- Preservar pedidos, pagamentos, entregas do beta, histórico financeiro e direitos ao lançamento.

Preparação técnica do reset:

1. Produzir uma lista explícita dos IDs e nomes do GOD e dos samples que serão preservados, validada contra o banco em uso. Não usar somente nome contendo `Sample` ou proteger todos os personagens da conta do GOD: a exceção é por personagem. O schema contém Rook, Sorcerer, Druid, Paladin, Knight e Monk Sample; a lista real ainda precisa ser conferida. A consulta de inspeção em 2026-11-05 não conseguiu conectar ao banco deste ambiente; nenhum ID de produção foi validado.
2. Inventariar dependências dos personagens, incluindo itens, depósitos, inbox/Store, guilds, casas, leilões/bazaar, market, relacionamentos e dados persistidos fora das tabelas. Preparar a limpeza para não deixar itens/progresso recuperáveis nem referências a personagens apagados, preservando os dados necessários ao GOD e aos samples.
3. Abranger `coins`, `coins_transferable` e `tournament_coins` no inventário de saldos. Zerar os campos de duração VIP (`premdays` e `lastday`) e tratar os contadores/estados derivados de VIP de forma consistente, incluindo `premdays_purchased` e a marca `account/vip-system`. Manter as compras no histórico financeiro, independentemente desses campos operacionais.
4. Não desabilitar chaves estrangeiras nem apagar/recriar contas para facilitar a limpeza. Operar com servidor, workers e escritas do site pausados, seguindo um roteiro ensaiado com restauração de backup.
5. Marcar o reset como uma etapa concluída antes da restituição. A retomada do processo deve executar somente etapas pendentes, sem zerar coins que já tenham sido devolvidas.

As entregas originais e os identificadores dos pagamentos devem sobreviver ao reset. Uma notificação antiga não pode entregar novamente a compra do beta na base do lançamento. O roteamento de aprovações tardias deve considerar a fase atual e conceder cada benefício apenas no destino correto.

## Pendências para fechar antes da ativação

- Início/fim do beta e fuso horário; regra de elegibilidade por criação ou aprovação do pagamento e prazo para aprovações tardias.
- Lista real de IDs do GOD e samples, dependências da limpeza e tratamento dos estados derivados de VIP; preservar as contas já está confirmado.
- Compras anteriores à campanha: não incluir retroativamente sem decisão explícita.
- VIP terá seu tempo zerado no reset. A promoção confirmada cobre coins; não foi definido benefício compensatório para compras diretas de dias VIP. Informar essa condição na oferta e fechar essa política antes de vender VIP durante o beta. VIP e itens adquiridos com coins no beta não geram devoluções adicionais de coins.
- Proposta para cancelamentos, reembolsos parciais/totais e contestações: bloquear o crédito afetado para revisão manual e registrar a decisão; manter a política existente de não debitar nem punir automaticamente após consumo.
- Os pacotes atuais permitem cálculo inteiro exato. Se forem criados pacotes com quantidades ímpares, definir e registrar arredondamento antes de oferecê-los.

## Sequência de entrega e validação

1. Implementar migração, campanha, cálculo e registro dos direitos em ambiente isolado.
2. Integrar catálogo, checkout, confirmação e telas, com campanha desativada por padrão.
3. Testar compra aprovada, compra fora do período, pagamento de teste, repetição de notificações, falha antes/depois do commit, aprovação tardia e revisão financeira.
4. Ensaiar o reset numa cópia do banco: contas e credenciais permanecem; somente os personagens explicitamente protegidos sobrevivem; demais personagens e seus dados são removidos; VIP e saldos são zerados; comprador que gastou tudo recebe o total; destinatário de transferência não ganha direito; execução repetida/concorrente não duplica saldo; falha parcial permite retomada sem repetir o reset; conta sem personagem recebe corretamente.
5. Testar que notificações antigas e workers reiniciados após o reset não reentregam benefícios do beta. Conferir saldos online/offline e os limites numéricos existentes.
6. Antes da ativação, fechar pendências e publicar regras e exemplo no site.
7. Antes do reset real, pausar operações que alteram saldos, reconciliar pagamentos e pendências, gerar relatório e backup verificado fora da VPS. Ensaiar restauração.
8. Executar o reset planejado, conferir a associação das contas, simular os créditos, comparar totais com o histórico e só então executar a entrega do lançamento. Retomar serviços após conferir resultados e pagamentos tardios.

## Texto proposto para divulgação

Durante o beta, compre Tibia Coins e receba 50% de bônus. Após o reset, no lançamento oficial, a conta compradora receberá novamente todas as coins das compras elegíveis, incluindo o bônus, mesmo que tenham sido utilizadas no beta. Exemplo: compre 1.000 coins, receba 1.500 no beta e receba novamente 1.500 no lançamento. As contas serão mantidas; personagens de jogadores, progresso, tempo VIP e saldos do beta serão apagados. As coins da promoção serão creditadas após essa limpeza.

Complementar o anúncio com período, regras de aprovação tardia e condições financeiras depois que essas decisões forem fechadas.
