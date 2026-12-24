<?php

use AdminPanel\Service\BotFactory;

require_once __DIR__ . '/../server/vendor/autoload.php';

date_default_timezone_set('UTC');
ini_set('display_errors', '0');
$logger = new Monolog\Logger('telegram_bot', [
    new Monolog\Handler\StreamHandler(__DIR__ . '/../server/logs/botLogError.log', Monolog\Level::Error),
]);
Monolog\ErrorHandler::register($logger);

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();
$dotenv->required('KEY')->notEmpty();

$secret = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? null;
if (!is_string($secret) || !hash_equals(BotFactory::webhookSecret(), $secret)) {
    http_response_code(403);
    return;
}

$dotenv->required(['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_CHARSET']);
Longman\TelegramBot\TelegramLog::initialize($logger);
try {
    BotFactory::create()->handle();
} catch (Throwable $e) {
    $logger->error('Webhook failed', ['exception' => $e::class, 'file' => $e->getFile(), 'line' => $e->getLine()]);
    http_response_code(500);
}
