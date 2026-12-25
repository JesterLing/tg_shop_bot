<?php

namespace AdminPanel\Model;

use AdminPanel\Middleware\ApiError;
use AdminPanel\Module\DB;
use \PDO;

class Files
{
    public const PRIVATE_DIR = __DIR__ . '/../../storage/files';

    public const MAX_IMAGE = 10 * 1024 * 1024;
    private const IMAGE_DIR = __DIR__ . '/../../../public/Upload';

    public static function publicImage(?string $path): ?string
    {
        return preg_match('~^/Upload/[a-f0-9]{32}\.(jpg|png|webp)$~D', $path ?? '') ? $path : null;
    }

    public static function saveImage(string $bytes, string $name, ?string $telegramId = null): array
    {
        if (strlen($bytes) > self::MAX_IMAGE) throw new ApiError('Максимальний розмір фото — 10 МБ.');
        $info = @getimagesizefromstring($bytes);
        $formats = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
        // Bound decoder memory independently of the compressed upload size.
        if (!$info || !isset($formats[$info[2]]) || $info[0] * $info[1] > 20000000 || !($image = @imagecreatefromstring($bytes))) {
            throw new ApiError('Виберіть коректне фото JPEG, PNG або WebP до 20 мегапікселів.');
        }

        self::ensureDirectory(self::IMAGE_DIR, 0755);
        $basename = self::generateFilename() . '.' . $formats[$info[2]];
        $destination = self::IMAGE_DIR . '/' . $basename;
        try {
            imagesavealpha($image, true);
            $saved = match ($info[2]) {
                IMAGETYPE_JPEG => imagejpeg($image, $destination, 90),
                IMAGETYPE_PNG => imagepng($image, $destination),
                IMAGETYPE_WEBP => imagewebp($image, $destination, 90),
            };
            if (!$saved || !($size = filesize($destination))) throw new \RuntimeException();
            if ($size > self::MAX_IMAGE) throw new ApiError('Після обробки розмір фото перевищує 10 МБ.');
            $path = '/Upload/' . $basename;
            $id = self::insertFile($name, $size, $path, $telegramId);
            return compact('id', 'name', 'size', 'path');
        } catch (\Throwable $e) {
            if (is_file($destination)) unlink($destination);
            throw $e;
        }
    }

    public static function ensureDirectory(string $directory, int $permissions): void
    {
        if (!is_dir($directory) && !mkdir($directory, $permissions, true) && !is_dir($directory)) {
            throw new \RuntimeException('Не вдалося створити теку.');
        }
    }

    public static function insertFile($name, $size, $path, $tg_id = null): int
    {
        $sth = DB::prepare(
            'INSERT INTO files (
                `name`, `file_id`, `size`, `path`, 
                `created_at`
            )
            VALUES 
                (:name, :id, :size, :path, :created)'
        );
        $sth->bindValue(':name', $name, PDO::PARAM_STR);
        $sth->bindValue(':id', $tg_id, PDO::PARAM_STR);
        $sth->bindValue(':size', $size, PDO::PARAM_STR);
        $sth->bindValue(':path', $path, PDO::PARAM_STR);
        $sth->bindValue(':created', date('Y-m-d H:i:s'), PDO::PARAM_STR);
        $sth->execute();
        return DB::lastInsertId();
    }

    public static function generateFilename(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function getFileByID(int $id)
    {
        $sth = DB::prepare('SELECT * FROM `files` WHERE `id` = ?');
        $sth->execute([$id]);
        $file = $sth->fetch(PDO::FETCH_ASSOC);
        if (empty($file)) throw new \InvalidArgumentException('Файл з ID ' . $id . ' не знайдено');
        return $file;
    }

    public static function metadata(array $files): array
    {
        return array_map(fn ($file) => array_intersect_key($file, ['id' => true, 'name' => true, 'size' => true]), $files);
    }

    public static function getFilesByIDs(array $ids)
    {
        $ids = array_filter($ids, 'strlen');
        if (!$ids) return [];
        $ids = array_values($ids);
        $in = str_repeat('?,', count($ids) - 1) . '?';
        $sth = DB::prepare('SELECT * FROM `files` WHERE `id` IN (' . $in . ')');
        $sth->execute($ids);
        $files = array_column($sth->fetchAll(PDO::FETCH_ASSOC), null, 'id');
        $result = [];
        foreach ($ids as $id) {
            if (isset($files[$id])) $result[] = $files[$id];
        }
        return $result;
    }

    public static function getFileByTGID(string $tg_file_id)
    {
        $sth = DB::prepare('SELECT * FROM `files` WHERE `file_id` = ?');
        $sth->execute([$tg_file_id]);
        return $sth->fetch(PDO::FETCH_ASSOC);
    }

    public static function updateFileByID(int $id, string $tg_id)
    {
        $sth = DB::prepare('UPDATE `files` SET `file_id` = ? WHERE `id` = ?');
        return $sth->execute([$tg_id, $id]);
    }
}
