<?php
declare(strict_types=1);
namespace Crystal\Payments;
use PDO;
use RuntimeException;
final class Runtime
{
    public static function config(): array
    {
        $file = getenv('PAYMENT_CONFIG_FILE');
        if (!$file || !is_file($file)) { throw new RuntimeException('payment_config_missing'); }
        $real = realpath($file);
        $webroot = realpath(dirname(__DIR__, 2));
        if ($real === false || str_starts_with($real, $webroot . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('payment_config_inside_webroot');
        }
        $handle=fopen($real,'rb');
        if(!$handle)throw new RuntimeException('payment_config_invalid');
        try {
            if(!flock($handle,LOCK_SH))throw new RuntimeException('payment_config_invalid');
            // CLI configuration changes must also be visible to PHP-FPM.
            if(function_exists('opcache_invalidate'))opcache_invalidate($real,true);
            $config=require $real;
        } finally {flock($handle,LOCK_UN);fclose($handle);}
        if (!is_array($config) || !in_array($config['environment'] ?? '', ['test', 'production'], true)) {
            throw new RuntimeException('payment_config_invalid');
        }
        return $config + ['sales_enabled' => false];
    }
    public static function database(array $config): PDO
    {
        return new PDO($config['db_dsn'], $config['db_user'], $config['db_password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
}
