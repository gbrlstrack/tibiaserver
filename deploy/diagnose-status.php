<?php
// Read-only status diagnostic. Run on the game host with PHP CLI.
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/crystalserver-myacc/payments/bootstrap.php';

try {
    $db = Crystal\Payments\Runtime::database(require dirname($root) . '/payments.php');
    $worlds = $db->query('SELECT id,name,ip,port,port_status FROM worlds')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $error) {
    fwrite(STDERR, 'Cannot read worlds: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}

foreach ($worlds as $world) {
    echo json_encode($world, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    $statusPort = (int) $world['port_status'];
    if ($statusPort < 1 || $statusPort > 65535) {
        echo "INVALID port_status: expected 1..65535.\n";
    }
    $ports = array_unique([7171, $statusPort]);
    $hosts = array_unique(['127.0.0.1', (string) $world['ip']]);
    foreach ($hosts as $host) {
        foreach ($ports as $port) {
            if ($port < 1 || $port > 65535) {
                continue;
            }
            $address = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? '[' . $host . ']' : $host;
            $socket = @stream_socket_client("tcp://{$address}:{$port}", $errno, $error, 4);
            echo "{$host}:{$port} ";
            if ($socket === false) {
                echo "CONNECT FAILED ({$errno}): {$error}\n";
                continue;
            }
            stream_set_timeout($socket, 4);
            // Tibia packet length, protocol identifier, XML request marker, "info".
            $packet = "\x06\x00\xff\xffinfo";
            if (fwrite($socket, $packet) !== strlen($packet)) {
                echo "WRITE FAILED\n";
                fclose($socket);
                continue;
            }
            $response = stream_get_contents($socket, 65536);
            $meta = stream_get_meta_data($socket);
            fclose($socket);
            if ($response === false || $response === '') {
                echo $meta['timed_out'] ? "STATUS TIMED OUT\n" : "NO STATUS RESPONSE\n";
                continue;
            }
            $previous = libxml_use_internal_errors(true);
            $xml = simplexml_load_string($response, SimpleXMLElement::class, LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            if ($xml === false || $xml->getName() !== 'tsqp') {
                echo "INVALID STATUS XML\n";
                continue;
            }
            echo "STATUS OK\n", $response, PHP_EOL;
        }
    }
}
