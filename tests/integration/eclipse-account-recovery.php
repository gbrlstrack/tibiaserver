<?php
// Exercise the real recovery controllers with in-memory accounts and a mail double.
$twig = require __DIR__ . '/../fixture/eclipse/bootstrap.php';
define('MYAAC', true);
define('SYSTEM', dirname(__DIR__, 2) . '/crystalserver-myacc/system/');
define('BASE_URL', 'https://example.invalid/');

class OTS_Account
{
    private $loaded;
    private $fields = ['name'=>'Fixture', 'email'=>'fixture@example.invalid', 'key'=>'fixture-key', 'email_code'=>'fixture-code', 'email_next'=>0];
    public static $saves = 0;
    public function __construct($loaded = false) { $this->loaded = $loaded; }
    public function findByEMail($email) { $this->loaded = $email === $this->fields['email']; }
    public function isLoaded() { return $this->loaded; }
    public function getCustomField($name) { return $this->fields[$name] ?? null; }
    public function setCustomField($name, $value) { $this->fields[$name] = $value; }
    public function getEMail() { return $this->fields['email']; }
    public function setEMail($email) { $this->fields['email'] = $email; }
    public function getName() { return $this->fields['name']; }
    public function setName($name) { $this->fields['name'] = $name; }
    public function getId() { return 1; }
    public function setPassword($hash) {}
    public function save() { self::$saves++; }
}

class OTS_Player
{
    private $loaded = false;
    public function find($name) { $this->loaded = $name === 'Fixture Knight'; }
    public function isLoaded() { return $this->loaded; }
    public function getAccount() { return new OTS_Account($this->loaded); }
}

class Validator
{
    public static function characterName($name) { return is_string($name) && $name !== ''; }
    public static function password($password) { return is_string($password) && strlen($password) >= 8; }
    public static function email($email) { return filter_var($email, FILTER_VALIDATE_EMAIL) !== false; }
    public static function getLastError() { return 'Fixture validation error'; }
}

function generateRandomString($length) { return str_repeat('f', $length); }
function encrypt($password) { return hash('sha256', $password); }
function _mail($to, $subject, $body) { return true; }

$db = new class { public function hasColumn($table, $column) { return false; } };
$config = ['mail_enabled'=>true, 'email_lai_sec_interval'=>900, 'eclipse_enabled'=>true, 'lua'=>['serverName'=>'Fixture'], 'darkborder'=>'#222', 'vdarkborder'=>'#111'];
$template_path = 'templates/tibiacom';

function recover($requestedAction, array $request, $skin = 'tibiacom', $enabled = true)
{
    global $db, $config, $action, $action_type, $twig, $template_path, $template_name, $config_salt_enabled, $eclipseFixtureConfig;
    $action = $requestedAction;
    $template_name = $skin;
    $config['eclipse_enabled'] = $enabled;
    $eclipseFixtureConfig['eclipse_enabled'] = $enabled && $skin === 'tibiacom';
    $_REQUEST = $request;
    ob_start();
    try {
        require SYSTEM . 'pages/lostaccount.php';
        return ob_get_contents();
    } finally {
        ob_end_clean();
        $_REQUEST = [];
    }
}

function requireMarkers($name, $html, array $markers)
{
    foreach ($markers as $marker) {
        if (strpos($html, $marker) === false) {
            throw new RuntimeException('Recovery scenario incomplete: ' . $name);
        }
    }
    echo "PASS recovery $name\n";
}

$nickname = ['nick'=>'Fixture Knight'];
$password = 'eclipse-fixture-only-password';
requireMarkers('method selection', recover('', []), ['eclipse-panel', 'name="action_type"']);
requireMarkers('email confirmation', recover('step1', $nickname + ['action_type'=>'email']), ['eclipse-panel', 'action=sendcode', 'name="nick"', 'name="email"']);
requireMarkers('email request sent', recover('sendcode', $nickname + ['email'=>'fixture@example.invalid']), ['ec-alert--success']);
requireMarkers('no character email request', recover('step1', ['action_type'=>'no_char','email_rcv'=>'fixture@example.invalid']), ['ec-alert--success']);
requireMarkers('no character email required', recover('step1', ['action_type'=>'no_char']), ['ec-alert--error']);
requireMarkers('key proof', recover('step1', $nickname + ['action_type'=>'reckey']), ['eclipse-panel', 'action=step2', 'name="key"']);
requireMarkers('wrong recovery key', recover('step2', $nickname + ['key'=>'wrong']), ['ec-alert--error']);
requireMarkers('empty email code', recover('checkcode', []), ['eclipse-panel', 'name="code"', 'name="character"']);
requireMarkers('wrong email code', recover('checkcode', ['character'=>'Fixture Knight','code'=>'wrong']), ['ec-alert--error', 'name="code"']);
requireMarkers('verified email code', recover('checkcode', ['email_rcv'=>'fixture@example.invalid','code'=>'fixture-code']), ['action=setnewpassword', 'name="email_rcv"', 'name="passor2"']);
requireMarkers('verified recovery key', recover('step2', $nickname + ['key'=>'fixture-key']), ['action=step3', 'name="key"', 'name="email"', 'id="passor2" name="passor"']);
$emailCompletion = recover('setnewpassword', ['character'=>'Fixture Knight','code'=>'fixture-code','passor'=>$password]);
requireMarkers('email completion', $emailCompletion, ['Senha atualizada', 'ec-alert--success']);
if (strpos($emailCompletion, $password) !== false) { throw new RuntimeException('Recovery password in email completion view'); }
$keyCompletion = recover('step3', $nickname + ['key'=>'fixture-key','email'=>'new@example.invalid','passor'=>$password]);
requireMarkers('key completion', $keyCompletion, ['Conta recuperada', 'name="account_login"', 'name="password_login"']);
if (strpos(strip_tags($keyCompletion), $password) !== false) { throw new RuntimeException('Recovery password visible in key completion view'); }
if (OTS_Account::$saves !== 2) { throw new RuntimeException('Recovery fixture writes changed'); }
foreach ([['custom',true],['tibiacom',false]] as [$skin,$enabled]) {
    $legacy = recover('checkcode', [], $skin, $enabled);
    if (strpos($legacy,'eclipse-panel')!==false || strpos($legacy,'Code & character name')===false) { throw new RuntimeException('Recovery skin fallback changed'); }
}
echo "PASS recovery skin fallback with custom theme and disabled Eclipse\n";
