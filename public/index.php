<?php

use AdminPanel\Middleware\ApiError;
use AdminPanel\Middleware\Bootstrap;

ini_set('display_errors', '0');
require_once __DIR__ . '/../server/vendor/autoload.php';

$factory = new GuzzleHttp\Psr7\HttpFactory();

$routes = new FastRoute\RouteCollector(new FastRoute\RouteParser\Std(), new FastRoute\DataGenerator\GroupCountBased());

$routes->get('/', [AdminPanel\Endpoints\HomePageController::class, 'getHtmlTemplate', false]);
$routes->get('/welcome', [AdminPanel\Endpoints\HomePageController::class, 'getHtmlTemplate', false]);
$routes->get('/auth/{secret:[^/]+}', [AdminPanel\Endpoints\HomePageController::class, 'getHtmlTemplate', false]);
$routes->get('/goods/new', [AdminPanel\Endpoints\HomePageController::class, 'getHtmlTemplate']);

$routes->post('/auth', [AdminPanel\Endpoints\AuthController::class, 'auth', false]);

$routes->post('/refresh', [AdminPanel\Endpoints\AuthController::class, 'refresh', false]);

$routes->get('/firststart/{step:\d+}', [AdminPanel\Endpoints\FirstStartController::class, 'getState', false]);
$routes->post('/firststart', [AdminPanel\Endpoints\FirstStartController::class, 'setState', false]);

$routes->post('/files/upload', [AdminPanel\Endpoints\FilesController::class, 'upload']);

$routes->get('/dashboard', [AdminPanel\Endpoints\DashboardController::class, 'getInfo']);

$routes->get('/categories', [AdminPanel\Endpoints\CategoriesController::class, 'get']);
$routes->post('/categories', [AdminPanel\Endpoints\CategoriesController::class, 'add']);
$routes->put('/categories/edit', [AdminPanel\Endpoints\CategoriesController::class, 'edit']);
$routes->put('/categories/order', [AdminPanel\Endpoints\CategoriesController::class, 'order']);
$routes->delete('/categories', [AdminPanel\Endpoints\CategoriesController::class, 'delete']);

$routes->get('/goods', [AdminPanel\Endpoints\GoodsController::class, 'get']);
$routes->get('/goods/{id:\d+}', [AdminPanel\Endpoints\GoodsController::class, 'getProduct']);
$routes->post('/goods', [AdminPanel\Endpoints\GoodsController::class, 'add']);
$routes->put('/goods', [AdminPanel\Endpoints\GoodsController::class, 'edit']);
$routes->delete('/goods', [AdminPanel\Endpoints\GoodsController::class, 'delete']);

$routes->get('/purchases', [AdminPanel\Endpoints\PurchasesController::class, 'get']);
$routes->get('/purchases/{id:\d+}', [AdminPanel\Endpoints\PurchasesController::class, 'getPurchase']);
$routes->get('/purchases/payment/{id:\d+}', [AdminPanel\Endpoints\PurchasesController::class, 'getPayment']);
$routes->post('/purchases/{id:\d+}/refund', [AdminPanel\Endpoints\PurchasesController::class, 'refund']);

$routes->get('/users', [AdminPanel\Endpoints\UsersController::class, 'get']);

$routes->get('/mailings', [AdminPanel\Endpoints\MailingController::class, 'get']);
$routes->post('/mailings', [AdminPanel\Endpoints\MailingController::class, 'create']);
$routes->post('/mailings/{id:\d+}/cancel', [AdminPanel\Endpoints\MailingController::class, 'cancel']);
$routes->get('/stats', [AdminPanel\Endpoints\StatsController::class, 'get']);

$routes->get('/settings', [AdminPanel\Endpoints\SettingsController::class, 'get']);
$routes->post('/settings', [AdminPanel\Endpoints\SettingsController::class, 'save']);
$routes->get('/settings/admins', [AdminPanel\Endpoints\SettingsController::class, 'getAdmins']);
$routes->post('/settings/admins', [AdminPanel\Endpoints\SettingsController::class, 'addAdmin']);
$routes->delete('/settings/admins', [AdminPanel\Endpoints\SettingsController::class, 'delAdmin']);

$dispatcherMiddleware = new mindplay\middleman\Dispatcher(
    [
        new AdminPanel\Middleware\RouteMiddleware($routes),
        new AdminPanel\Middleware\FirstStartMiddleware($factory),
        new AdminPanel\Middleware\OverrideHandlerMiddleware(),
        new AdminPanel\Middleware\AuthMiddleware(),
        new AdminPanel\Middleware\RequestHandlerMiddleware($factory),
    ]
);

try {
    Bootstrap::requireDatabase(Bootstrap::load());
    $request = GuzzleHttp\Psr7\ServerRequest::fromGlobals();
    $response = $dispatcherMiddleware->handle($request);
} catch (Throwable $e) {
    $response = ApiError::internal($e);
}

(new Laminas\HttpHandlerRunner\Emitter\SapiEmitter())->emit($response->withHeader('Cache-Control', 'no-store'));
