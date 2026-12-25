<?php

namespace AdminPanel\Middleware;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;
use AdminPanel\Endpoints\FirstStartController;

use GuzzleHttp\Psr7\HttpFactory;

use AdminPanel\Model\Settings;

class FirstStartMiddleware
{
    private $factory;

    public function __construct(HttpFactory $responseFactory)
    {
        $this->factory = $responseFactory;
    }

    public function __invoke(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($request->getAttribute('handler')[0] === FirstStartController::class) {
            if (!self::authorized($request)) return self::denied();
            return $handler->handle($request);
        }
        if ($request->getUri()->getPath() !== '/welcome' && Settings::getOnly(['first_start'])['first_start']) {
            return $this->factory->createResponse(302)->withHeader('Location', '/welcome');
        }
        return $handler->handle($request);
    }

    public static function authorized(ServerRequestInterface $request): bool
    {
        $code = $_ENV['SETUP_CODE'] ?? '';
        return trim($code) !== '' && hash_equals($code, $request->getHeaderLine('X-Setup-Code'));
    }

    public static function denied(): ResponseInterface
    {
        return (new ApiError('Неправильний код налаштування.', 403))->response();
    }
}
