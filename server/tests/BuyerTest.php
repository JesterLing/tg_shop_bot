<?php

namespace Tests;

use AdminPanel\Model\Files;
use AdminPanel\Model\Products;
use AdminPanel\Model\Settings;
use AdminPanel\Model\Users;
use AdminPanel\Service\BotText;
use AdminPanel\Service\Orders;
use AdminPanel\Service\OrdersTask;
use Tests\Support\DatabaseTestCase;
use Tests\Support\ProductFixture;

final class BuyerTest extends DatabaseTestCase
{
    use ProductFixture;

    private int $sequence = 100;
    private const PHOTO = [['file_id' => 'photo', 'file_unique_id' => 'unique', 'width' => 4, 'height' => 4]];

    protected function setUp(): void
    {
        parent::setUp();
        Settings::saveOnly(['api_key' => '123:test', 'bot_username' => 'test_bot']);
    }

    private function user(int $id, string $language): array
    {
        return ['id' => $id, 'first_name' => '<Buyer & Co>', 'is_bot' => false, 'language_code' => $language];
    }

    private function feed(array $update): array
    {
        $offset = count($this->telegram->requests);
        self::assertTrue($this->telegram->feed(['update_id' => ++$this->sequence] + $update));
        return array_slice($this->telegram->requests, $offset);
    }

    private function message(string|array $body, int $buyer = 42, string $language = 'en', bool $group = false): array
    {
        if (is_string($body)) {
            $body = ['text' => $body];
            if (str_starts_with($body['text'], '/')) {
                $body['entities'] = [['type' => 'bot_command', 'offset' => 0, 'length' => strlen($body['text'])]];
            }
        }
        return $this->feed(['message' => $body + [
            'message_id' => $this->sequence, 'date' => time(), 'from' => $this->user($buyer, $language),
            'chat' => $group ? ['type' => 'group', 'id' => -100] : ['type' => 'private', 'id' => $buyer],
        ]]);
    }

    private function press(mixed $data, bool $photo = false, int $chat = 42, int $sender = 123): array
    {
        return $this->feed(['callback_query' => [
            'id' => (string) $this->sequence, 'data' => $data, 'from' => $this->user(42, 'en'), 'chat_instance' => '777',
            'message' => [
                'message_id' => $this->sequence, 'date' => time(),
                'from' => ['id' => $sender, 'is_bot' => true, 'first_name' => 'Bot'],
                'chat' => ['id' => $chat, 'type' => 'private'],
            ] + ($photo ? ['photo' => self::PHOTO] : ['text' => 'Catalog']),
        ]]);
    }

    private function reply(int $admin, int $id, bool $group = false, string $text = 'Response'): array
    {
        return $this->message(['text' => $text, 'reply_to_message' => [
            'message_id' => $id, 'date' => time(),
            'from' => ['id' => 123, 'is_bot' => true, 'first_name' => 'Bot'],
            'chat' => ['type' => 'private', 'id' => $admin], 'text' => 'Header',
        ]], $admin, group: $group);
    }

    private function buttons(array $request, string $type = 'inline_keyboard'): array
    {
        return json_decode($request['params']['reply_markup'], true, flags: JSON_THROW_ON_ERROR)[$type];
    }

    public function testLanguageDetectionSwitchAndOldKeyboards(): void
    {
        foreach (['en-US' => 'Profile', 'ru' => 'Профиль', 'uk' => 'Профіль', 'de' => 'Профіль'] as $code => $label) {
            $menu = $this->buttons($this->message('/start', language: $code)[0], 'keyboard');
            self::assertSame($label, $menu[0][1]['text']);
        }
        $languages = $this->buttons($this->message('/language')[0])[0];
        self::assertSame(['Українська', 'English', 'Русский'], array_column($languages, 'text'));
        $result = $this->press($languages[2]['callback_data']);
        self::assertSame('Профиль', $this->buttons($result[0], 'keyboard')[0][1]['text']);
        self::assertSame('ru', $this->pdo->query('SELECT language FROM user_settings WHERE user_id = 42')->fetchColumn());
        self::assertSame('ru', Users::language(42, 'uk'));
        foreach (['Profile', 'Профіль', 'Профиль'] as $label) {
            $text = $this->message($label)[0]['params']['text'];
            self::assertStringContainsString('Покупатель', $text);
            self::assertStringContainsString('&lt;Buyer &amp; Co&gt;', $text);
        }
        foreach (BotText::LANGUAGES as $code) {
            foreach (BotText::MENU as $command => $key) {
                self::assertSame($command, BotText::menuCommand((new BotText($code))->get($key)));
            }
        }
        self::assertStringContainsString('Заказов', $this->message('⬛ Purchase history')[0]['params']['text']);
        self::assertStringContainsString('администратора', $this->message('/admin')[0]['params']['text']);
        self::assertSame('Unknown command.', $this->message('/unknown', 43)[0]['params']['text']);
    }

