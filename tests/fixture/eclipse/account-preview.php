<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Reuse the synthetic data and verified Twig renders from the account suite.
ob_start();
try {
    require __DIR__ . '/../../integration/eclipse-account.php';
} finally {
    ob_end_clean();
}

$views = [
    'dashboard' => ['Minha conta', 'account.management.html.twig'],
    'signup' => ['Criar conta', 'account.create.html.twig'],
    'character' => ['Criar personagem', 'account.create_character.html.twig'],
    'recovery' => ['Recuperação de conta', 'account.lost.form.html.twig'],
];
$selected = $argv[1] ?? 'dashboard';
if (!isset($views[$selected])) { fwrite(STDERR, 'Use dashboard, signup, character ou recovery.' . PHP_EOL); exit(1); }
[$title, $template] = $views[$selected];
$content = $selected === 'dashboard' ? $dashboard : $twig->render($template, $signupContext);
$theme = htmlspecialchars($twig->getGlobals()['template_path'], ENT_QUOTES, 'UTF-8');
$site = htmlspecialchars('file:///' . str_replace('\\', '/', $eclipseSiteRoot) . '/', ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <base href="<?= $site ?>">
    <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?> — fixture Eclipse</title>
    <?php foreach (['basic.css','css/eclipse.css','css/eclipse-components.css','css/eclipse-account.css'] as $style): ?>
        <link rel="stylesheet" href="<?= $theme ?>/<?= $style ?>">
    <?php endforeach; ?>
    <style>.ec-account-preview{max-width:880px;margin:auto;padding:16px}</style>
</head>
<body class="eclipse-site">
    <main class="eclipse-center ec-account-preview">
        <section class="eclipse-panel eclipse-page">
            <h1 class="eclipse-heading"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
            <div class="eclipse-page-body"><?= $content ?></div>
        </section>
    </main>
</body>
</html>
