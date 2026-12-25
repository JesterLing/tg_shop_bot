<?php

namespace AdminPanel\Middleware;

use AdminPanel\Endpoints\FilesController;
use AdminPanel\Endpoints\PurchasesController;
use AdminPanel\Model\Files;
use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Http\Server\MiddlewareInterface;

class RequestHandlerMiddleware implements MiddlewareInterface
{
    public function __construct(private HttpFactory $factory)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface
    {
        [$class, $method] = $request->getAttribute('handler');

        try {
            if ($request->getMethod() !== 'GET' && $class !== FilesController::class) {
                $type = explode(';', $request->getHeaderLine('Content-Type'), 2)[0];
                if (strtolower(trim($type)) !== 'application/json') {
                    throw new ApiError('Надішліть дані у форматі JSON.', 415);
                }
                $body = (string) $request->getBody();
                if (!json_validate($body) || !in_array(substr(ltrim($body), 0, 1), ['{', '['], true)) {
                    throw new ApiError('Некоректне тіло запиту.');
                }
                $request->getBody()->rewind();
            }
            $response = $this->factory->createResponse()->withHeader('Content-Type', 'application/json; charset=utf-8');
            $response = (new $class())->$method($request, $response);
            if ($class === PurchasesController::class && $method === 'getPurchase' && $response->getStatusCode() === 200) {
                // The purchase model also serves private file delivery. Send only display metadata to the panel.
                $positions = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
                foreach ($positions as &$position) {
                    if (($position['content_type'] ?? null) === 'FILE') $position['content'] = Files::metadata($position['content']);
                }
                $response = $response->withBody($this->factory->createStream(json_encode($positions)));
            }
            return $response;
        } catch (ApiError $e) {
            return $e->response();
        } catch (\InvalidArgumentException $e) {
            ApiError::log($e);
            return (new ApiError('Некоректні дані запиту.'))->response();
        } catch (\Throwable $e) {
            return ApiError::internal($e);
        }
    }
}
