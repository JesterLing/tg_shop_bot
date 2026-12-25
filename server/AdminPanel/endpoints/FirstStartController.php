<?php

namespace AdminPanel\Endpoints;

use AdminPanel\Middleware\ApiError;
use AdminPanel\Middleware\FirstStartMiddleware;
use AdminPanel\Model\Admins;
use AdminPanel\Model\Settings;
use AdminPanel\Model\Users;
use AdminPanel\Module\DB;
use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Response;

final class FirstStartController
{
    public function getState(ServerRequest $request, Response $response): Response
    {
        if (!FirstStartMiddleware::authorized($request)) return FirstStartMiddleware::denied();
        $step = $request->getQueryParams()['step'] ?? null;
        $config = Settings::getOnly(['bot_username', 'first_start', 'api_key']);
        if (!$config['first_start']) return (new ApiError('Налаштування вже завершено.', 403))->response();

        $data = match ($step) {
            1, '1' => ['bot_username' => $config['bot_username'], 'api_key_set' => !empty($config['api_key'])],
            2, '2' => ['users' => Users::getAll()],
            default => throw new ApiError('Крок не знайдено.'),
        };
        $response->getBody()->write(json_encode(['step' => (int) $step, 'data' => $data]));
        return $response;
    }

    public function setState(ServerRequest $request, Response $response): Response
    {
        if (!FirstStartMiddleware::authorized($request)) return FirstStartMiddleware::denied();
        $params = json_decode($request->getBody()->getContents(), true);

        return DB::transaction(function () use ($params, $response) {
            $config = DB::query('SELECT first_start, api_key FROM config WHERE id = 0 FOR UPDATE')->fetch();
            if (!$config['first_start']) return (new ApiError('Налаштування вже завершено.', 403))->response();

            $step = $params['step'] ?? null;
            if ($step === 1 || $step === '1') {
                $token = $params['api_key'] ?? null;
                $username = $params['bot_username'] ?? null;
                Settings::registerWebhook($token, $username);
                Settings::saveOnly(['bot_username' => $username, 'api_key' => $token]);
            } elseif ($step === 2 || $step === '2') {
                if (!$config['api_key']) throw new ApiError('Спочатку налаштуйте бота.');
                $admins = $params['admins'] ?? null;
                if (!is_array($admins) || !$admins || !array_is_list($admins)) {
                    throw new ApiError('Виберіть адміністраторів.');
                }
                DB::exec('DELETE FROM admins');
                foreach ($admins as $id) {
                    Admins::addNew(Admins::userId($id));
                }
                Settings::saveOnly(['type' => 1, 'first_start' => 0]);
            } else {
                throw new ApiError('Крок не знайдено.');
            }
            $response->getBody()->write(json_encode(['type' => 'success']));
            return $response;
        });
    }
}
