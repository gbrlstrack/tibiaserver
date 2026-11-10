<?php
defined('MYAAC') or die('Direct access not allowed!');
require_once __DIR__ . '/helpers.php';
$eclipseMenus = get_template_menus();
$eclipseCategoryTitles = ['news' => 'Notícias', 'account' => 'Conta', 'community' => 'Comunidade', 'library' => 'Biblioteca', 'forum' => 'Fórum', 'shops' => 'Loja', 'charactertrade' => 'Char Bazaar'];
$eclipseCategories = $config['menu_categories'];
uasort($eclipseCategories, static function ($left, $right) {
    $order = ['news' => 0, 'account' => 1, 'library' => 2, 'community' => 3, 'forum' => 4, 'charactertrade' => 5, 'shops' => 6];
    return ($order[$left['id']] ?? 7) <=> ($order[$right['id']] ?? 7);
});
$eclipseTitle = PAGE === 'news' ? 'Notícias' : $title;
$eclipseBoxes = is_array($config['boxes']) ? $config['boxes'] : explode(',', $config['boxes']);
$eclipseBoxes = array_values(array_unique(array_map('trim', $eclipseBoxes)));
$twig_loader->prependPath(__DIR__ . '/../boxes/templates');
$eclipseOnline = false;
foreach ($status as $eclipseWorld) {
    $eclipseOnline = $eclipseOnline || !empty($eclipseWorld['online']);
}
?>
<?= template_place_holder('body_start'); ?>
<a class="eclipse-skip" href="#eclipse-content">Pular para o conteúdo</a>
<header class="eclipse-masthead">
    <a class="eclipse-brand" href="<?= eclipse_url(getLink('news')); ?>" aria-label="StrackOT — início">
        <img src="<?= eclipse_escape($template_path); ?>/images/header/strackot-logo-pixelart.png" alt="StrackOT" width="340" height="160">
    </a>
