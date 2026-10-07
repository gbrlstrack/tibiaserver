# Revisão independente do sistema de pagamentos

Data: 2026-10-07. Revisão do backend PHP, adapter Mercado Pago, workers,
schema e interface do MyAAC, então mantido na cópia isolada
`build/payments-site`. O código foi integrado depois em `crystalserver-myacc/`.
As regras de produto são as confirmadas por Strack em `payments-contract.md`.

## Escopo e método

Inspeção de código sem alterar a implementação ou o banco. O teste puro
`payments/tests/provider.php` foi executado novamente após as correções:
45 verificações passaram. Resultados SQL abaixo foram executados e
informados pelo coordenador, em MariaDB isolado; não foram repetidos pelo
revisor para evitar concorrência com os demais agentes.

Não foi identificado bypass de titularidade, CSRF ou preço nos caminhos
inspecionados. A conta vem da sessão MyAAC; consultas filtram o titular;
preço e quantidade vêm do catálogo; retorno do checkout não concede
benefícios. O adapter consulta host fixo e valida identidade, ambiente,
recebedor, BRL, valor e versão do pagamento. O webhook valida HMAC e
persiste recebimento antes do HTTP 200. Concessão, histórico e outbox
compartilham a transação. Essas observações descrevem o código examinado,
sem substituir homologação com o provedor ou cliente real.

## Achados e correções

| Prioridade | Cenário identificado | Tratamento verificado |
| --- | --- | --- |
| P1 | Pedidos não guardavam ambiente; troca de configuração podia misturar histórico, checkout e entregas de teste/produção. | Schema 002 guarda `environment` no pedido e inclui ambiente na unicidade da idempotência. Serviço filtra criação, leitura, histórico e entrega; worker filtra checkout e reconciliação. Commits do site `5174eed` e `ce6effa`; migração sob responsabilidade do coordenador. Bancos separados continuam necessários: entregas de teste alteram as contas do banco configurado. |
| P2 | Recuperar preferência apagava `review_reason`, inclusive revisão financeira recebida por webhook. | `savePreference` altera somente dados do checkout e preserva revisão financeira (`ce6effa`). |
| P2 | Criação incerta encaminhada a revisão manual aparecia como aguardando confirmação. | A macro da interface passou a considerar `checkout_state=manual_review` (`52e4eee`). O ajuste posterior conserva a prioridade da entrega legítima quando a única revisão é do checkout (`034a292`). |
| P2 | Um resultado permanentemente inválido abortava a reconciliação das demais tentativas daquele pedido. | Falhas são isoladas por pagamento e geram evento durável sanitizado; a leitura das outras tentativas continua (`ce6effa`). Falha da recuperação do checkout também não interrompe a parte financeira. |
| P2 | Limite fixo de 500 resultados, reiniciado em zero, deixava pagamentos antigos permanentemente fora da reconciliação. | Cursor `reconcile_offset` persistido por pedido, paginação limitada por execução e ordenação por ID ascendente; varreduras retomam e reiniciam ao alcançar o fim (`ce6effa`, schema 002). O limite defensivo adicional de 10.000 gera evento de revisão; não equivale a suporte ilimitado. |
| P2 | Após aprovação tardia válida, checkout ainda em revisão escondia o benefício entregue na interface. | Revisão apenas do checkout só tem prioridade enquanto a entrega não foi concluída; revisão financeira continua prioritária. Caso adicionado ao teste Twig (`034a292`). |
| P3 | Expiração bloqueava checkout inicial, mas não atualizava o estado apresentado. | Reconciliação persiste expiração de pedidos ainda não entregues, sem revisão financeira. Link não é oferecido para pedido expirado; snapshot `pending` não desfaz a expiração. Aprovação tardia válida continua entregável (`034a292`). |

O coordenador informou teste em MariaDB com 606 tentativas, incluindo
resultado inválido, preservação de revisão financeira, expiração e
aprovação tardia, aprovado. Também informou recuperação com 15 verificações
e página com 17 verificações. O revisor conferiu novamente as condições
da macro e as transições de expiração no código, sem repetir escrita SQL.

Os achados objetivos acima foram tratados na implementação examinada.
O coordenador também registrou proteção CLI das entradas de teste e
migração (`981e2f1`); testes não devem ser executáveis pelo navegador.

## Limites de validação e checkpoints

- Não há aplicação Mercado Pago ou domínio HTTPS disponíveis. Assinaturas,
  consultas e criação/recuperação de preferências foram exercitadas com
  transporte simulado. Contratos de respostas, ordenação e paginação reais
  permanecem sujeitos à homologação externa.
- Twig foi renderizado nos testes informados; navegação completa em
  navegador com sessão MyAAC real ainda precisa ser exercitada.
- Não foi validada nesta revisão a atualização dos benefícios e saldo em
  cliente de jogo real, nem a duração completa da entrega e propagação
  online. A meta de 5 segundos mais 5 segundos ainda exige medição.
- Workers supervisionados, alertas, recuperação operacional e ensaio de
  implantação/restauração devem seguir o roteiro de operação. Registro de
  falha em revisão não representa resolução financeira automática.
- Esta revisão não autoriza habilitar vendas ou aplicar migrações no site de
  produção. O código está integrado no repositório principal, mas a ativação
  depende de homologação e implantação controlada.

CP3 completo e os checkpoints externos/de produção permanecem abertos.
Os testes locais e as correções acima não demonstram homologação externa.
