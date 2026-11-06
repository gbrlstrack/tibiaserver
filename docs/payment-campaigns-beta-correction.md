# Correção aprovada da campanha beta

Em 2026-11-06, Strack confirmou o diagnóstico e autorizou duas ações distintas:

- Novas compras da campanha `beta-2026`: 2× coins, preço preservado, restituição do total contratado no lançamento oficial já cadastrado, ID 1, nome `Devolução do beta para o lançamento`. Os pacotes participantes atuais são preservados; VIP participante mantém a quantidade de dias e recebe a promessa de restituição.
- Compra normal anterior de R$ 10 da conta ID 2: complemento aditivo de 100 coins por compensação auditada. A entrega original de 100, seu pedido e seu pagamento permanecem intactos. Isso não cria retroativamente um snapshot ou direito de restituição para a compra antiga.

## Execução privada na VPS

Os identificadores do pedido e pagamento ficaram apenas no roteiro privado, modo 0600, fora do Git:

```sh
bash /home/tibiaserver/payment-campaign-artifacts/beta-correction-20261106.sh --check
```

Essa opção consulta o pedido, confere o pagamento atual por GET no provedor e apresenta a configuração prevista. Não altera a campanha, o saldo ou o contrato.

A execução já autorizada usa:

```sh
bash /home/tibiaserver/payment-campaign-artifacts/beta-correction-20261106.sh --apply
```

O roteiro executa primeiro a suíte completa no banco temporário, sem herdar a configuração produtiva. Qualquer falha interrompe o fluxo antes dos efeitos reais. Depois confere os bloqueios da ativação, concede o complemento pela compensação existente e configura o destino/promessa da campanha antes de publicar a flag geral. Uma cópia privada da configuração anterior é preservada. Não abre o lançamento, não executa reset nem altera a permissão de vendas.

Compensação e ativação são etapas separadas: se a segunda falhar, a primeira pode já ter sido concluída. A mesma solicitação pode ser repetida sem duplicar o complemento; o recibo existente identifica o crédito. Não executar concessões alternativas ou alterar os termos do pedido para contornar uma falha. Conferir os resultados antes de qualquer ajuste adicional.

Depois da ativação, recarregar a página de compras para visualizar a nova oferta. Pedidos e links de pagamento antigos conservam seus termos. O pacote participante de 100 coins deve mostrar total de 200 e restituição; essa conferência não exige criar ou pagar outro pedido.

## Evidência

O diagnóstico produtivo foi enviado por Strack. A preparação e verificações locais não equivalem a execução financeira real. Os novos testes SQL precisam passar na VPS pelo runner, que é obrigatório no próprio roteiro antes da aplicação. A conclusão real depende dos recibos enviados após a execução; ainda não foi registrada nesta preparação.


Preparação concluída nos commits `28289d74` (ativação) e `3c091ee2` (compensação/guard/runner). O roteiro privado foi conferido com `bash -n`, modo 0600, configuração produtiva removida do ambiente durante os testes. Lint e verificações locais passaram: 11 de argumentos/autorização do complemento, 10 de publicação privada da flag, 15 de acesso, 42 de interface e 7 puras de integração de campanhas. Os novos cenários SQL ainda não foram executados pelo agente; o runner os exige antes de qualquer efeito do roteiro real.

O helper de ativação recusa outras campanhas habilitadas/pausadas, alteração concorrente da configuração/revisão, promessa já contratada incompatível e destino já aberto ou com reset iniciado. O complemento exige identidade, valor, aprovação sem estorno e versão atual do pagamento no provedor, revalidada sob os mesmos locks da concessão. Uma compensação concluída retorna seu comprovante original nas repetições, inclusive se houver atualização financeira posterior; não há débito automático.


## Rodada externa e bloqueio encontrado

Strack executou o roteiro na VPS: todas as suítes passaram, incluindo 237 verificações do complemento (rollback, concorrência, 200 repetições e resposta perdida) e 30 de ativação, além de 15 de administração e 42 de interface. A etapa seguinte recusou `other_launch_configured`: o ambiente produtivo já tinha `launch_id=1`, enquanto a busca pelo código esperado `lancamento-oficial` não encontrou destino. A campanha continuava revisão 2, apenas os oito pacotes de coins participantes, restituição desligada e flag geral falsa.

O roteiro parou ANTES do complemento e da ativação: essa execução não concedeu os 100 coins nem publicou a configuração. O cadastro já existente precisa ser identificado antes de definir o vínculo correto; não remover ou renomear o destino sem conferir seu uso. A consulta `activate-beta-campaign.php --check --summary` agora apresenta o lançamento configurado e os disponíveis, além de contagens de direitos e etapas de reset, sem alterar dados. Esse acréscimo é diagnóstico e não remove o bloqueio.


## Reutilização do destino já cadastrado

A consulta externa identificou o lançamento ID 1, nome `Devolução do beta para o lançamento`, vinculado ao ambiente produtivo, sem abertura, reset, direitos ou etapas de reset. O bloqueio era apenas a expectativa de outro código. O helper aceita agora `--launch-id=ID` para reutilizar explicitamente o destino já vinculado ao mesmo ambiente, preservando seu nome e código; não cria um destino alternativo nem troca a identidade existente. IDs ausentes, de outro ambiente ou diferentes do vínculo atual continuam recusados. Os demais controles de pagamento, promessa, fase, reset e concorrência permanecem obrigatórios.

O roteiro privado está fixado em `--launch-id=1` tanto na consulta como na aplicação. Não precisa alterar os comandos operacionais documentados acima. Foram preparados cenários SQL para cadastro existente com nome/código diferentes, preservação do ID, oferta real com restituição e recusa de ID ausente. Lint, dez verificações puras da ativação e onze do complemento passaram localmente; o cenário SQL novo será executado pelo próprio roteiro antes dos efeitos reais. Nenhuma aplicação produtiva foi presumida.


## Conclusão externa da correção — 2026-11-06

Strack reenviou a execução completa com sucesso: 237 verificações de bônus e 36 de ativação, além de todas as suítes anteriores e Lua. O preflight aceitou o lançamento ID 1 já cadastrado, sem bloqueios. Os recibos produtivos confirmaram:

- Compensação ID 1, caso ID 1 resolvido por `compensate`, conta ID 2, 100 coins adicionais; saldo de 200 para 300. A compra original continua em 100 e totaliza 200 coins com o complemento separado. Não foram criados snapshot ou direito retroativo ao lançamento.
- Campanha `beta-2026`, revisão 3, multiplicador 200, habilitada, restituição ligada ao lançamento ID 1. Oito pacotes de coins participam; os quatro pacotes VIP continuam fora da campanha.
- Flag global `campaigns_enabled=true`, vendas habilitadas, sem abertura ou reset.
- Backup privado da configuração anterior: `/home/tibiaserver/payments.php.campaign-activation-backup-20261106054509-6d2912c5`. O agente confirmou existência, modo 0600, flags atuais e hash da configuração igual ao recibo, sem consultar SQL pelo sandbox.

A compensação e a ativação autorizadas estão concluídas. A exibição no cliente online e a primeira compra futura com snapshot/direito ainda não foram demonstradas por esse recibo; não se presume nova cobrança de teste nem conclusão integral dos ensaios de mundo/reset da F4.
