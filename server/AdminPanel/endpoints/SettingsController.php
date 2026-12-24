<?php

namespace AdminPanel\Endpoints;

use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Response;

use AdminPanel\Model\Files;
use AdminPanel\Model\Settings;
use AdminPanel\Model\Admins;

final class SettingsController
{
    public function get(ServerRequest $request, Response $response): Response
    {
        $settings = Settings::getAll();
        $settings['has_api_key'] = !empty($settings['api_key']);
        unset($settings['api_key'], $settings['pay_delivery']);
        $response->getBody()->write(json_encode($settings));
        return $response;
    }

    public function save(ServerRequest $request, Response $response): Response
    {
        $params = json_decode($request->getBody()->getContents(), true);
        if (empty($params['api_key'])) {
            unset($params['api_key']);
        } else {
            $params['api_key'] = base64_decode($params['api_key'], true);
            if (!$params['api_key']) throw new \InvalidArgumentException('Некоректний токен бота');
        }
        Settings::saveAll($params);
        $response->getBody()->write(json_encode(['type' => 'success', 'update' => []]));
        return $response;
    }

    public function getAdmins(ServerRequest $request, Response $response): Response
    {
        $admins = Admins::getAll();
        $response->getBody()->write(json_encode($admins));
        return $response;
    }

    public function addAdmin(ServerRequest $request, Response $response): Response
    {
        $params = json_decode($request->getBody()->getContents(), true);
        $photo = null;
        $config = Settings::getOnly(['api_key', 'bot_username']);
        $tg = new \Longman\TelegramBot\Telegram($config['api_key'], $config['bot_username']);
        $photo_response = \Longman\TelegramBot\Request::getUserProfilePhotos([
            'user_id' => $params['user_id'],
            'limit'   => 1,
            'offset'  => null
        ]);
        if ($photo_response->isOk()) {
            $photos = $photo_response->getResult()->getPhotos();
            if (!empty($photos)) {
                $file_id = end($photos[0])->getFileId();
                $file = Files::getFileByTgId($file_id);
                if (!empty($file)) {
                    $photo = $file['id'];
                } else {
                    $file = \Longman\TelegramBot\Request::getFile(['file_id' => $file_id]);
                    $tg->setDownloadPath('./Download');
                    if ($file->isOk() && \Longman\TelegramBot\Request::downloadFile($file->getResult())) {
                        $photo = Files::insertFile(Files::generateFilename(), $file->getResult()->getFileSize(), '/Download/' . $file->getResult()->getFilePath(), $file->getResult()->getFileId());
                    }
                }
            }
        }
        Admins::addNew($params['user_id'], $photo);
        $response->getBody()->write(json_encode(['type' => 'success']));
        return $response;
    }

    public function delAdmin(ServerRequest $request, Response $response): Response
    {
        $params = json_decode($request->getBody()->getContents(), true);
        Admins::delByID($params['id']);
        $response->getBody()->write(json_encode(['type' => 'success']));
        return $response;
    }
}
