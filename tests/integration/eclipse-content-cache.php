<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('NEWS', 1);
define('TICKER', 2);
define('ARTICLE', 3);

class Cache
{
    private static $instance;
    public $items = [];

    public static function getInstance(): self
    {
        return self::$instance ?? (self::$instance = new self());
    }

    public function enabled(): bool
    {
        return true;
    }

    public function fetch($key, &$value): bool
    {
        if (!array_key_exists($key, $this->items)) {
            return false;
        }
        $value = $this->items[$key];
        return true;
    }

    public function delete($key): void
    {
        unset($this->items[$key]);
    }
}

function get_templates(): array
{
    return ['tibiacom', 'kathrine'];
}

require __DIR__ . '/../../crystalserver-myacc/system/libs/news.php';

$cache = Cache::getInstance();
foreach ([NEWS, TICKER, ARTICLE] as $type) {
    $cache->items[News::cacheKey('tibiacom', $type, false)] = 'legacy';
    $cache->items[News::cacheKey('tibiacom', $type, true)] = 'eclipse';
    $cache->items[News::cacheKey('kathrine', $type, false)] = 'other';
}
$cache->items['template_menus'] = 'unrelated';

$template_name = 'tibiacom';
$config = ['eclipse_enabled' => true];
if (News::getCached(NEWS) !== 'eclipse' || News::getCached(TICKER) !== 'eclipse') {
    throw new RuntimeException('Eclipse served an older cached template');
}
$config['eclipse_enabled'] = false;
if (News::getCached(NEWS) !== 'legacy') {
    throw new RuntimeException('Rollback served Eclipse markup');
}
$config['eclipse_enabled'] = true;
$template_name = 'kathrine';
if (News::getCached(ARTICLE) !== 'other') {
    throw new RuntimeException('Other templates should keep their cache keys');
}
News::clearCache();
if ($cache->items !== ['template_menus' => 'unrelated']) {
    throw new RuntimeException('Content invalidation failed to clear both renderers selectively');
}
echo "News cache variants and targeted invalidation passed\n";
