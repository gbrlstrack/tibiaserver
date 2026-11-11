<?php
// Offline integration fixture: renders the real PHP/Twig template without a database.
// CLI only; intentionally cannot become a public demo endpoint.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
error_reporting(E_ALL & ~E_DEPRECATED);
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) { throw new ErrorException($message, 0, $severity, $file, $line); }
    return false;
});
$fixtureOptions = [];
foreach ($argv as $arg) { if (preg_match('/^--(fragment|page|title)=(.*)$/s', $arg, $match)) { $fixtureOptions[$match[1]] = $match[2]; } }
$fixtureFragment = isset($fixtureOptions['fragment']) ? file_get_contents($fixtureOptions['fragment']) : null;
$siteRoot = realpath(__DIR__ . '/../../crystalserver-myacc');
chdir($siteRoot);
define('MYAAC', true);
define('BASE_URL', './');
define('PAGE', $fixtureOptions['page'] ?? (in_array('--form', $argv, true) ? 'accountmanagement' : 'news'));
define('URI', PAGE === 'news' ? 'news' : 'account/manage');
define('HOOK_TIBIACOM_BORDER_3', 1);
foreach (['NEWS','ACCOUNT','COMMUNITY','FORUM','LIBRARY','CHARBAAZAR','SHOP'] as $i => $name) { define('MENU_CATEGORY_' . $name, $i + 1); }
define('TEMPLATES', 'templates/');
$template_name = 'tibiacom';
$template_path = 'file:///' . str_replace('\\', '/', $siteRoot) . '/templates/tibiacom';
$empty = in_array('--empty', $argv, true);
$logged = in_array('--logged', $argv, true);
$config = ['eclipse_enabled' => !in_array('--legacy', $argv, true), 'boxes' => 'donate,poll,discord', 'gifts_system' => true, 'discord_link' => 'https://discord.gg/example', 'instagram_link' => 'strackot', 'status_bar' => true, 'template_allow_change' => false, 'allow_menu_animated' => false, 'background_image' => 'background-artwork.jpg', 'pace_load' => false, 'news_date_format' => 'd/m/Y', 'news_author' => false, 'online_outfit' => false, 'vocations' => [1 => 'Knight']];
require 'templates/tibiacom/config.php';
$sidebarSprites = in_array('--sidebar-sprites', $argv, true);
$config['online_outfit'] = $sidebarSprites;
if (!$sidebarSprites) {
    $config['boosted_outfit_images_url'] = $template_path . '/images/eclipse/icons/swords.png';
}
function config($key) { global $config; return $config[$key] ?? null; }
function configLua($key) { return 'StrackOT'; }
function getLink($route) { return '?subtopic=' . rawurlencode($route); }
function getPlayerLink($name, $generate = true) { return getLink('characters/' . $name); }
function getTopPlayers($limit = 5) {
    global $empty;
    if (in_array('--rank-unavailable', $_SERVER['argv'], true)) { throw new PDOException('Rank query unavailable'); }
    return $empty ? [] : [['name'=>'Cavaleiro de exemplo','level'=>72,'vocation'=>1,'looktype'=>130,'lookhead'=>95,'lookbody'=>113,'looklegs'=>39,'lookfeet'=>115]];
}
function escapeHtml($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function template_place_holder($slot) { global $siteRoot; return $slot === 'head_start' ? '<meta charset="utf-8"><base href="file:///' . str_replace('\\','/',$siteRoot) . '/"><title>StrackOT — offline fixture</title>' : ''; }
function tickers() { global $tickers_content, $featured_article; return PAGE === 'news' ? $tickers_content . $featured_article : ''; }
function template_footer() { return 'StrackOT · Prévia local com dados de teste'; }
function get_template_menus() {
    $entries = [MENU_CATEGORY_NEWS => [['Últimas notícias','news'],['Changelog','changelog'],['Calendário de eventos','eventcalendar']], MENU_CATEGORY_ACCOUNT => [['Criar conta','account/create'],['Recuperar conta','account/lost']], MENU_CATEGORY_LIBRARY => [['Info do servidor','serverinfo'],['Comandos','commands']], MENU_CATEGORY_COMMUNITY => [['Personagens','characters'],['Rankings','highscores'],['Últimas mortes','lastkills'],['Guildas','guilds'],['Enquetes','polls']]];
    foreach ($entries as &$items) { foreach ($items as &$entry) { $entry=['name'=>$entry[0],'link'=>$entry[1],'link_full'=>getLink($entry[1]),'blank'=>false,'color'=>'']; } unset($entry); } unset($items);
    return $entries;
}
class EclipseFixtureStatement {
    private $row;
    public function __construct($row) { $this->row=$row; }
    public function fetch($mode = null) { return $this->row; }
    public function rowCount() { return $this->row ? 1 : 0; }
}
class EclipseFixtureDatabase {
    public function query($sql) {
        global $empty;
        if (strpos($sql, '`myaac_polls`') !== false) {
            if (in_array('--poll-unavailable', $_SERVER['argv'], true)) { throw new PDOException('Poll query unavailable'); }
            return new EclipseFixtureStatement($empty ? false : ['id'=>1,'question'=>'Qual evento você gostaria de ver na próxima temporada?']);
        }
        if ($empty) { return new EclipseFixtureStatement(false); }
        $boss = strpos($sql, 'boosted_boss') !== false;
        return new EclipseFixtureStatement(['boostname'=>$boss ? 'Boss de teste' : 'Criatura de teste','looktype'=>$boss ? 1031 : 19,'looktypeEx'=>0,'lookhead'=>0,'lookbody'=>0,'looklegs'=>0,'lookfeet'=>0,'lookaddons'=>0,'lookmount'=>0]);
    }
}
$db = new EclipseFixtureDatabase();
$hooks = new class { public function trigger($hook) {} };
$status = [['online'=>!$empty, 'players'=>42]];
spl_autoload_register(function ($class) use ($siteRoot) {
    if (strpos($class, 'Twig\\') === 0) { $file=$siteRoot . '/system/libs/' . str_replace('\\','/',$class) . '.php'; if (is_file($file)) { require $file; } }
});
$twig_loader = new Twig\Loader\FilesystemLoader(['templates/tibiacom','templates/tibiacom/boxes/templates','system/templates']);
$twig_loader->addPath('system/templates', 'legacy');
$twig = new Twig\Environment($twig_loader, ['cache'=>false,'autoescape'=>'html']);
$twig->addFunction(new Twig\TwigFunction('getLink','getLink'));
$twig->addFunction(new Twig\TwigFunction('config','config'));
$twig->addGlobal('template_path',$template_path);
$twig->addGlobal('logged',$logged);
$tickerRows = [];
foreach (['Novas áreas de caça e melhorias de qualidade de vida.','Ajustes de balanceamento e correções do mundo.','Eventos e desafios para a comunidade.'] as $text) { $tickerRows[]=['date'=>1794265200,'body_short'=>$text,'body'=>'<p>' . $text . '</p>','icon'=>1,'id'=>1]; }
$tickers_content = $empty ? '' : $twig->render('news.tickers.html.twig',['tickers'=>$tickerRows,'canEdit'=>false]);
$featured_article = '';
$title = PAGE === 'news' ? 'Notícias' : ($config['eclipse_enabled'] ? 'Entrar na conta' : 'Account Management');
$title = $fixtureOptions['title'] ?? $title;
$content = $twig->render('news.html.twig', ['template_path'=>$template_path,'config'=>$config,'icon'=>1,'date'=>1794265200,'title'=>'Uma nova jornada começa','content'=>'<p>Esta é uma prévia local do novo portal, usando dados de teste. Notícias e indicadores reais continuam vindo do MyAAC.</p><p>Explore o mundo, acompanhe as novidades e participe da comunidade StrackOT.</p><img src="' . $template_path . '/images/eclipse/background.jpg" alt="Castelo sob o eclipse"><hr><h2>Atualizações do mundo</h2><p>O acabamento utiliza as imagens aprovadas: barras rubi, molduras prateadas e divisórias independentes.</p>','comments'=>null]);
if (PAGE !== 'news') { $content=$twig->render($config['eclipse_enabled'] ? 'eclipse/pages/account/login.html.twig' : 'account.login.html.twig',['account_login_by'=>'E-mail','redirect'=>'?subtopic=account/manage','error'=>null,'config'=>['lua'=>['serverName'=>'StrackOT']]]); }
if ($fixtureFragment !== null) { $content = $fixtureFragment; }
ob_start();
require 'templates/tibiacom/index.php';
$html = ob_get_clean();
// Production URL validation deliberately rejects file: URLs. Offline fixtures
// substitute only the boosted thumbnail after rendering; no server handler is used.
$html = str_replace('loading="lazy" src="#"', 'loading="eager" src="' . $template_path . '/images/eclipse/icons/swords.png"', $html);
if ($config['eclipse_enabled']) {
    foreach (['eclipse-grid','eclipse-content','eclipse-heading','eclipse-right','eclipse-boosted','eclipse.js','</body>'] as $required) { if (strpos($html,$required)===false) { throw new RuntimeException('Missing component: ' . $required); } }
    $sidebarStart = strpos($html, '<aside class="eclipse-right"');
    $sidebar = substr($html, $sidebarStart, strpos($html, '</aside>', $sidebarStart) - $sidebarStart);
    $panelOrder = -1;
    foreach (['eclipse-boosted', 'id="rank-panel"', 'id="discord-panel"', 'eclipse-webshop'] as $panel) {
        $position = strpos($sidebar, $panel);
        if ($position === false || $position <= $panelOrder) { throw new RuntimeException('Sidebar panel missing or out of order: ' . $panel); }
        $panelOrder = $position;
    }
    if (str_contains($sidebar, 'id="CurrentPollBox"') || str_contains($sidebar, 'id="donate-panel"')) { throw new RuntimeException('Unexpected extra sidebar panel'); }
    if ($empty && strpos($html,'Indisponível')===false) { throw new RuntimeException('Missing empty state'); }
    if ($logged && strpos($html,'>Sair</a>')===false) { throw new RuntimeException('Missing logout link'); }
} elseif (strpos($html,'id="MenuColumn"')===false || strpos($html,'eclipse-grid')!==false) { throw new RuntimeException('Legacy rollback failed'); }
if ($config['eclipse_enabled']) {
    if (eclipse_url('javascript:alert(1)') !== '#' || eclipse_url("https://example.org/\nunsafe") !== '#') { throw new RuntimeException('Unsafe URL accepted'); }
    if (eclipse_escape('<script>') !== '&lt;script&gt;') { throw new RuntimeException('Unescaped menu text'); }
    if (strpos(eclipse_boosted_image(['looktype'=>128]), 'id=128')===false) { throw new RuntimeException('Outfit parameters lost'); }
    if (PAGE !== 'news' && $fixtureFragment === null) { foreach (['account_login','password_login','remember_me','name="page" value="overview"','name="redirect"'] as $field) { if (strpos($html,$field)===false) { throw new RuntimeException('Login field lost: ' . $field); } } }
}
echo $html;
