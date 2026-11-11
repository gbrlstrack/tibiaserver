<?php
defined('MYAAC') or die('Direct access not allowed!');

function resolveAdminLogFile(string $directory, string $relativeName): ?string
{
    if (!preg_match("~^[A-Za-z0-9' _./-]+$~D", $relativeName)
        || $relativeName[0] === '/'
        || in_array('..', explode('/', $relativeName), true)) {
        return null;
    }

    $root = realpath($directory);
    $path = $root === false ? false : realpath($root . DIRECTORY_SEPARATOR . $relativeName);
    if ($path === false || !is_file($path) || !is_readable($path)) {
        return null;
    }

    $prefix = rtrim($root, '/\\') . DIRECTORY_SEPARATOR;
    return strncmp($path, $prefix, strlen($prefix)) === 0 ? $path : null;
}
