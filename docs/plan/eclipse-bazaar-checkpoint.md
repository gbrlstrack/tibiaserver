# Eclipse · Character Bazaar

A branch `feat/eclipse-bazaar-next` aplica os componentes Eclipse às telas do Bazaar quando a skin é `tibiacom` e `eclipse_enabled` está ativo. O fluxo continua usando as rotas, os campos POST e as regras atuais do MyAAC.

| Item | Cobertura | Commits |
| --- | --- | --- |
| E01 | Leilões atuais, lista vazia, prazo, equipamento e acesso a detalhes | `6c7f23e1` |
| E02 | Detalhes, atributos, lance, revisão de taxa e saldo, mensagens de erro | `2b0cbe37`, `da92c877`, `f03f86df`, `8889e167` |
| E03 | Histórico com encerrados e cancelados | `1f567fc6` |
| E04 | Meus leilões, confirmação de cancelamento e retorno à lista com o resultado | `f910cbf8`, `0c9cc1d4` |
| E05 | Meus lances, situação e link para o leilão | `549df6c4` |
| E06 | Seleção de personagem | `212607f7` |
| E07 | Verificação de elegibilidade e bloqueio do avanço | `b8bd79be`, `f1afb1b7` |
| E08 | Preço, duração e dados do personagem | `4a4a25f3`, `f1afb1b7` |
| E09 | Revisão, confirmação e resultado da criação | `15ad9188`, `f1afb1b7` |
| E10 | Saldos separados por tipo de coin. A liquidação é uma rotina técnica, executada por `semifinishauction.php` | `2a33ddde` |

As listas públicas usam a ordenação e as consultas existentes. O inventário inicial do plano cita filtros e paginação, mas as rotas atuais do Bazaar não oferecem esses controles. O detalhe preserva a indicação “Em breve” para o resumo de itens e os valores exibidos para montarias, outfits e títulos.

`php tests/integration/eclipse-bazaar.php` passou em 13 cenários com Twig real e dados sintéticos. Eles cobrem os contratos de formulário, a visibilidade de ações, os estados de leilão e elegibilidade, os valores da revisão e os dois saldos. Uma execução dos controllers com banco simulado verificou erro de lance, erro de criação com Eclipse, retorno ao legado com a flag desligada e retorno ao legado em outra skin. Também passaram `php -l` dos arquivos alterados, `node --check` do contador e `git diff --check`.

A inspeção visual integrada e o teste de transações com banco descartável ficam para a validação da integração. O teste existente `payments/tests/bazaar-writers.php` exige banco de testes MySQL e `pcntl_fork`; os testes Twig e dos controllers simulados não comprovam a liquidação concorrente.
