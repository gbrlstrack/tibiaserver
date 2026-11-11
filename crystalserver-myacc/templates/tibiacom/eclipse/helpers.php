<?php
defined('MYAAC') or die('Direct access not allowed!');

function eclipse_escape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function eclipse_url($value): string
{
    $value = trim((string) $value);
    if (preg_match('/[\x00-\x20]/', $value) || (preg_match('/^[a-z][a-z0-9+.-]*:/i', $value) && !preg_match('~^https?://~i', $value))) {
        return '#';
    }
    return eclipse_escape($value);
}

function eclipse_icon(string $name): string
{
    global $template_path;
    return '<img class="eclipse-icon" width="20" height="20" alt="" aria-hidden="true" src="' . eclipse_escape($template_path) . '/images/eclipse/icons/' . rawurlencode($name) . '.png">';
}

function eclipse_menu_icon(string $link): string
{
    $map = ['newsarchive' => 'history', 'changelog' => 'history', 'event' => 'calendar', 'account/create' => 'user-plus', 'createaccount' => 'user-plus', 'account/lost' => 'key', 'lostaccount' => 'key', 'character' => 'account', 'highscore' => 'trophy', 'death' => 'skull', 'guild' => 'shield', 'poll' => 'chart', 'download' => 'download', 'serverinfo' => 'info', 'vocation' => 'swords', 'shop' => 'cart', 'payment' => 'coins', 'account' => 'account', 'news' => 'news'];
    foreach ($map as $fragment => $icon) {
        if (stripos($link, $fragment) !== false) {
            return $icon;
        }
    }
    return 'book';
}

function eclipse_boosted($db, string $table): array
{
    if (!in_array($table, ['boosted_creature', 'boosted_boss'], true)) {
        throw new InvalidArgumentException('Invalid boosted source');
    }
    try {
        return $db->query('SELECT * FROM `' . $table . '` LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $error) {
        error_log('Eclipse: boosted data unavailable for ' . $table);
        return [];
    }
}

function eclipse_boosted_image(array $row): string
{
    global $config;
    if (!empty($row['looktypeEx'])) {
        return (string) $config['boosted_item_images_url'] . (int) $row['looktypeEx'] . '.gif';
    }
    $query = [];
    foreach (['id' => 'looktype', 'addons' => 'lookaddons', 'head' => 'lookhead', 'body' => 'lookbody', 'legs' => 'looklegs', 'feet' => 'lookfeet', 'mount' => 'lookmount'] as $key => $column) {
        $query[$key] = (int) ($row[$column] ?? 0);
    }
    $query['direction'] = 3;
    return (string) $config['boosted_outfit_images_url'] . '?' . http_build_query($query);
}

function eclipse_has_padded_outfit(string $url): bool
{
    return parse_url($url, PHP_URL_HOST) === 'outfit-images.ots.me';
}
