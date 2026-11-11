<?php
/**
 * Account confirm mail
 *
 * @package   MyAAC
 * @author    Slawkens <slawkens@gmail.com>
 * @copyright 2023 MyAAC
 */
defined('MYAAC') or die('Direct access not allowed!');
global $template_name, $config, $twig;

$title = 'Confirm Email';
$eclipseConfirmation = ($template_name ?? '') === 'tibiacom' && !empty($config['eclipse_enabled']);

$hash = isset($_GET['v']) ? $_GET['v'] : '';
if (empty($hash)) {
    if ($eclipseConfirmation) {
        $twig->display('eclipse/pages/account/notice.html.twig', [
            'message' => 'Abra o link completo que você recebeu para verificar o email.', 'kind' => 'warning',
        ]);
    } else {
        warning('Please enter email hash code.<br/>If you copied the link, please try again with full link.');
    }
    return;
}

$res = $db->query('SELECT `email_hash` FROM `accounts` WHERE `email_hash` = ' . $db->quote($hash));
if (!$res->rowCount()) {
    if ($eclipseConfirmation) {
        $twig->display('eclipse/pages/account/notice.html.twig', [
            'message' => 'Não foi possível verificar o email com esse link. Entre em contato com a equipe se precisar de ajuda.',
            'kind' => 'error', 'back_href' => getLink('account/manage'), 'back_label' => 'Minha conta',
        ]);
    } else {
        note("Your email couldn't be verified. Please contact staff to do it manually.");
    }
} else {
    $query = $db->query('SELECT id FROM accounts WHERE email_hash = ' . $db->quote($hash) . ' AND email_verified = 0');
    if ($query->rowCount() == 1) {
        $query = $query->fetch(PDO::FETCH_ASSOC);
        $account = new OTS_Account();
        $account->load($query['id']);
        if ($account->isLoaded()) {
            $hooks->trigger(HOOK_EMAIL_CONFIRMED, ['account' => $account]);
        }
    }

    $db->update('accounts', array('email_verified' => '1'), array('email_hash' => $hash));
    if ($eclipseConfirmation) {
        $twig->display('eclipse/pages/account/notice.html.twig', [
            'message' => 'Seu email está verificado.', 'kind' => 'success',
            'back_href' => getLink('account/manage'), 'back_label' => 'Minha conta',
        ]);
    } else {
        success('You have now verified your e-mail, this will increase the security of your account. Thank you for doing this.');
    }
}