    public function testPlainTermsCommandAndButton(): void
    {
        self::assertStringContainsString('Terms of sale', $this->message('/terms')[0]['params']['text']);
        $terms = str_repeat('🛒<b>&</b>', 1000);
        Settings::saveOnly(['terms' => $terms]);
        foreach ([$this->message('/terms'), $this->press('c=terms')] as $requests) {
            $parts = [];
            foreach ($requests as $request) {
                if ($request['method'] === 'answerCallbackQuery') continue;
                self::assertSame('sendMessage', $request['method']);
                self::assertArrayNotHasKey('parse_mode', $request['params']);
                self::assertLessThanOrEqual(4096, mb_strlen($request['params']['text']));
                $parts[] = $request['params']['text'];
            }
            self::assertSame($terms, implode('', $parts));
        }
    }

    public function testSupportOneShotPlainTextAndPrivateAdminReply(): void
    {
        $this->pdo->exec('INSERT INTO user (id) VALUES (70),(71); INSERT INTO admins (user_id) VALUES (70),(71)');
        self::assertSame([], $this->message('/support', group: true));
        self::assertStringContainsString('/cancel', $this->message('/paysupport')[0]['params']['text']);
        self::assertSame([], $this->message('group', group: true));
        $requests = $this->message('<i>text</i>');
        self::assertCount(3, $requests);
        self::assertEqualsCanonicalizing(['70', '71'], array_column(array_slice(array_column($requests, 'params'), 0, 2), 'chat_id'));
        foreach (array_slice($requests, 0, 2) as $request) {
            self::assertArrayNotHasKey('parse_mode', $request['params']);
            foreach (['/paysupport', '<Buyer & Co>', '42', '<i>text</i>'] as $fragment) {
                self::assertStringContainsString($fragment, $request['params']['text']);
            }
        }
        self::assertStringContainsString('sent', $requests[2]['params']['text']);
        self::assertSame([], $this->message('unrelated'));
        $links = $this->pdo->query('SELECT admin_chat_id, admin_message_id FROM support_messages')->fetchAll(\PDO::FETCH_KEY_PAIR);
        self::assertCount(2, $links);
        self::assertSame([], $this->reply(72, $links[70]));
        self::assertSame([], $this->reply(71, $links[70]));
        self::assertSame([], $this->reply(70, $links[70], true));
        self::assertSame([], $this->reply(70, 987));
        $copy = $this->reply(70, $links[70])[0];
        self::assertSame('copyMessage', $copy['method']);
        self::assertSame('42', $copy['params']['chat_id']);
        self::assertSame('70', $copy['params']['from_chat_id']);
        self::assertSame('copyMessage', $this->reply(70, $links[70], text: '/terms')[0]['method']);
        $this->pdo->exec('DELETE FROM admins WHERE user_id = 70');
        self::assertSame([], $this->reply(70, $links[70]));
        $this->telegram->queueError(403, 'blocked');
        self::assertStringContainsString('Не вдалося', $this->reply(71, $links[71])[1]['params']['text']);
    }

    public function testBuyerMayUseReplyForSupportMenuAndCommands(): void
    {
        $this->pdo->exec('INSERT INTO user (id) VALUES (70)');
        $this->pdo->exec('INSERT INTO admins (user_id, created_at, updated_at) VALUES (70, NOW(), NOW())');
        $this->message('/support');
        $sent = $this->reply(42, 555, text: 'More details');
        self::assertSame(['70', '42'], array_column(array_column($sent, 'params'), 'chat_id'));
        self::assertStringContainsString('More details', $sent[0]['params']['text']);
        self::assertStringContainsString('Buyer', $this->reply(42, 555, text: 'Profile')[0]['params']['text']);
    }

