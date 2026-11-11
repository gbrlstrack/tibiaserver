<?php
/**
 * Reports
 *
 * @package   MyAAC
 * @author    Lee
 * @copyright 2023 MyAAC
 */
defined('MYAAC') or die('Direct access not allowed!');
$title = 'Report Viewer';

$files = array();
$server_path_reports = $config['data_path'] . 'reports/';

if (file_exists($server_path_reports)) {
    foreach (scandir($server_path_reports, SCANDIR_SORT_ASCENDING) as $f) {
        if ($f[0] === '.') {
	        continue;
        }

        if (is_dir($server_path_reports . $f)) {
            foreach (scandir($server_path_reports . $f, SCANDIR_SORT_ASCENDING) as $f2) {
                if ($f2[0] === '.') {
	                continue;
                }

                $files[] = array($f . '/' . $f2, $server_path_reports);
            }

            continue;
        }

        $files[] = array($f, $server_path_reports);
    }
}

foreach ($files as &$f) {
	$f['mtime'] = filemtime($f[1] . $f[0]);
	$f['name'] = $f[0];
}

unset($f);

$twig->display('admin.reports.html.twig', array('files' => $files));


require_once __DIR__ . '/../template/log-file.php';
$file = $_GET['file'] ?? '';
if (is_string($file) && $file !== '') {
    $path = resolveAdminLogFile($server_path_reports, $file);
    $content = $path === null ? false : @file_get_contents($path);
    if ($content === false) {
        echo 'Specified file is unavailable.';
        return;
    }
    $twig->display('admin.logs.view.html.twig', ['file' => $file, 'content' => $content]);
}
