<?php
// Stable download address: publishing a new manifest updates the destination.
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$manifest = json_decode((string) @file_get_contents('/srv/strackot-updates/installer-latest.json'), true);
$url = $manifest['package']['url'] ?? null;
$parts = is_string($url) ? parse_url($url) : false;
$path = is_array($parts) ? ($parts['path'] ?? '') : '';

if (!is_array($parts)
    || ($parts['scheme'] ?? '') !== 'https'
    || ($parts['host'] ?? '') !== 'strackot.com.br'
    || isset($parts['user'])
    || isset($parts['pass'])
    || isset($parts['port'])
    || isset($parts['query'])
    || isset($parts['fragment'])
    || !preg_match('~\A/updates/releases/installer/[A-Za-z0-9_-][A-Za-z0-9._-]*/StrackOT-Setup\.exe\z~D', $path)
    || !is_file('/srv/strackot-updates' . substr($path, strlen('/updates')))
) {
    http_response_code(503);
    header('Retry-After: 60');
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'O download está temporariamente indisponível. Tente novamente em alguns instantes.';
    exit;
}

header('Location: ' . $path, true, 302);
exit;
