# Plano faseado de padronização dos painéis do site

Data: 2026-10-27. Solicitante: Strack.
Status: fases 0–3 executadas em 2026-10-27; documentação da fase 4 entregue.
Opcionais inativos mantidos para migração quando forem utilizados.
Limitação observada na entrega: a rota de busca de personagens retorna HTTP
500 com o formulário novo e com o legado equivalente; contrato preservado,
backend fora da migração visual. Detalhes no relatório de validação.

## Registro de execução

- Inventário e seis capturas anteriores: `f8781867`.
- Base compartilhada e piloto Discord conferido no navegador: `a76f67d2`.
- Frente A, Server Save e Rashid: `3b671663`.
- Frente B, ranking: `32994a5b`.
- Frente C, pagamentos e busca: `a47d338c`.
- Frente D, enquete: `c220b444`.
- Integração, tratamento de imagens indisponíveis: `c9dc004f`.
- Correção posterior solicitada por Strack: referência visual alterada para
  News/Library e My Account/Download da esquerda, com os mesmos assets. Revalidada
  em seis cenários de navegador e uma fixture, com evidências no relatório.
- As frentes A/B e C/D foram executadas por dois agentes em paralelo após a
  aprovação do piloto. Um terceiro agente cuidou do inventário e do navegador;
  o responsável principal acompanhou os agentes, revisou e serializou commits.

Relatórios: [inventário e referência](../padronizacao-paineis-inventario.md) e
[componente, manutenção e validação](../padronizacao-paineis-site.md).
A execução encontrou imagens externas de outfit indisponíveis, já presentes
na referência; a integração acrescenta tratamento compartilhado de falha para
preservar o conteúdo textual sem caixas de imagem quebrada.

## Objetivo e direção visual

Fazer os painéis da direita pertencerem à mesma identidade visual do restante
do site StrackOT. Após a primeira entrega, Strack definiu como referência a
coluna esquerda do template `tibiacom`: News, Library, My Account/Login e Download.
A direção vigente usa cabeçalho de pedra, correntes laterais, molduras superior
e inferior existentes, fundo verde escuro, texto claro e botões azuis idênticos
aos da esquerda. O componente mantém altura conforme o conteúdo na coluna de
180 px. O inventário inicial e suas capturas permanecem como registro histórico.

Preservar conteúdo, ordem configurada, consultas, rotas, formulários, contagem
regressiva e integrações. O escopo inicial é a apresentação dos painéis laterais;
uma reformulação geral do menu, cabeçalho, páginas ou grade do site fica fora
desta entrega. A referência visual deve ser conferida no navegador na fase 0.

## Diagnóstico no repositório

Os caminhos abaixo são relativos à raiz do repositório.

| Ponto | Evidência | Consequência para a execução |
| --- | --- | --- |
| Composição da lateral | `crystalserver-myacc/templates/tibiacom/index.php`: `#ThemeboxesColumn`, `#RightArtwork` e inclusão de `boxes/*.php` | Preservar o carregamento e a área de criatura/boss acima dos painéis. |
| Lista padrão | `crystalserver-myacc/templates/tibiacom/config.ini`: `rank,discord,serversave,donate,searchchar,rashid,poll` | Esses sete painéis são o alvo inicial; conferir eventuais sobreposições de configuração em execução. |
| Referência vigente da esquerda | `index.php`: `#Menu`, `.MenuButton`, `.Submenu`, `#Loginbox`, `#DownloadBox`; `basic.css` e assets correspondentes | Reutilizar pedra, correntes, molduras, fundo verde escuro e botões azuis desses componentes. |
| Estilos centrais | `crystalserver-myacc/templates/tibiacom/basic.css`: seletores sob `.Content` | A lateral está fora desse contexto. Criar estilos próprios compartilhados, sem simplesmente aplicar `.Content` à coluna. |
| Seis painéis próprios | `boxes/{rank,discord,serversave,donate,searchchar,rashid}.php` | Repetem blocos `<style>`, imagens `box_top.png`, `box_bg.png`, `box_bottom.png`, cores e dimensões rígidas. |
| Enquete e opcionais | `boxes/templates/{poll,highscores,newcomer,premium,gallery,networks}.html.twig` | Existe uma segunda família `.Themebox`, com fundos e posições próprias; a enquete precisa entrar na migração inicial. |
| Geometria existente | `basic.css`: lateral com 180 px e posicionamento absoluto; centro com margens laterais de 205 px | Testar a largura útil e os cantos sem provocar sobreposição com centro, pedestal ou rodapé. |
| Regras amplas | `#Themeboxes div` define fonte e repetição de fundo; `.Content .BoxContent` tem altura mínima de 367 px | Evitar herdar regras que deformem o componente ou gerem painéis altos demais. |

