# Compilacao em servidores com pouca memoria

O erro `c++: fatal error: Killed signal terminated program cc1plus` pode ocorrer mesmo com um unico job. Unity Build agrupa varios fontes em uma mesma unidade; a combinacao de game.cpp com outros fontes, simbolos completos de depuracao e LTO pode ultrapassar a memoria disponivel.

## Uso

`./recompile.sh` seleciona LOW_MEMORY_BUILD=ON automaticamente em Linux com menos de 4 GiB de RAM total. O paralelismo continua sendo um job por padrao. A deteccao usa /proc/meminfo; limites especificos de containers nao sao detectados.

Para selecionar explicitamente:

```bash
LOW_MEMORY_BUILD=ON ./recompile.sh
```

Para configurar diretamente um build existente:

```bash
cmake -S . -B build/linux-release -DLOW_MEMORY_BUILD=ON
cmake --build build/linux-release -j 1
```

Para desativar a selecao automatica, use LOW_MEMORY_BUILD=OFF ao executar o script. A opcao CMake fica desligada por padrao para quem configura sem recompile.sh.

## Efeito

- game.cpp, player.cpp e protocolgame.cpp sao compilados individualmente, fora dos lotes Unity; os demais arquivos podem continuar agrupados.
- IPO/LTO e desabilitado nos alvos configurados por configure_linking.
- Para GNU/Clang em Release ou RelWithDebInfo, a biblioteca usa -O2 -g0 no lugar de -O3 com simbolos completos. O binario continua otimizado, mas perde informacoes detalhadas de depuracao desses fontes e pode ter desempenho diferente do build com O3/LTO.
- Builds Debug continuam com seus simbolos e flags de depuracao; o modo nao garante o mesmo consumo de memoria de Release nesse caso.

A primeira compilacao com a opcao exige reconstruir objetos. A configuracao nao altera bancos, quests ou regras do jogo. Compilar diretamente com cmake nao reinicia nem instala o servidor.

## Validacao em 2026-11-15

Nesta maquina (2,5 GiB de RAM), a configuracao com LOW_MEMORY_BUILD=ON e a compilacao completa com um job terminaram com sucesso: 35 etapas, incluindo game.cpp individual e a linkagem de build/linux-release/bin/crystalserver. Log: /tmp/crystalserver-low-memory-build.log.

Tambem foram conferidos os comandos gerados pelo CMake: os tres fontes grandes ficaram fora dos lotes Unity, sem -flto e com -O2 -g0. bash -n recompile.sh e git diff --check passaram. Nao houve reinicio do servidor nem teste do binario em execucao.
