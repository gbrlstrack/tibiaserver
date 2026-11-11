<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$twig = require __DIR__ . '/bootstrap.php';
$page = $argv[1] ?? 'accounts';
if (!in_array($page, ['accounts','players','add_account_coins','add_player_coins'], true)) {
    throw new InvalidArgumentException('Unsupported editor fixture');
}
define('MYAAC', true);
define('USE_ACCOUNT_NAME', true);
define('BASE_URL', 'https://example.invalid/');
define('ADMIN_URL', BASE_URL . 'admin/');
define('SYSTEM', $eclipseSiteRoot . '/system/');
define('OTSYSTEM', 'TFS_10');
define('SERVER_PATH', '');

class POT
{
    public const SKILL_FIST=0, SKILL_CLUB=1, SKILL_SWORD=2, SKILL_AXE=3, SKILL_DIST=4, SKILL_SHIELD=5, SKILL_FISH=6;
}

class OTS_Groups_List
{
    public function getHighestId() { return 6; }
    public function getGroups() { return []; }
}

class OTS_Account
{
    public function load($id) {}
    public function getId() { return 7; }
    public function isLoaded() { return true; }
    public function isSuperAdmin() { return true; }
    public function getName() { return 'Synthetic Account'; }
    public function getEMail() { return 'fixture@example.invalid'; }
    public function getCountry() { return 'BR'; }
    public function getCustomField($key) { return in_array($key,['created','web_lastlogin'],true) ? 1700000000 : ''; }
    public function getRLName() { return 'Synthetic name'; }
    public function getLocation() { return 'Synthetic location'; }
    public function __call($method, $arguments) {
        if (str_starts_with($method,'set') || $method === 'save') { throw new RuntimeException('Editor fixture attempted mutation'); }
        if (str_starts_with($method,'is')) { return false; }
        return 1;
    }
}

class OTS_Player extends OTS_Account
{
    public function getName() { return 'Synthetic Knight'; }
    public function getAccount() { return new OTS_Account(); }
    public function getComment() { return ''; }
    public function getCustomField($key) { return in_array($key,['created','lastlogin','lastlogout'],true) ? 1700000000 : 0; }
}

class AdminEditorStatement implements IteratorAggregate
{
    public function execute($parameters = []) {}
    public function fetch($mode = null) { return ['premdays'=>10,'lastday'=>time()+864000,'coins'=>100,'coins_transferable'=>50]; }
    public function fetchAll($mode = null) { return [['id'=>7,'name'=>'Synthetic Account','email'=>'fixture@example.invalid','level'=>100,'vocation'=>1,'coins'=>100,'coins_transferable'=>50]]; }
    public function getIterator(): Traversable { return new ArrayIterator($this->fetchAll()); }
}

class AdminEditorDatabase
{
    public function hasColumn($table, $column) { return $column !== 'blessings1'; }
    public function quote($value) { return "'" . str_replace("'", "''", (string)$value) . "'"; }
    public function query($sql) {
        if (!str_starts_with(ltrim(strtoupper($sql)),'SELECT')) { throw new RuntimeException('Fixture attempted non-SELECT query'); }
        return new AdminEditorStatement();
    }
    public function prepare($sql) { return $this->query($sql); }
}

function isVipSystemEnabled() { return true; }
function escapeHtml($value) { return htmlspecialchars($value,ENT_QUOTES,'UTF-8'); }
function getWorldName($world) { return 'Synthetic world'; }
function longToIp($value) { return '192.0.2.1'; }
$db = new AdminEditorDatabase();
$config = ['account_country'=>false,'vocations'=>[1=>'Knight'],'genders'=>[0=>'Female',1=>'Male'],'towns'=>[1=>'Thais'],'outfit_images_url'=>'https://example.invalid/outfit'];
$account_logged = new OTS_Account();
$_SESSION = [];
$_POST = [];
$_REQUEST = in_array($page,['accounts','players'],true) ? ['id'=>7] : [];

ob_start();
try {
    include $eclipseSiteRoot . '/admin/pages/' . $page . '.php';
    $html = ob_get_contents();
} finally {
    ob_end_clean();
}
if ($page === 'accounts') {
    foreach (['name="financial_edit_token"','name="save"','name="t_coins"','name="t_coins_transf"'] as $marker) {
        if (!str_contains($html,$marker)) { throw new RuntimeException('Account financial editor contract lost'); }
    }
    if (count($_SESSION['account_financial_edits'] ?? []) !== 1) { throw new RuntimeException('Financial token session absent'); }
}
if ($page === 'players') {
    foreach (['name="save"','name="skills[0]"','name="skills_tries[0]"','id="nav-player-tab"','id="player_outfit"'] as $marker) {
        if (!str_contains($html,$marker)) { throw new RuntimeException('Player editor control lost ' . $marker); }
    }
}
echo $html;
