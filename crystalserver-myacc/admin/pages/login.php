<?php
/**
 * Login
 *
 * @package   MyAAC
 * @author    Slawkens <slawkens@gmail.com>
 * @copyright 2023 MyAAC
 */
defined('MYAAC') or die('Direct access not allowed!');
global $config, $twig, $twig_loader;
$title = 'Login';
$logout = '';
if ($action == 'logout') {
    $logout = "You have  been logged out!";
}

if (isset($errors)) {
    foreach ($errors as $error) {
        error($error);
    }
}

require_once __DIR__ . '/../template/eclipse/config.php';
$eclipseAdmin = !empty($config['eclipse_admin_enabled']);
if ($eclipseAdmin) {
    $twig_loader->addPath(__DIR__ . '/../template/eclipse/templates', 'eclipse_admin');
}
$twig->display($eclipseAdmin ? '@eclipse_admin/login.html.twig' : 'admin.login.html.twig', array(
    'logout' => $logout,
    'account' => USE_ACCOUNT_NAME ? 'Name' : 'Number',
    'account_login_by' => getAccountLoginByLabel(),
    'myaac_version' => MYAAC_VERSION,
    'errors' => isset($errors) ? $errors : ''
));
