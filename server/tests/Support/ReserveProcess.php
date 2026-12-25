<?php

use AdminPanel\Module\DB;
use AdminPanel\Service\Orders;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

date_default_timezone_set('UTC');
$_ENV['DB_CHARSET'] = 'utf8mb4';
foreach (['HOST', 'PORT', 'DATABASE', 'USERNAME', 'PASSWORD'] as $key) {
    $_ENV['DB_' . $key] = (string) getenv('TEST_DB_' . $key);
}
DB::initialize();
echo "ready\n";
fflush(STDOUT);
fgets(STDIN);
try {
    Orders::reserve((int) $argv[1], (int) $argv[2], 1);
    echo 'reserved';
} catch (DomainException $e) {
    if (!in_array($e->getMessage(), ['Товар недоступний.', 'Недостатньо товару.'], true)) throw $e;
    echo 'unavailable';
}
