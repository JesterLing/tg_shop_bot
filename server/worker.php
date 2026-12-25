<?php

use AdminPanel\Module\DB;
use AdminPanel\Service\BotFactory;
use AdminPanel\Service\MailingTask;
use AdminPanel\Service\OrdersTask;

require_once __DIR__ . '/vendor/autoload.php';

date_default_timezone_set('UTC');
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$running = true;
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, static function () use (&$running) {
        $running = false;
    });
}

$tasks = [new OrdersTask(), new MailingTask()];
$connected = false;
while ($running) {
    try {
        if (!$connected) DB::initialize();
        $ready = BotFactory::refresh(!$connected);
        $connected = true;
        if (!$ready) {
            // The first setup has not been completed yet.
            sleep(2);
            continue;
        }
        $worked = false;
        foreach ($tasks as $task) {
            if (!$running) break;
            $worked = $task->run() || $worked;
        }
        if (!$worked && $running) usleep(500000);
    } catch (Throwable $e) {
        $connected = false;
        error_log('Worker error: ' . $e::class);
        if ($running) sleep(2);
    }
}
