<?php

namespace AdminPanel\Endpoints;

use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Response;

use AdminPanel\Model\Files;

final class FilesController
{
    public function upload(ServerRequest $request, Response $response): Response
    {
        $files = $request->getUploadedFiles();
        if (empty($files['files'])) throw new \InvalidArgumentException('Виберіть файл для завантаження.');
        $photo = ($request->getParsedBody()['kind'] ?? $request->getQueryParams()['kind'] ?? null) === 'photo';
        $directory = $photo ? dirname(__DIR__, 3) . '/public/Upload' : Files::PRIVATE_DIR;
        $uploaded = [];
        foreach ($files['files'] as $file) {
            $name = $file->getClientFilename();
            $size = $file->getSize();
            if ($file->getError() !== UPLOAD_ERR_OK || !$name || !$size || $size > 50 * 1024 * 1024) {
                throw new \InvalidArgumentException('Перевірте файл. Максимальний розмір — 50 МБ.');
            }
            $basename = Files::generateFilename();
            if ($photo) {
                $stream = $file->getStream();
                // Malformed images raise a notice in addition to returning false.
                $info = @getimagesizefromstring($stream->read(1024 * 1024));
                $stream->rewind();
                $extensions = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
                if (!$info || !isset($extensions[$info[2]])) {
                    throw new \InvalidArgumentException('Виберіть фото у форматі JPEG, PNG або WebP.');
                }
                $basename .= '.' . $extensions[$info[2]];
            }
            if (!is_dir($directory) && !mkdir($directory, $photo ? 0755 : 0700, true) && !is_dir($directory)) {
                throw new \RuntimeException('Could not create storage directory');
            }
            $destination = $directory . '/' . $basename;
            $file->moveTo($destination);
            $path = $photo ? '/Upload/' . $basename : $basename;
            try {
                $id = Files::insertFile($name, $size, $path);
            } catch (\Throwable $e) {
                unlink($destination);
                throw $e;
            }
            $uploaded[] = ['id' => $id, 'name' => $name, 'size' => $size, 'path' => $photo ? $path : null];
        }
        $response->getBody()->write(json_encode(['type' => 'success', 'update' => $uploaded]));
        return $response;
    }
}
