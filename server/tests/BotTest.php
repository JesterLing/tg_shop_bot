<?php

namespace Tests;

use AdminPanel\Model\Products;
use AdminPanel\Model\Purchases;
use AdminPanel\Model\Settings;
use AdminPanel\Service\BotFactory;
use GuzzleHttp\Middleware;
use Longman\TelegramBot\Request;
use Tests\Support\DatabaseTestCase;
use Tests\Support\ProductFixture;

final class BotTest extends DatabaseTestCase
{
    public function testWorkerWaitsForTheTokenAndFollowsItsReplacement(): void
    {
        $paths = [];
        $this->telegram->client->getConfig('handler')->push(Middleware::tap(function ($request) use (&$paths) {
            $paths[] = $request->getUri()->getPath();
        }));
        $this->pdo->exec('UPDATE config SET api_key = NULL');
        self::assertFalse(BotFactory::refresh(true));
        foreach (['123:first', '456:second'] as $token) {
            Settings::saveOnly(['api_key' => $token, 'bot_username' => 'test_bot']);
            self::assertTrue(BotFactory::refresh());
            Request::sendMessage(['chat_id' => 42, 'text' => 'x']);
        }
        self::assertSame(['/bot123:first/sendMessage', '/bot456:second/sendMessage'], $paths);
    }

    use ProductFixture;

