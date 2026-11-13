<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$settings = require ($argv[1] ?? '/tmp/crystal-payments-test/config.php');
if (!str_contains($settings['db_dsn'], '/tmp/crystal-payments-test/') || !str_contains($settings['db_dsn'], 'dbname=payments_test')) throw new RuntimeException('synthetic_database_required');
$_SERVER['SCRIPT_NAME'] = '/index.php';
require dirname(__DIR__, 2) . '/crystalserver-myacc/common.php';
require BASE . 'config.php';
require SYSTEM . 'functions.php';
require LIBS . 'pot/OTS.php';
require LIBS . 'BazaarSummary.php';
$database = 'site_functional_test_' . bin2hex(random_bytes(4));
$config['database_name'] = $database;
$admin = new PDO($settings['db_dsn'], $settings['db_user'], $settings['db_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$admin->exec('CREATE DATABASE `' . $database . '`');
function verify($ok, $message) { if (!$ok) throw new RuntimeException($message); }
try {
    preg_match('/unix_socket=([^;]+)/', $settings['db_dsn'], $socket);
    $connection = ['host' => 'localhost', 'socket' => $socket[1], 'database' => $database, 'user' => $settings['db_user'], 'password' => $settings['db_password']];
    POT::getInstance()->connect($connection);
    $db = POT::getInstance()->getDBHandle();
    $db->exec('CREATE TABLE player_mounts (player_id INT, mount_id INT); CREATE TABLE player_outfits (player_id INT, outfit_id INT, addons INT); CREATE TABLE player_items (player_id INT, itemtype INT); CREATE TABLE player_depotitems (player_id INT,itemtype INT)');
    $db->exec('INSERT INTO player_mounts VALUES(7,1),(7,2),(7,2),(8,3); INSERT INTO player_outfits VALUES(7,100,3),(7,101,0),(8,102,1); INSERT INTO player_items VALUES(7,2160),(7,2160),(7,1988),(8,9999); INSERT INTO player_depotitems VALUES(7,2152),(8,9999)');
    $summary = bazaarSavedSummary($db, 7, false);
    verify($summary['mounts'] === 2 && $summary['outfits'] === 2 && $summary['titles'] === null, 'real collection counts');
    verify($summary['locations'][0]['items'] === [['id' => 1988, 'entries' => 1], ['id' => 2160, 'entries' => 2]], 'grouping and player ownership');
    $before = $db->queries(); bazaarSavedSummary($db, 7, false);
    verify($db->queries() - $before === 4, 'four data queries, no per-item queries');
    $empty = bazaarSavedSummary($db, 99, false);
    verify($empty['mounts'] === 0 && $empty['outfits'] === 0 && $empty['locations'][0]['items'] === [], 'zero means verified empty');
    $before = $db->queries(); $history = bazaarSavedSummary($db, 7, true);
    verify($history['mounts'] === null && $history['locations'] === [] && $db->queries() === $before, 'history never queries current collection');
    $db->exec('DROP TABLE player_mounts');
    POT::getInstance()->connect($connection); $db = POT::getInstance()->getDBHandle();
    verify(bazaarSavedSummary($db, 7, false)['mounts'] === null, 'missing source means unavailable');
    $charms = bazaarCharmRows((1 << 0) | (1 << 24));
    verify(count($charms) === 25 && $charms[0]['available'] && $charms[24]['available'] && !$charms[1]['available'], 'real unlocked rune bits');
    $loader = new Twig\Loader\FilesystemLoader(TEMPLATES . 'tibiacom');
    $twig = new Twig\Environment($loader);
    foreach ($summary['locations'] as &$location) foreach ($location['items'] as &$item) $item['name'] = '<Example item>';
    unset($location, $item);
    $fixture = ['config' => ['lua' => ['serverName' => 'Synthetic']],'character' => ['name' => 'Test Character','level' => 8,'health' => 185,'healthmax' => 185,'mana' => 90,'manamax' => 90,'cap' => 470,'soul' => 100,'created' => 1700000000,'experience' => 4200,'balance' => 0], 'auction' => ['id' => 1,'date_start' => '2026-11-01','date_end' => '2026-12-01','price' => 100,'status' => 0], 'vocation' => 'Sorcerer','sex' => 'Male','equipment' => [],'ownBid' => null,'canBid' => false,'ownAuction' => false,'countdown' => false,'history' => false,'savedSummary' => $summary,'skills' => [],'charms' => $charms,'quests' => [],'blessings' => 3,'twist' => 'yes','charmPoints' => 100,'charmUsedPoints' => 1,'charmExpansion' => 'no','backUrl' => '?currentcharactertrades'];
    $html = $twig->render('eclipse/pages/bazaar/auction-details.html.twig', $fixture);
    verify(!str_contains($html, 'Em breve') && str_contains($html, '&lt;Example item&gt;') && !str_contains($html, '<Example item>'), 'real summary rendered with escaped item names');
    verify(str_contains($html, '<dt>Montarias salvas</dt><dd>2</dd>'), 'dynamic mount count in template');
    file_put_contents('/tmp/strack-bazaar-current.html', $html);
    $html = $twig->render('eclipse/pages/bazaar/auction-details.html.twig', array_replace($fixture, ['history' => true, 'savedSummary' => $history]));
    verify(str_contains($html, '<dt>Montarias salvas</dt><dd>Indisponível</dd>') && str_contains($html, 'momento deste leilão não foi registrado') && !str_contains($html, '&lt;Example item&gt;'), 'history does not invent counts or show current item list');
    file_put_contents('/tmp/strack-bazaar-history.html', $html);
    for ($id = 1; $id <= 260; ++$id) $db->exec('INSERT INTO player_items VALUES(10,' . $id . ')');
    $large = bazaarSavedSummary($db, 10, false);
    verify(count($large['locations'][0]['items']) === 250 && $large['locations'][0]['truncated'], 'bounded output');
    echo "PASS: saved collections, item grouping, ownership, empty/missing/history, bounded queries, rune bitmask, Twig escaping and historical rendering\n";
} finally { $admin->exec('DROP DATABASE `' . $database . '`'); }
