<?php

namespace AdminPanel\Endpoints;

use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Response;

use AdminPanel\Model\Files;
use AdminPanel\Model\Settings;
use AdminPanel\Model\Admins;
use AdminPanel\Middleware\ApiError;
use AdminPanel\Module\DB;
use Longman\TelegramBot\Request;
use Longman\TelegramBot\Telegram;

final class SettingsController
{
    public function get(ServerRequest $request, Response $response): Response
    {
        $settings = Settings::getAll();
        $settings['api_key_set'] = !empty($settings['api_key']);
        unset($settings['api_key'], $settings['pay_delivery']);
        $response->getBody()->write(json_encode($settings));
        return $response;
    }

    public function save(ServerRequest $request, Response $response): Response
    {
        $params = json_decode($request->getBody()->getContents(), true);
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
        $id = Admins::userId($params['user_id'] ?? null);
        $photo = null;
        try {
            $photo = $this->profilePhoto($id);
        } catch (\Longman\TelegramBot\Exception\TelegramException | ApiError $e) {
            ApiError::log($e);
        }
        DB::transaction(fn () => Admins::addNew($id, $photo));
        $response->getBody()->write(json_encode(['type' => 'success']));
        return $response;
    }

    private function profilePhoto(int $userId): ?int
    {
        $config = Settings::getOnly(['api_key', 'bot_username']);
        if (!$config['api_key']) return null;
        $tg = new Telegram($config['api_key'], $config['bot_username']);
        $response = Request::getUserProfilePhotos(['user_id' => $userId, 'limit' => 1]);
        if (!$response->isOk() || !$response->getResult() instanceof \Longman\TelegramBot\Entities\UserProfilePhotos) return null;
        $photos = $response->getResult()->getPhotos()[0] ?? [];
        if (!$photos) return null;
        $id = end($photos)->getFileId();
        $file = Files::getFileByTGID($id);
        if ($file && Files::publicImage($file['path'])) return $file['id'];

        $response = Request::getFile(['file_id' => $id]);
        if (!$response->isOk()) return null;
        $file = $response->getResult();
        $path = $file->getFilePath();
        if (!preg_match('~^photos/[\w-]+\.jpg$~D', $path) || $file->getFileSize() > Files::MAX_IMAGE) return null;
        $dir = Files::PRIVATE_DIR . '/' . Files::generateFilename();
        $tg->setDownloadPath($dir);
        try {
            if (!Request::downloadFile($file)) return null;
            $bytes = file_get_contents($dir . '/' . $path);
            return Files::saveImage($bytes, 'avatar.jpg', $id)['id'];
        } finally {
            if (is_file($dir . '/' . $path)) unlink($dir . '/' . $path);
            if (is_dir($dir . '/photos')) rmdir($dir . '/photos');
            if (is_dir($dir)) rmdir($dir);
        }
    }

    public function delAdmin(ServerRequest $request, Response $response): Response
    {
        $params = json_decode($request->getBody()->getContents(), true);
        Admins::delByID(Admins::userId($params['user_id'] ?? $params['id'] ?? null));
        $response->getBody()->write(json_encode(['type' => 'success']));
        return $response;
    }
}
