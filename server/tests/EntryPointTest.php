<?php

namespace Tests;

use AdminPanel\Model\Settings;
use Tests\Support\DatabaseTestCase;

final class EntryPointTest extends DatabaseTestCase
{
    private function databaseEnv(): array
    {
        return array_intersect_key($_ENV, array_flip(['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_CHARSET']));
    }

    private function runEntry(string $file, array $server, array $env, int $status): array
    {
        $code = <<<'PHP'
            [$file, $server, $env] = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
            $_ENV = $env;
            $_SERVER = $server + ['SERVER_NAME' => 'shop.invalid', 'SERVER_PORT' => 443, 'HTTPS' => 'on'];
            require 'server/vendor/autoload.php';
            new Tests\Support\FakeTelegram();
            http_response_code(200);
            ob_start();
            require 'public/' . $file;
            $body = ob_get_clean();
            echo json_encode([http_response_code(), $body]);
            PHP;
        $process = proc_open([PHP_BINARY, '-d', 'error_log=', '-d', 'log_errors=1', '-r', $code], [
            ['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w'],
        ], $pipes, dirname(__DIR__, 2));
        self::assertIsResource($process);
        fwrite($pipes[0], json_encode([$file, $server, $env], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $log = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $log);
        [$actual, $body] = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($status, $actual, $log . $body);
        return [$body, $log];
    }

    public function testWebhookChecksHeaderBeforeAccessingDatabaseOrBody(): void
    {
        $key = str_repeat('k', 32);
        $env = ['KEY' => $key] + $this->databaseEnv();
        Settings::saveOnly(['api_key' => '123:test', 'bot_username' => 'test_bot']);
        $secret = hash_hmac('sha256', 'telegram-webhook', $key);
        foreach ([null, 'wrong', strtoupper($secret), [$secret]] as $header) {
            $server = ['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN' => $header];
            self::assertSame(['', ''], $this->runEntry('hook.php', $server, $env, 403));
        }
        // A valid secret reaches Longman, which rejects the empty CLI request body.
        [$body, $log] = $this->runEntry('hook.php', ['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN' => $secret], $env, 500);
        self::assertStringContainsString('TelegramException', $log);
        self::assertStringNotContainsString($secret, $log . $body);
        self::assertStringNotContainsString('DB_HOST', $body);
    }

    public function testBothEntryPointsRejectShortKeyAndMaskDetails(): void
    {
        foreach (['index.php', 'hook.php'] as $file) {
            $key = str_repeat('x', 31);
            [$body, $log] = $this->runEntry($file, [], ['KEY' => $key], 500);
            self::assertStringContainsString('KEY must contain at least 32 bytes', $log);
            self::assertStringNotContainsString($key, $body . $log);
            self::assertSame(['type' => 'error', 'message' => 'Внутрішня помилка сервера.'], json_decode($body, true));
        }
    }

    public function testRealRoutesRequireLoginAndLegacyMailingIsGone(): void
    {
        Settings::saveOnly(['first_start' => 0]);
        $env = ['KEY' => $_ENV['KEY']] + $this->databaseEnv();
        foreach ([
            ['POST', '/purchases/3/refund', 401], ['GET', '/mailings', 401], ['POST', '/mailings', 401],
            ['POST', '/mailings/6/cancel', 401], ['GET', '/stats', 401], ['POST', '/users/mailing', 404],
            ['DELETE', '/mailings', 405], ['GET', '/firststart/2', 403], ['POST', '/firststart', 403],
        ] as [$method, $uri, $status]) {
            [$body] = $this->runEntry('index.php', [
                'REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri, 'HTTP_X_REQUESTED_WITH' => 'Backend',
            ], $env, $status);
            self::assertSame('error', json_decode($body, true)['type']);
        }
    }
}
