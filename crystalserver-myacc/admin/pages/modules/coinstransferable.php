<?php

$result = 0;
if ($db->hasColumn('accounts', 'coins_transferable')) {
    $column = USE_ACCOUNT_NAME ? 'name' : 'id';
    $result = $db->query("SELECT `coins_transferable`, `{$column}` as `{$column}` FROM `accounts` ORDER BY `coins_transferable` DESC LIMIT 10;");
}

if (!empty($config['eclipse_admin_enabled'])) {
    $twig->display('@eclipse_admin/module.html.twig', [
        'kind' => 'coinstransferable', 'heading' => 'Top 10 — Coins transferíveis', 'rows' => $result,
        'account_column' => USE_ACCOUNT_NAME ? 'name' : 'id', 'balance_column' => 'coins_transferable',
    ]);
    return;
}
$twig->display('coinstransferable.html.twig', array(
    'result' => $result
));
