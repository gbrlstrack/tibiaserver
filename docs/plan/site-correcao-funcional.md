# Plano faseado de correção funcional do site

Data: 13/11/2026. Solicitante: Strack.

Objetivo: corrigir as falhas confirmadas na auditoria e validar os fluxos que
ainda não foram exercitados de ponta a ponta. Este documento organiza o trabalho;
acompanha a execução iniciada em 13/11/2026. Evidências em
[site-correcao-funcional-validacao.md](../site-correcao-funcional-validacao.md).

## Acompanhamento

Cada fase tem dois checks: marcar **Em progresso** ao iniciar; ao concluir,
desmarcá-lo e marcar **Finalizado**. Os checks das tarefas registram entregas
concluídas. Uma fase só termina quando seu critério de saída tiver evidência.
Impedimentos devem ser registrados com a dependência e a próxima ação.

| Entrega inicial | Situação | Evidência |
| --- | --- | --- |
| Auditoria pública e de código | Finalizada no escopo inspecionado | 1.643 arquivos PHP analisados; um erro de sintaxe; 623 recursos locais consultados; oito páginas exercitadas no navegador. |
| Plano faseado | Finalizado | Este documento. |
| Correções | Em progresso | Frentes A/B/C implementadas e testadas; títulos e snapshots históricos dependem de suporte adicional, descrito no relatório. |
| Validação com contas e transações | Parcial | Cadastro legado, recuperação por chave, login/sessão e pagamentos sintéticos testados. Fluxos externos e HTTP completos pendentes no relatório. |

## Falhas e prioridades

Os caminhos abaixo são relativos a `crystalserver-myacc/`.

| ID | Prioridade | Evidência inicial | Resultado esperado |
| --- | --- | --- | --- |
| A | Alta | `clientcreateaccount.php:115`: `else` sem `if` correspondente; lint falha e endpoint público responde HTTP 500. | Endpoint entrega respostas válidas do protocolo; cadastro válido cria conta e personagem corretamente. Confirmar também se o client distribuído usa essa integração. |
| B | Média | Em `?creatures`, a busca fica oculta; o HTML publicado não contém a classe esperada por `templates/tibiacom/js/eclipse-content.js`. O template local já prevê a classe. | Catálogo renderizado com a estrutura correta; busca aparece e filtra criaturas. Cache desatualizado é hipótese a confirmar. |
| C | Média | `templates/tibiacom/eclipse/pages/bazaar/auction-details.html.twig`: montarias, outfits e títulos fixos em zero; resumo de itens contém “Em breve”. | Exibir dados comprovados, com regra definida para leilões atuais e históricos; ausência de dados não deve se apresentar como zero confirmado. |

## Fase 0 — Preparar a execução e preservar evidências

- [ ] **Em progresso**
- [x] **Finalizado**

- [x] Reproduzir A, B e C no início da execução; registrar data, revisão,
  URL, resposta e diferença entre fonte local e comportamento publicado.
- [x] Mapear instruções adicionais, configuração efetiva, diretório de cache
  Twig e arquivos envolvidos, sem copiar credenciais para relatórios.
- [x] Confirmar os contratos de cadastro do client e as fontes de dados do
  bazar, incluindo o que é dado atual e o que é retrato do momento do leilão.
- [x] Preparar ambiente isolado, contas e personagens de teste, e meio de
  testar pagamentos sem cobrança real. Registrar o que não estiver disponível.
- [x] Registrar o estado anterior dos arquivos e o procedimento de retorno
  de cada correção. Planejar limpeza apenas dos dados criados pelos testes.

**Saída:** reprodução documentada, mapa de arquivos, ambiente de teste definido
e dependências identificadas. A ausência de um ambiente para escrita não impede
inspeções; mantém pendentes os testes que dependem dele.

## Fase 1 — Corrigir em frentes paralelas

- [ ] **Em progresso**
- [x] **Finalizado**

### Frente A — Cadastro pelo client

