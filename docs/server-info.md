# Organização do Server Info

A página usa blocos sempre abertos, agrupados para aproveitar a largura:

1. Informações gerais: tipo de mundo, nível de proteção e horário do server save.
2. Taxas gerais: experiência, magic e skills quando não há stages; loot e spawn.
3. Tabelas de experiência, skills e magic por nível quando stages estão habilitados.
4. Casas e guildas: aluguel e requisitos de nível.
5. Combate: PZ lock, duração de skulls e limites de frags.

Acima de 1000 px de largura de tela, informações gerais e taxas dividem uma
linha. A tabela de experiência ocupa a coluna esquerda e as tabelas menores
de skills e magic ficam empilhadas na direita. Casas/guildas e combate também
dividem uma linha. Em telas de até 1000 px, os blocos ficam em uma coluna,
na mesma ordem de leitura. As alturas das molduras e do conteúdo são
automáticas para evitar sobreposição dentro das grades.

O contador e seu cálculo de data foram removidos. O horário do server save
continua disponível como texto. IP, porta, client e uptime permanecem ausentes.
Os blocos mantêm as molduras do tema e usam o mesmo alinhamento e espaçamento.
A duração de white skull vem de `whiteSkullTime` em milissegundos, convertida
para minutos; substitui a indicação fixa de sete horas do template anterior.

Validação em 2026-11-08: navegador no site público em 1440, 1280, 1024, 768
e 390 px, com sete blocos abertos, pares alinhados no desktop, uma coluna nas
telas menores e conteúdo das tabelas sem cortes ou sobreposições.
Renderização local com variáveis estritas conferiu taxas fixas, stages,
faixas sem nível máximo, stages ausentes e escape do nome do servidor.
Lint PHP e `git diff --check` passaram.
