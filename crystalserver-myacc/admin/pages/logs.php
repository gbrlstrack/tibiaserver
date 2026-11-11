<?php
/**
 * Logs
 *
 * @package   MyAAC
 * @author    Slawkens <slawkens@gmail.com>
 * @copyright 2023 MyAAC
 */
defined('MYAAC') or die('Direct access not allowed!');
$title = 'Logs Viewer';

$files = array();
$aac_path_logs = BASE . 'system/logs/';
foreach (scandir($aac_path_logs, SCANDIR_SORT_ASCENDING) as $f) {
    if ($f[0] === '.' || is_dir($aac_path_logs . $f)) {
	    continue;
    }

    $files[] = array($f, $aac_path_logs);
}

$server_path_logs = $config['server_path'] . 'logs/';
if (!file_exists($server_path_logs)) {
    $server_path_logs = $config['data_path'] . 'logs/';
}

if (file_exists($server_path_logs)) {
    foreach (scandir($server_path_logs, SCANDIR_SORT_ASCENDING) as $f) {
        if ($f[0] === '.') {
	        continue;
        }

        if (is_dir($server_path_logs . $f)) {
            foreach (scandir($server_path_logs . $f, SCANDIR_SORT_ASCENDING) as $f2) {
                if ($f2[0] === '.') {
	                continue;
                }

                $files[] = array($f . '/' . $f2, $server_path_logs);
            }

            continue;
        }

        $files[] = array($f, $server_path_logs);
    }
}

foreach ($files as &$f) {
    $f['mtime'] = filemtime($f[1] . $f[0]);
    $f['name'] = $f[0];
}
unset($f);

$twig->display('admin.logs.html.twig', array('files' => $files));

require_once __DIR__ . '/../template/log-file.php';
$file = $_GET['file'] ?? '';
if (is_string($file) && $file !== '') {
    $path = resolveAdminLogFile($aac_path_logs, $file) ?? resolveAdminLogFile($server_path_logs, $file);
    $content = $path === null ? false : @file_get_contents($path);
    if ($content === false) {
        echo 'Specified file is unavailable.';
        return;
    }
    $twig->display('admin.logs.view.html.twig', ['file' => $file, 'content' => $content]);
}