    public function testMediaSupportAndUnreachableAdmins(): void
    {
        $this->pdo->exec('INSERT INTO user (id) VALUES (70),(71); INSERT INTO admins (user_id) VALUES (70),(71)');
        $file = ['file_id' => 'abc', 'file_unique_id' => 'unique', 'duration' => 3];
        foreach ([['photo' => self::PHOTO], ['voice' => $file], ['document' => $file]] as $media) {
            $this->message('📅 Поддержка');
            $this->telegram->queueError(403, 'blocked');
            $requests = $this->message($media + ['caption' => '<b>caption</b>']);
            self::assertSame(['sendMessage', 'sendMessage', 'copyMessage', 'sendMessage'], array_column($requests, 'method'));
            $copy = $requests[2]['params'];
            self::assertSame('42', $copy['from_chat_id']);
            self::assertSame('<b>caption</b>', $copy['caption']);
            self::assertArrayNotHasKey('parse_mode', $copy);
            self::assertStringContainsString('sent', $requests[3]['params']['text']);
            $id = count($this->telegram->requests) - 1;
            self::assertSame('42', $this->reply((int) $copy['chat_id'], $id)[0]['params']['chat_id']);
            self::assertSame('42', $this->reply((int) $copy['chat_id'], $id - 1)[0]['params']['chat_id']);
        }
        $this->message('/support');
        $this->telegram->queueTimeout();
        $this->telegram->queueError(403, 'blocked');
        $requests = $this->message('test');
        self::assertStringContainsString('Couldn’t reach support', end($requests)['params']['text']);
        self::assertSame(6, $this->pdo->query('SELECT COUNT(*) FROM support_messages')->fetchColumn());
    }

    public function testNoAdminsAndFailedCopyNeverReportSuccess(): void
    {
        $this->message('/support');
        $requests = $this->message('nobody here');
        self::assertCount(1, $requests);
        self::assertStringContainsString('Couldn’t reach support', $requests[0]['params']['text']);
        $this->pdo->exec('INSERT INTO user (id) VALUES (70); INSERT INTO admins (user_id) VALUES (70)');
        $this->message('/support');
        $this->telegram->queue(['ok' => true, 'result' => ['message_id' => 1001]]);
        $this->telegram->queueError(400, 'cannot copy');
        $requests = $this->message(['photo' => self::PHOTO]);
        self::assertSame(['sendMessage', 'copyMessage', 'sendMessage'], array_column($requests, 'method'));
        self::assertStringContainsString('Couldn’t reach support', $requests[2]['params']['text']);
        self::assertSame([], $this->reply(70, 1001));
        self::assertSame(0, $this->pdo->query('SELECT COUNT(*) FROM support_messages')->fetchColumn());
    }

