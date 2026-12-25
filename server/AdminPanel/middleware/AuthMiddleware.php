<?php

namespace AdminPanel\Middleware;

use \Firebase\JWT\JWT;
use \Firebase\JWT\Key;
use \Firebase\JWT\ExpiredException;
use AdminPanel\Model\Admins;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

use \DomainException;
use \UnexpectedValueException;

class AuthMiddleware
{
    public function __invoke(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!$request->getAttribute('auth')) return $handler->handle($request);
        $cookie = $request->getCookieParams()['jwt'] ?? null;
        $invalid = new ApiError('Увійдіть в адмінпанель.', 401);
        if (!is_string($cookie)) return $invalid->response();
        try {
            $token = JWT::decode($cookie, new Key($_ENV['KEY'], 'HS256'));
        } catch (ExpiredException $e) {
            return (new ApiError('Термін дії токена минув.', 401))->response();
        } catch (DomainException | UnexpectedValueException $e) {
            return $invalid->response();
        }
        if (!is_int($token->aud ?? null) || !isset($token->exp) || !Admins::getByID($token->aud)) {
            return $invalid->response();
        }
        return $handler->handle($request->withAttribute('auth', [true, $token->aud]));
    }
}
