<?php

$twig = require __DIR__ . '/../fixture/eclipse/bootstrap.php';
define('BASE_URL', '/');
$twig->addFunction(new Twig\TwigFunction('getStyle', static function ($index) {
    return $index % 2 ? '#dedede' : '#d4d4d4';
}));
$twig->addFunction(new Twig\TwigFunction('getWorldType', static function ($type) {
    return 'Open PvP';
}));

function checkContentMarkup(string $html, array $expected, array $unexpected = []): void
{
    foreach ($expected as $marker) {
        if (strpos($html, $marker) === false) {
            throw new RuntimeException('Missing content: ' . $marker);
        }
    }
    foreach ($unexpected as $marker) {
        if (strpos($html, $marker) !== false) {
            throw new RuntimeException('Unexpected content: ' . $marker);
        }
    }
}

$base = [
    'config' => [
        'lua' => ['serverName' => 'StrackOT', 'worldType' => 'pvp'],
        'guild_need_level' => 20, 'news_date_format' => 'd/m/Y', 'news_author' => true,
        'experiencetable_columns' => 2, 'experiencetable_rows' => 2,
        'vdarkborder' => '#29212a', 'darkborder' => '#eee', 'lightborder' => '#ddd',
    ],
    'canEdit' => false,
    'last' => 2,
];
$news = ['date' => 1794265200, 'title' => 'Uma nova jornada', 'author' => 'Equipe', 'icon' => 1, 'content' => '<p>Notícia de teste</p>', 'comments' => '?forum=1'];
$archive = [['date' => $news['date'], 'link' => '?news/archive/7', 'title' => $news['title'], 'icon_id' => 1]];
$article = ['id' => 7, 'hidden' => 0, 'title' => 'Evento do mês', 'text' => '<p>Notícia em destaque</p>', 'image' => '', 'read_more' => '?news/archive/7'];
$world = ['id' => 1, 'name' => 'Aurora', 'type' => 1];
$server = [
    'worlds' => [$world, ['id' => 2, 'name' => 'Nexus']], 'world' => $world,
    'serverSave' => ['06', '30'], 'protectionLevel' => 20,
    'rateUseStages' => true, 'rateStages' => ['experienceStages' => [['minlevel' => 1, 'maxlevel' => 10, 'multiplier' => 8]]],
    'rateLoot' => 2, 'rateSpawn' => 3, 'houseRent' => 'weekly', 'houseLevel' => 40,
    'houseOld' => null, 'pzLocked' => 60000, 'whiteSkullTime' => 60000, 'redSkullDuration' => 10, 'blackSkullDuration' => 20,
    'dailyFragsToRedSkull' => 2, 'weeklyFragsToRedSkull' => 4, 'monthlyFragsToRedSkull' => 8,
];
$faq = ['id' => 7, 'question' => 'Como jogar?', 'answer' => '<p>Use o client oficial.</p>', 'hidden' => 0];
$photo = ['id' => 7, 'thumb' => 'images/test.png', 'image' => 'images/test.png', 'comment' => 'Evento de teste', 'hidden' => 0];
$magic = [
    'name' => 'Magic Rope', 'words' => 'exani tera', 'group' => 'support', 'type' => 'Instant',
    'level' => 9, 'mana' => 20, 'price' => 200, 'isPremium' => false, 'vocation' => 'Druid',
    'description' => 'Volte ao chão anterior.', 'cooldown' => 2, 'groupCooldown' => 1, 'city' => 'Thais',
    'amount' => 0, 'rune_information' => ['name' => 'Runa teste', 'vocation' => 'Druid', 'group' => 'Support', 'level' => 10, 'magic_level' => 2],
];
$poll = ['question' => 'Qual evento?', 'description' => '<p>Escolha uma opção</p>', 'start' => 1794265200, 'end' => 1794365200, 'votes_all' => 3];
$answers = [['position' => 1, 'answer' => 'Corrida', 'votes' => 2, 'percent' => 66.67], ['position' => 2, 'answer' => 'Arena', 'votes' => 1, 'percent' => 33.33]];
$report = ['id' => 3, 'account' => 1, 'status' => 1, 'tag' => 1, 'subject' => 'Parede com falha', 'text' => "Descrição\nSegunda linha"];
$detail = ['mode' => 'detail', 'poll' => $poll, 'answers' => $answers, 'active' => true, 'minimum_level' => 20, 'vote_url' => '?subtopic=polls&id=1&vote=true'];
$cases = [
    'news' => ['news.html.twig', $news, ['Uma nova jornada', 'Notícia de teste', 'Comentários'], []],
    'featured' => ['news.featured_article.html.twig', ['article' => $article, 'canEdit' => true], ['Em destaque', 'Leia mais', 'action=delete'], []],
    'archive' => ['news.archive.html.twig', ['newses' => $archive], ['ec-table', '?news/archive/7'], []],
    'changelog' => ['changelog.html.twig', ['changelogs' => [['type' => 'fix', 'where' => 'server', 'date' => $news['date'], 'body' => 'Correção']],'page' => 1, 'next_page' => true], ['Correção', 'Anterior', 'Próxima'], []],
    'server' => ['serverinfo.html.twig', $server, ['name="world"', 'value="Aurora" selected', '06:30', 'x8', 'Sem requisito'], ['Sem requisito']],
    'rules' => ['rules.html.twig', [], ['for="option-select"', 'id="content1"', 'id="content2"', 'Português'], []],
    'faq' => ['faq.html.twig', ['faqs' => [$faq]], ['<details', 'Como jogar?', 'Use o client oficial.'], ['action=delete']],
    'faq-admin' => ['faq.html.twig', ['faqs' => [$faq], 'canEdit' => true], ['action=edit', 'action=delete'], []],
    'faq-edit' => ['faq.form.html.twig', ['link' => '?faq/edit', 'action' => 'edit', 'id' => 7, 'question' => 'Como jogar?', 'answer' => 'Teste'], ['name="id" value="7"', 'name="question"', 'maxlength="29"', 'name="answer"'], []],
    'commands' => ['commands.html.twig', ['commands' => [['words' => '!balance', 'description' => 'Saldo atual']]], ['!balance', 'Saldo atual'], ['action=edit']],
    'creatures' => ['eclipse/pages/content/creatures.html.twig', ['mode' => 'list', 'boosted_monster_name' => 'Rat', 'boosted_monster_uri' => 'rat', 'boosted_monster_image' => 'images/library/rat.gif'], ['Criatura do dia', 'Ver criatura', 'race=acidblob', 'ec-content-creature-grid'], []],
    'creature-detail' => ['eclipse/pages/content/creatures.html.twig', ['mode' => 'detail', 'creature_template' => 'library/rat.html.twig'], ['ec-content-creature-detail', 'Rats', '20 hitpoints'], []],
    'spells' => ['spells.html.twig', ['spells' => [$magic], 'post' => ['vocation' => 'Druid', 'type' => 'Instant', 'sort' => 'level']], ['name="vocation"', 'value="Druid" selected', 'name="premium"', 'value="level" selected', 'spell=Magic%20Rope'], ['reload_spells']],
    'spell-detail' => ['spell.html.twig', ['dados' => $magic, 'title' => $magic['name'], 'imageName' => 'Magic_Rope.png'], ['name="sort" value="name"', 'Informações da runa', 'Runa teste'], []],
    'experience' => ['experience_table.html.twig', ['experience' => [1 => 0, 2 => 100, 3 => 200, 4 => 400]], ['Nível', '<td>400</td>'], []],
    'poll-vote' => ['eclipse/pages/content/polls.html.twig', $detail + ['can_vote' => true], ['name="answer" value="1"', 'name="continue" value="Submit"', '&amp;vote=true'], ['66.67%']],
    'poll-results' => ['eclipse/pages/content/polls.html.twig', $detail + ['can_vote' => false, 'show_results' => true, 'already_voted' => true], ['66.67%', 'Você já votou'], ['name="answer"']],
    'poll-blocked' => ['eclipse/pages/content/polls.html.twig', $detail + ['can_vote' => false], ['nível 20'], ['name="answer"', '66.67%']],
    'poll-admin' => ['eclipse/pages/content/polls.html.twig', ['mode' => 'admin', 'admin_step' => 'details', 'answer_indexes' => [1, 2]], ['name="end"', 'name="1"', 'name="2"', 'name="finish"'], []],
    'gallery' => ['gallery.html.twig', ['images' => [$photo]], ['Evento de teste', '?subtopic=gallery/7'], ['action=delete']],
    'gallery-detail' => ['gallery.get.html.twig', ['image' => $photo, 'next' => 8, 'previous' => 6], ['?subtopic=gallery/8', '?subtopic=gallery/6'], []],
    'gallery-edit' => ['gallery.form.html.twig', ['action' => 'edit', 'link' => '?gallery/edit', 'id' => 7, 'image' => 'https://example.test/image.png', 'comment' => 'Teste', 'author' => 'Equipe'], ['name="id" value="7"', 'name="comment"', 'name="image"', 'name="author"'], []],
    'bug-list' => ['eclipse/pages/content/bugtracker.html.twig', ['mode' => 'list', 'admin_mode' => false, 'reports' => [$report], 'tags' => [1 => '[MAP]']], ['Parede com falha', 'Novo relato'], ['control=true']],
    'bug-detail' => ['eclipse/pages/content/bugtracker.html.twig', ['mode' => 'detail', 'admin_mode' => false, 'report' => $report, 'tags' => [1 => '[MAP]'], 'answers' => [['who' => 1, 'reply' => 1, 'text' => 'Investigando']], 'reply_url' => '?subtopic=bugtracker&id=3&reply=true'], ['Parede com falha', 'Investigando', 'Responder'], []],
    'bug-admin' => ['eclipse/pages/content/bugtracker.html.twig', ['mode' => 'reply', 'admin_mode' => true, 'selected_status' => '3', 'errors' => ['<b>Status cannot be empty.</b>']], ['name="status" value="3" checked', 'name="finish"', 'Status cannot be empty.'], []],
    'bug-report' => ['eclipse/pages/content/bugtracker.html.twig', ['mode' => 'report', 'tags' => [1 => '[MAP]']], ['name="subject"', 'name="text"', 'name="tags"', 'name="submit"'], []],
    'not-found' => ['eclipse/pages/content/not-found.html.twig', ['request_uri' => '/foo?<i>'], ['Página não encontrada', '/foo?&lt;i&gt;', 'Voltar ao início'], ['<i>']],
];
$cases['server'][2] = ['name="world"', 'value="Aurora" selected', '06:30', 'x8', 'Frags para black skull'];

