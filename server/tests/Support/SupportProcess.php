<?php

use AdminPanel\Module\DB;
use Tests\Support\FakeTelegram;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

date_default_timezone_set('UTC');
$_ENV['DB_CHARSET'] = 'utf8mb4';
foreach (['HOST', 'PORT', 'DATABASE', 'USERNAME', 'PASSWORD'] as $key) {
    $_ENV['DB_' . $key] = (string) getenv('TEST_DB_' . $key);
}
DB::initialize();
$id = (int) $argv[1];
$fake = new FakeTelegram();
$fake->queue(['ok' => true, 'result' => ['message_id' => $id]]);
echo "ready\n";
fflush(STDOUT);
fgets(STDIN);
$fake->feed(['update_id' => $id, 'message' => [
    'message_id' => $id, 'date' => time(), 'text' => "request $id",
    'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Buyer'],
    'chat' => ['id' => 42, 'type' => 'private'],
]]);
echo count(array_filter($fake->requests, fn ($request) => $request['params']['chat_id'] === '70'));