    private int $updateId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::saveOnly(['api_key' => '123:test', 'bot_username' => 'test_bot']);
    }

    public function testStartRepliesWithGreetingAndKeyboard(): void
    {
        $reply = $this->message('/start');
        self::assertSame(Settings::getAll()['greetings'], $reply['text']);
        self::assertStringContainsString('Каталог', $this->keyboard($reply, 'keyboard')[0][0]['text']);
        self::assertSame('42', $reply['chat_id']);
        self::assertSame(1, $this->pdo->query('SELECT COUNT(*) FROM telegram_update')->fetchColumn());
    }

    public function testCatalogProductAndBack(): void
    {
        $product = $this->productData();
        Products::addNew($product);
        $id = $this->pdo->lastInsertId();

        $menu = $this->keyboard($this->message('/start'), 'keyboard');
        $root = $this->keyboard($this->message($menu[0][0]['text']));
        self::assertStringContainsString('Книги', $root[0][0]['text']);
        $category = $this->keyboard($this->pressButton($root[0][0]['callback_data']));
        self::assertStringContainsString('125 ⭐', $category[0][0]['text']);
        $card = $this->pressButton($category[0][0]['callback_data']);
        self::assertStringContainsString('Тест &amp; приклад', $card['text']);
        self::assertStringContainsString('Опис &lt;товару&gt;', $card['text']);
        self::assertStringContainsString('125 ⭐', $card['text']);
        self::assertStringNotContainsString('private data', $card['text']);
        $buttons = $this->keyboard($card);
        self::assertSame('c=so&id=' . $id . '&qu=1', $buttons[0][0]['callback_data']);
        $back = end($buttons)[0]['callback_data'];
        self::assertSame('c=oc&id=' . $product['category'] . '&np=1', $back);
        self::assertSame($category, $this->keyboard($this->pressButton($back)));
    }

    public function testStaleButtonsCannotOpenHiddenItemsOrInvalidQuantities(): void
    {
        $product = $this->productData();
        Products::addNew($product);
        $id = $this->pdo->lastInsertId();
        $category = $product['category'];
        foreach (['0', '-1', '1.5', '3'] as $quantity) {
            $this->pressButton("c=op&id=$id&qu=$quantity", 'answerCallbackQuery');
        }
        $this->pdo->exec("UPDATE products SET hide = 1 WHERE id = $id");
        $this->pressButton("c=op&id=$id", 'answerCallbackQuery');
        $this->pdo->exec("UPDATE products SET hide = 0 WHERE id = $id");
        $this->pdo->exec("INSERT INTO categories (cname, hide, `order`) VALUES ('Parent', 1, 1)");
        $parent = $this->pdo->lastInsertId();
        $this->pdo->exec("UPDATE categories SET parent_id = $parent WHERE id = $category");
        $this->pressButton("c=oc&id=$category", 'answerCallbackQuery');
        $this->pressButton("c=op&id=$id", 'answerCallbackQuery');
        $this->pressButton("c=mq&id=$id", 'answerCallbackQuery');
        self::assertSame(['answerCallbackQuery'], array_unique(array_column($this->telegram->requests, 'method')));
        self::assertSame(0, $this->pdo->query('SELECT COUNT(*) FROM conversation')->fetchColumn());
    }

    public function testOrderHistoryShowsStarsAndStatusWithoutReleasingContent(): void
    {
        $this->message('/start');
        $this->pressButton('c=hs&np=2', 'answerCallbackQuery');
        $id = Purchases::addNew(42, 99);
        $this->pdo->exec("INSERT INTO purchases (order_id, category, product, quantity, price, content_type, content)
            VALUES ($id, 'Books', 'Product', 1, 99, 'TEXT', 'private key')");
        $history = $this->message('/orders');
        self::assertStringContainsString('Очікує оплати', $history['text']);
        self::assertStringContainsString('99 ⭐', $history['text']);
        self::assertStringNotContainsString('private key', $history['text']);
        $this->pressButton("c=go&id=$id", 'answerCallbackQuery');
        self::assertSame(['sendMessage', 'answerCallbackQuery', 'sendMessage', 'answerCallbackQuery'],
            array_column($this->telegram->requests, 'method'));
    }

    public function testDisabledDigitalCheckoutAndLegacyButtonsCannotChargeOrDeliver(): void
    {
        Settings::saveOnly(['service' => 1]);
        Products::addNew($this->productData());
        $id = $this->pdo->lastInsertId();
        self::assertStringContainsString('тимчасово недоступно', $this->message('/payment')['text']);
        $answer = $this->pressButton('c=so&id=' . $id . '&qu=1', 'answerCallbackQuery');
        self::assertStringContainsString('тимчасово недоступно', $answer['text']);
        $this->pressButton('c=go&id=1', 'answerCallbackQuery');
        $this->pressButton('c=ac&id=' . $id, 'answerCallbackQuery');
        self::assertSame(['sendMessage', 'answerCallbackQuery', 'answerCallbackQuery', 'answerCallbackQuery'],
            array_column($this->telegram->requests, 'method'));
        foreach (['orders', 'payments', 'purchases', 'cart', 'conversation'] as $table) {
            self::assertSame(0, $this->pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn());
        }
        self::assertSame(2, Products::getByID($id)['quantity']);
    }

    private function keyboard(array $params, string $name = 'inline_keyboard'): array
    {
        return json_decode($params['reply_markup'], true, flags: JSON_THROW_ON_ERROR)[$name];
    }

    private function message(string $text): array
    {
        $message = [
            'message_id' => ++$this->updateId,
            'date' => time(),
            'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Тест'],
            'chat' => ['id' => 42, 'type' => 'private'],
            'text' => $text,
        ];
        if (str_starts_with($text, '/')) {
            $message['entities'] = [['type' => 'bot_command', 'offset' => 0, 'length' => strlen($text)]];
        }
        return $this->feed(['message' => $message], 'sendMessage');
    }

    private function pressButton(string $data, string $method = 'editMessageText'): array
    {
        return $this->feed(['callback_query' => [
            'id' => (string) ++$this->updateId,
            'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Тест'],
            'chat_instance' => '777',
            'message' => [
                'message_id' => 100,
                'date' => time(),
                'from' => ['id' => 123, 'is_bot' => true, 'first_name' => 'Bot'],
                'chat' => ['id' => 42, 'type' => 'private'],
                'text' => 'Каталог',
            ],
            'data' => $data,
        ]], $method);
    }

    private function feed(array $update, string $method): array
    {
        $offset = count($this->telegram->requests);
        self::assertTrue($this->telegram->feed(['update_id' => $this->updateId] + $update));
        $requests = array_slice($this->telegram->requests, $offset);
        self::assertNotEmpty($requests);
        self::assertSame($method, $requests[0]['method']);
        return $requests[0]['params'];
    }
}
