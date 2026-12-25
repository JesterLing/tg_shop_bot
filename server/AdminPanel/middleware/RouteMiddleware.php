<?php

namespace AdminPanel\Middleware;

use FastRoute\Dispatcher;
use FastRoute\Dispatcher\GroupCountBased;
use FastRoute\RouteCollector;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

class RouteMiddleware
{
    private $dispatcher;

    public function __construct(RouteCollector $routes)
    {
        $this->dispatcher = new GroupCountBased($routes->getData());
    }

    public function __invoke(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $routeInfo = $this->dispatcher->dispatch($request->getMethod(), rawurldecode($request->getUri()->getPath()));
        switch ($routeInfo[0]) {
            case Dispatcher::NOT_FOUND:
                return (new ApiError('Сторінку не знайдено.', 404))->response();
            case Dispatcher::METHOD_NOT_ALLOWED:
                return (new ApiError('Цей метод не дозволено.', 405))->response();
            case Dispatcher::FOUND:

                if (!empty($routeInfo[2])) $request = $request->withQueryParams($routeInfo[2] + $request->getQueryParams());

                $private = $routeInfo[1][2] ?? null;
                if (isset($private)) array_pop($routeInfo[1]);

                $request = $request->withAttribute('handler', $routeInfo[1]);
                $request = $request->withAttribute('auth', $private ?? true);
                return $handler->handle($request);
        }
    }
}
