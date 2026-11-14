<?php
// Real Twig render and POST-contract comparison for account presentation only.
$twig = require __DIR__ . '/../fixture/eclipse/bootstrap.php';
if (!defined('USE_ACCOUNT_NAME')) { define('USE_ACCOUNT_NAME', true); }
$hookCalls = [];
$twig->addFunction(new Twig\TwigFunction('hook', static function ($name) use (&$hookCalls) {
    $hookCalls[] = $name;
    return '';
}, ['is_safe'=>['html']]));
$twig->addFunction(new Twig\TwigFunction('getStyle', static function ($i) { return '#202228'; }));
$twig->addFunction(new Twig\TwigFunction('getWorldName', static function ($id) { return 'Test'; }));
$twig->addFilter(new Twig\TwigFilter('urlencode', 'urlencode'));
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

$signupContext = $context;
$signupContext['config'] += [
    'account_login_by_email'=>true, 'mail_enabled'=>false, 'account_mail_verify'=>false,
    'account_create_character_create'=>true, 'recaptcha_enabled'=>true,
    'recaptcha_site_key'=>'test-site-key', 'recaptcha_theme'=>'dark',
    'characters_per_account'=>20, 'character_name_min_length'=>4,
    'character_name_max_length'=>25, 'character_samples'=>[1=>'Knight Sample',2=>'Druid Sample'],
    'vocations'=>[1=>'Knight',2=>'Druid'], 'character_towns'=>[1,2],
    'towns'=>[1=>'Thais',2=>'Carlin'],
];
$signupContext += [
    'country'=>'BR', 'sex'=>1, 'vocation'=>1, 'town'=>1, 'world'=>2,
    'worlds'=>[['id'=>1,'name'=>'Test One'],['id'=>2,'name'=>'Test Two']],
    'save'=>false, 'errors'=>['email'=>'Confira o email.'],
    'account_logged'=>new class { public function getPlayersList() { return []; } },
];
foreach (['account.create','account.create_character','account.lost.form'] as $template) {
    $hookCalls = [];
    $eclipseFixtureConfig['eclipse_enabled']=true;
    $modern=$twig->render($template . '.html.twig',$signupContext);
    $modernHooks=$hookCalls;
    $hookCalls = [];
    $eclipseFixtureConfig['eclipse_enabled']=false;
    $legacy=$twig->render($template . '.html.twig',$signupContext);
    $component = $template === 'account.create' ? 'ec-account-signup' : 'eclipse-panel';
    $fieldsMatch = contract($modern) === contract($legacy);
    if ($template === 'account.create_character') {
        $modernFields = contract($modern);
        sort($modernFields);
        $fieldsMatch = $modernFields === ['name','save','sex','town','vocation','world'];
    }
    if (!$fieldsMatch || $modernHooks!==$hookCalls || strpos($modern,$component)===false) {
        throw new RuntimeException('Fields, hooks or panel changed: ' . $template);
    }
    if ($template === 'account.create' && (strpos($modern,'data-sitekey="test-site-key"')===false || strpos($modern,'id="account_input"')===false)) {
        throw new RuntimeException('Registration captcha or validation ID missing');
    }
    if ($template === 'account.create_character' && strpos($modern,'id="server_2"')===false) {
        throw new RuntimeException('Character world selection missing');
    }
    if ($template === 'account.create_character' && (strpos($modern,'CreateFilterOption')!==false || strpos($modern,'name="server_type"')!==false || strpos($modern,'ec-account-character-form')===false)) {
        throw new RuntimeException('Character creation still renders the broken legacy filters');
    }
    echo "PASS $template: legacy contract and hook sequence\n";
}

