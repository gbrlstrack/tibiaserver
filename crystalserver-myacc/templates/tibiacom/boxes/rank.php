<?php

$panelPlayers = [];
$rankOutfitImagesUrl = $config['rank_outfit_images_url'] ?? $config['outfit_images_url'];
try {
    $topPlayers = getTopPlayers(5);
} catch (Throwable $error) {
    error_log('Highscores sidebar unavailable: ' . get_class($error) . ' (' . $error->getCode() . ')');
    $topPlayers = [];
}
foreach ($topPlayers as $player) {
    $outfit_url = '';
    if ($config['online_outfit']) {
        $outfit_url = $rankOutfitImagesUrl . '?id=' . $player['looktype']
            . (!empty($player['lookaddons']) ? '&addons=' . $player['lookaddons'] : '')
            . '&head=' . $player['lookhead'] . '&body=' . $player['lookbody']
            . '&legs=' . $player['looklegs'] . '&feet=' . $player['lookfeet']
            . '&direction=3';
    }

    $panelPlayers[] = [
        'name' => $player['name'],
        'url' => getPlayerLink($player['name'], false),
        'level' => $player['level'],
        'vocation' => $config['vocations'][$player['vocation']] ?? '',
        'outfit' => $outfit_url,
    ];
}

$twig->display('rank.html.twig', [
    'title' => 'Highscores',
    'panel_id' => 'rank-panel',
    'players' => $panelPlayers,
    'highscores_url' => getLink('highscores'),
]);
