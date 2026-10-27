# Painéis laterais do StrackOT

Implementação do plano [padronizacao-paineis-site.md](plan/padronizacao-paineis-site.md), em 2026-10-27.

## Contrato do componente

Os painéis do template `tibiacom` renderizam `boxes/templates/panel.html.twig`.
O parcial recebe `panel_id` (único na página) e `title` (texto), e disponibiliza
os blocos `panel_body` e `panel_action`. A ação é opcional; conteúdo vazio não
cria uma área de ação. Os valores dinâmicos passam pelo escape do Twig.

Cada PHP mantém a obtenção de dados e chama `$twig->display()` com um template
próprio. Esse template estende o parcial; consultas, configuração e regras de
exibição ficam no PHP. Não passe HTML concatenado ou use `raw` para dados.

`css/panels.css` é incluído uma vez, depois do Bootstrap e dos estilos globais.
Os seletores ficam sob `#Themeboxes .side-panel`, fora de `.Content`, e usam
os assets de `images/content/`. A moldura tem 170 px, margens laterais de 5 px,
cantos ornamentados e altura conforme o conteúdo, dentro da coluna de 180 px.
O site continua com a largura mínima original de 1000 px.

## Criar um painel

1. Adicione o PHP em `boxes/`, mantendo nele fontes de dados e condicionais.
2. Crie um template em `boxes/templates/` que estenda `panel.html.twig`.
3. Defina `title` e `panel_id`, e preencha `panel_body`/`panel_action`.
4. Use `side-panel__button` para links de ação ou botões, `side-panel__input`
   para campos e `side-panel__form` para formulários. Garanta rótulos acessíveis.
5. Para retratos/listas use `side-panel__player`, `side-panel__portrait` e
   `side-panel__player-text`. Não fixe altura do painel nem esconda texto longo.
6. Inclua o nome na configuração de painéis quando desejar ativá-lo e confira
   renderização, teclado, nomes longos, lista vazia e imagens indisponíveis.

Não copie molduras, blocos `<style>` ou botões dos painéis legados. Classes para
conteúdo específico devem entrar na folha compartilhada, com escopo do componente.

## Entrega e cache

A raiz servida em `/var/www/crystalserver-myacc` aponta para esta cópia do
repositório. Os PHP e CSS passam a ser servidos a partir dos arquivos alterados.
A folha usa versão na URL para renovar o cache do navegador. Os novos templates
usam nomes próprios, inclusive `poll-panel.html.twig`, evitando reutilizar o
cache compilado da enquete antiga. Não houve limpeza global de cache.

Em futuras alterações Twig em produção, onde `auto_reload` está desativado,
invalide somente os arquivos compilados correspondentes aos templates alterados
em `system/cache/twig-strackot/`, incluindo consumidores de um parcial modificado,
ou publique novos nomes de templates com os consumidores atualizados. Aumente a
versão da URL ao publicar mudanças na folha. Confira as páginas após a entrega.

`js/panels.js` é carregado no cabeçalho para capturar erros de carregamento de
imagens dos painéis. A imagem indisponível recebe `hidden`; texto e ações
continuam disponíveis. A regra `img[hidden]` vence o `display` das imagens de
conteúdo. Esse tratamento não altera criatura/boss acima dos painéis.

## Painéis opcionais

`highscores`, `newcomer`, `premium`, `gallery` e `networks` permanecem legados,
pois não integram a lista ativa. Seus estilos e assets foram preservados.
`premium.php` gera variantes diretamente, além de ter uma chamada Twig comentada;
ativá-lo exige migrar esse PHP, não apenas `premium.html.twig`.

## Validação

O inventário e as capturas originais estão em
[padronizacao-paineis-inventario.md](padronizacao-paineis-inventario.md).
Os testes com o Twig real cobriram lista vazia, nomes longos escapados,
`online_outfit=false`, pergunta longa, ausência de enquete e página interna.
Os PHP alterados passaram por lint; o contrato de busca preserva POST, campo
`name`, limite de 29 caracteres e destino, e os links mantêm suas fontes
configuradas. Server Save mantém `timerServerSave`, intervalo de um segundo e
mensagem ao terminar. A cidade do NPC continua sendo calculada no PHP original.

A validação de pagamentos termina na navegação para a página de pacotes;
nenhuma cobrança, conta, enquete ou dado de jogo foi criado para os testes.

O contador foi observado em dois valores consecutivos (`05:21:43` →
`05:21:42`). O foco do campo de busca exibe contorno azul de 2 px. Botão e
Enter enviam POST para `https://strackot.com.br/?characters` com `name=Doomed`.
**A busca não pôde ser validada até a exibição do personagem:** esses dois
envios retornam HTTP 500 vazio. Um formulário equivalente ao legado, com mesmo
action, método, campo e limite, apresentou o mesmo HTTP 500, confirmando a
falha na rota existente, independente da nova apresentação. O backend de
personagens não foi alterado. As visitas GET listadas abaixo continuam HTTP 200.

Os erros JavaScript globais observados vêm de `LoadMenu`/`InitializePage`
(acesso a `style` de elemento ausente) e da integração Facebook
(`lastIndexOf`/`FB_ForceReload`). A base e o piloto já registravam erros globais;
os stacks finais não apontam para `panels.js`. Não houve nova falha de script
atribuída aos painéis. A comparação com sessão autenticada ficou limitada à
inspeção das condições PHP, sem criação de conta, conforme o inventário.

As nove visitas públicas (home e highscores em 1440, 1024 e 390 px;
personagens, pagamentos e conta em 1440 px) retornaram HTTP 200. Os seis
painéis visíveis usam a mesma base e não apresentaram transbordamento interno.
A rolagem horizontal total permaneceu em 1440, 1024 e 1000 px, respectivamente,
igual à referência. A lateral permanece separada do centro e do rodapé,
inclusive nas páginas curtas. No celular continua sendo necessário rolar
horizontalmente para alcançar a lateral, como antes da alteração.

O ranking sem imagens externas falhas mantém nomes e vocações completos. As
imagens disponíveis de Coins/VIP e Rashid continuam visíveis. Os cenários
artificiais renderizados pelo Twig real incluem título longo, nome/vocação
longos, ranking vazio, imagem indisponível e enquete longa, sem gravação no banco.
A enquete ativa não existia no fluxo público; sua apresentação e condicionais
foram verificadas por fixture e stubs, conforme o inventário.

Capturas após a integração:

- [Home 1440](evidencias/paineis-20261027/depois-home-1440.png),
  [1024](evidencias/paineis-20261027/depois-home-1024.png) e
  [390](evidencias/paineis-20261027/depois-home-390.png).
- [Highscores 1440](evidencias/paineis-20261027/depois-highscores-1440.png),
  [1024](evidencias/paineis-20261027/depois-highscores-1024.png) e
  [390](evidencias/paineis-20261027/depois-highscores-390.png).
- [Piloto Discord](evidencias/paineis-20261027/piloto-discord-1440.png).
- [Textos longos, ranking vazio e enquete](evidencias/paineis-20261027/fixtures-390.png).

Commits de implementação: `a76f67d2`, `3b671663`, `32994a5b`, `a47d338c`,
`c220b444` e `c9dc004f`; inventário e referência em `f8781867`. As frentes foram
executadas em paralelo, com janelas exclusivas para stage/commit e revisão
independente por agente após a integração.
