<?php
/** Uses real POT/CreateCharacter with a disposable database on the synthetic MySQL server. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$settings = require ($argv[1] ?? '/tmp/crystal-payments-test/config.php');
if (!str_contains($settings['db_dsn'], '/tmp/crystal-payments-test/') || !str_contains($settings['db_dsn'], 'dbname=payments_test')) throw new RuntimeException('synthetic_database_required');
$root = dirname(__DIR__, 2);
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['REQUEST_URI'] = '/?account/manage';
require $root . '/crystalserver-myacc/common.php';
// Reset all local configuration; never initialize the production connection.
require BASE . 'config.php';
$config['client_account_creation_enabled'] = true;
$config['database_encryption'] = 'sha1';
$config['otserv_version'] = TFS_02;
$config['mail_enabled'] = false;
$config['account_premium_days'] = 0;
$config['account_welcome_coins'] = 0;
$config['character_samples'] = [1 => 'Sorcerer Sample', 2 => 'Druid Sample'];
$config['character_towns'] = [1];
$config['lua'] = ['serverName' => 'Synthetic World', 'worldType' => 'pvp'];
$logged = false;
require SYSTEM . 'functions.php';
require LIBS . 'pot/OTS.php';
require LIBS . 'ClientAccountCreation.php';
define('USE_ACCOUNT_NAME', true);
define('USE_ACCOUNT_NUMBER', false);
define('BASE_URL', 'http://synthetic.test/');
$twig = new Twig\Environment(new Twig\Loader\ArrayLoader(['success.html.twig' => 'created']));
$database = 'site_functional_test_' . bin2hex(random_bytes(4));
$config['database_name'] = $database;
$admin = new PDO($settings['db_dsn'], $settings['db_user'], $settings['db_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$admin->exec('CREATE DATABASE `' . $database . '`');
function verify($condition, $message) { if (!$condition) throw new RuntimeException($message); }
try {
    preg_match('/unix_socket=([^;]+)/', $settings['db_dsn'], $socket);
    POT::getInstance()->connect(['host' => 'localhost', 'socket' => $socket[1], 'database' => $database, 'user' => $settings['db_user'], 'password' => $settings['db_password']]);
    $db = POT::getInstance()->getDBHandle();
    $schema = preg_replace('/DELIMITER \/\/\s*(.*?)DELIMITER ;/s', '$1', file_get_contents($root . '/schema.sql'));
    $schema = str_replace('//', ';', $schema);
    $db->exec($schema);
    $db->exec("ALTER TABLE accounts ADD created INT DEFAULT 0, ADD rlname VARCHAR(255) DEFAULT '', ADD location VARCHAR(255) DEFAULT '', ADD country VARCHAR(2) DEFAULT '', ADD web_flags INT DEFAULT 0, ADD salt VARCHAR(20) DEFAULT '', ADD `key` VARCHAR(50) DEFAULT '', ADD email_code VARCHAR(50) DEFAULT '', ADD email_next BIGINT DEFAULT 0, ADD web_lastlogin INT DEFAULT 0");
    $db->exec("ALTER TABLE accounts ADD phone VARCHAR(15) DEFAULT ''");
    $db->exec("ALTER TABLE players ADD created INT DEFAULT 0, ADD comment TEXT DEFAULT '', ADD deleted TINYINT DEFAULT 0, ADD hidden TINYINT DEFAULT 0");
    $db->exec('CREATE TABLE myaac_account_actions (id INT AUTO_INCREMENT PRIMARY KEY, account_id INT, ip BIGINT, ipv6 VARBINARY(16), date INT, action TEXT) ENGINE=InnoDB');
    $db->exec('CREATE TABLE myaac_monsters (name VARCHAR(255)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE myaac_spells (name VARCHAR(255), words VARCHAR(255)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE myaac_changelog (date INT) ENGINE=InnoDB');
    $base = ['Type' => 'CreateAccountAndCharacter', 'EMail' => 'new@example.test', 'Password' => 'TestPassword123', 'CharacterName' => 'Test Adventurer', 'CharacterSex' => 'male', 'Vocation' => 1];
    foreach ([null, [], (object)[], (object)['Type' => []], (object)['Type' => 'unknown']] as $bad) verify(clientAccountCreationResponse($bad)['Success'] === false, 'invalid request rejected');
    verify(clientAccountCreationResponse((object)['type' => 'getaccountcreationstatus'])['RecommendedWorld'] === 'Synthetic World', 'world status');
    verify(clientAccountCreationResponse((object)['Type' => 'CheckPassword', 'Password1' => 'short'])['PasswordValid'] === false, 'password check');
    verify(clientAccountCreationResponse((object)['Type' => 'CheckEmail', 'Email' => 'valid@example.test'])['IsValid'] === true, 'email check');
    verify(clientAccountCreationResponse((object)['Type' => 'CheckCharacterName', 'CharacterName' => 'GOD'])['IsAvailable'] === false, 'name check');
    verify(!empty(clientAccountCreationResponse((object)['Type' => 'GenerateCharacterName'])['GeneratedName']), 'name suggestion');
    foreach (['EMail' => 'invalid', 'Password' => 'short', 'CharacterName' => 'GOD', 'CharacterSex' => 'other', 'Vocation' => 99] as $key => $value) verify(clientAccountCreationResponse((object)array_replace($base, [$key => $value]))['Success'] === false, 'invalid ' . $key);
    $missingVocation = $base; unset($missingVocation['Vocation']);
    verify(clientAccountCreationResponse((object)$missingVocation)['Success'] === false, 'vocation required when multiple samples');
    $before = (int)$db->query('SELECT COUNT(*) FROM accounts')->fetchColumn();
    $result = clientAccountCreationResponse((object)$base);
    verify(($result['Success'] ?? false) === true, 'valid registration: ' . json_encode($result));
    $account = $db->query("SELECT * FROM accounts WHERE email='new@example.test'")->fetch(PDO::FETCH_ASSOC);
    verify($account && $account['name'] === $result['AccountID'] && $account['password'] === sha1($account['salt'] . $base['Password']), 'account credentials persisted');
    verify((int)$db->query("SELECT COUNT(*) FROM players WHERE name='Test Adventurer' AND vocation=1 AND account_id=" . (int)$account['id'])->fetchColumn() === 1, 'character created on correct account');
    verify(clientAccountCreationResponse((object)$base)['Success'] === false, 'duplicate email rejected');
    verify(clientAccountCreationResponse((object)array_replace($base, ['EMail' => 'other@example.test']))['Success'] === false, 'duplicate name rejected');
    // Fail after account and character insertion, during equipment copying.
    $db->exec("INSERT INTO player_items(player_id,pid,sid,itemtype,count,attributes) VALUES(2,1,101,2160,1,'')");
    $db->exec("CREATE TRIGGER fail_equipment BEFORE INSERT ON player_items FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic equipment failure'");
    $level = ob_get_level();
    try {
        $failure = clientAccountCreationResponse((object)array_replace($base, ['EMail' => 'failure@example.test', 'CharacterName' => 'Failed Adventurer']));
        throw new RuntimeException('expected failure: ' . json_encode($failure));
    } catch (PDOException $expected) {}
    verify(ob_get_level() === $level && !$db->inTransaction(), 'buffer and transaction restored');
    verify((int)$db->query('SELECT COUNT(*) FROM accounts')->fetchColumn() === $before + 1, 'no partial account');
    verify((int)$db->query("SELECT COUNT(*) FROM players WHERE name='Failed Adventurer'")->fetchColumn() === 0, 'no partial character');
    verify((int)$db->query('SELECT COUNT(*) FROM myaac_account_actions')->fetchColumn() === 2, 'failed transaction leaves no action logs');
    $db->exec('DROP TRIGGER fail_equipment');
    $config['character_samples'] = [1 => 'Sorcerer Sample'];
    $result = clientAccountCreationResponse((object)array_replace($missingVocation, ['EMail' => 'rook@example.test', 'CharacterName' => 'Rook Adventurer']));
    verify(($result['Success'] ?? false) === true, 'single-sample client contract');
    verify((int)$db->query("SELECT vocation FROM players WHERE name='Rook Adventurer'")->fetchColumn() === 1, 'single configured sample keeps its vocation key');
    $config['client_account_creation_enabled'] = false;
    verify(clientAccountCreationResponse((object)$base)['Success'] === false, 'disabled integration respected');
    // Exercise the real recovery controller, without sending email or using real accounts.
    $twig = new Twig\Environment(new Twig\Loader\FilesystemLoader(TEMPLATES . 'tibiacom'));
    $twig->addGlobal('logged', false); $twig->addGlobal('account_logged', null);
    $twig->addFunction(new Twig\TwigFunction('getLink', static fn($route) => BASE_URL . '?' . $route));
    $template_name = 'tibiacom'; $template_path = 'templates/tibiacom';
    $config['eclipse_enabled'] = true; $eclipseRecovery = true; $config_salt_enabled = true;
    $config['account_login_by_email'] = true; $config['account_login_by_email_fallback'] = false;
    $recoveryNotice = static function ($message, ...$rest) { echo $message; };
    $savedAccount = $account;
    $db->exec("UPDATE accounts SET `key`='synthetic-recovery-key',email_next=9999999999 WHERE id=" . (int)$savedAccount['id']);
    $recovery = ['nick' => 'Test Adventurer', 'key' => 'synthetic-recovery-key', 'email' => 'recovered@example.test', 'passor' => 'RecoveredPassword123', 'passor2' => 'RecoveredPassword123'];
    $action = 'step3';
    foreach (['DifferentPassword123', null] as $confirmation) {
        $_REQUEST = array_replace($recovery, ['passor2' => $confirmation]);
        ob_start(); require SYSTEM . 'pages/lostaccount/step3.php'; $html = ob_get_clean();
        verify(str_contains($html, 'iguais'), 'server rejects missing/mismatched confirmation');
        verify($db->query('SELECT password FROM accounts WHERE id=' . (int)$savedAccount['id'])->fetchColumn() === $savedAccount['password'], 'no password change on mismatch');
    }
    $_REQUEST = array_replace($recovery, ['key' => 'invalid']);
    ob_start(); require SYSTEM . 'pages/lostaccount/step3.php'; $html = ob_get_clean();
    verify(str_contains($html, 'Wrong recovery key'), 'wrong key rejected');
    $_REQUEST = $recovery;
    ob_start(); require SYSTEM . 'pages/lostaccount/step3.php'; $html = ob_get_clean();
    verify(str_contains($html, 'value="recovered@example.test"'), 'login after recovery uses configured email identity');
    verify($db->query('SELECT name FROM accounts WHERE id=' . (int)$savedAccount['id'])->fetchColumn() === $savedAccount['name'], 'recovery preserves account name');
    $form = $twig->render('eclipse/pages/account/recovery-step.html.twig', ['heading' => 'Reset', 'stage' => 'step3', 'nick' => 'Test Adventurer', 'recovery_key' => 'synthetic-recovery-key']);
    verify(substr_count($form, 'name="passor"') === 1 && substr_count($form, 'name="passor2"') === 1, 'distinct confirmation field names');
    $config['mail_enabled'] = true;
    $_REQUEST = ['passor' => 'AnotherPassword123', 'passor2' => 'Mismatch123', 'code' => 'invalid', 'character' => 'Test Adventurer'];
    $action = 'setnewpassword';
    ob_start(); require SYSTEM . 'pages/lostaccount.php'; $html = ob_get_clean();
    verify(str_contains($html, 'iguais'), 'email recovery also validates confirmation');
    $_REQUEST['passor2'] = $_REQUEST['passor'];
    ob_start(); require SYSTEM . 'pages/lostaccount.php'; $html = ob_get_clean();
    verify(str_contains($html, 'Wrong code'), 'invalid email code rejected');
    // Login uses the actual session/password manager, with hooks but no plugins/cache.
    require SYSTEM . 'hooks.php'; $hooks = new Hooks();
    $cache = new class { public function enabled() { return false; } };
    session_save_path(sys_get_temp_dir()); session_start(); $_SESSION = [];
    $_REQUEST = []; $_POST = ['account_login' => 'recovered@example.test', 'password_login' => $base['Password']];
    OTS_Account::$cache = []; // Simulate separate HTTP requests in this CLI process.
    require SYSTEM . 'login.php'; verify(!$logged, 'old password rejected after recovery');
    $_POST['password_login'] = $recovery['passor'];
    OTS_Account::$cache = [];
    require SYSTEM . 'login.php'; verify($logged && $account_logged->getId() === (int)$savedAccount['id'], 'new password authenticates recovered account');
    $_POST = []; require SYSTEM . 'login.php'; verify($logged, 'authenticated session restored');
    session_destroy();
    echo "PASS: POT registration, validation, duplicates, rollback, vocations, disabled service; recovery confirmation/key/code, correct login identity, old/new passwords and session restore\n";
} finally {
    $admin->exec('DROP DATABASE `' . $database . '`');
}
