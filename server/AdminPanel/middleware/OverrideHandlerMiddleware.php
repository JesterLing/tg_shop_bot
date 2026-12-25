<?php

namespace AdminPanel\Middleware;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Http\Server\MiddlewareInterface;

class OverrideHandlerMiddleware
{
    public function __invoke(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($request->getMethod() === 'GET' && !$request->hasHeader('X-Requested-With')
            && $request->getAttribute('handler')[0] !== \AdminPanel\Endpoints\FirstStartController::class) {
            $request = $request->withAttribute('auth', false)->withAttribute('handler', [\AdminPanel\Endpoints\HomePageController::class, 'getHtmlTemplate']);
        }
        return $handler($request);
    }
}
