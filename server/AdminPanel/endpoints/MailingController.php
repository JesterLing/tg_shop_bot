<?php

namespace AdminPanel\Endpoints;

use AdminPanel\Service\Mailings;
use DomainException;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;

final class MailingController
{
    public function get(ServerRequest $request, Response $response): Response
    {
        $response->getBody()->write(json_encode(Mailings::getAll()));
        return $response;
    }

    public function create(ServerRequest $request, Response $response): Response
    {
        $params = json_decode((string) $request->getBody(), true);
        try {
            $id = Mailings::create($params['message'] ?? null);
        } catch (DomainException $e) {
            return $this->error($response, $e);
        }
        $response->getBody()->write(json_encode(['type' => 'success', 'id' => $id]));
        return $response;
    }

    public function cancel(ServerRequest $request, Response $response): Response
    {
        try {
            Mailings::cancel((int) $request->getQueryParams()['id']);
        } catch (DomainException $e) {
            return $this->error($response, $e);
        }
        $response->getBody()->write(json_encode(['type' => 'success']));
        return $response;
    }

    private function error(Response $response, DomainException $e): Response
    {
        $response->getBody()->write(json_encode(['type' => 'error', 'message' => $e->getMessage()]));
        return $response->withStatus($e->getCode());
    }
}
