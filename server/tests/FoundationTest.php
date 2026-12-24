<?php

namespace Tests;

use AdminPanel\Model\Purchases;
use AdminPanel\Model\Settings;
use AdminPanel\Service\BotFactory;
use Longman\TelegramBot\Exception\TelegramException;
use Longman\TelegramBot\Request;
use PDO;
use PDOException;
use ReflectionClass;
use Tests\Support\DatabaseTestCase;

final class FoundationTest extends DatabaseTestCase
{
    public function testSchemaAndDefaults(): void
    {
        $tables = $this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        foreach (['user', 'telegram_update', 'orders', 'payments', 'products', 'purchases', 'config',
                  'user_settings', 'mailings', 'mailing_recipients', 'support_messages'] as $table) {
            self::assertContains($table, $tables);
        }
        $config = Settings::getAll();
        self::assertSame(1, $config['type']);
        self::assertSame(3, $config['low_stock_threshold']);
        self::assertNull($config['terms']);
        self::assertSame('UTC', date_default_timezone_get());
        self::assertSame('+00:00', $this->pdo->query('SELECT @@session.time_zone')->fetchColumn());
    }

    public function testPrimaryKeysAndUniqueCharge(): void
    {
        $this->pdo->exec('INSERT INTO user (id) VALUES (42)');
        $id = Purchases::addNew(42, 27);
        self::assertSame($id + 1, Purchases::addNew(42, 27));
        $order = $this->pdo->query('SELECT * FROM orders ORDER BY id')->fetch(PDO::FETCH_ASSOC);
        self::assertSame('pending', $order['status']);
        self::assertSame(27, $order['sum']);
        self::assertSame(0, $order['delivery_attempts']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $order['payload']);

        $payment = $this->pdo->prepare('INSERT INTO payments (user_id, order_id, amount, telegram_payment_charge_id) VALUES (42, ?, 27, ?)');
        $payment->execute([$id, 'charge-1']);
        $this->expectException(PDOException::class);
        $this->expectExceptionCode(23000);
        $payment->execute([$id + 1, 'charge-1']);
    }

    public function testEveryApplicationClassAutoloadsFromItsOwnFile(): void
    {
        $root = dirname(__DIR__);
        $files = array_merge(glob($root . '/AdminPanel/*/*.php'), glob($root . '/BotCommands/*.php'));
        self::assertNotEmpty($files);
        foreach ($files as $file) {
            self::assertSame(1, preg_match('/^namespace (.+);$/m', str_replace("\r", '', file_get_contents($file)), $namespace), $file);
            $class = $namespace[1] . '\\' . basename($file, '.php');
            self::assertTrue(class_exists($class) || interface_exists($class) || trait_exists($class), $class);
            self::assertSame(realpath($file), (new ReflectionClass($class))->getFileName());
        }
    }

    public function testFakeRecordsSuccessApiErrorAndTimeout(): void
    {
        Settings::saveOnly(['api_key' => '123:test', 'bot_username' => 'test_bot']);
        $this->telegram->queue(['ok' => true, 'result' => ['message_id' => 123]]);
        $this->telegram->queueError(429, 'Too Many Requests', ['retry_after' => 3]);
        $this->telegram->queueTimeout();
        BotFactory::create();
        Request::setLimiter(false);
        $data = ['chat_id' => 42, 'text' => 'message'];
        self::assertSame(123, Request::sendMessage($data)->getResult()->getMessageId());
        $error = Request::sendMessage($data);
        self::assertFalse($error->isOk());
        self::assertSame(429, $error->getErrorCode());
        self::assertSame(3, $error->getParameters()['retry_after']);
        try {
            Request::sendMessage($data);
            self::fail('Expected a Telegram transport error');
        } catch (TelegramException $e) {
            self::assertStringContainsString('invalid response', $e->getMessage());
        }
        self::assertSame(['sendMessage', 'sendMessage', 'sendMessage'], array_column($this->telegram->requests, 'method'));
        self::assertSame('message', $this->telegram->requests[2]['params']['text']);
    }

    public function testFakeRecordsMultipartUploads(): void
    {
        Settings::saveOnly(['api_key' => '123:test', 'bot_username' => 'test_bot']);
        BotFactory::create();
        Request::setLimiter(false);
        $file = fopen('php://memory', 'w+b');
        fwrite($file, "first\nsecond");
        rewind($file);
        $result = Request::sendDocument(['chat_id' => 42, 'document' => $file, 'caption' => 'Вміст']);
        self::assertTrue($result->isOk());
        $request = $this->telegram->requests[0];
        self::assertSame('sendDocument', $request['method']);
        self::assertSame('42', $request['params']['chat_id']);
        self::assertSame('Вміст', $request['params']['caption']);
        self::assertSame("first\nsecond", $request['params']['document']);
    }
}
