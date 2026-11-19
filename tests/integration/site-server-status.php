<?php
// Run with no argument (database snapshot), or with "cache" (cached snapshot).
declare(strict_types=1);
define('MYAAC', true);

$config = ['status_interval' => 60];
$TABLE_PREFIX = 'myaac_';
$worldsFixture = [
    ['id' => 1, 'name' => 'First', 'port_status' => 7171],
    ['id' => 2, 'name' => 'Second', 'port_status' => 7271],
];
$snapshot = [];
foreach ($worldsFixture as $world) {
    $snapshot[$world['id']] = [
        'online' => true, 'players' => 3, 'playersMax' => 100,
        'lastCheck' => time(), 'uptime' => 0, 'monsters' => 0, 'port' => 7173,
    ];
}
function config($key) { return $key === 'status_enabled' ? true : null; }
function configLua($key) { return $key === 'ip' ? '127.0.0.1' : 5000; }
function fetchDatabaseConfig(...$args) { return true; }
function updateDatabaseConfig(...$args) {}

$db = new class {
    public function fieldName($name) { return '`' . $name . '`'; }
    public function query($sql) {
        global $worldsFixture, $snapshot;
        $rows = $worldsFixture;
        if (str_contains($sql, 'myaac_config')) {
            preg_match('/world_id` = (\d+)/', $sql, $match);
            $rows = [];
            foreach ($snapshot[(int) $match[1]] as $key => $value) {
                $rows[] = ['name' => 'status_' . $key, 'value' => $value];
            }
        }
        return new class($rows) {
            public function __construct(private array $rows) {}
            public function fetchAll(...$args) { return $this->rows; }
        };
    }
};
$cache = new class {
    public array $saved = [];
    public function enabled() { return ($GLOBALS['argv'][1] ?? '') === 'cache'; }
    public function fetch($key, &$value) { $value = serialize($GLOBALS['snapshot']); return true; }
    public function set($key, $value, $ttl) { $this->saved = unserialize($value); }
};
class OTS_ServerInfo {
    public static array $ports = [];
    public function __construct($host, $port) { self::$ports[] = (int) $port; }
    public function status() { return false; }
}

require dirname(__DIR__, 2) . '/crystalserver-myacc/system/status.php';
if (OTS_ServerInfo::$ports !== [7171, 7271]) {
    throw new RuntimeException('Status queries must use each world’s current port, even with a fresh stale snapshot.');
}
foreach ($status as $worldId => $item) {
    if ($item['online'] !== false || (int) $item['port'] !== $statusPorts[$worldId]) {
        throw new RuntimeException('A failed query must remain offline and preserve the authoritative port.');
    }
}
if ($cache->enabled() && $cache->saved !== $status) {
    throw new RuntimeException('The corrected ports must also be cached.');
}
echo "PASS: status ports from worlds (", $cache->enabled() ? 'cache' : 'database', ")\n";
