<?php
$twig=require __DIR__.'/../fixture/eclipse/bootstrap.php';
$eclipseFixtureConfig['characters']=['deleted'=>false];
$config=['lua'=>['serverName'=>'StrackOT'],'characters'=>['balance'=>true,'outfit'=>true,'equipment'=>true,'skills'=>true],'signature_enabled'=>false,'account_country'=>true,'online_outfit'=>true,'team_display_outfit'=>true,'team_display_status'=>true,'team_display_lastlogin'=>true,'team_display_world'=>true,'towns'=>[1=>'Thais']];
$twig->addGlobal('config',$config);
$twig->addFunction(new Twig\TwigFunction('getStyle',fn($n)=>$n%2?'#222':'#111'));
$twig->addFunction(new Twig\TwigFunction('getPlayerLink',fn($name,$full=true)=>$full?'<a href="?characters/'.rawurlencode($name).'">'.htmlspecialchars($name).'</a>':'?characters/'.rawurlencode($name)));
$twig->addFunction(new Twig\TwigFunction('getWorldType',fn($n)=>'Open PvP'));
$twig->addFunction(new Twig\TwigFunction('hook',fn($n)=>''));
function check($condition,$message){if(!$condition)throw new RuntimeException($message);}
$search=$twig->render('characters.form.html.twig',['link'=>'?subtopic=characters','autofocus'=>true]);
check(str_contains($search,'name="name"')&&str_contains($search,'maxlength="29"')&&str_contains($search,'method="post"'),'Search contract lost');
check(str_contains($search,'autofocus'),'Search autofocus lost');
$eclipseFixtureConfig['eclipse_enabled']=false;
check(str_contains($twig->render('characters.form.html.twig',['link'=>'?characters','autofocus'=>false]),'TableContainer'),'Search legacy fallback missing');
$eclipseFixtureConfig['eclipse_enabled']=true;
echo "PASS B01 search contract and legacy fallback\n";

foreach (['AFTER_QUESTS','AFTER_EQUIPMENT','BEFORE_SKILLS','AFTER_SKILLS','BEFORE_DEATHS','BEFORE_SIGNATURE','AFTER_SIGNATURE','AFTER_CHARACTERS'] as $name) {
    define('HOOK_CHARACTERS_'.$name, $name);
}
class CommunityFixturePlayer {
    public function __construct(private string $name, private bool $hidden = false, private bool $deleted = false) {}
    public function getName() { return $this->name; }
    public function getId() { return 13; }
    public function getLevel() { return 102; }
    public function getExperience() { return 17000000; }
    public function getLastLogin() { return 0; }
    public function getVocationName() { return 'Knight'; }
    public function isOnline() { return true; }
    public function isHidden() { return $this->hidden; }
    public function isDeleted() { return $this->deleted; }
    public function getGroup() { return new class { public function isLoaded() { return false; } }; }
}
$profile = [
    'player'=>new CommunityFixturePlayer('Personagem de teste'), 'oldName'=>'', 'vocation'=>'Knight',
    'account'=>new class { public function isPremium() { return false; } public function getCreated() { return 1700000000; } },
    'account_players'=>[new CommunityFixturePlayer('Visível'), new CommunityFixturePlayer('Segredo',true), new CommunityFixturePlayer('Excluído',false,true)],
    'hidden'=>false, 'balance'=>'84.314', 'canEdit'=>false, 'vip_enabled'=>true, 'bannedUntil'=>null,
    'world'=>'Strack', 'country'=>'Brasil', 'flag'=>'', 'sex'=>'male', 'town'=>'Thais', 'skull'=>null,
    'house'=>['found'=>false], 'guild'=>['rank'=>null], 'marriage_enabled'=>false, 'frags_enabled'=>false,
    'comment'=>null, 'equipment'=>array_fill(1,10,'<span>Slot</span>'), 'soul'=>100, 'cap'=>2000,
    'outfit'=>'', 'health_current'=>250, 'health_max'=>500, 'health_percent'=>50,
    'mana_current'=>75, 'mana_max'=>100, 'mana_percent'=>75, 'expNext'=>18000000, 'expLeftPercent'=>30, 'expLeft'=>1000000,
    'skills'=>[['name'=>'Sword','value'=>86]], 'quests_enabled'=>true, 'quests'=>['Teste'=>true],
    'achievementPoints'=>4, 'achievements'=>[['name'=>'Conquista','grade'=>2,'secret'=>false]],
    'deaths'=>[['time'=>1700000000,'description'=>'Mortes de teste']], 'frags'=>[],
    'characters_link'=>'?subtopic=characters', 'search_form'=>$search,
];
$public = $twig->render('characters.html.twig',$profile);
check(str_contains($public,'84.314') && str_contains($public,'Visível') && str_contains($public,'Concluída'),'Profile lost visible data');
check(!str_contains($public,'Segredo') && !str_contains($public,'Excluído') && !str_contains($public,'admin/?p=players'),'Profile exposed private or admin data');
$private = $twig->render('characters.html.twig',array_replace($profile,['hidden'=>true,'player'=>new CommunityFixturePlayer('Personagem de teste',true),'canEdit'=>true]));
check(!str_contains($private,'84.314') && !str_contains($private,'Visível') && str_contains($private,'admin/?p=players'),'Hidden profile or admin action changed');
echo "PASS B02 public/hidden profile, privileged action and selected details\n";

