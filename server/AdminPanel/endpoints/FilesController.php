<?php

namespace AdminPanel\Endpoints;

use AdminPanel\Middleware\ApiError;
use AdminPanel\Model\Files;
use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\UploadedFileInterface;

final class FilesController
{
    public function upload(ServerRequest $request, Response $response): Response
    {
        $files = $request->getUploadedFiles()['files'] ?? [];
        if (!$files || !is_array($files)) throw new ApiError('Виберіть файл для завантаження.');
        $kind = $request->getParsedBody()['kind'] ?? 'file';
        if (!in_array($kind, ['image', 'file'], true)) throw new ApiError('Невідомий тип завантаження.');
        $uploaded = [];
        foreach ($files as $file) {
            if (!$file instanceof UploadedFileInterface || $file->getError() !== UPLOAD_ERR_OK) {
                throw new ApiError('Не вдалося завантажити файл.');
            }
            $name = $file->getClientFilename();
            $size = $file->getSize();
            if (!$name || !mb_check_encoding($name, 'UTF-8') || mb_strlen($name) > 255 || !$size || $size > 50 * 1024 * 1024) {
                throw new ApiError('Перевірте файл. Максимальний розмір — 50 МБ.');
            }
            if ($kind === 'image') {
                if ($size > Files::MAX_IMAGE) throw new ApiError('Максимальний розмір фото — 10 МБ.');
                $uploaded[] = Files::saveImage((string) $file->getStream(), $name);
                continue;
            }
            Files::ensureDirectory(Files::PRIVATE_DIR, 0700);
            $basename = Files::generateFilename();
            $destination = Files::PRIVATE_DIR . '/' . $basename;
            try {
                $file->moveTo($destination);
                if (filesize($destination) !== $size) throw new ApiError('Некоректний розмір файлу.');
                $id = Files::insertFile($name, $size, $basename);
            } catch (\Throwable $e) {
                if (is_file($destination)) unlink($destination);
                throw $e;
            }
            $uploaded[] = ['id' => $id, 'name' => $name, 'size' => $size, 'path' => null];
        }
        $response->getBody()->write(json_encode(['type' => 'success', 'update' => $uploaded]));
        return $response;
    }
}
