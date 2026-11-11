<?php

// Set false in config.local.php to restore the legacy presentation.
$config['eclipse_enabled'] = $config['eclipse_enabled'] ?? true;
$config['eclipse_compact_menu'] = $config['eclipse_compact_menu'] ?? true;
$config['eclipse_wiki_url'] = $config['eclipse_wiki_url'] ?? '';
// Separate source for ranking portraits; deployments may override it in config.local.php.
$config['rank_outfit_images_url'] = $config['rank_outfit_images_url'] ?? 'https://outfit-images.ots.me/latest_walk/animoutfit.php';
// Boosted appearances also support item-based bosses (Canary/OTBR IDs).
$config['boosted_outfit_images_url'] = $config['boosted_outfit_images_url'] ?? 'https://outfit-images.ots.me/latest_walk/animoutfit.php';
$config['boosted_item_images_url'] = $config['boosted_item_images_url'] ?? 'https://item-images.ots.me/latest_otbr_anim/';

$config['menu_categories'] = [
    MENU_CATEGORY_NEWS       => ['id' => 'news',           'name' => 'Latest News'],
    MENU_CATEGORY_ACCOUNT    => ['id' => 'account',        'name' => 'Account'],
    MENU_CATEGORY_COMMUNITY  => ['id' => 'community',      'name' => 'Community'],
    MENU_CATEGORY_FORUM      => ['id' => 'forum',          'name' => 'Forum'],
    MENU_CATEGORY_LIBRARY    => ['id' => 'library',        'name' => 'Library'],
    MENU_CATEGORY_CHARBAAZAR => ['id' => 'charactertrade', 'name' => 'Char Baazar'],
    MENU_CATEGORY_SHOP       => ['id' => 'shops',          'name' => 'Shop']
];
