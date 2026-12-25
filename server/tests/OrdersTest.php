<?php

namespace Tests;

use AdminPanel\Endpoints\PurchasesController;
use AdminPanel\Model\Files;
use AdminPanel\Model\Products;
use AdminPanel\Model\Settings;
use AdminPanel\Service\BotFactory;
use AdminPanel\Service\Orders;
use AdminPanel\Service\OrdersTask;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Longman\TelegramBot\Request;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DatabaseTestCase;
use Tests\Support\ProductFixture;

final class OrdersTest extends DatabaseTestCase
{
    use ProductFixture;

    private int $update = 100;
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        Settings::saveOnly(['api_key' => '123:test', 'bot_username' => 'test_bot', 'terms' => 'Умови <1>']);
        $this->pdo->exec('INSERT INTO user (id) VALUES (42),(43),(44),(45)');
        BotFactory::create();
        Request::setLimiter(false);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) unlink($file);
        parent::tearDown();
    }

    private function file(string $value): array
    {
        $path = Files::generateFilename();
        if (!is_dir(Files::PRIVATE_DIR)) mkdir(Files::PRIVATE_DIR, 0700, true);
        $this->files[] = $target = Files::PRIVATE_DIR . '/' . $path;
        file_put_contents($target, $value);
        return ['id' => Files::insertFile('item.txt', strlen($value), $path)];
    }

    private function product(array $changes = []): int
    {
        Products::addNew($changes + $this->productData());
        return (int) $this->pdo->lastInsertId();
    }

    private function order(int $id = 1): array
    {
        return $this->pdo->query("SELECT * FROM orders WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
    }

    private function user(int $id): array
    {
        return ['id' => $id, 'first_name' => 'Buyer', 'is_bot' => false];
    }

    private function press(string $data, int $buyer = 42): array
    {
        $offset = count($this->telegram->requests);
        self::assertTrue($this->telegram->feed(['update_id' => ++$this->update, 'callback_query' => [
            'id' => (string) $this->update, 'data' => $data, 'chat_instance' => '123',
            'from' => $this->user($buyer), 'message' => [
                'message_id' => $this->update, 'date' => time(), 'from' => $this->user(123),
                'chat' => ['id' => $buyer, 'type' => 'private'], 'text' => 'Card',
            ],
        ]]));
        return $this->telegram->requests[$offset];
    }

    private function checkout(array $order, array $changes = []): array
    {
        $this->telegram->feed(['update_id' => ++$this->update, 'pre_checkout_query' => $changes + [
            'id' => (string) $this->update, 'from' => $this->user(42), 'currency' => 'XTR',
            'invoice_payload' => $order['payload'], 'total_amount' => $order['sum'],
        ]]);
        $answer = end($this->telegram->requests);
        self::assertSame('answerPreCheckoutQuery', $answer['method']);
        self::assertSame((string) $this->update, $answer['params']['pre_checkout_query_id']);
        return $answer['params'];
    }

    private function pay(array $order, string $charge = 'charge1', array $changes = [], int $buyer = 42): void
    {
        self::assertTrue($this->telegram->feed(['update_id' => ++$this->update, 'message' => [
            'message_id' => $this->update, 'date' => time(), 'from' => $this->user($buyer),
            'chat' => ['id' => $buyer, 'type' => 'private'],
            'successful_payment' => $changes + [
                'currency' => 'XTR', 'total_amount' => $order['sum'], 'invoice_payload' => $order['payload'],
                'telegram_payment_charge_id' => $charge, 'provider_payment_charge_id' => '',
            ],
        ]]));
    }

    private function retry(): void
    {
        $this->pdo->exec("UPDATE orders SET next_attempt_at = NOW() WHERE status = 'paid'");
        self::assertTrue((new OrdersTask())->run());
    }

    public static function types(): array
    {
        return [
            ['TEXT', 'ключ <і> &', null, 'ключ <і> &', 'ключ <і> &'],
            ['TEXT_LINES', "a\r\nb\r\nc\r\n", null, "a\r\nb", 'c'],
            ['TEXT_SEPARATED', 'a---b---c', '---', 'a---b', 'c'],
            ['FILE', '', null, 'my file', null],
        ];
    }

    #[DataProvider('types')]
    public function testPurchase(string $type, string $content, ?string $divider, string $expected, ?string $remaining): void
    {
        $file = $type === 'FILE';
        $id = $this->product(['content_type' => $type, 'divider' => $divider, 'quantity' => 3,
            'content' => $file ? [$this->file('my file')] : $content]);
        $stale = Products::getByID($id);
        $card = $this->press("c=op&id=$id&qu=2")['params'];
        $buttons = json_decode($card['reply_markup'], true)['inline_keyboard'];
        self::assertStringContainsString('224 ⭐', $buttons[0][0]['text']);
        self::assertSame('Умови <1>', $this->press($buttons[0][1]['callback_data'])['params']['text']);
        $invoice = $this->press("c=so&id=$id&qu=2&price=1");
        $order = $this->order();
        self::assertSame('pending', $order['status']);
        self::assertEqualsWithDelta(900, strtotime($order['reserved_until']) - strtotime($order['created_at']), 1);
        self::assertSame('sendInvoice', $invoice['method']);
        $params = $invoice['params'];
        self::assertSame('42', $params['chat_id']);
        self::assertSame('', $params['provider_token']);
        self::assertSame('XTR', $params['currency']);
        self::assertSame($order['payload'], $params['payload']);
        self::assertSame([['label' => 'Тест & приклад', 'amount' => 224]], json_decode($params['prices'], true));
        self::assertSame(224, $order['sum']);
        self::assertFalse(Products::editByID($stale));
        $saved = Products::getByID($id);
        self::assertSame(2, $saved['version']);
        self::assertSame(1, $saved['quantity']);
        if (!$file) self::assertSame($remaining, $saved['content']);
        self::assertSame('1', $this->checkout($order)['ok']);
        self::assertSame(600, strtotime($this->order()['reserved_until']) - strtotime($order['reserved_until']));
        self::assertSame(0, $this->pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
        self::assertSame('answerCallbackQuery', $this->press('c=go&id=1')['method']);
        $this->telegram->requests = [];
        $this->pay($order);
        self::assertSame('delivered', $this->order()['status']);
        self::assertSame(1, $this->order()['delivery_attempts']);
        $requests = $this->telegram->requests;
        self::assertSame($file ? 'sendDocument' : 'sendMessage', $requests[0]['method']);
        self::assertSame($expected, $requests[0]['params'][$file ? 'document' : 'text']);
        self::assertSame('42', $requests[0]['params']['chat_id']);
        self::assertSame(Settings::getAll()['success_order'], $requests[1]['params']['text']);
        $this->pay($order);
        self::assertSame($requests, $this->telegram->requests);
        self::assertFalse((new OrdersTask())->run());
        self::assertSame([224], $this->pdo->query('SELECT amount FROM payments')->fetchAll(PDO::FETCH_COLUMN));
        self::assertSame('0', $this->checkout($order)['ok']);
        self::assertSame('answerCallbackQuery', $this->press('c=go&id=1', 43)['method']);
        $history = $this->press('c=hs')['params'];
        self::assertStringContainsString('Тест &amp; приклад', $history['text']);
        self::assertStringContainsString('c=go&id=1', $history['reply_markup']);
        self::assertSame($expected, $this->press('c=go&id=1')['params'][$file ? 'document' : 'text']);
    }

    public function testRejectHiddenInvalidAndExcessPendingOrders(): void
    {
        $id = $this->product(['content_type' => 'TEXT_LINES', 'content' => "one\n\n two\n"]);
        $this->pdo->exec('UPDATE products SET quantity = 100');
        foreach (['', '&qu=0', '&qu=-1', '&qu=3', '&qu=1.2', '&qu[]=1', '&qu=4294967296'] as $param) {
            self::assertSame('answerCallbackQuery', $this->press("c=so&id=$id$param")['method']);
        }
        $this->pdo->exec('UPDATE products SET hide = 1');
        self::assertSame('answerCallbackQuery', $this->press("c=so&id=$id&qu=1")['method']);
        $this->pdo->exec("UPDATE products SET hide = 0;
            INSERT INTO categories VALUES (2, 'parent', 1, 1, NULL);
            UPDATE categories SET parent_id = 2 WHERE id = 1");
        self::assertSame('answerCallbackQuery', $this->press("c=so&id=$id&qu=1")['method']);
        self::assertSame(0, $this->pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn());
        $id = $this->product(['quantity' => null, 'dis_percent' => 100]);
        for ($n = 1; $n <= 3; $n++) {
            self::assertSame(5, Orders::reserve(42, $id, 5)['sum']);
        }
        self::assertNull(Products::getByID($id)['quantity']);
        self::assertSame('answerCallbackQuery', $this->press("c=so&id=$id&qu=1")['method']);
        self::assertSame(3, $this->pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn());
        self::assertSame(125, Orders::reserve(43, $id, 1)['sum']);
    }

    public function testCheckoutDenialsAndLockedRowFailClosed(): void
    {
        $order = Orders::reserve(42, $this->product(), 1);
        foreach ([['currency' => 'USD'], ['total_amount' => 1], ['invoice_payload' => strtoupper($order['payload']) . ' '],
            ['invoice_payload' => str_repeat('0', 32)]] as $bad) {
            self::assertSame('0', $this->checkout($order, $bad)['ok']);
            $this->pay($order, changes: $bad);
        }
        self::assertSame('0', $this->checkout($order, ['from' => $this->user(43)])['ok']);
        $this->pay($order, buyer: 43);
        self::assertSame('pending', $this->order()['status']);
        self::assertSame(0, $this->pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
        $other = $this->connection();
        $other->beginTransaction();
        $other->query('SELECT id FROM orders FOR UPDATE')->fetchAll();
        $reply = $this->checkout($order);
        $other->rollBack();
        self::assertSame('0', $reply['ok']);
        self::assertNotEmpty($reply['error_message']);
        self::assertSame($order['reserved_until'], $this->order()['reserved_until']);
    }

    private function connection(): PDO
    {
        return new PDO('mysql:host=' . $_ENV['DB_HOST'] . ';port=' . $_ENV['DB_PORT'] . ';dbname=' . $_ENV['DB_DATABASE'],
            $_ENV['DB_USERNAME'], $_ENV['DB_PASSWORD']);
    }

    public function testExpiryAndInvoiceFailureRestoreExactlyOnceAndLatePaymentReacquires(): void
    {
        $id = $this->product(['content_type' => 'TEXT_SEPARATED', 'content' => 'a---b---c', 'divider' => '---']);
        $this->telegram->queueTimeout();
        $this->press("c=so&id=$id&qu=2");
        self::assertSame('expired', $this->order()['status']);
        self::assertSame('a---b---c', Products::getByID($id)['content']);
        $order = Orders::reserve(42, $id, 2);
        $changed = Products::getByID($id);
        $changed['divider'] = '|';
        self::assertFalse(Products::editByID($changed));
        $this->pdo->exec('UPDATE orders SET reserved_until = NOW()');
        self::assertSame('0', $this->checkout($order)['ok']);
        self::assertTrue((new OrdersTask())->run());
        self::assertFalse((new OrdersTask())->run());
        self::assertSame('0', $this->checkout($order)['ok']);
        self::assertSame(5, Products::getByID($id)['version']);
        self::assertSame('a---b---c', Products::getByID($id)['content']);
        Orders::reserve(43, $id, 1);
        $this->telegram->requests = [];
        $this->pay($order);
        self::assertSame('b---c', $this->telegram->requests[0]['params']['text']);
        self::assertSame('delivered', $this->order(2)['status']);
        self::assertSame('', Products::getByID($id)['content']);
        $this->pay($order, 'another');
        self::assertSame('refunded', $this->order(4)['status']);
        self::assertSame('delivered', $this->order(2)['status']);
        self::assertSame(2, $this->pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
    }

    public function testLateChargeWithoutStockNeverDeliversAndRefundCanRetry(): void
    {
        $id = $this->product(['content_type' => 'TEXT_LINES', 'content' => 'last']);
        $order = Orders::reserve(42, $id, 1);
        $this->pdo->exec('UPDATE orders SET reserved_until = NOW()');
        self::assertTrue(Orders::expire(1));
        Orders::reserve(43, $id, 1);
        $this->telegram->queueTimeout();
        $this->pay($order);
        self::assertSame('refund_failed', $this->order()['status']);
        self::assertSame(['refundStarPayment'], array_column($this->telegram->requests, 'method'));
        self::assertSame(['user_id' => '42', 'telegram_payment_charge_id' => 'charge1'],
            $this->telegram->requests[0]['params']);
        $this->telegram->queueError(400, 'Bad Request: CHARGE_ALREADY_REFUNDED');
        Orders::refund(1, 'Retry');
        self::assertSame('refunded', $this->order()['status']);
        self::assertSame(0, Products::getByID($id)['quantity']);
        self::assertNotNull($this->pdo->query('SELECT refunded_at FROM payments')->fetchColumn());
    }

    public function testPaymentWithoutAnOrderIsReportedToAdministrators(): void
    {
        $this->pdo->exec('INSERT INTO admins (user_id, created_at, updated_at) VALUES (43, NOW(), NOW())');
        $log = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        try {
            $this->pay(['sum' => 50, 'payload' => str_repeat('a', 32)], 'lost-charge');
        } finally {
            ini_set('error_log', $log);
        }
        self::assertSame(['43'], array_column(array_column($this->telegram->requests, 'params'), 'chat_id'));
        self::assertStringContainsString('lost-charge', $this->telegram->requests[0]['params']['text']);
    }

    public function testManualRefundAndReplayExclusion(): void
    {
        $id = $this->product();
        $order = Orders::reserve(42, $id, 1);
        $request = (new ServerRequest('POST', '/purchases/1/refund'))->withQueryParams(['id' => '1']);
        $controller = new PurchasesController();
        self::assertSame(409, $controller->refund($request, new Response())->getStatusCode());
        $this->pay($order);
        $this->telegram->requests = [];
        $response = $controller->refund($request, new Response());
        self::assertSame('success', json_decode((string) $response->getBody(), true)['type']);
        self::assertSame('refunded', $this->order()['status']);
        $response = $controller->refund($request, new Response());
        self::assertSame(409, $response->getStatusCode());
        self::assertSame('error', json_decode((string) $response->getBody(), true)['type']);
        self::assertSame(['refundStarPayment'], array_column($this->telegram->requests, 'method'));
        self::assertSame(1, Products::getByID($id)['quantity']);
        self::assertSame('answerCallbackQuery', $this->press('c=go&id=1')['method']);
    }

    public function testManualRefundAfterRejectionCancelsRetries(): void
    {
        $id = $this->product();
        $this->telegram->queueError(403, 'blocked');
        $this->pay(Orders::reserve(42, $id, 1));
        Orders::refund(1, 'Manual');
        self::assertSame(2, Products::getByID($id)['quantity']);
        self::assertSame('refunded', $this->order()['status']);
        self::assertFalse((new OrdersTask())->run());
    }

    public static function failures(): array
    {
        return [['reject', 2], ['timeout', 1], ['server', 1]];
    }

    #[DataProvider('failures')]
    public function testFinalFailureAndRestockPolicy(string $mode, int $quantity): void
    {
        $id = $this->product(['content_type' => 'TEXT_LINES', 'content' => "first\nsecond"]);
        $order = Orders::reserve(42, $id, 1);
        $this->telegram->queueError(403, 'blocked');
        $this->pay($order);
        self::assertSame('paid', $this->order()['status']);
        self::assertFalse((new OrdersTask())->run());
        self::assertFalse(Orders::view(1, 42));
        if ($mode === 'timeout') $this->telegram->queueTimeout();
        else $this->telegram->queueError($mode === 'server' ? 500 : 400, 'failed');
        $this->retry();
        $this->telegram->queueError(400, 'rejected');
        $this->retry();
        self::assertSame('refunded', $this->order()['status']);
        self::assertSame(3, $this->order()['delivery_attempts']);
        self::assertFalse((new OrdersTask())->run());
        self::assertSame(['sendMessage', 'sendMessage', 'sendMessage', 'refundStarPayment'],
            array_column($this->telegram->requests, 'method'));
        self::assertSame($quantity, Products::getByID($id)['quantity']);
        self::assertSame($quantity === 2 ? "first\nsecond" : 'second', Products::getByID($id)['content']);
    }

    public function testPartProgressSurvivesRetryAndDoesNotRestock(): void
    {
        $id = $this->product(['content_type' => 'FILE', 'content' => [$this->file('part1'), $this->file('part2')]]);
        $this->telegram->queue(['ok' => true, 'result' => ['message_id' => 1]]);
        $this->telegram->queueError(400, 'failed');
        $this->pay(Orders::reserve(42, $id, 1));
        for ($i = 0; $i < 2; $i++) {
            $this->telegram->queueError(400, 'failed');
            $this->retry();
        }
        self::assertSame(['part1', 'part2', 'part2', 'part2'],
            array_column(array_column($this->telegram->requests, 'params'), 'document'));
        self::assertSame('refunded', $this->order()['status']);
        self::assertSame(1, Products::getByID($id)['quantity']);
    }

    public function testLongTextAsDocumentAndRetryRecovery(): void
    {
        $content = str_repeat('я', 4097);
        $order = Orders::reserve(42, $this->product(['content' => $content]), 1);
        $this->telegram->queueTimeout();
        $this->pay($order);
        $this->retry();
        self::assertSame('delivered', $this->order()['status']);
        self::assertSame('sendDocument', $this->telegram->requests[1]['method']);
        self::assertSame($content, $this->telegram->requests[1]['params']['document']);
        self::assertSame('покупка.txt', $this->telegram->filenames[1]);
    }

    public function testTextAtMessageLimitAndRepeatedCharges(): void
    {
        $content = str_repeat('і', 4096);
        $id = $this->product(['content_type' => 'TEXT_LINES', 'content' => "$content\nnext"]);
        $order = Orders::reserve(42, $id, 1);
        $this->pay($order);
        $this->pay($order, 'charge2');
        $this->pay($order, 'charge2');
        self::assertSame('sendMessage', $this->telegram->requests[0]['method']);
        self::assertSame($content, $this->telegram->requests[0]['params']['text']);
        self::assertSame('next', $this->telegram->requests[2]['params']['text']);
        self::assertSame('delivered', $this->order()['status']);
        self::assertSame('delivered', $this->order(2)['status']);
        self::assertSame(0, Products::getByID($id)['quantity']);
        self::assertCount(4, $this->telegram->requests);
    }

    public function testInvalidFileCannotEscapeStorageOrBeRestocked(): void
    {
        $file = Files::insertFile('invalid.txt', 1, '../../composer.json');
        $id = $this->product(['content_type' => 'FILE', 'content' => [['id' => $file]]]);
        $this->pay(Orders::reserve(42, $id, 1));
        $this->retry();
        $this->retry();
        self::assertSame(['refundStarPayment'], array_column($this->telegram->requests, 'method'));
        self::assertSame('refunded', $this->order()['status']);
        self::assertSame(1, Products::getByID($id)['quantity']);
    }

    public function testInvoiceRejectionAndPriceOverflowLeaveNoHolds(): void
    {
        $id = $this->product(['price' => 4294967295, 'quantity' => 3, 'discount' => null]);
        self::assertSame('answerCallbackQuery', $this->press("c=so&id=$id&qu=2")['method']);
        self::assertSame(1, Products::getByID($id)['version']);
        $this->telegram->queueError(400, 'invalid invoice');
        self::assertSame('sendInvoice', $this->press("c=so&id=$id&qu=1")['method']);
        self::assertSame('expired', $this->order()['status']);
        self::assertSame(3, Products::getByID($id)['quantity']);
        self::assertFalse(Orders::expire(1));
    }

    public function testNotificationFailuresAndThresholdCrossing(): void
    {
        $this->pdo->exec('INSERT INTO admins (user_id) VALUES (44),(45)');
        $id = $this->product(['quantity' => 3]);
        $first = Orders::reserve(42, $id, 1);
        $second = Orders::reserve(42, $id, 1);
        $this->telegram->queue(['ok' => true, 'result' => ['message_id' => 1]]);
        $this->telegram->queueTimeout();
        $this->telegram->queueTimeout();
        $this->pay($first);
        $this->pay($second, 'second');
        self::assertSame('delivered', $this->order()['status']);
        self::assertSame('delivered', $this->order(2)['status']);
        foreach ([44, 45] as $admin) {
            $messages = array_filter(array_column($this->telegram->requests, 'params'), fn ($p) => $p['chat_id'] == $admin);
            self::assertCount(3, $messages);
            self::assertCount(1, array_filter($messages, fn ($p) => str_contains($p['text'], 'Малий залишок')));
        }
    }

    public function testFiveMinuteDeadlineAndFailedRefundNotifications(): void
    {
        $order = Orders::reserve(42, $this->product(), 1);
        $this->telegram->queueError(400, 'failed');
        $this->pay($order);
        $this->pdo->exec("INSERT INTO admins (user_id) VALUES (44);
            UPDATE orders SET paid_at = NOW() - INTERVAL 5 MINUTE");
        $this->telegram->queueError(400, 'declined');
        $this->retry();
        self::assertSame('refund_failed', $this->order()['status']);
        self::assertSame(1, $this->order()['delivery_attempts']);
        self::assertSame(['sendMessage', 'refundStarPayment', 'sendMessage', 'sendMessage'],
            array_column($this->telegram->requests, 'method'));
        self::assertStringContainsString('повернути', $this->telegram->requests[2]['params']['text']);
        self::assertStringContainsString('видати', $this->telegram->requests[3]['params']['text']);
        Orders::refund(1, 'Retry');
        self::assertSame('refunded', $this->order()['status']);
        self::assertSame(2, Products::getByID(1)['quantity']);
    }

    public function testExclusiveClaimAndInterruptedRefund(): void
    {
        $order = Orders::reserve(42, $this->product(), 1);
        $other = $this->connection();
        $key = 'order:1:' . substr($_ENV['DB_DATABASE'], 0, 40);
        self::assertSame(1, $other->query("SELECT GET_LOCK('$key', 0)")->fetchColumn());
        $this->pay($order);
        self::assertSame('paid', $this->order()['status']);
        self::assertFalse((new OrdersTask())->run());
        self::assertSame([], $this->telegram->requests);
        $other->query("SELECT RELEASE_LOCK('$key')")->fetchColumn();
        self::assertTrue((new OrdersTask())->run());
        self::assertSame('delivered', $this->order()['status']);
        $this->pdo->exec("UPDATE payments SET status = 3, additionally = JSON_OBJECT('refund','Retry')");
        self::assertFalse(Orders::view(1, 42));
        self::assertTrue((new OrdersTask())->run());
        self::assertSame('refunded', $this->order()['status']);
        self::assertFalse((new OrdersTask())->run());
    }

    public function testWorkerReconnectsAfterLosingItsSession(): void
    {
        $id = $this->product();
        foreach ([42, 43] as $buyer) {
            $this->telegram->queueError(400, 'rejected');
            $this->pay(Orders::reserve($buyer, $id, 1), "charge$buyer", buyer: $buyer);
        }
        $this->pdo->exec('UPDATE orders SET next_attempt_at = NOW()');
        $child = proc_open([PHP_BINARY, __DIR__ . '/Support/WorkerProcess.php'],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        self::assertIsResource($child);
        fclose($pipes[0]);
        $deadline = microtime(true) + 15;
        do {
            usleep(100000);
            $status = proc_get_status($child);
        } while ($status['running'] && microtime(true) < $deadline);
        if ($status['running']) proc_terminate($child);
        $connections = explode("\n", trim(stream_get_contents($pipes[1])));
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($child);
        self::assertSame(0, $status['exitcode'], $errors);
        self::assertCount(4, $connections);
        self::assertNotSame($connections[1], $connections[2]);
        self::assertSame('delivered', $this->order()['status']);
        self::assertSame('delivered', $this->order(2)['status']);
    }

    public function testParallelBuyersCompeteForOneKey(): void
    {
        $id = $this->product(['content_type' => 'TEXT_LINES', 'content' => 'one']);
        $children = [];
        foreach ([42, 43] as $buyer) {
            $process = proc_open([PHP_BINARY, __DIR__ . '/Support/ReserveProcess.php', $buyer, $id],
                [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            $children[] = [$process, $pipes];
        }
        foreach ($children as [, $pipes]) self::assertSame('ready', trim(fgets($pipes[1])));
        foreach ($children as [, $pipes]) fclose($pipes[0]);
        foreach ($children as [$process, $pipes]) {
            $results[] = trim(stream_get_contents($pipes[1]));
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            self::assertSame(0, proc_close($process), $error);
        }
        self::assertEqualsCanonicalizing(['reserved', 'unavailable'], $results);
        self::assertSame(['one'], $this->pdo->query('SELECT content FROM purchases')->fetchAll(PDO::FETCH_COLUMN));
        self::assertSame(1, $this->pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn());
        self::assertSame('', Products::getByID($id)['content']);
    }
}
