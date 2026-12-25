<?php

namespace AdminPanel\Endpoints;

use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Response;

use AdminPanel\Model\Users;

final class UsersController
{
    public function get(ServerRequest $request, Response $response): Response
    {
        $users = Users::getAll();
        $response->getBody()->write(json_encode($users));
        return $response;
    }
}