define('MYAAC', true);
define('BASE_URL', '/');
class POT {
    public const SKILL_FIRST = 0, SKILL_LAST = 6, SKILL_LEVEL = 8, SKILL_MAGLEVEL = 7;
}
function getPlayerLink($name, $full = true) { return '?characters/' . rawurlencode($name); }
$template_name = 'tibiacom';
$config += [
    'eclipse_enabled'=>true, 'highscores_country_box'=>false, 'highscores_outfit'=>false,
    'highscores_vocation_box'=>true, 'highscores_vocation'=>true, 'vocations_amount'=>4,
    'vocations'=>['None','Sorcerer','Druid','Paladin','Knight','Master Sorcerer','Elder Druid','Royal Paladin','Elite Knight','Monk','Exalted Monk'],
    'highscores_length'=>1, 'highscores_ids_hidden'=>[99], 'highscores_groups_hidden'=>2,
];
$db = new class {
    public array $queries = [];
    public function hasColumn($table, $column) { return $column === 'promotion'; }
    public function hasTable($table) { return $table === 'players_online'; }
    public function query($sql) {
        $this->queries[] = $sql;
        $rows = match (true) {
            str_contains($sql, '`worlds`') => [['id'=>4,'name'=>'Mundo Azul']],
            str_contains($sql, 'FROM `players_online`') => [['player_id'=>8]],
            default => [
                ['id'=>8,'name'=>'Herói','vocation'=>4,'promotion'=>1,'level'=>83,'experience'=>8780000],
                ['id'=>10,'name'=>'Reserva','vocation'=>4,'promotion'=>0,'level'=>80,'experience'=>8500000],
            ],
        };
        return new class($rows) {
            public function __construct(private array $rows) {}
            public function fetchAll($mode = null) { return $this->rows; }
        };
    }
};
$_POST = ['world'=>'Mundo Azul','category'=>'experience','profession'=>'knight'];
$_GET = ['page'=>1];
ob_start();
require $eclipseSiteRoot . '/system/pages/highscores.php';
$highscores = ob_get_clean();
check(str_contains($highscores,'<option value="Mundo Azul" selected>') && str_contains($highscores,'<option value="knight" selected>'),'Ranking filters lost');
check(str_contains($highscores,'Elite Knight') && str_contains($highscores,'Online') && !str_contains($highscores,'Reserva'),'Ranking promotion, status or page limit changed');
check(str_contains($highscores,'Anterior') && str_contains($highscores,'Próxima'),'Ranking pager lost');
check(str_contains($highscores,'list=experience&amp;vocation=knight&amp;world=Mundo+Azul&amp;page=2'),'Ranking pager lost active filters');
check(str_contains($db->queries[1],'world_id` = 4') && str_contains($db->queries[1],'OFFSET 1'),'Ranking query lost filter or offset');
echo "PASS B03 ranking filters, SQL scoping, promotion, status and page size\n";

