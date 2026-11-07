# Pixel arts dos pacotes de coins — StrackOT

Criadas em 2026-11-07 com a ferramenta integrada `image_gen`, usando como
referência as moedas do cartaz de beta fornecido por Strack. Metal prateado,
esmalte vermelho e letra S em relevo; seis montantes crescentes, sem preços
ou quantidades gravados na imagem, para permitir reutilização.

## Arquivos e correspondência sugerida

Diretório: `crystalserver-myacc/templates/tibiacom/images/coins/strackot/`.

| Coins | Preço | Arquivo |
| ---: | ---: | --- |
| 100 | R$ 10,00 | `coins-01-small.png` |
| 300 | R$ 30,00 | `coins-02-medium.png` |
| 500 | R$ 50,00 | `coins-02-medium.png` |
| 1.000 | R$ 100,00 | `coins-03-large.png` |
| 3.200 | R$ 300,00 | `coins-04-abundant.png` |
| 5.400 | R$ 500,00 | `coins-04-abundant.png` |
| 10.900 | R$ 1.000,00 | `coins-05-treasure.png` |
| 27.500 | R$ 2.500,00 | `coins-06-hoard.png` |

Progressão artística por faixas: a quantidade de moedas desenhadas aumenta
entre níveis, sem representar literalmente o saldo comprado nem uma escala
linear de valores. Os PNGs preservam o canal alfa original da geração.
As dimensões e margens variam entre os arquivos; use `object-fit: contain`
em uma área de tamanho fixo e `image-rendering: pixelated` na apresentação.

## Prompts e publicação

O conjunto completo de prompts está em `docs/strackot-coins-prompts.json`.
Cada nível foi gerado separadamente com a mesma referência e especificação
visual. Os arquivos foram copiados integralmente, sem edição por script.

Esta entrega contém os assets na cópia local. Não modifica o catálogo,
checkout, preços, saldos, bônus ou templates da página de compra. A aplicação
das imagens na página e a publicação no ambiente principal
`/home/tibiaserver/crystalserver` não foram executadas nesta ação.

## Integração nos cards de payments — 2026-11-07

O template `system/templates/payments.html.twig` agora apresenta as artes
acima do título em cada um dos oito cards de coins, com as faixas da tabela.
A área tem altura fixa de 160 px, largura limitada ao card e `object-fit:
contain`, preservando a proporção e a transparência em telas estreitas.
As imagens são decorativas (`alt=""`), pois a quantidade já está no título.
Os cards VIP e o processamento das compras permanecem com seu comportamento
anterior. Esta integração está na cópia local; não foi publicada no servidor.

Validação: renderização real com PHP/Twig e variáveis estritas, usando o
catálogo existente e dados sintéticos. Conferidos os oito mapeamentos,
existência dos PNGs, quatro cards VIP sem imagem, campos dos formulários e
botões habilitados/desabilitados. `git diff --check` passou. Não houve acesso
ao banco nem criação de pedidos. A aparência no navegador não foi verificada.
