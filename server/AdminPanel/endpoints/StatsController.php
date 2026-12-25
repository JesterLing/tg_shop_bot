<?php

namespace AdminPanel\Endpoints;

use AdminPanel\Service\Stats;
use DomainException;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;

final class StatsController
{
    public function get(ServerRequest $request, Response $response): Response
    {
        $params = $request->getQueryParams();
        try {
            $result = Stats::get($params['from'] ?? null, $params['to'] ?? null);
        } catch (DomainException $e) {
            $response->getBody()->write(json_encode(['type' => 'error', 'message' => $e->getMessage()]));
            return $response->withStatus(422);
        }
        $response->getBody()->write(json_encode($result));
        return $response;
    }
}