O diagnóstico é de código. A configuração efetiva e as capturas de tela ainda
precisam ser verificadas; este plano não afirma validação visual em produção.

## Fase 0 — Inventário e referência visual

- Confirmar o template e a lista efetiva de painéis, incluindo a condição de
  exibição da enquete. Registrar capturas da home e de uma página interna.
- Comparar centro, menu e lateral: moldura, título, fundo, tipografia, links,
  botões, espaçamento entre painéis e alinhamento com o conteúdo.
- Fixar a referência do componente e medir o espaço útil na lateral de 180 px.
  Usar inicialmente a direção visual descrita no objetivo; divergências que
  exijam outra identidade devem ser decididas por Strack.
- Montar a matriz de verificação: desktop amplo, desktop estreito e viewport
  móvel; visitante e usuário autenticado quando houver diferença de conteúdo.

**Saída:** inventário efetivo, capturas de referência e especificação visual
curta. Esta fase pode dividir o levantamento técnico e a captura visual.

## Fase 1 — Base compartilhada e painel piloto

- Definir um contrato de painel: contêiner, título textual, corpo e área opcional
  de ação; altura ditada pelo conteúdo e espaçamento externo uniforme.
- Criar um parcial Twig reutilizável em `boxes/templates/`, acessível também aos
  painéis PHP por renderização, seguindo a integração Twig já usada no projeto.
  Manter a obtenção dos dados nos arquivos responsáveis por cada painel.
- Centralizar a apresentação em `templates/tibiacom/css/panels.css`, com classes
  específicas do componente. Incluir a folha uma vez em `index.php` e verificar
  sua precedência em relação ao CSS global e ao Bootstrap.
- Usar os assets existentes de `images/general/`, `images/menu/` e
  `images/global/buttons/` da coluna esquerda. Definir fonte, cores, bordas, preenchimento, botões, foco de teclado,
  ajuste de imagens e quebra de texto em uma única base.
- Migrar Discord como piloto. Validar cabeçalho, moldura, corpo e ação antes de
  liberar a migração dos demais. Preservar o destino configurado do link.

**Saída:** base utilizável e piloto conferido no navegador. O contrato de
classes, parâmetros e composição fica estável para as frentes paralelas.

## Fase 2 — Migração em frentes paralelas

Iniciar após a fase 1. Cada frente altera apenas seus painéis e usa a mesma base.

| Frente | Arquivos principais sob `templates/tibiacom/` | Entrega e verificação específica |
| --- | --- | --- |
| A — Informação | `boxes/serversave.php`, `boxes/rashid.php` | Remover molduras e estilos duplicados; preservar `timerServerSave`, atualização da contagem e cidade do NPC; conferir imagem e texto sem corte. |
| B — Ranking | `boxes/rank.php` | Adequar lista, outfits, nível/vocação e link para highscores; conferir nomes longos, lista vazia e configuração sem outfits. |
| C — Ações | `boxes/donate.php`, `boxes/searchchar.php` | Unificar botões e campo de busca; preservar POST, nome do campo, limite existente e destino `getLink('payments')`; verificar navegação por teclado. |
| D — Enquete | `boxes/poll.php`, `boxes/templates/poll.html.twig` | Substituir a moldura legada pela base comum; preservar pergunta, identificação, destino e condição de exibição; conferir pergunta longa e ausência de enquete. |

As frentes podem executar simultaneamente em arquivos distintos. A frente D
também documenta quais painéis opcionais ainda usam `.Themebox`; migrá-los fica
para a fase 4, conforme o inventário. Alterações em dados e regras de negócio
não fazem parte dessas frentes.

