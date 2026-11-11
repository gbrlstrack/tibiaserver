<?php

$players = 0;
if ($db->hasColumn('players', 'lastlogin')) {
    $players = $db->query("SELECT `id`, `name`, `level`, `lastlogin` FROM players WHERE `id` > 5 ORDER BY lastlogin DESC LIMIT 10;");
}

if (!empty($config['eclipse_admin_enabled'])) {
    $twig->display('@eclipse_admin/module.html.twig', [
        'kind' => 'lastlogin', 'heading' => 'Últimos 10 logins', 'rows' => $players,
    ]);
    return;
}
$twig->display('lastlogin.html.twig', array(
    'players' => $players,
));
