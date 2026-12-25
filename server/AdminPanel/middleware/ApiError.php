<?php

namespace AdminPanel\Middleware;

use GuzzleHttp\Psr7\Response;
use Throwable;

final class ApiError extends \InvalidArgumentException
{
    public function __construct(string $message, int $status = 400)
    {
        parent::__construct($message, $status);
    }

    public function response(): Response
    {
        return new Response($this->getCode(), ['Content-Type' => 'application/json; charset=utf-8'],
            json_encode(['type' => 'error', 'message' => $this->getMessage()]));
    }

    public static function log(Throwable $error): void
    {
        // Exception messages and arguments can include SQL, credentials and Telegram URLs.
        error_log(sprintf('%s (%s) in %s:%d', $error::class, $error->getCode(), $error->getFile(), $error->getLine()));
    }

    public static function internal(Throwable $error): Response
    {
        self::log($error);
        return (new self('Внутрішня помилка сервера.', 500))->response();
    }
}