$singleSampleContext = $signupContext;
$singleSampleContext['config']['character_samples'] = [1=>'Knight Sample'];
$singleSampleContext['config']['character_towns'] = [1];
$singleSampleContext['world'] = 1;
$singleSampleContext['worlds'] = [['id'=>1,'name'=>'Test One']];
$eclipseFixtureConfig['eclipse_enabled'] = true;
$singleSampleForm = $twig->render('account.create_character.html.twig', $singleSampleContext);
$singleSampleFields = contract($singleSampleForm);
sort($singleSampleFields);
if ($singleSampleFields !== ['name','save','sex','world'] || strpos($singleSampleForm, 'Vocação padrão:') === false || strpos($singleSampleForm, 'name="world" value="1"') === false) {
    throw new RuntimeException('Single-sample character creation form is incomplete');
}
echo "PASS account.create_character: single sample and single world\n";

$dashboardContext = $signupContext + [
    'account_logged'=>new class {
        public function isBanned() { return false; }
        public function isPremium() { return true; }
    },
    'account'=>'Test Account', 'account_email'=>'test@example.invalid',
    'account_status'=>'<b>VIP Account</b>', 'account_expire_time'=>['VIP ativo',false],
    'account_coins'=>200, 'account_coins_transferable'=>100, 'tournament_coins'=>50,
    'welcome_message'=>'Bem-vindo', 'verify_message'=>'Verificação pendente',
    'account_created'=>1, 'account_web_lastlogin'=>2, 'account_registered'=>'Registrada',
    'email_new_time'=>1893456000, 'email_request'=>true, 'email_new'=>'novo@example.invalid',
    'actions'=>[['action'=>'Ação de teste','date'=>1,'ip'=>'192.0.2.1']],
    'recovery_key'=>'fixture-only-recovery-key', 'account_show_rk'=>false,
    'account_update_info_on_register'=>false,
];
$eclipseFixtureConfig['eclipse_enabled']=true;
$dashboard=$twig->render('account.management.html.twig',$dashboardContext);
foreach (['VIP ativo','Test Knight','Ação de teste','192.0.2.1','Coins transferíveis','novo@example.invalid'] as $value) {
    if (strpos($dashboard,$value)===false) { throw new RuntimeException('Dashboard value missing: ' . $value); }
}
if (strpos($dashboard,$dashboardContext['recovery_key'])!==false) { throw new RuntimeException('Recovery key appeared without its display flag'); }
$dashboardContext['players'] = [];
$dashboardContext['actions'] = [];
$emptyDashboard=$twig->render('account.management.html.twig',$dashboardContext);
if (strpos($emptyDashboard,'Nenhum personagem')===false || strpos($emptyDashboard,'Sem ações registradas')===false) { throw new RuntimeException('Missing dashboard empty states'); }
$eclipseFixtureConfig['eclipse_enabled']=false;
if (strpos($twig->render('account.management.html.twig',$dashboardContext),'Account Status')===false) { throw new RuntimeException('Skin-specific dashboard fallback missing'); }
echo "PASS account overview: populated, empty, private recovery key and skin fallback\n";

$eclipseFixtureConfig['eclipse_enabled']=true;
$pending=$twig->render('eclipse/pages/account/email-change-request.html.twig',$dashboardContext+['ready'=>false]);
$ready=$twig->render('eclipse/pages/account/email-change-request.html.twig',$dashboardContext+['ready'=>true]);
if (contract($pending)!==['emailchangecancel'] || contract($ready)!==['changeemailsave','emailchangecancel']) { throw new RuntimeException('Pending email action fields changed'); }
$logout=$twig->render('account.logout.html.twig',$context);
$redirect=$twig->render('account.redirect.html.twig',$context+['redirect'=>'?subtopic=polls&id=3']);
if (strpos($logout,'Entrar novamente')===false || strpos($redirect,'?subtopic=polls&amp;id=3')===false) { throw new RuntimeException('Logout or return target missing'); }
$blockedScheme=$twig->render('account.redirect.html.twig',$context+['redirect'=>'unsupported:fixture']);
if (strpos($blockedScheme,'unsupported:fixture')!==false) { throw new RuntimeException('Non-navigation redirect scheme accepted'); }
echo "PASS pending email and login return actions\n";
