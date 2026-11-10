<?php
defined('MYAAC') or die('Direct access not allowed!');
$title = 'Coins e VIP';
// A cached legacy form must not create a charge with the old provider.
// Do not forward its product, amount, reference or POST fields to payments.
if (($template_name ?? '') === 'tibiacom' && config('eclipse_enabled')) {
    echo $twig->render('eclipse/pages/commerce/checkout-updated.html.twig');
    return;
}
echo '<p>O checkout foi atualizado. Escolha seu pacote na página de Coins e VIP.</p>';
echo '<p><a href="' . htmlspecialchars(getLink('payments'), ENT_QUOTES, 'UTF-8') . '">Ver pacotes de Coins e VIP</a></p>';
