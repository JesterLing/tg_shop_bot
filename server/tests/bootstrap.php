<?php

use AdminPanel\Module\DB;
use Tests\Support\FakeTelegram;

require_once dirname(__DIR__) . '/vendor/autoload.php';

date_default_timezone_set('UTC');
$_ENV['APP_URL'] = 'https://shop.invalid';
$_ENV['KEY'] = bin2hex(random_bytes(32));
$_ENV['DB_CHARSET'] = 'utf8mb4';
foreach (['HOST', 'PORT', 'DATABASE', 'USERNAME', 'PASSWORD'] as $key) {
    $value = getenv('TEST_DB_' . $key);
    if ($key !== 'PASSWORD' && ($value === false || $value === '')) {
        throw new RuntimeException('Missing TEST_DB_' . $key);
    }
    $_ENV['DB_' . $key] = (string) $value;
}

$name = $_ENV['DB_DATABASE'];
if (!preg_match('/^[a-zA-Z0-9_]+$/D', $name) || in_array(strtolower($name), ['mysql', 'sys', 'information_schema', 'performance_schema'], true)) {
    throw new RuntimeException('Invalid TEST_DB_DATABASE');
}

$pdo = new PDO(
    'mysql:host=' . $_ENV['DB_HOST'] . ';port=' . $_ENV['DB_PORT'] . ';charset=utf8mb4',
    $_ENV['DB_USERNAME'],
    $_ENV['DB_PASSWORD']
);
$pdo->exec("DROP DATABASE IF EXISTS `$name`");
$pdo->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4");
unset($pdo);

foreach (glob(dirname(__DIR__) . '/import/*.sql') as $file) {
    DB::getPdo()->exec(file_get_contents($file));
}

new FakeTelegram();
