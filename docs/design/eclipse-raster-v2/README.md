# Eclipse raster v2 — imagens para aprovação

Geradas com imagegen integrado, usando a captura aprovada como referência direta. Esta versão substitui a direção visual dos SVGs rejeitados; não altera o site publicado.

- 01-barras-titulos.png: quatro barras vazias, largas e estreitas; acabamento rubi/prata.
- 02-botoes.png: duas colunas (rubi e prata), quatro linhas (normal, hover, pressionado, desabilitado).
- 03-molduras-divisorias.png: três molduras, duas junções inferiores dos títulos e divisor de artigo rubi.
- 04-icones.png: 36 glifos em 6 colunas × 6 linhas; acabamento prata em relevo e gema rubi. Atlas com limpeza de fundo adicional por imagegen.

Abrir aprovacao.html para conferir as imagens sobre carvão e com composição alfa correta. Alguns visualizadores mostram o RGB cinza armazenado em pixels totalmente transparentes; isso não significa fundo opaco. Canal alfa conferido nos quatro PNGs; amostras das lacunas do atlas final de ícones têm alfa 0.

## Mapa dos ícones (esquerda para direita)

1. Notícias; conta; criar conta; chave; biblioteca; comunidade.
2. Ranking; mortes; guildas; estatísticas; calendário; changelog.
3. Informação; guia; vocações/combate; loja; coins; download.
4. Jogar; comunidade/chat; câmera/rede social; mundo/idioma; avançar; expandir.
5. Recolher; fechar; menu mobile; busca; sucesso; alerta.
6. Sair; gema; senha; categoria/tag; poção; ajustes.

Os pictogramas de redes ficaram próximos das marcas de plataforma na geração e não devem ser descritos como logotipos oficiais. Na integração, decidir entre esses glifos aprovados e arquivos oficiais das plataformas.

## Estado e uso

São masters raster agrupados para aprovação do acabamento. Ainda não são um pacote de sprites recortados e integrado. Depois da aprovação, separar as peças, conferir recortes/escala, revisar antialias em 16–24px para ícones, definir nine-slice das molduras/botões e aplicar rótulos HTML. A geometria da geração não deve ser tratada como medidas exatas de implementação. Não substituir por redesenho vetorial que mude o acabamento. A tipografia continua no plano; não há texto gravado nestes assets.

Inspeção visual: quatro barras, oito botões, três molduras, duas junções e divisor, e 36 ícones presentes. Fidelidade é aproximação raster baseada na referência, sujeita à aprovação de Strack; não afirmar cópia pixel a pixel. Próxima etapa técnica é recorte e montagem, após aprovação visual.

Os prompts completos estão em prompts.md. A versão SVG anterior permanece como histórico, sem aprovação visual.