- [x] Corrigir a estrutura inválida e revisar o fluxo completo do endpoint;
  remover o erro de sintaxe, por si só, não comprova que o cadastro funciona.
- [x] Conferir bootstrap, validações, formato das requisições/respostas e
  tratamento de campos ausentes, ações desconhecidas e entradas inválidas.
- [x] Testar consulta de status e validações do protocolo sem alterar contas.
- [x] Em ambiente isolado, testar cadastro válido, email/personagem duplicado
  e falha durante a criação; verificar que não ficam registros parciais.
- [x] Registrar evidências e concluir um commit restrito à frente A.

**Saída A:** lint aprovado, respostas do protocolo verificadas e criação
completa validada em ambiente isolado. Registrar separadamente eventual limitação
para testar a integração com o executável distribuído.

### Frente B — Catálogo e busca de criaturas

- [x] Comparar template fonte, template compilado e HTML servido para localizar
  a divergência; confirmar ou descartar a hipótese de cache desatualizado.
- [x] Corrigir a origem da divergência. Se necessário, invalidar somente o
  cache Twig identificado e documentar como evitar a repetição na publicação.
- [x] Conferir carregamento do JavaScript, seletor da grade e exibição da busca.
- [x] Testar busca com resultado, sem resultado e limpeza do campo; conferir
  imagens, links de detalhes e navegação pelo teclado em desktop e celular.
- [x] Registrar evidências e concluir um commit dos arquivos alterados na frente B.
  Se a solução for exclusivamente operacional, registrar o procedimento em `docs/`.

**Saída B:** busca visível e funcional no HTML servido, sem divergência conhecida
entre fonte e renderização. Não apagar outras áreas de cache.

### Frente C — Informações do bazar

- [x] Mapear consultas e dados disponíveis para montarias, outfits, títulos
  e itens; verificar diferenças entre leilão atual e histórico.
- [x] Substituir zeros fixos por dados reais quando houver fonte confiável.
  Quando não houver, informar indisponibilidade explicitamente.
- [x] Implementar o resumo de itens a partir da fonte confirmada; se faltar
  suporte de dados, registrar essa dependência e apresentar um estado honesto
  de indisponibilidade. A implementação completa permanece pendente nesse caso.
- [x] Conferir personagens com e sem os dados relevantes e histórico de
  leilão, evitando atribuir dados atuais a uma venda passada.
- [x] Verificar detalhes, navegação e ausência de consultas repetidas por item;
  concluir um commit restrito à frente C.

**Saída C:** nenhum zero ilustrativo apresentado como dado real; resumo de itens
implementado ou dependência explicitamente registrada. Não declarar a função
completa enquanto persistir dependência de dados.

## Fase 2 — Validar fluxos e integrar

- [x] **Em progresso**
- [ ] **Finalizado**

### Frente D — Contas e recuperação

- [x] Testar controllers reais de recuperação por chave, confirmação no servidor,
  chave/código incorretos, identidade preservada e login/sessão com a nova senha
  no banco descartável; commit `6e11539d`. Os checks abaixo exigem escopo maior.

- [ ] Validar cadastro pelo site, login, logout e redirecionamento após login
  com contas de teste no ambiente isolado.
- [ ] Validar recuperação por email e recovery key, códigos inválidos,
  confirmação de senha e entrada com a nova senha. Conferir nomes dos campos
  e validação no servidor, inclusive quando o JavaScript não executa.
- [ ] Registrar falhas adicionais com reprodução e impacto; corrigir e testar
  cada causa antes de marcar o fluxo afetado como concluído.

### Frente E — Pagamentos e leilões

- [x] Executar regressões sintéticas de serviço, página e liquidação concorrente
  de leilões; corrigir o teste de botões desatualizado, commit `a82128f6`.

- [x] Validar catálogo e comportamento para visitante e usuário autenticado
  pelos controllers de pagamentos com sessão sintética.
- [x] Em modo sintético, validar início, retorno, confirmação repetida e falha
  de pagamento; conferir saldo e impedir crédito duplicado. O ciclo com
  provedor externo continua pendente no relatório.
