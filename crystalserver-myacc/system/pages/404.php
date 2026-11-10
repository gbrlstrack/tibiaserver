<?php
/**
 * 404 error page
 *
 * @package   MyAAC
 * @author    Slawkens <slawkens@gmail.com>
 * @copyright 2023 MyAAC
 */
defined('MYAAC') or die('Direct access not allowed!');
$title = '404 Not Found';

header('HTTP/1.0 404 Not Found');
if (($template_name ?? '') === 'tibiacom' && !empty($config['eclipse_enabled'])) {
    $twig->display('eclipse/pages/content/not-found.html.twig', [
        'request_uri' => $_SERVER['REQUEST_URI'] ?? '',
    ]);
    return;
}
?>
<h1>Not Found</h1>
<p>The requested URL <?php echo $_SERVER['REQUEST_URI']; ?> was not found on this server.</p>
