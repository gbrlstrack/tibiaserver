<?php
// Offline render checks for route contracts and role-dependent controls.
$twig = require __DIR__ . '/../fixture/eclipse/bootstrap.php';
define('MOTD_EXISTS', true);
$twig->addFunction(new Twig\TwigFunction('getPlayerLink', static function ($name) {
    return '?character=' . rawurlencode($name);
}));
$twig->addFunction(new Twig\TwigFunction('getGuildLink', static function ($name) {
    return '?guilds/' . rawurlencode($name);
}));

$assertContains = static function ($html, $parts) {
    foreach ($parts as $part) {
        if (strpos($html, $part) === false) {
            throw new RuntimeException('Missing contract marker: ' . $part);
        }
    }
};
$guild = new class {
    public function getName() { return 'Guilda Teste'; }
};
$player = new class {
    public function getId() { return 23; }
    public function getName() { return 'Autor'; }
    public function getLevel() { return 100; }
    public function getVocationName() { return 'Knight'; }
    public function getGuildNick() { return '<nick>'; }
    public function getAccount() { return $this; }
    public function isLoaded() { return true; }
    public function isOnline() { return true; }
};
$context = [
    'guild' => $guild, 'guild_name' => $guild->getName(),
    'player_name' => 'Outro Player', 'invited_players' => ['Outro Player'],
    'players' => ['Outro Player'], 'current_text' => '</textarea>',
    'max_image_size_b' => 32768, 'guild_logo' => 'default.gif',
    'config' => ['guild_description_lines_limit' => 6, 'guild_image_size_kb' => 32],
];
$contracts = [
    'invite' => ['name="name"', 'todo=save'],
    'accept_invite' => ['type="radio" name="name"', 'todo=save'],
    'delete_invite' => ['name=Outro%20Player', 'todo=save'],
    'kick_player' => ['name=Outro%20Player', 'todo=save'],
    'leave_guild' => ['type="radio" name="name"', 'todo=save'],
    'pass_leadership' => ['name="todo" value="save"', 'name="player"'],
    'change_description' => ['name="description"', '&lt;/textarea&gt;'],
    'change_motd' => ['name="motd"', '&lt;/textarea&gt;'],
    'change_logo' => ['name="newlogo" id="newlogo"', 'MAX_FILE_SIZE" value="32768"', 'multipart/form-data'],
];
foreach ($contracts as $action => $parts) {
    $html = $twig->render('guilds.' . $action . '.html.twig', $context);
    $assertContains($html, array_merge($parts, ['action=' . $action, 'method="post"']));
}

$profile = [
    'guild_name' => $guild->getName(), 'logo' => 'default.gif', 'guild_owner' => $player,
    'description_text' => '<img>', 'guild_world' => 'Mundo', 'guild_creation_date' => 1700000000,
    'guild_balance' => 500, 'guild_house' => 'Sede reservada',
    'guild_members' => [['rank_name' => 'Líder', 'rank_level' => 3, 'members' => [$player]]],
    'logged' => false, 'isLeader' => false, 'isVice' => false, 'level_in_guild' => 0,
    'players_from_account_ids' => [], 'invited_list' => [$player],
];
$html = $twig->render('guilds.view.html.twig', $profile);
$assertContains($html, ['&lt;img&gt;', '&lt;nick&gt;', 'Online', 'Entrar']);
foreach (['Sede reservada', 'action=delete_guild', 'action=delete_invite', 'name="nick"'] as $part) {
    if (strpos($html, $part) !== false) {
        throw new RuntimeException('Unexpected visitor action: ' . $part);
    }
}
$html = $twig->render('guilds.view.html.twig', array_replace($profile, [
    'logged' => true, 'isLeader' => true, 'isVice' => true,
    'level_in_guild' => 3, 'players_from_account_ids' => [23],
]));
$assertContains($html, ['Sede reservada', 'action=delete_guild', 'name="nick"', 'action=change_motd']);

$editor = [
    'players' => [['id' => 23, 'name' => 'Autor']], 'post_player_id' => 23, 'player_id' => 23,
    'post_topic' => '<assunto>', 'post_text' => '</textarea>',
    'section_id' => 2, 'thread_id' => 4, 'post_id' => 6,
    'post_smile' => true, 'post_html' => true, 'threads' => [],
];
foreach (['new_thread', 'new_post', 'edit_post'] as $action) {
    foreach ([true, false] as $admin) {
        $html = $twig->render('forum.' . $action . '.html.twig', $editor + ['canEdit' => $admin]);
        $assertContains($html, [
            'name="action" value="' . $action . '"', 'name="char_id"',
            'name="topic"', 'name="text"', '&lt;/textarea&gt;', 'value="23" selected',
        ]);
        if ((strpos($html, 'name="html"') !== false) !== $admin) {
            throw new RuntimeException('HTML control visibility');
        }
    }
}
echo "PASS guild membership, upload, public/leader profile and forum editor contracts\n";

// The thread controller must use the same page size for links and SQL.
define('MYAAC', true);
define('FORUM_TABLE_PREFIX', 'test_');
class Forum
{
    public static function hasAccess($id) { return $id === 3; }
    public static function isModerator() { return false; }
}
class OTS_Groups_List {}
function getPlayerLink($name) { return '?player=' . rawurlencode($name); }
function getForumThreadLink($thread, $page) { return '?thread=' . $thread . '&page=' . $page; }

$sections = [3 => ['name' => 'Seção de teste']];
$config = ['forum_threads_per_page' => 20, 'forum_posts_per_page' => 10];
$_REQUEST = ['id' => 5, 'page' => 9];
$db = new class {
    public function hasColumn() { return false; }
    public function query($sql)
    {
        if (strpos($sql, 'UPDATE') !== false) {
            throw new RuntimeException('An empty page must not update views');
        }
        if (strpos($sql, 'OFFSET') !== false && strpos($sql, 'LIMIT 10 OFFSET 90') === false) {
            throw new RuntimeException('Unexpected pagination query');
        }
        return new class($sql) {
            private $sql;
            public function __construct($sql) { $this->sql = $sql; }
            public function fetch()
            {
                return strpos($this->sql, 'COUNT') !== false
                    ? ['posts_count' => 15]
                    : ['name' => 'Autor', 'section' => 3, 'post_topic' => 'Tópico'];
            }
            public function fetchAll() { return []; }
        };
    }
};
set_error_handler(static function ($level, $message) {
    if (error_reporting() & $level) {
        throw new RuntimeException($message);
    }
    return false;
});
ob_start();
require $eclipseSiteRoot . '/system/pages/forum/show_thread.php';
$html = ob_get_clean();
restore_error_handler();
$assertContains($html, ['Seção de teste', 'Nenhum post neste tópico']);
if (array_column($pages, 'label') !== [1, 2]) {
    throw new RuntimeException('Expected two pages for 15 posts');
}
echo "PASS forum controller pagination and empty page section\n";