- [ ] Em ambiente isolado, validar criação, lance, encerramento e permissões
  do bazar, além da exibição corrigida pela frente C.
- [ ] Registrar falhas adicionais e os testes específicos das correções.

### Integração e regressão

- [x] Integrar as frentes concluídas, revisar diffs e executar os testes
  existentes apropriados às partes alteradas.
- [x] Repetir lint PHP após as correções; exigir ausência de erros de sintaxe.
- [x] Conferir rotas públicas, recursos, download, console JavaScript e imagens.
- [x] Conferir desktop e celular, busca de criaturas e páginas alteradas.
- [x] Consolidar evidências, limitações e commits em
  `docs/site-correcao-funcional-validacao.md` durante a execução.

**Saída:** correções integradas com regressão aprovada. Fluxos sem ambiente,
credencial ou confirmação externa necessários continuam pendentes e identificados.

## Paralelismo e dependências

| Frente | Pode começar após | Pode ocorrer em paralelo com | Ponto de sincronização |
| --- | --- | --- | --- |
| A — Client | Fase 0: contrato e ambiente definidos | B, C e inspeções D/E | D revalida contas após A; testes de escrita precisam de dados isolados. |
| B — Criaturas | Fase 0: reprodução e cache mapeados | A, C, D e E | Alterações no loader Twig ou cache compartilhado passam pela integração. |
| C — Bazar | Fase 0: fontes de dados mapeadas | A, B e D; inspeção de pagamentos em E | E testa leilões após C, com fixtures próprias. |
| D — Contas | Ambiente de contas disponível | B, C e inspeções de A/E | Resultado final inclui regressão após mudanças de A ou código compartilhado. |
| E — Pagamentos/leilões | Ambiente de teste e fixtures disponíveis | B e D, usando contas diferentes | Validação final de leilões depende de C; crédito e saldo não compartilham fixtures. |
| Integração/publicação | Frentes aplicáveis concluídas | Preparação de evidências | Commits, mudanças de cache compartilhado e publicação são serializados. |

Sequência recomendada: **fase 0 → A/B/C em paralelo → integração e validações
finais D/E → fase 3**. D/E podem antecipar inspeções e preparação de cenários
enquanto A/B/C avançam. O paralelismo é uma divisão de trabalho; este plano
não iniciou agentes; nesta execução as frentes foram realizadas em sequência.

Evitar edição simultânea de arquivos compartilhados, migrações concorrentes ou
testes que alterem os mesmos saldos/personagens. Cada frente entrega seu diff e
evidências; o responsável pela integração serializa os commits, incluindo apenas
arquivos daquela ação e preservando alterações preexistentes.

## Fase 3 — Publicar, acompanhar e encerrar

- [x] **Em progresso**
- [ ] **Finalizado**

- [x] Conferir escopo final, evidências e procedimento de retorno; resolver
  com Strack decisões de produto ou de dados surgidas durante a implementação.
- [x] Registrar a autorização de Strack para seguir com as correções.
  O checkout é o mesmo servido pelo site; não houve publicação em outro host.
- [x] Aplicar as correções no checkout servido e executar atualização direcionada
  de cache conforme o diagnóstico da frente B.
- [x] Repetir consultas públicas, busca de criaturas, download e consultas do
  protocolo do client.
- [ ] Conferir logs privados do servidor e completar a validação externa descrita
  no relatório.
- [ ] Registrar resultado das verificações e observações de erros do servidor.
  Se houver regressão, executar o retorno e repetir as verificações afetadas.
- [x] Atualizar os checks, relatório e commits finais. Listar explicitamente
  qualquer funcionalidade ainda pendente e sua dependência.

**Critério de encerramento:** A/B/C resolvidas no escopo acordado, fluxos D/E
validados com evidências e versão publicada conferida. Etapas não executadas
não recebem o check de finalizadas; entrega parcial deve ser identificada como tal.
