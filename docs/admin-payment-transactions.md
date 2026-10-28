# Transações de pagamentos no painel administrativo

Correção de 2026-10-28 solicitada por Strack para
`https://strackot.com.br/admin/?p=pag_transactions`.

## Causa e correção

A rota ainda consultava `pagseguro_transactions` e encerrava a resposta quando
a tabela não existia. A instalação ativa usa Mercado Pago e armazena os pedidos
em `myaac_payment_orders`; não possui a tabela do PagSeguro.

A mesma rota agora lista os pedidos atuais e os respectivos estados financeiro,
de entrega e de checkout. Exibe a conta, Coins ou dias de VIP, preço registrado
no pedido e data de criação. Não consulta preços do catálogo legado.

O filtro inicial é produção. Testes e todos os ambientes podem ser selecionados
explicitamente. A paginação limita o resultado a 50 pedidos por página. Filtros
inválidos usam os valores padrão, e nomes de contas são escapados no HTML.
Ausência do schema e resultados vazios mostram mensagens sem interromper o painel.

O controle de acesso continua no roteador administrativo existente. O relatório
executa somente SELECT: não cria cobranças, altera saldos, concede benefícios,
reconcilia pagamentos ou instala tabelas do sistema antigo.

## Validação

- Lint PHP e `git diff --check`.
- `php crystalserver-myacc/payments/tests/admin-transactions.php`: 14 verificações
  em banco sintético, com tabelas temporárias exclusivas da conexão. Cobertura:
  produção/teste/todos, paginação e limites, VIP e preço, estados distintos,
  escape de HTML, entradas malformadas, resultado vazio e schema ausente.
- Renderização com Twig e consultas reais de leitura: 1 pedido em produção,
  8 de teste e 9 no filtro de todos os ambientes, sem falhas.
- GET público da rota retornou HTTP 200 com o formulário de login. A renderização
  autenticada foi exercitada diretamente pelo PHP; não foi criada sessão de
  administrador para o teste HTTP.
