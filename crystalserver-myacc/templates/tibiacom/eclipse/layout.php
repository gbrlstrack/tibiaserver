<?php
defined('MYAAC') or die('Direct access not allowed!');
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/boosted-sprite.php';
require_once __DIR__ . '/navigation.php';
$eclipseMenus = get_template_menus();
if (empty($config['gifts_system'])) {
    unset($eclipseMenus[MENU_CATEGORY_SHOP]);
}
$eclipseCompactMenu = !empty($config['eclipse_compact_menu']);
$eclipseSections = eclipse_menu_sections($eclipseMenus, $config['menu_categories'], $eclipseCompactMenu);
$eclipseTitle = PAGE === 'news' ? 'Notícias' : $title;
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
            <?php foreach ($eclipseSections as $eclipseCategoryName => $eclipseLinks): ?>
                <section class="eclipse-panel">
                    <h2 class="eclipse-heading"><?= eclipse_escape($eclipseCategoryName); ?></h2>
                    <div class="eclipse-menu-links">
                        <?php foreach ($eclipseLinks as $eclipseMenu): ?>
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
            <?php if (PAGE === 'news'): ?>
                <p class="eclipse-panel-body">O StrackOT é um servidor privado de Tibia com mundo PvP. Consulte as <a href="<?= eclipse_escape(getLink('serverInfo')); ?>">informações do servidor</a> ou <a href="<?= eclipse_escape(getLink('downloadclient')); ?>">baixe o cliente</a> para começar.</p>
            <?php endif; ?>
            <?php $hooks->trigger(HOOK_TIBIACOM_BORDER_3); ?>
            <div class="eclipse-panel-body eclipse-page-body">
                <?= template_place_holder('center_top') . $content; ?>
            </div>
        </section>
        <div class="eclipse-opentibialist-frame">
            <iframe src="https://opentibialist.eu/embed/222/compact" width="300" height="68" style="display:block;border:0;overflow:hidden;max-width:100%;" scrolling="no" loading="lazy" title="StrackOT — OpenTibiaList"></iframe>
        </div>
        <footer class="eclipse-footer">
            <?= template_footer(); ?>
            <?php if (!empty($config['template_allow_change'])) { echo template_form(); } ?>
        </footer>
    </main>
    <aside class="eclipse-right" aria-label="Comunidade e destaques">
        <section class="eclipse-panel">
            <h2 class="eclipse-heading">Boosted</h2>
            <div class="eclipse-boosted">
                <?php foreach (['boosted_boss' => 'Boss', 'boosted_creature' => 'Criatura'] as $eclipseTable => $eclipseLabel):
                    $eclipseBoosted = eclipse_boosted($db, $eclipseTable);
                    $eclipseSprite = $eclipseBoosted ? eclipse_boosted_image($eclipseBoosted) : '';
                    $eclipseSpriteStyle = $eclipseSprite !== '' ? eclipse_boosted_sprite_style($eclipseSprite) : '';
                ?>
                    <figure>
                        <div class="eclipse-boosted-portrait" aria-hidden="true">
                            <?php if ($eclipseSprite !== ''): ?>
                                <img class="eclipse-sidebar-sprite" data-eclipse-sidebar-sprite loading="lazy" src="<?= eclipse_url($eclipseSprite); ?>" alt="" width="64" height="64"<?= $eclipseSpriteStyle === '' ? '' : ' style="' . eclipse_escape($eclipseSpriteStyle) . '"'; ?>>
                            <?php endif; ?>
                        </div>
                        <figcaption><strong><?= $eclipseLabel; ?></strong><span><?= eclipse_escape($eclipseBoosted['boostname'] ?? 'Indisponível'); ?></span></figcaption>
                    </figure>
                <?php endforeach; ?>
            </div>
        </section>
        <?php include __DIR__ . '/../boxes/rank.php'; ?>
        <?php if (!empty($config['discord_link'])) { include __DIR__ . '/../boxes/discord.php'; } ?>
        <section class="eclipse-panel eclipse-webshop" aria-labelledby="eclipse-webshop-title">
            <h2 id="eclipse-webshop-title" class="eclipse-heading"><span class="eclipse-webshop-mark" aria-hidden="true">✦</span> Webshop <span class="eclipse-webshop-mark" aria-hidden="true">✦</span></h2>
            <div class="eclipse-webshop-body">
                <picture class="eclipse-webshop-media">
                    <source media="(prefers-reduced-motion: reduce)" srcset="<?= eclipse_escape($template_path); ?>/images/eclipse/webshop-treasury.png">
                    <img src="<?= eclipse_escape($template_path); ?>/images/eclipse/webshop-treasury.gif" width="256" height="256" alt="" loading="lazy" decoding="async">
                </picture>
                <div class="eclipse-panel-body eclipse-webshop-content">
                    <h3>Conteúdo exclusivo</h3>
                    <a class="eclipse-button" href="<?= eclipse_url(getLink('payments')); ?>">Obter Strack Coins</a>
                </div>
            </div>
        </section>
    </aside>
</div>
<?= template_place_holder('body_end'); ?>
<div id="HelperDivContainer" role="tooltip"><div class="HelperDivArrow"></div><div id="HelperDivHeadline"></div><div id="HelperDivText"></div></div>
<script defer src="<?= eclipse_escape($template_path); ?>/js/eclipse.js?v=20261128-footer-embed"></script>
<script src="<?= eclipse_escape($template_path); ?>/js/generic.js"></script>
