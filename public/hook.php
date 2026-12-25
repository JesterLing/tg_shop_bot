<?php

use AdminPanel\Middleware\ApiError;
use AdminPanel\Middleware\Bootstrap;
use AdminPanel\Service\BotFactory;

ini_set('display_errors', '0');
require_once __DIR__ . '/../server/vendor/autoload.php';

try {
    $dotenv = Bootstrap::load();
    $secret = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? null;
    if (!is_string($secret) || !hash_equals(BotFactory::webhookSecret(), $secret)) {
        http_response_code(403);
        return;
    }

    Bootstrap::requireDatabase($dotenv);
    BotFactory::create()->handle();
} catch (Throwable $e) {
    (new Laminas\HttpHandlerRunner\Emitter\SapiEmitter())->emit(ApiError::internal($e));
}
