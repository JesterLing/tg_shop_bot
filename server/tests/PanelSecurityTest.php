<?php

namespace Tests;

use AdminPanel\Endpoints\AuthController;
use AdminPanel\Endpoints\DashboardController;
use AdminPanel\Endpoints\FirstStartController;
use AdminPanel\Endpoints\SettingsController;
use AdminPanel\Middleware\AuthMiddleware;
use AdminPanel\Middleware\FirstStartMiddleware;
use AdminPanel\Middleware\OverrideHandlerMiddleware;
use AdminPanel\Middleware\RequestHandlerMiddleware;
use AdminPanel\Middleware\RouteMiddleware;
use AdminPanel\Model\Admins;
use AdminPanel\Model\Files;
use AdminPanel\Model\Settings;
use FastRoute\RouteCollector;
use Firebase\JWT\JWT;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use mindplay\middleman\Dispatcher;
use Tests\Support\DatabaseTestCase;

final class PanelSecurityTest extends DatabaseTestCase
{
    private array $env;
    private Dispatcher $dispatcher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->env = $_ENV;
        $_ENV['SETUP_CODE'] = 'setup-test';
        $this->pdo->exec('INSERT INTO user (id) VALUES (42), (43)');
        $routes = new RouteCollector(new \FastRoute\RouteParser\Std(), new \FastRoute\DataGenerator\GroupCountBased());
        $routes->get('/firststart/{step:\d+}', [FirstStartController::class, 'getState', false]);
        $routes->post('/firststart', [FirstStartController::class, 'setState', false]);
        $routes->post('/auth', [AuthController::class, 'auth', false]);
        $routes->post('/refresh', [AuthController::class, 'refresh', false]);
        $routes->get('/settings', [SettingsController::class, 'get']);
        $routes->get('/dashboard', [DashboardController::class, 'getInfo']);
        $routes->post('/settings/admins', [SettingsController::class, 'addAdmin']);
        $routes->delete('/settings/admins', [SettingsController::class, 'delAdmin']);
        $routes->post('/settings', [SettingsController::class, 'save']);
        $routes->get('/echo/{id:\d+}', [SecurityProbe::class, 'params', false]);
        $routes->get('/failure', [SecurityProbe::class, 'failure', false]);
        $factory = new HttpFactory();
        $this->dispatcher = new Dispatcher([
            new RouteMiddleware($routes),
            new FirstStartMiddleware($factory),
            new OverrideHandlerMiddleware(),
            new AuthMiddleware(),
            new RequestHandlerMiddleware($factory),
        ]);
    }

    protected function tearDown(): void
    {
        JWT::$timestamp = null;
        $_ENV = $this->env;
        parent::tearDown();
    }

    private function call(string $method, string $path, array $data = [], int $status = 200, string $jwt = '', string $code = 'setup-test'): Response
    {
        $request = (new ServerRequest($method, $path, [
            'Content-Type' => 'application/json; charset=utf-8',
            'X-Setup-Code' => $code, 'X-Requested-With' => 'Backend',
        ], json_encode($data)))->withCookieParams(['jwt' => $jwt]);
        $response = $this->dispatcher->handle($request);
        self::assertSame($status, $response->getStatusCode(), (string) $response->getBody());
        if ($status >= 400) {
            self::assertSame('error', $this->json($response)['type']);
            self::assertNotEmpty($this->json($response)['message']);
        }
        return $response;
    }

    private function json(Response $response): array
    {
        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function cookie(Response $response): string
    {
        $cookie = $response->getHeaderLine('Set-Cookie');
        self::assertStringContainsString('Path=/', $cookie);
        self::assertStringContainsString('HttpOnly', $cookie);
        self::assertStringContainsString('SameSite=Strict', $cookie);
        self::assertSame(str_starts_with($_ENV['APP_URL'], 'https:'), str_contains($cookie, 'Secure'));
        self::assertSame(1, preg_match('/jwt=([^;]+)/', $cookie, $match));
        return $match[1];
    }

    private function login(): string
    {
        Settings::saveOnly(['first_start' => 0, 'api_key' => '123:test', 'bot_username' => 'test_bot']);
        Admins::addNew(42);
        Admins::editByID(42, 'test-secret', gmdate('Y-m-d H:i:s', time() + 300));
        return $this->cookie($this->call('POST', '/auth', ['secret' => 'test-secret']));
    }

    public function testSetupIsProtectedAtEveryStepAndCanOnlyFinishOnce(): void
    {
        $step1 = ['step' => 1, 'bot_username' => 'test_bot', 'api_key' => '123:test'];
        $step2 = ['step' => 2, 'admins' => [42]];
        foreach (['', 'wrong', 'SETUP-TEST'] as $code) {
            foreach ([1, 2] as $step) {
                $this->call('GET', '/firststart/' . $step, [], 403, code: $code);
                $this->call('POST', '/firststart', $step === 1 ? $step1 : $step2, 403, code: $code);
            }
        }
        $_ENV['SETUP_CODE'] = '';
        $this->call('POST', '/firststart', $step1, 403, code: '');
        $this->call('GET', '/firststart/2', [], 403, code: '');
        self::assertSame([], $this->telegram->requests);
        $_ENV['SETUP_CODE'] = 'setup-test';
        $this->call('POST', '/firststart', $step2, 400);
        $this->call('POST', '/firststart', ['step' => 3], 400);
        $this->call('GET', '/firststart/3', [], 400);
        $this->telegram->queueError(400, 'token 123:test');
        $failure = $this->call('POST', '/firststart', $step1, 422);
        self::assertStringNotContainsString('123:test', (string) $failure->getBody());
        self::assertNull(Settings::getAll()['api_key']);
        $this->call('POST', '/firststart', $step1);
        $setup = $this->json($this->call('GET', '/firststart/1'));
        self::assertSame(['bot_username' => 'test_bot', 'api_key_set' => true], $setup['data']);
        self::assertCount(2, $this->json($this->call('GET', '/firststart/2'))['data']['users']);
        $this->call('POST', '/firststart', ['step' => 2, 'admins' => []], 400);
        $this->call('POST', '/firststart', ['step' => 2, 'admins' => [42, 999]], 404);
        self::assertSame([], Admins::getAll());
        self::assertSame(1, Settings::getAll()['first_start']);
        self::assertSame('success', $this->json($this->call('POST', '/firststart', $step2))['type']);
        self::assertSame(0, Settings::getAll()['first_start']);
        self::assertSame(1, Settings::getAll()['type']);
        $this->call('POST', '/firststart', ['step' => 2, 'admins' => [43]], 403);
        $this->call('GET', '/firststart/2', [], 403);
        self::assertSame([42], array_column(Admins::getAll(), 'user_id'));
    }

    private function adminCommand(int $user, int $update, string $chat = 'private'): array
    {
        self::assertTrue($this->telegram->feed(['update_id' => $update, 'message' => [
            'message_id' => $update, 'date' => time(), 'text' => '/admin',
            'from' => ['id' => $user, 'is_bot' => false, 'first_name' => 'Тест'],
            'chat' => ['id' => $chat === 'private' ? $user : -100, 'type' => $chat],
            'entities' => [['type' => 'bot_command', 'offset' => 0, 'length' => 6]],
        ]]));
        $reply = end($this->telegram->requests);
        self::assertSame('sendMessage', $reply['method']);
        return $reply['params'];
    }

    public function testAdminLinkIsPrivateSingleUseCaseSensitiveAndExpires(): void
    {
        Settings::saveOnly(['first_start' => 0, 'api_key' => '123:test', 'bot_username' => 'test_bot']);
        Admins::addNew(42);
        $stranger = $this->adminCommand(1, 1);
        self::assertStringContainsString('немає прав', $stranger['text']);
        self::assertArrayNotHasKey('reply_markup', $stranger);
        self::assertArrayNotHasKey('reply_markup', $this->adminCommand(42, 2, 'group'));
        self::assertNull($this->pdo->query('SELECT secret FROM admins')->fetchColumn());
        $before = time();
        $reply = $this->adminCommand(42, 3);
        $url = json_decode($reply['reply_markup'], true)['inline_keyboard'][0][0]['url'];
        self::assertMatchesRegularExpression('~^https://shop\.invalid/auth/[a-f0-9]{32,}$~', $url);
        $secret = basename($url);
        $expires = strtotime(Admins::getBySecret($secret)['secret_expired']);
        self::assertGreaterThanOrEqual($before + 300, $expires);
        self::assertLessThanOrEqual(time() + 300, $expires);
        $login = $this->json($this->call('POST', '/auth', ['secret' => $secret]));
        self::assertSame(42, $login['user']['user_id']);
        $this->call('POST', '/auth', ['secret' => $secret], 401);
        Admins::editByID(42, 'Expired', gmdate('Y-m-d H:i:s', time() - 1));
        $this->call('POST', '/auth', ['secret' => 'Expired'], 401);
        Admins::editByID(42, 'Valid', gmdate('Y-m-d H:i:s', time() + 300));
        $this->call('POST', '/auth', ['secret' => 'valid'], 401);
        $_ENV['APP_URL'] = 'http://shop.invalid';
        $this->cookie($this->call('POST', '/auth', ['secret' => 'Valid']));
    }

    public function testRefreshRotationRemovalAndLastAdmin(): void
    {
        $jwt = $this->login();
        $this->call('GET', '/settings', [], 401, 'invalid');
        $this->call('GET', '/settings', [], 200, $jwt);
        $this->call('DELETE', '/settings/admins', ['user_id' => 42], 409, $jwt);
        $this->telegram->queue(['ok' => true, 'result' => ['total_count' => 0, 'photos' => []]]);
        $this->call('POST', '/settings/admins', ['user_id' => 43], 200, $jwt);
        $this->call('POST', '/settings/admins', ['user_id' => 43], 409, $jwt);
        $this->call('DELETE', '/settings/admins', ['user_id' => 99], 404, $jwt);
        Admins::editByID(42, 'another', gmdate('Y-m-d H:i:s', time() + 300));
        $login = $this->call('POST', '/auth', ['secret' => 'another']);
        $jwt = $this->cookie($login);
        $refresh = ['refresh' => $this->json($login)['refresh_token']];
        $this->call('POST', '/refresh', $refresh, 400, $jwt);
        $this->call('POST', '/refresh', $refresh, 401, 'invalid');
        JWT::$timestamp = time() + 601;
        $this->call('GET', '/settings', [], 401, $jwt);
        $this->call('POST', '/refresh', ['refresh' => 'wrong'], 401, $jwt);
        $rotated = $this->call('POST', '/refresh', $refresh, 200, $jwt);
        $newRefresh = ['refresh' => $this->json($rotated)['refresh_token']];
        self::assertNotSame($refresh, $newRefresh);
        $this->call('POST', '/refresh', $refresh, 401, $jwt);
        JWT::$timestamp = null;
        $newJwt = $this->cookie($rotated);
        $this->call('DELETE', '/settings/admins', ['user_id' => 42], 200, $newJwt);
        self::assertSame([43], array_column(Admins::getAll(), 'user_id'));
        $this->call('GET', '/settings', [], 401, $newJwt);
        JWT::$timestamp = time() + 601;
        $this->call('POST', '/refresh', $newRefresh, 401, $newJwt);
    }

    public function testSettingsWebhookAndColumnAllowlist(): void
    {
        $jwt = $this->login();
        foreach ([['unknown' => 1], ['first_start' => 1], ['api_key' => 'bad'], ['service' => 'no'],
            ['terms' => []], ['low_stock_threshold' => -1], ['low_stock_threshold' => 2.5]] as $bad) {
            $this->call('POST', '/settings', $bad, 400, $jwt);
        }
        foreach (['getOnly' => ['id, api_key'], 'saveOnly' => ['first_start = 1, type' => 0]] as $method => $columns) {
            try {
                Settings::$method($columns);
                self::fail('Unknown column accepted');
            } catch (\InvalidArgumentException $e) {
                self::assertSame('Невідоме поле налаштувань.', $e->getMessage());
            }
        }
        $this->call('POST', '/settings', ['api_key' => '', 'low_stock_threshold' => 0], 200, $jwt);
        $this->call('POST', '/settings', ['api_key' => '123:test'], 200, $jwt);
        self::assertSame([], $this->telegram->requests);
        self::assertSame(0, Settings::getAll()['low_stock_threshold']);
        $this->telegram->queueTimeout();
        $this->call('POST', '/settings', ['api_key' => '123:next', 'terms' => 'new'], 422, $jwt);
        self::assertSame('123:test', Settings::getAll()['api_key']);
        self::assertNull(Settings::getAll()['terms']);
        $this->call('POST', '/settings', ['api_key' => '123:next'], 200, $jwt);
        self::assertSame('123:next', Settings::getAll()['api_key']);
        $hook = $this->telegram->requests[1];
        self::assertSame('setWebhook', $hook['method']);
        self::assertSame('https://shop.invalid/hook.php', $hook['params']['url']);
        self::assertSame(hash_hmac('sha256', 'telegram-webhook', $_ENV['KEY']), $hook['params']['secret_token']);
        self::assertSame(['message', 'callback_query', 'pre_checkout_query'], json_decode($hook['params']['allowed_updates'], true));
        self::assertArrayNotHasKey('certificate', $hook['params']);
        $settings = $this->json($this->call('GET', '/settings', [], 200, $jwt));
        self::assertTrue($settings['api_key_set']);
        self::assertArrayNotHasKey('api_key', $settings);
    }

    public function testAdminPhotoIsDownloadedPrivatelyAndPublishedWithLocalName(): void
    {
        $jwt = $this->login();
        $this->telegram->queue(['ok' => true, 'result' => ['total_count' => 1, 'photos' => [[[
            'file_id' => 'abc', 'file_unique_id' => 'xyz', 'width' => 32, 'height' => 32,
        ]]]]]);
        $this->telegram->queue(['ok' => true, 'result' => ['file_path' => 'photos/file_1.jpg', 'file_id' => 'abc']]);
        ob_start();
        imagejpeg(imagecreatetruecolor(4, 4));
        // FakeTelegram handles JSON requests. MockHandler also writes the binary download to the supplied sink.
        $download = new \GuzzleHttp\Handler\MockHandler([new Response(200, [], ob_get_clean())]);
        $this->telegram->client->getConfig('handler')->push(
            fn ($next) => fn ($request, $options) => isset($options['sink'])
                ? $download($request, $options) : $next($request, $options)
        );
        $this->call('POST', '/settings/admins', ['user_id' => 43], 200, $jwt);
        $path = Files::getFileByTGID('abc')['path'];
        self::assertMatchesRegularExpression('~^/Upload/[a-f0-9]{32}\.jpg$~D', $path);
        $filename = dirname(__DIR__, 2) . '/public' . $path;
        try {
            self::assertFileExists($filename);
            self::assertFileDoesNotExist($download->getLastOptions()['sink']);
            self::assertSame($path, array_column(Admins::getAll(), 'path', 'user_id')[43]);
            Admins::editByID(43, 'photo', gmdate('Y-m-d H:i:s', time() + 300));
            $login = $this->json($this->call('POST', '/auth', ['secret' => 'photo']));
            self::assertSame($path, $login['user']['photo']);
            self::assertStringNotContainsString('123:test', json_encode($login));
        } finally {
            if (is_file($filename)) unlink($filename);
        }
    }

    public function testPhotosAndDashboardNeverReturnTokenOrExceptionText(): void
    {
        $jwt = $this->login();
        $this->telegram->queue(['ok' => true, 'result' => ['total_count' => 1, 'photos' => [[[
            'file_id' => 'abc', 'file_unique_id' => 'xyz', 'width' => 32, 'height' => 32,
        ]]]]]);
        $this->telegram->queue(['ok' => true, 'result' => ['file_path' => 'bot123:test/avatar.jpg', 'file_id' => 'abc']]);
        $this->call('POST', '/settings/admins', ['user_id' => 43], 200, $jwt);
        self::assertSame(['getUserProfilePhotos', 'getFile'], array_column($this->telegram->requests, 'method'));
        $photo = Files::insertFile('avatar.jpg', 12, 'https://example.invalid/bot123:test/photo.jpg');
        $this->pdo->exec("UPDATE admins SET photo_file_id = $photo");
        self::assertSame([null, null], array_column(Admins::getAll(), 'path'));
        Admins::editByID(42, 'again', gmdate('Y-m-d H:i:s', time() + 300));
        self::assertNull($this->json($this->call('POST', '/auth', ['secret' => 'again']))['user']['photo']);
        $this->telegram->queueTimeout();
        $dashboard = $this->json($this->call('GET', '/dashboard', [], 200, $jwt));
        self::assertSame('APIError', $dashboard['info']['status']);
        self::assertStringNotContainsString('123:test', json_encode($dashboard));
    }

    public function testDashboardUsesOnlyKnownStatuses(): void
    {
        $jwt = $this->login();
        $get = fn () => $this->json($this->call('GET', '/dashboard', [], 200, $jwt))['info'];
        Settings::saveOnly(['service' => 1]);
        self::assertSame('service', $get()['status']);
        Settings::saveOnly(['service' => 0, 'api_key' => null]);
        self::assertSame('noToken', $get()['status']);
        Settings::saveOnly(['api_key' => '123:test', 'bot_username' => null]);
        self::assertSame('noUsername', $get()['status']);
        self::assertSame([], $this->telegram->requests);
        Settings::saveOnly(['bot_username' => 'test_bot']);
        $this->telegram->queueError(401, 'Unauthorized');
        self::assertSame('invalidToken', $get()['status']);
        foreach (['' => 'noWebhook', 'https://shop.invalid/hook.php' => 'ok'] as $url => $status) {
            $this->telegram->queue(['ok' => true, 'result' => ['id' => 123, 'username' => 'test_bot', 'first_name' => 'Тест']]);
            $this->telegram->queue(['ok' => true, 'result' => ['url' => $url]]);
            $info = $get();
            self::assertSame($status, $info['status']);
            self::assertSame('Тест', $info['bot']);
            self::assertSame('test_bot', $info['nick']);
            self::assertSame('Цифрові товари', $info['type']);
        }
    }

    public function testBodyValidationQueryMergeAndErrorMasking(): void
    {
        Settings::saveOnly(['first_start' => 0]);
        foreach ([['text/plain', '{}', 415], ['', '{}', 415], ['application/json', '{', 400],
            ['application/json', 'null', 400], ['application/json', '', 400]] as [$type, $body, $status]) {
            $request = new ServerRequest('POST', '/auth', ['Content-Type' => $type], $body);
            self::assertSame($status, $this->dispatcher->handle($request)->getStatusCode());
        }
        $request = (new ServerRequest('GET', '/echo/12', ['X-Requested-With' => 'Backend']))
            ->withQueryParams(['id' => '3', 'from' => '2026-01-01']);
        self::assertSame(['id' => '12', 'from' => '2026-01-01'], $this->json($this->dispatcher->handle($request)));
        $response = $this->call('GET', '/failure', [], 500);
        self::assertSame(['type' => 'error', 'message' => 'Внутрішня помилка сервера.'], $this->json($response));
    }
}

final class SecurityProbe
{
    public function params(ServerRequest $request, Response $response): Response
    {
        $response->getBody()->write(json_encode($request->getQueryParams()));
        return $response;
    }

    public function failure(): never
    {
        throw new \PDOException('SQLSTATE SELECT token 123:test');
    }
}
