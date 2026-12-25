<?php

namespace AdminPanel\Model;

use AdminPanel\Middleware\ApiError;
use AdminPanel\Module\DB;
use \PDO;

class Admins
{
    public static function getAll()
    {
        $admins = DB::query(
            'SELECT 
                admins.user_id, 
                files.path, 
                UNIX_TIMESTAMP(admins.created_at) as `created_at` 
            FROM 
                `admins` 
            LEFT JOIN `files` ON photo_file_id = files.id'
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($admins as &$admin) $admin['path'] = Files::publicImage($admin['path']);
        return $admins;
    }

    public static function getByID(int $id)
    {
        $sth = DB::prepare('SELECT `user_id` FROM `admins` WHERE `id` = ?');
        $sth->execute([$id]);
        return $sth->fetch(PDO::FETCH_ASSOC);
    }

    public static function getBySecret(string $secret)
    {
        $sth = DB::prepare(
            'SELECT 
                admins.id, 
                admins.secret, 
                admins.secret_expired, 
                admins.user_id, 
                user.username, 
                user.first_name, 
                user.last_name, 
                files.path 
            FROM 
                `admins` 
                LEFT JOIN `user` ON admins.user_id = user.id 
                LEFT JOIN `files` ON admins.photo_file_id = files.id 
            WHERE 
                CAST(admins.secret AS BINARY) = ?'
        );
        $sth->execute([$secret]);
        return $sth->fetch(PDO::FETCH_ASSOC);
    }

    public static function userId(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            throw new ApiError('Вкажіть ідентифікатор користувача.');
        }
        return (int) $value;
    }

    public static function addNew(int $user_id, ?int $photo_id = null)
    {
        // Lock the user while checking membership. The admins.user_id index is not unique.
        $sth = DB::prepare('SELECT id FROM user WHERE id = ? AND is_bot = 0 FOR UPDATE');
        $sth->execute([$user_id]);
        if (!$sth->fetchColumn()) throw new ApiError('Користувача не знайдено.', 404);
        $sth = DB::prepare('SELECT id FROM admins WHERE user_id = ? FOR UPDATE');
        $sth->execute([$user_id]);
        if ($sth->fetchColumn()) throw new ApiError('Користувач уже є адміністратором.', 409);
        $sth = DB::prepare('INSERT INTO admins (user_id, photo_file_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())');
        return $sth->execute([$user_id, $photo_id]);
    }

    public static function editByID(int $user_id, string $secret, string $expired): bool
    {
        $sth = DB::prepare('UPDATE admins SET secret = ?, secret_expired = ? WHERE user_id = ?');
        $sth->execute([$secret, $expired, $user_id]);
        return $sth->rowCount() === 1;
    }

    public static function consumeSecret(int $id, string $secret, string $refresh): bool
    {
        $sth = DB::prepare('UPDATE admins SET secret = NULL, secret_expired = NULL, refresh_token = ?, updated_at = NOW()
            WHERE id = ? AND CAST(secret AS BINARY) = ? AND secret_expired > NOW()');
        $sth->execute([hash('sha256', $refresh), $id, $secret]);
        return $sth->rowCount() === 1;
    }

    public static function rotateRefresh(int $id, string $previous, string $refresh): bool
    {
        $sth = DB::prepare('UPDATE admins SET refresh_token = ?, updated_at = NOW() WHERE id = ? AND refresh_token = ?');
        $sth->execute([hash('sha256', $refresh), $id, hash('sha256', $previous)]);
        return $sth->rowCount() === 1;
    }

    public static function delByID(int $user_id)
    {
        return DB::transaction(function () use ($user_id) {
            $admins = DB::query('SELECT user_id FROM admins ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array($user_id, $admins, true)) throw new ApiError('Адміністратора не знайдено.', 404);
            if (!array_diff($admins, [$user_id])) throw new ApiError('Не можна видалити останнього адміністратора.', 409);
            return DB::prepare('DELETE FROM admins WHERE user_id = ?')->execute([$user_id]);
        });
    }
}