## Fase 3 — Integração, revisão e entrega

- Integrar todas as frentes e comparar os sete painéis com a referência da fase 0:
  mesma família de moldura, cabeçalho, fundo, texto, controles e espaçamento.
- Conferir largura útil, imagens, cantos, ausência de recortes e colisões com
  criatura/boss, coluna central e rodapé. Em telas pequenas, não introduzir
  transbordamento ou perda de acesso adicionais ao comportamento registrado.
- Verificar home, highscores, personagens, pagamentos e conta; cobrir títulos e
  nomes longos, lista vazia, ausência de enquete e falha de carregamento de imagem.
- Exercitar busca por botão e Enter, links, foco visível e contagem regressiva.
  A verificação do painel de pagamentos termina na navegação, sem criar cobrança.
- Executar `php -l` nos PHP alterados, renderizar os parciais Twig pelos fluxos do
  site, conferir erros PHP/JavaScript e executar `git diff --check`. Uma resposta
  HTTP válida sozinha não comprova a apresentação correta.
- Remover regras duplicadas e referências antigas apenas dos painéis migrados.
  Conferir usos antes de remover qualquer asset ou seletor legado.
- Registrar evidências e procedimento de entrega/cache em `docs/`. Se houver
  publicação, invalidar apenas os caches necessários e repetir uma conferência
  visual e funcional após a entrega.

**Saída:** painéis ativos uniformes, evidências de validação e commits revisáveis.

## Fase 4 — Painéis opcionais e manutenção

- Se forem utilizados, adaptar `highscores`, `newcomer`, `premium`, `gallery` e
  `networks` ao mesmo contrato, verificando condicionais e widgets externos.
- Manter seus estilos antigos enquanto existirem consumidores não migrados.
- Documentar como criar um painel usando o parcial e a folha compartilhada,
  evitando novas molduras, alturas fixas ou blocos `<style>` por painel.

Se um desses opcionais estiver ativo no inventário da fase 0, sua migração passa
a ser obrigatória antes da conclusão da fase 3, com uma frente própria.

## Dependências e coordenação do trabalho paralelo

```mermaid
flowchart TD
    F0[Fase 0: inventário e referência] --> F1[Fase 1: base e piloto]
    F1 --> A[A: Server Save e Rashid]
    F1 --> B[B: Ranking]
    F1 --> C[C: Coins/VIP e busca]
    F1 --> D[D: Enquete]
    A --> F3[Fase 3: integração e validação]
    B --> F3
    C --> F3
    D --> F3
    F3 --> F4[Fase 4: opcionais e documentação de manutenção]
```

- **Caminho crítico:** referência → base/piloto → conclusão das migrações ativas
  → revisão integrada. A migração mais demorada determina o início da revisão final.
- **Arquivos compartilhados:** um responsável integra `index.php`, `basic.css`,
  `css/panels.css` e o parcial comum. As frentes solicitam ajustes nesse contrato
  antes de mudar esses arquivos, evitando conflitos e variações visuais.
- **Validação em paralelo:** preparar casos e capturas durante a fase 1; revisar
  cada frente assim que estiver pronta. A comparação integrada continua obrigatória.
- **Commits:** separar base/piloto, cada frente e integração. Incluir apenas
  alterações da tarefa; não incorporar arquivos preexistentes ou a cópia
  `crystalserver-myacc-original/`. Reverter o commit da frente afetada em caso de
  regressão; reverter consumidores antes da base quando for necessário recuar tudo.

## Critérios de conclusão

1. Todos os painéis efetivamente ativos compartilham a identidade da coluna
   esquerda e o mesmo componente de apresentação.
2. Os painéis migrados não repetem CSS de moldura, cabeçalho e botão em seus PHP
   ou Twig; estilos específicos ficam limitados ao conteúdo de cada painel.
3. Textos, imagens e controles cabem na coluna; os cenários da matriz visual
   não apresentam regressões em relação à referência.
4. Busca, ranking, Discord, enquete, pagamentos, NPC e contagem mantêm seus
   comportamentos, links e fontes de dados.
5. Evidências, limitações observadas, documentação e commits estão registrados.
