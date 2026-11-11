# Eclipse na frente Conta

| Tela | Entrega | Verificação local |
|---|---|---|
| A01 Login, saída e retorno | Campos e botões Eclipse, mensagens de sessão e escape contextual | Fixture do shell com login. Twig de logout e retorno relativo |
| A02 Criar conta | Painel Eclipse e adaptação responsiva do formulário | Mesmos campos, sequência de hooks, IDs de validação e CAPTCHA |
| A03 Recuperar conta | Escolha do método, código por email, fluxo sem personagem, recovery key e resultados | 14 cenários com os controllers reais, contas em memória e mail double |
| A04 Minha conta | Resumo, personagens, saldos, ações e dados pessoais | Dashboard com dados, estado vazio e fallback da própria skin |
| A05 Senha | Formulário com labels e componentes Eclipse | Comparação de campos POST com o legado |
| A06 Email | Formulário e solicitação pendente ou confirmável | Campos e flags de confirmação/cancelamento |
| A07 Verificar email | Reenvio e feedback do link de verificação | Render do formulário e lint do controller |
| A08 Registro e novo registro | Formularários separados com flags, campos condicionais e custo | Comparação com cada template legado |
| A09 Dados da conta | Nome, localização, telefone e país | Campos condicionais e valores renderizados |
| A10 Criar personagem | Painel Eclipse com controles atuais de mundo, vocação e cidade | Comparação de campos e ID de mundo |
| A11 Alterar nome | Seleção, custo, saldo e novo nome | Comparação de campos POST |
| A12 Alterar sexo | Seleção, custo, saldo e opção atual | Comparação de campos POST |
| A13 Personagem principal | Seleção dos personagens elegíveis, custo e saldo | Comparação de campos POST |
| A14 Comentário | Editor e visibilidade do perfil | Comparação de campos e escape do conteúdo |
| A15 Excluir personagem | Aviso e confirmação usando o componente de ação | Comparação de campos POST |
| A16 Recovery key e histórico | Solicitações da chave, exibição conforme flag e histórico | Casos com/sem ações e chave oculta sem permissão de exibição |

Os formulários de cadastro e de criação de personagem mantêm o HTML funcional por trás dos painéis Eclipse para preservar os pontos de extensão que emitem linhas de tabela e os filtros JavaScript. A recuperação por chave conserva a ação de login com os campos ocultos já usados pelo backend. O sucesso por email mostra o resultado e um link para entrar. As rotinas de envio e validação usam os mesmos controllers e fornecedores.

As verificações locais usam dados sintéticos. O teste de recuperação substitui o envio por uma função em memória e confirma os estados e o número de gravações nessa fixture. Senhas sintéticas não são impressas. Para revisar o visual, o integrador pode renderizar `tests/fixture/eclipse/account-preview.php` com `dashboard`, `signup`, `character` ou `recovery`. O arquivo usa a folha de estilo real da skin, os componentes e os estilos do domínio. Os comandos abaixo pressupõem PHP com `mbstring` habilitada.

```powershell
php tests/integration/eclipse-account.php
php tests/integration/eclipse-account-recovery.php
php tests/fixture/eclipse/account-preview.php dashboard > preview-conta.html
```

Pendem as capturas integradas e os testes em staging com os plugins ativos, CAPTCHA, serviços de email, dados de personagens e permissões reais. A renderização offline valida markup, campos e estados exercitados. Fluxos mutáveis ainda precisam de validação com contas de teste no ambiente de integração.
