<?php

namespace AdminPanel\Model;

use AdminPanel\Module\DB;
use \PDO;

class Users
{
    public static function getAll()
    {
        return DB::query(
            'SELECT 
                user.id, 
                user.first_name, 
                user.last_name, 
                user.username, 
                user.language_code, 
                user.is_premium, 
                user.created_at, 
                user.updated_at,
                IF(admins.id IS NULL, 0, 1) as `is_admin`
            FROM 
                `user` 
            LEFT JOIN `admins` ON admins.user_id = user.id'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function language(int $id, ?string $telegram = null): string
    {
        $sth = DB::prepare('SELECT COALESCE(s.language, ?, u.language_code)
            FROM user u LEFT JOIN user_settings s ON s.user_id = u.id WHERE u.id = ?');
        $sth->execute([$telegram, $id]);
        return $sth->fetchColumn() ?: ($telegram ?? 'uk');
    }

    public static function setLanguage(int $id, string $language): void
    {
        DB::prepare('INSERT INTO user_settings (user_id, language) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE language = ?')->execute([$id, $language, $language]);
    }

    public static function getByID(int $user_id)
    {
        $sth = DB::prepare(
            'SELECT 
                user.id, 
                user.first_name, 
                user.last_name, 
                user.username, 
                COUNT(orders.id) AS orders 
            FROM 
                `user` 
                LEFT JOIN `orders` ON orders.user_id = user.id 
            WHERE 
                user.id = ? 
            GROUP BY user.id'
        );
        $sth->execute([$user_id]);
        return $sth->fetch(PDO::FETCH_ASSOC);
    }
}