</header>
<div class="eclipse-grid">
    <aside class="eclipse-left" aria-label="Acesso e navegação">
        <section class="eclipse-panel eclipse-login">
            <h2 class="eclipse-heading"><?= $logged ? 'Minha conta' : 'Entrar'; ?></h2>
            <div class="eclipse-panel-body">
                <a class="eclipse-button" href="<?= eclipse_url(getLink('account/manage')); ?>"><?= eclipse_icon('play'); ?><?= $logged ? 'Minha conta' : 'Entrar'; ?></a>
                <?php if (!$logged): ?>
                    <a class="eclipse-button eclipse-button--silver" href="<?= eclipse_url(getLink('account/create')); ?>"><?= eclipse_icon('user-plus'); ?>Criar conta</a>
                <?php else: ?>
                    <a class="eclipse-button eclipse-button--silver" href="<?= eclipse_url(getLink('account/logout')); ?>"><?= eclipse_icon('logout'); ?>Sair</a>
                <?php endif; ?>
            </div>
        </section>
        <a class="eclipse-button eclipse-download" href="<?= eclipse_url(getLink('downloadclient')); ?>"><?= eclipse_icon('download'); ?>Baixar client</a>
        <button class="eclipse-mobile-toggle eclipse-button eclipse-button--silver" type="button" aria-controls="eclipse-navigation" aria-expanded="false"><?= eclipse_icon('menu'); ?>Menu do site</button>
        <nav id="eclipse-navigation" class="eclipse-navigation" aria-label="Menu principal">
            <?php foreach ($eclipseCategories as $eclipseCategoryId => $eclipseCategory):
                if (empty($eclipseMenus[$eclipseCategoryId]) || ($eclipseCategoryId == MENU_CATEGORY_SHOP && !$config['gifts_system'])) { continue; }
                $eclipseCategoryName = $eclipseCategoryTitles[$eclipseCategory['id']] ?? $eclipseCategory['name'];
            ?>
                <section class="eclipse-panel">
                    <h2 class="eclipse-heading"><?= eclipse_escape($eclipseCategoryName); ?></h2>
                    <div class="eclipse-menu-links">
                        <?php foreach ($eclipseMenus[$eclipseCategoryId] as $eclipseMenu): ?>
                            <a class="eclipse-menu-link" href="<?= eclipse_url($eclipseMenu['link_full']); ?>"<?= $eclipseMenu['blank'] ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
                                <?= eclipse_icon(eclipse_menu_icon($eclipseMenu['link'])); ?>
                                <span><?= eclipse_escape($eclipseMenu['name']); ?></span>
                                <span class="eclipse-chevron" aria-hidden="true">›</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </nav>
    </aside>
    <main id="eclipse-content" class="eclipse-center" tabindex="-1">
        <nav class="eclipse-utility eclipse-panel" aria-label="Links rápidos">
            <?php if (!empty($config['discord_link'])): ?><a href="<?= eclipse_url($config['discord_link']); ?>" target="_blank" rel="noopener noreferrer"><?= eclipse_icon('chat'); ?>Discord</a><?php endif; ?>
            <?php if (!empty($config['instagram_link'])): ?><a href="<?= eclipse_url('https://www.instagram.com/' . rawurlencode($config['instagram_link'])); ?>" target="_blank" rel="noopener noreferrer"><?= eclipse_icon('camera'); ?>Instagram</a><?php endif; ?>
            <a href="<?= eclipse_url(getLink('downloadclient')); ?>"><?= eclipse_icon('download'); ?>Download</a>
            <?php if (!empty($config['status_bar'])): ?><a class="eclipse-status" href="<?= eclipse_url(getLink('worlds')); ?>"><span class="eclipse-status-dot<?= $eclipseOnline ? ' is-online' : ''; ?>" aria-hidden="true"></span><?= eclipse_escape(getTotalPlayersOnline()); ?></a><?php endif; ?>
        </nav>
        <?= tickers(); ?>
        <section id="<?= eclipse_escape(PAGE); ?>" class="eclipse-panel eclipse-page">
            <h1 class="eclipse-heading"><?= eclipse_escape($eclipseTitle); ?></h1>
            <?php $hooks->trigger(HOOK_TIBIACOM_BORDER_3); ?>
            <div class="eclipse-panel-body eclipse-page-body">
                <?= template_place_holder('center_top') . $content; ?>
            </div>
        </section>
        <footer class="eclipse-footer"><?= template_footer(); ?></footer>
    </main>
    <aside class="eclipse-right" aria-label="Comunidade e destaques">
        <?php if (in_array('donate', $eclipseBoxes, true)): ?>
            <section class="eclipse-panel eclipse-webshop">
                <h2 class="eclipse-heading"><?= eclipse_icon('cart'); ?>Webshop</h2>
                <div class="eclipse-panel-body">
                    <img class="eclipse-store-gem" src="<?= eclipse_escape($template_path); ?>/images/eclipse/icons/gem.png" alt="" width="96" height="112">
                    <h3>Conteúdo exclusivo</h3>
                    <p>Conheça os pacotes disponíveis na loja.</p>
                    <a class="eclipse-button" href="<?= eclipse_url(getLink('payments')); ?>">Obter Strack Coins</a>
                </div>
            </section>
        <?php endif; ?>
        <?php if (in_array('poll', $eclipseBoxes, true)) { include __DIR__ . '/../boxes/poll.php'; } ?>
        <section class="eclipse-panel">
            <h2 class="eclipse-heading"><?= eclipse_icon('swords'); ?>Boosted</h2>
            <div class="eclipse-boosted">
                <?php foreach (['boosted_boss' => 'Boss', 'boosted_creature' => 'Criatura'] as $eclipseTable => $eclipseLabel):
                    $eclipseBoosted = eclipse_boosted($db, $eclipseTable);
                ?>
                    <figure>
                        <?php if ($eclipseBoosted): ?><img loading="lazy" src="<?= eclipse_url(eclipse_boosted_image($eclipseBoosted)); ?>" alt="" width="64" height="64"><?php endif; ?>
                        <figcaption><strong><?= $eclipseLabel; ?></strong><span><?= eclipse_escape($eclipseBoosted['boostname'] ?? 'Indisponível'); ?></span></figcaption>
                    </figure>
                <?php endforeach; ?>
            </div>
        </section>
        <?php foreach ($eclipseBoxes as $eclipseBox):
            if (in_array($eclipseBox, ['donate', 'poll'], true) || !preg_match('/^[a-z0-9_-]+$/i', $eclipseBox)) { continue; }
            $eclipseBoxFile = __DIR__ . '/../boxes/' . $eclipseBox . '.php';
            if (is_file($eclipseBoxFile)) { include $eclipseBoxFile; }
        endforeach; ?>
        <?php if (!empty($config['eclipse_wiki_url'])): ?>
            <section class="eclipse-panel"><h2 class="eclipse-heading"><?= eclipse_icon('book'); ?>Wiki</h2><div class="eclipse-panel-body"><p>Guias, criaturas, itens e quests.</p><a class="eclipse-button" href="<?= eclipse_url($config['eclipse_wiki_url']); ?>">Explorar a Wiki</a></div></section>
        <?php endif; ?>
        <?php if (!empty($config['template_allow_change'])) { echo template_form(); } ?>
    </aside>
</div>
<?= template_place_holder('body_end'); ?>
<div id="HelperDivContainer" role="tooltip"><div class="HelperDivArrow"></div><div id="HelperDivHeadline"></div><div id="HelperDivText"></div></div>
<script defer src="<?= eclipse_escape($template_path); ?>/js/eclipse.js?v=20261110"></script>
<script src="<?= eclipse_escape($template_path); ?>/js/generic.js"></script>