    public function testSupportCancelMenuAndSlidingWindowPerBuyer(): void
    {
        $this->pdo->exec('INSERT INTO user (id) VALUES (70),(71); INSERT INTO admins (user_id) VALUES (70),(71)');
        foreach (['/cancel', '/start', '📝 Каталог', 'Profile', '⬛ История покупок'] as $leave) {
            $this->message('/support');
            self::assertCount(1, $this->message($leave));
            self::assertSame([], $this->message('do not send'));
        }
        for ($i = 0; $i < 5; ++$i) {
            $this->message($i % 2 ? '/paysupport' : '/support');
            self::assertCount(3, $this->message("request $i"));
        }
        $this->message('/support');
        $requests = $this->message('sixth');
        self::assertCount(1, $requests);
        self::assertStringContainsString('5 messages', $requests[0]['params']['text']);
        $this->message('/support', 43);
        self::assertCount(3, $this->message('another buyer', 43));
        $this->pdo->exec("UPDATE conversation SET updated_at = NOW() - INTERVAL 11 MINUTE
            WHERE user_id = 42 AND status = 'stopped' LIMIT 1");
        $this->message('/support');
        self::assertCount(3, $this->message('after expiry'));
    }

    public function testParallelWebhooksConsumeOnlyOneRemainingSupportSlot(): void
    {
        $this->pdo->exec('INSERT INTO user (id) VALUES (70); INSERT INTO admins (user_id) VALUES (70)');
        for ($i = 0; $i < 4; ++$i) {
            $this->message('/support');
            self::assertCount(2, $this->message("request $i"));
        }
        $this->message('/paysupport');
        $children = [];
        foreach ([200, 201] as $update) {
            $process = proc_open([PHP_BINARY, __DIR__ . '/Support/SupportProcess.php', $update],
                [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            $children[] = [$process, $pipes];
        }
        foreach ($children as [, $pipes]) self::assertSame('ready', trim(fgets($pipes[1])));
        foreach ($children as [, $pipes]) fclose($pipes[0]);
        foreach ($children as [$process, $pipes]) {
            $counts[] = trim(stream_get_contents($pipes[1]));
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            self::assertSame(0, proc_close($process), $error);
        }
        self::assertEqualsCanonicalizing(['0', '1'], $counts);
        self::assertSame(5, $this->pdo->query('SELECT COUNT(*) FROM support_messages')->fetchColumn());
        $this->message('/support');
        self::assertStringContainsString('5 messages', $this->message('sixth')[0]['params']['text']);
    }

    public function testPhotoNavigationFallbackAndManualQuantity(): void
    {
        ob_start();
        imagepng(imagecreatetruecolor(4, 4));
        $photo = Files::saveImage(ob_get_clean(), 'test.png');
        $path = dirname(__DIR__, 2) . '/public' . $photo['path'];
        try {
            $product = ['image' => $photo] + $this->productData();
            for ($i = 0; $i < 6; ++$i) Products::addNew($product);
            $id = $this->pdo->lastInsertId();
            $category = $product['category'];
            $list = $this->press("c=oc&id=$category&np=2");
            $open = $this->buttons($list[0])[0][0]['callback_data'];
            $card = $this->press($open);
            self::assertSame(['sendPhoto', 'deleteMessage', 'answerCallbackQuery'], array_column($card, 'method'));
            self::assertSame(file_get_contents($path), $card[0]['params']['photo']);
            self::assertStringContainsString('&lt;товару&gt;', $card[0]['params']['caption']);
            self::assertStringContainsString('Terms of sale', $card[0]['params']['reply_markup']);
            $buttons = $this->buttons($card[0]);
            $back = end($buttons)[0]['callback_data'];
            self::assertSame("c=oc&id=$category&np=2", $back);
            $returned = $this->press($back, true);
            self::assertSame(['sendMessage', 'deleteMessage', 'answerCallbackQuery'], array_column($returned, 'method'));
            self::assertSame($this->buttons($list[0]), $this->buttons($returned[0]));
            $change = $this->press($buttons[1][2]['callback_data'], true);
            self::assertSame(['editMessageCaption', 'answerCallbackQuery'], array_column($change, 'method'));
            self::assertStringContainsString('224 ⭐', $this->buttons($change[0])[0][0]['text']);
            self::assertSame('sendMessage', $this->press($buttons[2][0]['callback_data'], true)[0]['method']);
            self::assertStringContainsString('whole number', $this->message('0')[0]['params']['text']);
            self::assertStringContainsString('stock', $this->message('3')[0]['params']['text']);
            self::assertSame('sendPhoto', $this->message('2')[0]['method']);
            $this->pdo->exec("UPDATE products SET description = REPEAT('&', 255) WHERE id = $id");
            $expanded = $this->press($open)[0]['params'];
            self::assertLessThanOrEqual(1024, mb_strlen($expanded['caption']));
            self::assertStringContainsString(str_repeat('&', 255), $expanded['caption']);
            self::assertArrayNotHasKey('parse_mode', $expanded);
            $this->telegram->queueError(400, 'invalid photo');
            self::assertSame(['sendPhoto', 'editMessageText', 'answerCallbackQuery'], array_column($this->press($open), 'method'));
            unlink($path);
            self::assertSame('editMessageText', $this->press($open)[0]['method']);
            $this->pdo->exec("UPDATE files SET path = '/Upload/../../server/composer.json'");
            self::assertSame('sendMessage', $this->press($open, true)[0]['method']);
        } finally {
            if (is_file($path)) unlink($path);
        }
    }

    public function testQuantityInputRechecksAncestorsAndDoesNotRevealHiddenGoods(): void
    {
        $product = $this->productData();
        Products::addNew($product);
        $id = $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO categories (cname, hide, `order`) VALUES ('Parent', 0, 1)");
        $parent = $this->pdo->lastInsertId();
        $category = $product['category'];
        $this->pdo->exec("UPDATE categories SET parent_id = $parent WHERE id = $category");
        $nested = $this->buttons($this->press("c=oc&id=$parent")[0]);
        $list = $this->buttons($this->press($nested[0][0]['callback_data'])[0]);
        self::assertSame("c=oc&id=$parent&np=1", end($list)[0]['callback_data']);
        $this->press("c=mq&id=$id");
        $this->pdo->exec("UPDATE categories SET hide = 1 WHERE id = $parent");
        self::assertSame('Product unavailable.', $this->message('1')[0]['params']['text']);
        self::assertSame([], $this->message('1'));
        self::assertSame('Product unavailable.', $this->press("c=so&id=$id&qu=1")[0]['params']['text']);
        self::assertSame(0, $this->pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn());
    }

    public function testForeignOrMalformedCallbacksCannotTriggerActions(): void
    {
        Products::addNew($this->productData());
        $id = $this->pdo->lastInsertId();
        foreach (['c[]=op', 'c=op&id[]=1', 'c=oc&np=0', 'c=oc&rp[]=1', 'c=hs&np=99999999999',
            "c=so&id=$id&id=$id&qu=1", "c=op&id=$id&cid[]=", 'c=lang&lang=fr', 'c=lang&lang[]=uk',
            'c=so', 'c=op', 'c=go', 'c=dc', 'c=ac', 'c=tc', null, ['bad'], str_repeat('a', 65)] as $data) {
            self::assertSame(['answerCallbackQuery'], array_column($this->press($data), 'method'));
        }
        foreach (['c=lang&lang=ru', "c=mq&id=$id", "c=so&id=$id&qu=1", 'c=terms', 'c=hs'] as $data) {
            self::assertSame(['answerCallbackQuery'], array_column($this->press($data, chat: 43), 'method'));
            self::assertSame(['answerCallbackQuery'], array_column($this->press($data, sender: 99), 'method'));
        }
        foreach (['orders', 'user_settings', 'conversation', 'cart'] as $table) {
            self::assertSame(0, $this->pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn());
        }
    }

    public function testLocalizedOrdersInvoiceAndWorkerRetry(): void
    {
        Products::addNew($this->productData());
        $id = $this->pdo->lastInsertId();
        $this->press('c=lang&lang=ru');
        self::assertSame('Недостаточно товара.', $this->press("c=so&id=$id&qu=3")[0]['params']['text']);
        try {
            Orders::reserve(42, $id, 3);
            self::fail('Stock validation should fail');
        } catch (\DomainException $error) {
            self::assertSame('Недостатньо товару.', $error->getMessage());
        }
        $this->telegram->queueError(400, 'invalid');
        $failure = $this->press("c=so&id=$id&qu=1");
        self::assertStringContainsString('отправить счёт', $failure[1]['params']['text']);
        $this->press('c=lang&lang=en');
        $invoice = $this->press("c=so&id=$id&qu=2")[0]['params'];
        self::assertStringContainsString('2 pcs.', $invoice['description']);
        $checkout = $this->feed(['pre_checkout_query' => [
            'id' => '1234', 'from' => $this->user(42, 'ru'), 'currency' => 'XTR',
            'invoice_payload' => $invoice['payload'], 'total_amount' => 1,
        ]]);
        self::assertStringContainsString('Invalid invoice', $checkout[0]['params']['error_message']);
        self::assertStringContainsString('Awaiting payment', $this->message('/orders')[0]['params']['text']);
        $this->telegram->queueTimeout();
        Orders::paid(42, $invoice['payload'], 'XTR', 224, 'charge1');
        $this->pdo->exec("UPDATE orders SET next_attempt_at = NOW() WHERE status = 'paid'");
        $this->press('c=lang&lang=ru');
        self::assertTrue((new OrdersTask())->run());
        self::assertSame('Спасибо за покупку!', end($this->telegram->requests)['params']['text']);
        self::assertStringContainsString('Выдано', $this->message('/orders')[0]['params']['text']);
        foreach (['refund_failed' => 'Не удалось вернуть средства', 'refunded' => 'Средства возвращены'] as $status => $label) {
            $this->pdo->exec("UPDATE orders SET status = '$status'");
            $history = $this->message('/orders')[0]['params'];
            self::assertStringContainsString($label, $history['text']);
            self::assertStringNotContainsString('c=go', $history['reply_markup']);
        }
    }
}
