# Integração de pagamentos

## Requisitos confirmados por Strack

- Recebimentos no Brasil, com Pix e cartão.
- Mercado Pago como referência de provedor.
- Coins compradas vinculadas à conta e utilizáveis na Store dentro do jogo.
- Integração envolvendo site e servidor.

## Proposta ainda não implementada

- Checkout Pro, pedidos vinculados à conta autenticada e pacotes definidos no backend.
- Webhook autenticado e consulta à API para validar aprovação, recebedor, valor, moeda e pedido.
- Crédito transacional com proteção contra entrega duplicada e registro de auditoria.
- Atualização da Store para jogadores online e crédito disponível para contas offline.
- Recuperação de pedidos pendentes e tratamento definido para reembolsos e contestações.
- Revisão das operações concorrentes de saldo: há operações de leitura seguida de sobrescrita em `src/account/account.cpp`.

## Decisões pendentes

- Pacotes, preços e eventuais bônus.
- Coins normais ou transferíveis.
- Conta Mercado Pago disponível e domínio público do site.
- Política para reembolsos e contestações após uso das coins.

## Contexto local

- Site em `crystalserver-myacc/`, com link em `/var/www/crystalserver-myacc`.
- Nenhuma integração nova foi implementada ou testada até este registro.
