<?php
// Separate source for ranking portraits; deployments may override it in config.local.php.
$config['rank_outfit_images_url'] = $config['rank_outfit_images_url'] ?? 'https://outfit-images.ots.me/latest/outfit.php';

$config['menu_categories'] = [
    MENU_CATEGORY_NEWS       => ['id' => 'news',           'name' => 'Latest News'],
    MENU_CATEGORY_ACCOUNT    => ['id' => 'account',        'name' => 'Account'],
    MENU_CATEGORY_COMMUNITY  => ['id' => 'community',      'name' => 'Community'],
    MENU_CATEGORY_FORUM      => ['id' => 'forum',          'name' => 'Forum'],
    MENU_CATEGORY_LIBRARY    => ['id' => 'library',        'name' => 'Library'],
    MENU_CATEGORY_CHARBAAZAR => ['id' => 'charactertrade', 'name' => 'Char Baazar'],
    MENU_CATEGORY_SHOP       => ['id' => 'shops',          'name' => 'Shop']
];
