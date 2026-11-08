# Organização do Server Info

A página usa blocos de largura completa, sempre abertos, na seguinte ordem:

1. Informações gerais: tipo de mundo, nível de proteção e horário do server save.
2. Taxas gerais: experiência, magic e skills quando não há stages; loot e spawn.
3. Tabelas de experiência, skills e magic por nível quando stages estão habilitados.
4. Casas e guildas: aluguel e requisitos de nível.
5. Combate: PZ lock, duração de skulls e limites de frags.

O contador e seu cálculo de data foram removidos. O horário do server save
continua disponível como texto. IP, porta, client e uptime permanecem ausentes.
Os blocos mantêm as molduras do tema e usam o mesmo alinhamento e espaçamento.
A duração de white skull vem de `whiteSkullTime` em milissegundos, convertida
para minutos; substitui a indicação fixa de sete horas do template anterior.

Validação em 2026-11-08: navegador no site público em 1280, 768 e 390 px,
com sete blocos abertos, largura uniforme e conteúdo das tabelas sem cortes.
Renderização local com variáveis estritas conferiu taxas fixas, stages,
faixas sem nível máximo, stages ausentes e escape do nome do servidor.
Lint PHP e `git diff --check` passaram.
