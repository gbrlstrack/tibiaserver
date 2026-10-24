<?php
defined('MYAAC') or die('Direct access not allowed!');
global $twig;
// Keep the return page for payments that were started with the old provider.
if (($action ?? '') === 'final') {
    echo $twig->render('donate-final.html.twig');
    return;
}

// Existing donation links now show the current catalog and checkout.
require __DIR__ . '/payments.php';