$onlineFixture = [
    'world'=>['id'=>4,'name'=>'Mundo Azul'], 'worlds'=>[['id'=>2,'name'=>'Mundo Verde'],['id'=>4,'name'=>'Mundo Azul']],
    'status'=>['online'=>true], 'record'=>'12 jogadores', 'current_date'=>'10/11/2026', 'voc_online_count'=>['Knight'=>1],
    'players'=>[['name'=>'<a href="?characters/Tester">Tester</a>','level'=>100,'vocation'=>'Knight','outfit'=>'','country_image'=>'','skull'=>'']],
];
$online = $twig->render('online.html.twig',$onlineFixture);
check(str_contains($online,'name="world"') && str_contains($online,'<option value="Mundo Azul" selected>'),'Online world selector lost');
check(str_contains($online,'?characters/Tester') && str_contains($online,'12 jogadores'),'Online page lost character links or record');
$offline = $twig->render('online.html.twig',array_replace($onlineFixture,['status'=>[],'players'=>[]]));
check(str_contains($offline,'Offline') && str_contains($offline,'Nenhum jogador online'),'Offline or empty state missing');
echo "PASS B04 online/offline/empty state, world selector and character link\n";

$kills = $twig->render('lastkills.html.twig',['lastkills'=>[['id'=>1,'time'=>1700000000,'killers_string'=>'<a href="?characters/Alvo">Alvo</a> morreu.']]]);
check(str_contains($kills,'?characters/Alvo') && str_contains($kills,'Ocorrência'),'Recent deaths lost existing victim link');
check(str_contains($twig->render('lastkills.html.twig',['lastkills'=>[]]),'Sem mortes recentes'),'Recent deaths missing empty state');
echo "PASS B05 deaths with victim link and empty state\n";

$recordsFixture = [
    'name'=>'Mundo Azul','world'=>['id'=>4,'name'=>'Mundo Azul'],
    'worlds'=>[['id'=>2,'name'=>'Mundo Verde'],['id'=>4,'name'=>'Mundo Azul']],
    'records'=>[['record'=>42,'timestamp'=>1700000000]],
];
$recordsPage = $twig->render('eclipse/pages/community/records.html.twig',$recordsFixture);
check(str_contains($recordsPage,'<option value="Mundo Azul" selected>') && str_contains($recordsPage,'>42<'),'Records lost selected world or historical value');
echo "PASS B06 records with selected world and historical value\n";

$world = ['id'=>4,'name'=>'Mundo Azul','creation'=>1700000000,'location'=>'Brasil','type'=>1];
$worldFixture = ['_worlds'=>[$world], 'worlds'=>[$world], 'world'=>null, 'players'=>[], 'status'=>[4=>['players'=>11]], 'overall_maximum'=>'42 players'];
$worldList = $twig->render('worlds.html.twig',$worldFixture);
check(str_contains($worldList,'Mundo%20Azul') && str_contains($worldList,'>11<') && str_contains($worldList,'42 players'),'World overview lost link or counters');
$worldDetail = $twig->render('worlds.html.twig',array_replace($worldFixture,['world'=>$world,'status'=>['online'=>false]]));
check(str_contains($worldDetail,'Offline') && str_contains($worldDetail,'Open PvP') && str_contains($worldDetail,'Nenhum jogador online'),'World detail lost status, type or empty state');
echo "PASS B07 world overview and offline world detail\n";

