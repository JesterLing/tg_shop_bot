<?php

namespace Tests;

use AdminPanel\Endpoints\AuthController;
use AdminPanel\Endpoints\FilesController;
use AdminPanel\Endpoints\FirstStartController;
use AdminPanel\Endpoints\GoodsController;
use AdminPanel\Endpoints\PurchasesController;
use AdminPanel\Endpoints\SettingsController;
use AdminPanel\Middleware\AuthMiddleware;
use AdminPanel\Middleware\RequestHandlerMiddleware;
use AdminPanel\Middleware\RouteMiddleware;
use AdminPanel\Model\Admins;
use AdminPanel\Model\Files;
use AdminPanel\Model\Products;
use AdminPanel\Model\Purchases;
use AdminPanel\Model\Settings;
use AdminPanel\Model\Users;
use FastRoute\RouteCollector;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\UploadedFile;
use GuzzleHttp\Psr7\Utils;
use mindplay\middleman\Dispatcher;
use Tests\Support\DatabaseTestCase;
use Tests\Support\ProductFixture;

final class PanelTest extends DatabaseTestCase
{
    use ProductFixture;

    public function testProductFileIsPrivateAndDoesNotKeepItsExtension(): void
    {
        $file = new UploadedFile(Utils::streamFor('test file'), 9, UPLOAD_ERR_OK, 'data.php');
        $request = (new ServerRequest('POST', '/files/upload'))->withUploadedFiles(['files' => [$file]]);
        $response = (new FilesController())->upload($request, new Response());
        $upload = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR)['update'][0];
        $stored = Files::getFileByID($upload['id']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $stored['path']);
        $path = Files::PRIVATE_DIR . '/' . $stored['path'];
        try {
            self::assertNull($upload['path']);
            self::assertSame('test file', file_get_contents($path));
        } finally {
            if (is_file($path)) unlink($path);
        }
    }

    public function testNonImageCannotBePublishedAsPhoto(): void
    {
        $file = new UploadedFile(Utils::streamFor('test file'), 9, UPLOAD_ERR_OK, 'photo.jpg', 'image/jpeg');
        $request = (new ServerRequest('POST', '/files/upload'))
            ->withParsedBody(['kind' => 'image'])
            ->withUploadedFiles(['files' => [$file]]);
        $this->expectException(\InvalidArgumentException::class);
        (new FilesController())->upload($request, new Response());
    }

    public function testSetupAndSettingsKeepDigitalModeAndToken(): void
    {
        $request = new ServerRequest('POST', '/firststart', [], json_encode([
            'step' => 1, 'api_key' => '123:test', 'bot_username' => 'test_bot',
        ]));
        $previous = $_ENV['SETUP_CODE'] ?? null;
        $_ENV['SETUP_CODE'] = 'test-code';
        try {
            (new FirstStartController())->setState($request->withHeader('X-Setup-Code', 'test-code'), new Response());
        } finally {
            if ($previous === null) unset($_ENV['SETUP_CODE']);
            else $_ENV['SETUP_CODE'] = $previous;
        }
        self::assertSame('setWebhook', $this->telegram->requests[0]['method']);
        self::assertSame(array_fill(0, 4, 'setMyCommands'), array_column(array_slice($this->telegram->requests, 1, 4), 'method'));
        self::assertSame([null, 'uk', 'en', 'ru'], array_map(
            fn ($request) => $request['params']['language_code'] ?? null, array_slice($this->telegram->requests, 1, 4)));
        self::assertSame(hash_hmac('sha256', 'telegram-webhook', $_ENV['KEY']), $this->telegram->requests[0]['params']['secret_token']);

        $controller = new SettingsController();
        $params = ['type' => 0, 'service' => true, 'terms' => 'Умови', 'low_stock_threshold' => 8];
        $controller->save(new ServerRequest('POST', '/settings', [], json_encode($params)), new Response());
        $response = $controller->get(new ServerRequest('GET', '/settings'), new Response());
        $settings = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(1, $settings['type']);
        self::assertSame(1, $settings['service']);
        self::assertSame(8, $settings['low_stock_threshold']);
        self::assertSame('Умови', $settings['terms']);
        self::assertTrue($settings['api_key_set']);
        self::assertArrayNotHasKey('api_key', $settings);
        self::assertSame('123:test', Settings::getAll()['api_key']);
    }

    public function testOrderStatusIsNotReplacedByPaymentStatus(): void
    {
        $this->pdo->exec('INSERT INTO user (id) VALUES (42)');
        $id = Purchases::addNew(42, 99);
        $this->pdo->exec("UPDATE orders SET status = 'delivered' WHERE id = $id");
        $this->pdo->exec("INSERT INTO payments (user_id, order_id, amount, status) VALUES (42, $id, 99, 2)");
        $controller = new PurchasesController();
        $response = $controller->get(new ServerRequest('GET', '/purchases'), new Response());
        $order = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR)[0];
        self::assertSame('delivered', $order['status']);
        self::assertSame(99, $order['sum']);
        self::assertSame('Telegram Stars', $order['payment']['service']);
        self::assertSame(2, $order['payment']['status']);
        self::assertSame(1, Users::getByID(42)['orders']);
        self::assertSame(42, Users::getAll()[0]['id']);
    }

    public function testAuthenticatedGoodsRequestAndStaleEdit(): void
    {
        $this->pdo->exec('INSERT INTO user (id) VALUES (42)');
        Admins::addNew(42);
        Admins::editByID(42, 'test-secret', gmdate('Y-m-d H:i:s', time() + 300));
        $request = new ServerRequest('POST', '/auth', [], '{"secret":"test-secret"}');
        $previous = $_SERVER['SERVER_NAME'] ?? null;
        $_SERVER['SERVER_NAME'] = 'shop.invalid';
        try {
            $auth = (new AuthController())->auth($request, new Response());
        } finally {
            if ($previous === null) unset($_SERVER['SERVER_NAME']);
            else $_SERVER['SERVER_NAME'] = $previous;
        }
        $cookie = $auth->getHeaderLine('Set-Cookie');
        self::assertStringContainsString('HttpOnly', $cookie);
        self::assertStringContainsString('Secure', $cookie);
        self::assertStringContainsString('SameSite=Strict', $cookie);
        preg_match('/jwt=([^;]+)/', $cookie, $match);

        Products::addNew($this->productData());
        $id = $this->pdo->lastInsertId();
        $factory = new HttpFactory();
        $routes = new RouteCollector(new \FastRoute\RouteParser\Std(), new \FastRoute\DataGenerator\GroupCountBased());
        $routes->get('/goods/{id:\d+}', [GoodsController::class, 'getProduct']);
        $routes->put('/goods', [GoodsController::class, 'edit']);
        $dispatcher = new Dispatcher([
            new RouteMiddleware($routes),
            new AuthMiddleware(),
            new RequestHandlerMiddleware($factory),
        ]);
        $request = (new ServerRequest('GET', '/goods/' . $id))->withCookieParams(['jwt' => $match[1]]);
        $response = $dispatcher->handle($request);
        self::assertSame(200, $response->getStatusCode());
        $product = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(125, $product['price']);
        $product['price'] = 101;
        $edit = fn () => (new ServerRequest('PUT', '/goods', ['Content-Type' => 'application/json'], json_encode($product)))->withCookieParams(['jwt' => $match[1]]);
        self::assertSame(200, $dispatcher->handle($edit())->getStatusCode());
        self::assertSame(409, $dispatcher->handle($edit())->getStatusCode());
        self::assertSame(101, Products::getByID($id)['price']);
    }
}
