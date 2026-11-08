<?php
/** Common player commands, documented from data/scripts/talkactions/player/. */
defined('MYAAC') or die('Direct access not allowed!');

$title = 'Commands';

$commands = [
    ['words' => '!commands', 'description' => 'Show the available commands for your character.'],
    ['words' => '!serverinfo', 'description' => 'Show server information and rates.'],
    ['words' => '!online', 'description' => 'Show online players.'],
    ['words' => '!time', 'description' => 'Show the in-game time and whether it is day or night.'],
    ['words' => '!frags', 'description' => 'Check your unjustified kills.'],
    ['words' => '!vip / !checkvip', 'description' => 'Check your account VIP status.'],
    ['words' => '!shared', 'description' => 'Check the level range for shared party experience.'],
    ['words' => '!autoloot', 'description' => 'Check automatic loot status and Quick Loot filter. Requires carrying a Loot Pouch from the Store.'],
    ['words' => '!balance', 'description' => 'Check your bank balance.'],
    ['words' => '!deposit amount / !deposit all', 'description' => 'Deposit gold into your bank account. Requires carrying your Banking License certificate from the Store.'],
    ['words' => '!withdraw amount', 'description' => 'Withdraw gold from your bank account. Requires carrying your Banking License certificate from the Store.'],
    ['words' => '!transfer name, amount', 'description' => 'Transfer gold to another character. Requires carrying your Banking License certificate from the Store.'],
    ['words' => '!aol', 'description' => 'Buy an Amulet of Loss.'],
    ['words' => '!bless', 'description' => 'Buy blessings.'],
    ['words' => '!food', 'description' => 'Buy food.'],
    ['words' => '!bp', 'description' => 'Buy a backpack.'],
    ['words' => '!promotion', 'description' => 'Buy a vocation promotion when you meet the requirements.'],
];

// This public reference page has no editing or mutation actions.
$commandsTwig = clone $twig;
$commandsTwig->enableAutoReload();
$commandsTwig->display('commands.html.twig', [
    'commands' => $commands,
    'canEdit' => false,
]);
