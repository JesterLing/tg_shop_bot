<?php

namespace AdminPanel\Middleware;

use Dotenv\Dotenv;

final class Bootstrap
{
    public static function load(): Dotenv
    {
        date_default_timezone_set('UTC');
        $dotenv = Dotenv::createImmutable(dirname(__DIR__, 3));
        $dotenv->safeLoad();
        if (strlen($_ENV['KEY'] ?? '') < 32) {
            error_log('KEY must contain at least 32 bytes.');
            throw new \RuntimeException();
        }
        return $dotenv;
    }

    public static function requireDatabase(Dotenv $dotenv): void
    {
        $dotenv->required(['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_CHARSET']);
    }
}
