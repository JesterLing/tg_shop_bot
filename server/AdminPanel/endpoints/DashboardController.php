<?php

namespace AdminPanel\Endpoints;

use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Response;

use AdminPanel\Model\Settings;

use AdminPanel\Middleware\ApiError;
use Longman\TelegramBot\Exception\InvalidBotTokenException;
use Longman\TelegramBot\Request;
use Longman\TelegramBot\Telegram;

final class DashboardController
{

    public function getInfo(ServerRequest $request, Response $response): Response
    {
        $config = Settings::getAll();
        $result['info'] = $this->botInfo($config);
        $result['info']['type'] = 'Цифрові товари';
        $result['info']['created'] = strtotime($config['created_at']);

        $sth = \AdminPanel\Module\DB::prepare('SELECT (SELECT COUNT(*) FROM user) AS users, (SELECT COUNT(*) FROM orders) AS purchases, (SELECT COUNT(*) FROM products) AS goods, (SELECT COUNT(*) FROM message) AS apis, admins.updated_at FROM `admins` WHERE admins.id = ?');
        $sth->execute([$request->getAttribute('auth')[1]]);
        $stats = $sth->fetch(\PDO::FETCH_ASSOC);

        $result['info']['lastLogIn'] = strtotime($stats['updated_at']);

        $result['stats']['users'] = $stats['users'];
        $result['stats']['purchases'] = $stats['purchases'];
        $result['stats']['goods'] = $stats['goods'];
        $result['stats']['apis'] = $stats['apis'];

        $response->getBody()->write(json_encode($result));
        return $response;
    }

    private function botInfo(array $config): array
    {
        if ($config['service']) return ['status' => 'service'];
        if (!$config['api_key']) return ['status' => 'noToken'];
        if (!$config['bot_username']) return ['status' => 'noUsername'];

        try {
            new Telegram($config['api_key'], $config['bot_username']);
            $me = Request::getMe();
            if (!$me->isOk()) return ['status' => 'APIError'];
            $hook = Request::getWebhookInfo();
            if (!$hook->isOk()) return ['status' => 'APIError'];
            return [
                'bot' => $me->getResult()->getFirstName(),
                'nick' => $me->getResult()->getUsername(),
                'status' => $hook->getResult()->getUrl() ? 'ok' : 'noWebhook',
            ];
        } catch (InvalidBotTokenException $e) {
            return ['status' => 'invalidToken'];
        } catch (\Exception $e) {
            ApiError::log($e);
            return ['status' => 'APIError'];
        }
    }
}
