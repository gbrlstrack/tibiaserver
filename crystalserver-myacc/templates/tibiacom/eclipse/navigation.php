<?php
defined('MYAAC') or die('Direct access not allowed!');

function eclipse_menu_sections(array $menus, array $categories, bool $compact): array
{
    if (!$compact) {
        $titles = ['news' => 'Notícias', 'account' => 'Conta', 'library' => 'Biblioteca', 'community' => 'Comunidade', 'forum' => 'Fórum', 'charactertrade' => 'Char Bazaar', 'shops' => 'Loja'];
        $order = array_flip(array_keys($titles));
        uasort($categories, static function ($left, $right) use ($order) {
            return ($order[$left['id']] ?? PHP_INT_MAX) <=> ($order[$right['id']] ?? PHP_INT_MAX);
        });
        $sections = [];
        foreach ($categories as $categoryId => $category) {
            if (!empty($menus[$categoryId])) {
                $sections[$titles[$category['id']] ?? $category['name']] = $menus[$categoryId];
            }
        }
        return $sections;
    }

    $profile = [
        'Notícias' => ['Últimas notícias' => 'news', 'Changelog' => 'changelog', 'Calendário de eventos' => 'eventcalendar'],
        'Conta' => ['Criar conta' => 'account/create', 'Perdeu a conta?' => 'account/lost'],
        'Biblioteca' => ['Info do servidor' => 'serverinfo', 'VIP & Loyalty' => null, 'Guia para iniciantes' => null],
        'Comunidade' => [
            'Personagens' => 'characters', 'Rankings' => 'highscores', 'Estatísticas de Kills' => null,
            'Últimas mortes' => 'lastkills', 'Últimas transferências' => null, 'Guildas' => 'guilds',
            'Guerra de guildas' => null, 'Enquetes' => 'polls', 'Banimentos' => 'bans',
        ],
        'Custom' => ['Sistema de Drops' => null, 'Tarefas Vinculadas' => null, 'Castelo' => null],
        'Suporte' => ['Equipe' => 'team', 'Documentos legais' => null],
        'Bazar de Chars' => ['Leilões atuais' => 'currentcharactertrades', 'Histórico de leilões' => 'pastcharactertrades'],
    ];

    $byRoute = [];
    $byLabel = [];
    foreach ($menus as $items) {
        foreach ($items as $item) {
            $link = trim($item['link']);
            if ($link === '' || $link[0] === '#' || trim($item['link_full']) === '' || eclipse_url($item['link_full']) === '#') {
                continue;
            }
            $byRoute[strtolower(trim($link, '/'))] ??= $item;
            $byLabel[mb_strtolower(trim($item['name']), 'UTF-8')] ??= $item;
        }
    }

    $sections = [];
    foreach ($profile as $title => $items) {
        foreach ($items as $label => $route) {
            if ($route === null) {
                $item = $byLabel[mb_strtolower($label, 'UTF-8')] ?? null;
                if ($item === null) {
                    continue;
                }
            } else {
                $item = $byRoute[$route] ?? ['link' => $route, 'link_full' => getLink($route), 'blank' => false];
            }
            $item['name'] = $label;
            $sections[$title][] = $item;
        }
    }
    return $sections;
}
