# Integração de pagamentos

## Requisitos confirmados por Strack

- Recebimentos no Brasil, com Pix e cartão.
- Mercado Pago como referência de provedor.
- Coins compradas vinculadas à conta e utilizáveis na Store dentro do jogo.
- Compra de tempo VIP vinculada à conta, com entrega automática e imediata após a confirmação de aprovação do pagamento.
- Integração envolvendo site e servidor.

## Pacotes de compra confirmados por Strack

Os valores são em reais (BRL). A quantidade de coins indicada é o total entregue por pacote.

| Coins | Preço |
| ---: | ---: |
| 100 | R$ 10,00 |
| 300 | R$ 30,00 |
| 500 | R$ 50,00 |
| 1.000 | R$ 100,00 |
| 3.200 | R$ 300,00 |
| 5.400 | R$ 500,00 |
| 10.900 | R$ 1.000,00 |
| 27.500 | R$ 2.500,00 |

## Pacotes de tempo VIP confirmados por Strack

Os valores são em reais (BRL).

| Tempo VIP | Preço |
| ---: | ---: |
| 30 dias | R$ 36,00 |
| 90 dias | R$ 102,00 |
| 180 dias | R$ 194,00 |
| 360 dias | R$ 367,00 |

Após a confirmação de aprovação do pagamento pelo provedor, a conta compradora deve receber imediatamente e de forma automática o tempo VIP contratado, sem intervenção manual. A entrega deve funcionar com o jogador online ou offline e refletir no site e no servidor, sem exigir novo login para ativar o VIP de um jogador online.

A confirmação e a entrega seguem as mesmas validações dos pagamentos de coins: retornar à página de sucesso não comprova pagamento, e notificações repetidas não podem conceder o tempo VIP novamente.

## Proposta ainda não implementada

- Checkout Pro, pedidos vinculados à conta autenticada e pacotes definidos no backend.
- Webhook autenticado e consulta à API para validar aprovação, recebedor, valor, moeda e pedido.
- Entrega transacional de coins ou tempo VIP, conforme o produto comprado, com proteção contra entrega duplicada e registro de auditoria.
- Atualização da Store para jogadores online e crédito disponível para contas offline.
- Recuperação de pedidos pendentes e tratamento definido para reembolsos e contestações.
- Revisão das operações concorrentes de saldo: há operações de leitura seguida de sobrescrita em `src/account/account.cpp`.

## Decisões pendentes

- Coins normais ou transferíveis.
- Conta Mercado Pago disponível e domínio público do site.
- Política para reembolsos e contestações após uso das coins ou do tempo VIP.

## Contexto local

- Site em `crystalserver-myacc/`, com link em `/var/www/crystalserver-myacc`.
- Nenhuma integração nova foi implementada ou testada até este registro.
