<?php

use AdminPanel\Module\DB;
use GuzzleHttp\Middleware;
use Tests\Support\FakeTelegram;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$_ENV['DB_CHARSET'] = 'utf8mb4';
foreach (['HOST', 'PORT', 'DATABASE', 'USERNAME', 'PASSWORD'] as $key) {
    $_ENV['DB_' . $key] = (string) getenv('TEST_DB_' . $key);
}

$fake = new FakeTelegram();
$fake->client->getConfig('handler')->push(Middleware::tap(static function () {
    global $running;
    static $calls = 0;
    $pdo = DB::getPdo();
    if ($pdo->inTransaction()) exit(2);
    echo $pdo->query('SELECT CONNECTION_ID()')->fetchColumn() . "\n";
    ++$calls;
    if ($calls === 2) {
        // Let only this test connection expire after the first delivery.
        $pdo->exec('SET SESSION wait_timeout = 1');
        sleep(2);
    }
    if ($calls === 4) {
        if (function_exists('pcntl_async_signals') && function_exists('posix_kill')) {
            posix_kill(getmypid(), SIGTERM);
        } else {
            $running = false;
        }
    }
}));
require dirname(__DIR__, 2) . '/worker.php';