if (($argv[1] ?? '') === '--html') {
    [$name, $data] = $cases[$argv[2] ?? 'server'];
    $path = 'file:///' . str_replace('\\', '/', $eclipseSiteRoot) . '/';
    echo '<!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<base href="' . htmlspecialchars($path, ENT_QUOTES) . '">';
    foreach (['eclipse', 'eclipse-components', 'eclipse-content'] as $style) {
        echo '<link rel="stylesheet" href="templates/tibiacom/css/' . $style . '.css">';
    }
    echo '<body class="eclipse-site"><main class="eclipse-panel eclipse-page-body" style="max-width:850px;margin:16px auto">';
    echo $twig->render($name, $data + $base);
    echo '</main></body></html>';
    exit;
}

foreach ($cases as $case => [$name, $data, $expected, $unexpected]) {
    try {
        checkContentMarkup($twig->render($name, $data + $base), $expected, $unexpected);
    } catch (Throwable $error) {
        throw new RuntimeException($case . ': ' . $error->getMessage(), 0, $error);
    }
}

$eclipseFixtureConfig['eclipse_enabled'] = false;
foreach (['news', 'featured', 'archive', 'changelog', 'server', 'rules', 'faq', 'faq-edit', 'commands', 'spells', 'spell-detail', 'experience', 'gallery', 'gallery-detail', 'gallery-edit'] as $case) {
    [$name, $data] = $cases[$case];
    $legacy = $twig->render($name, $data + $base);
    checkContentMarkup($legacy, [], ['ec-table', 'ec-form', 'ec-content-reference']);
    if (trim($legacy) === '') {
        throw new RuntimeException($case . ': legacy fallback empty');
    }
}

echo count($cases) . " Eclipse content cases and 15 legacy fallbacks passed\n";
