# Download do instalador

O botão da página de downloads usa `/download.php`, que lê o manifesto local
`/srv/strackot-updates/installer-latest.json` a cada requisição e redireciona
para o instalador publicado. Não é necessário editar o site a cada versão.

O endpoint aceita somente o host HTTPS `strackot.com.br` e o caminho de um
instalador em `/updates/releases/installer/`. Também verifica se o arquivo
existe na VPS antes do redirecionamento e desabilita cache da resposta.
Se o manifesto ou o instalador estiver ausente ou inválido, responde HTTP 503
com uma mensagem de indisponibilidade temporária.

A correção substitui o link fixo da versão 0.4.22, removida durante a limpeza
de releases, pelo destino indicado no manifesto atual. Os pacotes continuam
sendo servidos diretamente pelo Nginx, sem transferir o executável pelo PHP.
