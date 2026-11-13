<?php
/** CLI-only targeted invalidation; no database, sessions or other caches. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SERVER['SCRIPT_NAME'] = '/index.php';
require dirname(__DIR__) . '/common.php';
require BASE . 'config.php';
if (is_file(BASE . 'config.local.php')) require BASE . 'config.local.php';
require SYSTEM . 'functions.php';
chdir(BASE);
$names = array_values(array_filter(array_slice($argv, 1), static fn($arg) => $arg !== '--apply'));
$apply = in_array('--apply', $argv, true);
if (!$names) { fwrite(STDERR, "Usage: php tools/refresh-twig-template.php [--apply] template.html.twig [...]\n"); exit(1); }
$loader = new Twig\Loader\FilesystemLoader(SYSTEM . 'templates');
$loader->addPath(SYSTEM . 'templates', 'legacy');
$loader->addPath(PLUGINS);
$loader->prependPath(TEMPLATES . $config['template']);
$dev = ($config['env'] ?? '') === 'dev';
$twig = new Twig\Environment($loader, ['cache' => CACHE . 'twig-strackot/', 'auto_reload' => $dev, 'debug' => $dev]);
if ($dev) $twig->addExtension(new Twig\Extension\DebugExtension());
foreach ($names as $name) {
    if (!preg_match('~\A(?:@legacy/)?[A-Za-z0-9_./-]+\.html\.twig\z~D', $name) || str_contains($name, '..')) throw new InvalidArgumentException('Invalid template name.');
    $source = $loader->getSourceContext($name)->getPath();
    $file = $twig->getCache(false)->generateKey($name, $twig->getTemplateClass($name));
    echo $name, "\nSource: ", $source, "\nCache: ", $file, "\n";
    if (!is_file($file)) { echo "No compiled cache.\n"; continue; }
    echo 'Source mtime: ', gmdate('c', filemtime($source)), '; cache mtime: ', gmdate('c', filemtime($file)), "\n";
    if (!$apply) { echo "Inspection only; use --apply to invalidate this file.\n"; continue; }
    // Retain the old compiled file for diagnosis, outside the served directory.
    $backup = tempnam(sys_get_temp_dir(), 'strack-twig-');
    if ($backup === false || !copy($file, $backup)) throw new RuntimeException('Cannot back up compiled template.');
    if (!unlink($file)) throw new RuntimeException('Cannot invalidate compiled template. Run as its owner.');
    echo 'Invalidated; backup: ', $backup, "\n";
}
