<?php
// Real Twig render and POST-contract comparison for account presentation only.
$twig = require __DIR__ . '/../fixture/eclipse/bootstrap.php';
if (!defined('USE_ACCOUNT_NAME')) { define('USE_ACCOUNT_NAME', true); }
$twig->addFunction(new Twig\TwigFunction('hook', static function ($name) { return ''; }, ['is_safe'=>['html']]));
$twig->addFunction(new Twig\TwigFunction('getStyle', static function ($i) { return '#202228'; }));
$twig->addFunction(new Twig\TwigFunction('getWorldName', static function ($id) { return 'Test'; }));
$player = new class {
    public function getName() { return 'Test Knight'; }
    public function getId() { return 7; }
    public function isMain() { return false; }
    public function isHidden() { return true; }
    public function getCustomField($key) { return $key === 'comment' ? '<not html>' : 1; }
    public function getLevel() { return 100; }
    public function getVocation() { return 1; }
    public function getWorldId() { return 1; }
    public function isDeleted() { return false; }
    public function isOnline() { return false; }
};
$config = ['account_country'=>true,'genders'=>[0=>'Female',1=>'Male'],'account_change_character_main_coins'=>10,'account_change_character_name_coins'=>20,'account_change_character_sex_coins'=>15,'generate_new_reckey_price'=>30,'lua'=>['serverName'=>'StrackOT']];
$context=['players'=>[$player], 'player'=>$player,'coins'=>100,'coin_name'=>'Strack Coins','player_sex'=>1,'config'=>$config,'account_country'=>'BR','countries'=>['BR'=>'Brasil','US'=>'USA'],'account_rlname'=>'Test','account_location'=>'Test','account_phone'=>'123','can_update_public_info'=>true,'name'=>'Test Account','email'=>'test@example.invalid','new_email'=>'test@example.invalid'];
$templates=['account.change_password','account.change_mail','account.resend_verify_email','account.delete_character','account.change_comment','account.change_info','account.generate_recovery_key','account.generate_new_recovery_key','account.change_main','account.change_name','account.change_sex'];
function contract($html) {
    preg_match_all('/<(?:input|select|textarea)\b[^>]*\bname=["\x27]([^"\x27]+)["\x27]/i',$html,$matches);
    $names=array_values(array_unique($matches[1])); sort($names); return $names;
}
foreach ($templates as $template) {
    $eclipseFixtureConfig['eclipse_enabled']=true;
    $modern=$twig->render($template . '.html.twig',$context);
    $eclipseFixtureConfig['eclipse_enabled']=false;
    $legacy=$twig->render($template . '.html.twig',$context);
    if (contract($modern)!==contract($legacy)) { throw new RuntimeException($template . ' field contract changed: ' . json_encode([contract($modern),contract($legacy)])); }
    if (strpos($modern,'ec-form')===false || strpos($modern,'eclipse-panel')===false) { throw new RuntimeException('Missing library components: ' . $template); }
    if (preg_match('/type="password"[^>]*value="[^"\x27]+"/',$modern)) { throw new RuntimeException('Password must not be redisplayed'); }
    echo "PASS $template: render, fallback, fields and no stored password\n";
}
$eclipseFixtureConfig['eclipse_enabled']=true;
if (strpos($twig->render('account.change_comment.html.twig',$context),'&lt;not html&gt;')===false) { throw new RuntimeException('Comment is not escaped'); }
