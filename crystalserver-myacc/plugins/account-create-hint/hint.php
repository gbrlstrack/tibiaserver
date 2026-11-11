<?php
/**
 * account-create index.php
 *
 * @package   MyAAC
 * @author    Slawkens <slawkens@gmail.com>
 * @copyright 2023 MyAAC
 */
defined('MYAAC') or die('Direct access not allowed!');

global $twig_loader, $template_name, $config;
if (($template_name ?? null) === 'tibiacom' && !empty($config['eclipse_enabled'])) {
    return;
}
$twig_loader->prependPath(BASE . 'plugins/account-create-hint');

$twig->display('hint.html.twig');
