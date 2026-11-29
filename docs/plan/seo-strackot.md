# Plano de SEO do StrackOT

**Objetivo.** Aumentar a presença do StrackOT nas primeiras 20 e, depois, nas primeiras 10 posições para buscas de jogadores que procuram um servidor privado de Tibia. Medir também quantos visitantes da busca chegam ao download do cliente. O público inicial proposto é o Brasil, em português. “Tibia” e “OT” isolados têm vários sentidos. A primeira prioridade são consultas em que o jogador já expressa a intenção de escolher um servidor.

## Ponto de partida

Na consulta pública de 29/11/2026, a [home](https://strackot.com.br/) respondeu HTTP 200, declarou `pt-BR` e trouxe o título “Latest News - StrackOT”. A descrição “Tibia is a free massive multiplayer online role playing game (MMORPG).” apresenta o jogo, mas deixa de dizer por que visitar este servidor. O HTML continha links para `?serverInfo` e `?downloadclient`. A amostra da home não continha `rel="canonical"`.

Auditoria ao vivo em 29/11/2026: home, Server Info e Download Client respondem HTTP 200. As três páginas usam títulos e H1 próprios. Não foi encontrado `rel="canonical"` nem `meta robots`. `/robots.txt` responde 200, permite rastreamento e não anuncia sitemap; `/sitemap.xml` responde 404. O HTML combina `lang="pt-BR"` com `content-language="en"`. `www.strackot.com.br` não resolveu DNS na consulta.

Após a atualização da descrição global, nova consulta pública confirmou que ela já está servida em produção na home, Server Info, Download Client, notícias, arquivo de notícias e páginas de conta. As rotas `?news` e `?subtopic=news` mostram notícias; `?archive` e `?subtopic=newsarchive` mostram o arquivo; `?subtopic=accountmanagement`, `?subtopic=createaccount` e `?subtopic=lostaccount` respondem 200. A rota pública observada para Server Info é `?subtopic=serverInfo`; a variante curta `?serverInfo` retorna 404. A inspeção do HTML confirmou que o menu público ainda apontava para essa variante inválida. O helper de links do MyAAC foi ajustado para gerar a rota com `subtopic` quando URLs amigáveis estão desativadas. A variante com parâmetro de campanha `?subtopic=serverInfo&utm_source=seo_audit` respondeu 200.

No repositório, `crystalserver-myacc/system/functions.php` lê a descrição de uma configuração global. O `robots.txt` versionado permite rastreamento e não anuncia sitemap. A cobertura real do índice, as posições atuais e o sitemap servido em produção precisam ser conferidos na fase 1.

## Sequência de execução

| Quando | Frente técnica | Frente editorial e comunidade |
| --- | --- | --- |
| Na abertura | Fase 1 mede o ponto de partida e inventaria URLs | Fase 3 pode começar levantando dúvidas de jogadores e conferindo os dados do jogo |
| Com as URLs prioritárias definidas | Fase 2 ajusta indexação e metadados | Fase 3 prepara os textos nas mesmas URLs. A pesquisa de canais da fase 5 já pode começar |
| Com o modelo técnico validado | Fase 4 publica e verifica cada página pronta | Fase 5 divulga cada destino assim que ele passa na verificação |
| Após a primeira publicação | Fase 6 acompanha resultados | As próximas pautas são escolhidas a partir das consultas observadas |

Marcar exatamente um estado por fase. Finalizar cada fase quando seu critério de conclusão estiver atendido.

## Fase 1 — Diagnóstico e linha de base

- [ ] Não iniciado
- [x] Em progresso
- [ ] Finalizado

Verificar a propriedade de domínio no Google Search Console com o responsável pelo acesso. Exportar os últimos 28 dias completos e os 28 anteriores, quando disponíveis, filtrando Pesquisa na Web e Brasil. Separar buscas de marca (“StrackOT” e variações) das demais. Se a propriedade for nova, registrar a primeira data disponível e iniciar a coleta.

Inventário técnico concluído para home, Server Info, Download Client, notícias, arquivo de notícias, conta, robots.txt e sitemap. O Search Console continua sem acesso nesta sessão. A exportação de consultas e a inspeção da URL escolhida pelo Google dependem desse acesso.

**Conclusão.** Inventário técnico e lista dos problemas concluídos. Manter em progresso até obter a linha de base ou registrar início de coleta no Search Console, incluindo inspeção das URLs prioritárias.

## Fase 2 — Rastreamento e metadados do portal

- [ ] Não iniciado
- [x] Em progresso
- [ ] Finalizado

Usar o inventário da fase 1 para alinhar links internos, canônicas absolutas em HTTPS e sitemap XML. Preservar as rotas MyAAC que já funcionam. A rota confirmada para Server Info é `/?subtopic=serverinfo`. Redirecionar permanentemente apenas variantes cuja equivalência tenha sido verificada. Testar também notícias distintas, parâmetros de campanha e uma página inexistente.

O helper de links foi ajustado para que Server Info gere `?subtopic=serverinfo`, corrigindo o destino inválido `?serverInfo` que apareceu no menu público. Foi publicado `sitemap.xml` com home, Server Info, Download Client e arquivo de notícias. Em 29/11/2026, os quatro endpoints responderam HTTP 200, o sitemap foi servido com XML válido e o `robots.txt` público anunciou seu endereço. O sitemap não inclui páginas de conta, ações com parâmetros, resultados de busca nem páginas que não foram confirmadas como públicas.

O gerador de head define canônicas fixas para as quatro páginas do sitemap e `noindex,follow` para gestão, criação e recuperação de conta. Em consulta pública de 29/11/2026, as quatro páginas entregaram canônicas correspondentes e a página de gestão de conta entregou `noindex,follow`. As páginas de pagamentos ainda precisam de avaliação antes de definir indexação. Enviar sitemap e inspecionar as URLs no Search Console continua pendente por falta de acesso.

Permitir título e descrição por página no gerador de head do MyAAC. Incluir no sitemap somente destinos públicos, canônicos, indexáveis e com HTTP 200. Anunciar o sitemap no robots.txt e enviá-lo ao Search Console. Revisar login, recuperação, resultados de busca interna e etapas de pagamento. Para telas públicas que devem ficar fora da busca, aplicar noindex e permitir a leitura dessa diretiva. Manter controle de acesso nas áreas privadas.

**Conclusão.** Na amostra da fase 1, cada destino prioritário entrega metadados próprios e uma única canônica correta. O sitemap é XML válido, suas URLs passam nas verificações e a inspeção ao vivo consegue acessar as páginas prioritárias. [Orientação do Google sobre URLs canônicas](https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls?hl=pt-br)

## Fase 3 — Conteúdo para quem procura onde jogar

- [ ] Não iniciado
- [x] Em progresso
- [ ] Finalizado

As buscas abaixo são hipóteses editoriais. Refinar a linguagem com as consultas da fase 1 e com perguntas recorrentes da comunidade. Concentrar sinônimos na mesma página quando a resposta for a mesma.

| Intenção e exemplos de busca | Destino prioritário | O que o jogador deve encontrar |
| --- | --- | --- |
| Descobrir um servidor — “OT de Tibia brasileiro”, “Tibia private server Brasil”, “OTServ brasileiro” | Home | Apresentação breve em português, diferencial verificável, notícias atuais e links para conhecer o mundo e começar a jogar |
| Comparar servidores — “servidor de Tibia com [tipo de PvP]”, “rates de XP StrackOT” | /?serverInfo | Tipo de mundo, taxas, progressão e regras extraídos das informações vigentes. Usar termos específicos só quando correspondem à configuração real |
| Começar a jogar — “como jogar StrackOT”, “baixar cliente StrackOT” | /?downloadclient | Sistemas compatíveis, passos do cadastro ao primeiro login e botão para o instalador atual |
| Entender um diferencial — buscas sobre uma mecânica ou atualização específica | Guia ou notícia pública com URL permanente | Explicação original com exemplo em jogo, data da atualização e link para a informação relacionada |

Na home foi preparado o título **StrackOT | Servidor privado de Tibia** e uma apresentação visível que identifica o mundo como PvP, com links às informações do servidor e ao download. O tipo de mundo `pvp` está declarado em `config.lua`. Client 15.24 também está declarado na configuração local. Taxas, localização e outros diferenciais ainda não foram confirmados para texto editorial. Reusar Server Info como fonte de taxas após validá-las.

**Conclusão.** Home, Server Info e download têm título, descrição, heading principal, texto e próxima ação revisados. Cada afirmação sobre PvP, rates ou compatibilidade foi conferida com a fonte do servidor. Há uma pauta de guia ligada a uma dúvida real.

## Fase 4 — Publicação e experiência no celular

- [x] Não iniciado
- [x] Em progresso
- [ ] Finalizado

Publicar primeiro as três páginas prioritárias quando os respectivos ajustes das fases 2 e 3 estiverem prontos. Comparar o HTML público com o esperado e percorrer, como visitante no celular, o caminho da home até as rates, o cadastro e o download. Medir o carregamento antes e depois, na mesma configuração móvel. Investigar imagens do tema, fontes e scripts se as medições apontarem atraso ou deslocamento de conteúdo.

**Conclusão.** Registrar por URL a data da publicação, HTTP, título, descrição, canônica, link interno de origem e resultado do teste móvel. Confirmar que o botão de download chega ao instalador vigente. Solicitar a inspeção das páginas alteradas no Search Console.

Validação pública em 29/11/2026 confirmou HTTP 200, título, descrição e canônica para home, Server Info e Download Client. A home exibe a apresentação com links às duas páginas. O menu da home aponta para `?subtopic=serverinfo`; o endereço antigo `?serverInfo` não aparece mais. Ainda falta repetir o fluxo em celular e inspecionar as URLs no Search Console.

## Fase 5 — Descoberta pela comunidade

- [x] Não iniciado
- [ ] Em progresso
- [ ] Finalizado

Conferir a ficha existente na OTServList, documentada em `docs/status-otservlist.md`. Revisar domínio, descrição e informações do mundo. Ao publicar um guia ou atualização, compartilhar o link permanente nos canais pertinentes em que a equipe já participa. Registrar o destino e acompanhar visitas de referência separadamente do tráfego de busca.

**Conclusão.** Ficha revisada, divergências documentadas ou corrigidas e primeiro conteúdo distribuído em canal pertinente com origem e data registradas.

## Fase 6 — Avaliação aos 30, 60 e 90 dias

- [x] Não iniciado
- [ ] Em progresso
- [ ] Finalizado

Contar os dias a partir da primeira publicação. A cada revisão, comparar os últimos 28 dias completos com a linha de base e registrar as datas e páginas alteradas. Acompanhar no Search Console impressões, cliques, CTR e posição média por consulta e página. Contar as consultas sem marca da lista prioritária com impressões e posição média até 20 e até 10, mantendo a lista fixa para comparação. Essas faixas aproximam visibilidade e variam por dispositivo e período. Medir cliques no botão de download originados de visitas orgânicas caso haja instrumentação disponível. Documentar lacunas de medição.

| Sinal observado | Próxima ação |
| --- | --- |
| Página publicada continua fora do índice | Examinar a inspeção da URL, a canônica selecionada e os links que levam à página |
| Crescem impressões, mas poucos jogadores clicam | Revisar as consultas, a posição e o título exibido antes de alterar a apresentação |
| A página ganha cliques orgânicos, mas poucos seguem para jogar | Conferir a medição e repetir o fluxo de cadastro e download em celular |
| Um guia ganha visibilidade para dúvidas relacionadas | Ampliar a resposta e ligar o guia à página que permite ao jogador avançar |

**Conclusão.** Três revisões datadas, evolução das consultas sem marca e dos cliques registrada, e próxima rodada priorizada pelos resultados. Definir metas numéricas após a linha de base. A posição final depende dos sistemas de busca. [Guia de SEO da Pesquisa Google](https://developers.google.com/search/docs/fundamentals/seo-starter-guide?hl=pt-br)