$houseFixture = [
    'state'=>'free','order'=>'rent','type'=>'houses','townId'=>1,'houseType'=>'Houses','townName'=>'Thais',
    'houseHasWorld'=>true,'worlds'=>$onlineFixture['worlds'],'world'=>$world,'cleanOldHouse'=>30,'rentType'=>'monthly',
    'housesSearch'=>true,'houses'=>[['name'=>'Casa Teste','size'=>20,'rent'=>1000,'rentedBy'=>'Free']],
];
$houseList = $twig->render('houses.html.twig',$houseFixture);
check(str_contains($houseList,'name="town"') && str_contains($houseList,'name="house" value="Casa Teste"') && str_contains($houseList,'name="world"'),'House filter or detail POST contract lost');
$houseDetail = $twig->render('houses.view.html.twig',['houseName'=>'Casa Teste','houseSize'=>20,'bedsMessage'=>'2 beds','rentType'=>'never','owner'=>null]);
check(str_contains($houseDetail,'20 m²') && str_contains($houseDetail,'Sem proprietário') && !str_contains($houseDetail,'Aluguel'),'Vacant/no-rent house presentation changed');
echo "PASS B08 house filters, detail POST, vacant house and no-rent state\n";

function getPlayerNameByAccount($id) { return ''; }
$config += ['bans_display_all'=>false,'bans_limit'=>100,'character_samples'=>['Sample']];
$db = new class {
    public function quote($name) { return "'" . $name . "'"; }
    public function tableName($name) { return '`' . $name . '`'; }
    public function query($sql) {
        $rows = str_contains($sql,'`account_bans`') ? [
            ['account_id'=>99823,'expires_at'=>0,'reason'=>'<b>Reason</b>','banned_by'=>43819,'banned_at'=>1700000000],
            ['account_id'=>2,'expires_at'=>1800000000,'reason'=>1,'banned_by'=>0,'banned_at'=>1700000000],
        ] : (str_contains($sql,'= 2') ? [['name'=>'Nome público']] : []);
        return new class($rows) implements IteratorAggregate {
            public function __construct(private array $rows) {}
            public function rowCount() { return count($this->rows); }
            public function fetchAll($mode = null) { return $this->rows; }
            public function getIterator(): Traversable { return new ArrayIterator($this->rows); }
        };
    }
};
ob_start();
require $eclipseSiteRoot . '/system/pages/bans.php';
$bans = ob_get_clean();
check(str_contains($bans,'Sem expiração') && str_contains($bans,'Autoban') && str_contains($bans,'Nome público'),'Ban status, author or public player lost');
check(!str_contains($bans,'99823') && !str_contains($bans,'43819') && str_contains($bans,'&lt;b&gt;Reason&lt;/b&gt;'),'Ban view exposes internal ID or reason markup');
echo "PASS B09 bans with public names, escaped reasons and redacted internal IDs\n";

$teamFixture = ['groupmember'=>[
    ['group_name'=>'gamemaster','members'=>[['link'=>'<a href="?characters/Staff">Staff</a>','outfit'=>'','status'=>false,'world_name'=>'Mundo Azul','last_login'=>'10/11/2026','flag_image'=>'']]],
    ['group_name'=>'private group','members'=>[['link'=>'Nome reservado']]],
]];
$teamPage = $twig->render('team.html.twig',$teamFixture);
check(str_contains($teamPage,'GameMaster') && str_contains($teamPage,'?characters/Staff') && str_contains($teamPage,'Offline') && str_contains($teamPage,'Mundo Azul'),'Staff group or data lost');
check(!str_contains($teamPage,'Nome reservado') && !str_contains($teamPage,'Equipe indisponível'),'Staff visibility filters changed');
echo "PASS B10 staff role, offline status and allowed groups\n";

$achievementFixture = [
    'BASE_URL'=>'/','PATH_URL'=>'templates/tibiacom','secret'=>1,
    'achievements'=>[
        ['name'=>'Visível no catálogo','description'=>'Descrição pública','grade'=>2,'secret'=>false],
        ['name'=>'Nome secreto','description'=>'Informação reservada','grade'=>2,'secret'=>true],
    ],
];
$achievementPage = $twig->render('achievements.html.twig',$achievementFixture);
check(str_contains($achievementPage,'id="Grade+2"') && str_contains($achievementPage,'Visível no catálogo') && str_contains($achievementPage,'Achievements secretos'),'Public achievements or anchors lost');
check(!str_contains($achievementPage,'Nome secreto') && !str_contains($achievementPage,'Informação reservada'),'Secret achievement disclosed');
echo "PASS B11 public achievement grades, anchors and secret confidentiality\n";
