<?php

$result = 0;
if ($db->hasColumn('accounts', 'coins')) {
    $column = USE_ACCOUNT_NAME ? 'name' : 'id';
    $result = $db->query("SELECT `coins`, `{$column}` as `{$column}` FROM `accounts` ORDER BY `coins` DESC LIMIT 10;");
}

if (!empty($config['eclipse_admin_enabled'])) {
    $twig->display('@eclipse_admin/module.html.twig', [
        'kind' => 'coins', 'heading' => 'Top 10 — Coins', 'rows' => $result,
        'account_column' => USE_ACCOUNT_NAME ? 'name' : 'id', 'balance_column' => 'coins',
    ]);
    return;
}
$twig->display('coins.html.twig', array(
    'result' => $result
));
