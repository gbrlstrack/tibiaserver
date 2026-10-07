<?php
declare(strict_types=1);
spl_autoload_register(static function (string $class): void {
    $prefix = 'Crystal\\Payments\\';
    if (strncmp($class, $prefix, strlen($prefix)) === 0) {
        $name = substr($class, strlen($prefix));
        if (preg_match('/^[A-Za-z]+$/D', $name) && is_file(__DIR__ . '/src/' . $name . '.php')) {
            require_once __DIR__ . '/src/' . $name . '.php';
        }
    }
});
