<?php

namespace AdminPanel\Model;

use AdminPanel\Middleware\ApiError;
use AdminPanel\Module\DB;
use AdminPanel\Service\BotFactory;
use AdminPanel\Service\BotText;
use Longman\TelegramBot\Telegram;
use Longman\TelegramBot\Exception\TelegramException;
use \PDO;

class Settings
{
    private const EDITABLE = [
        'bot_username', 'api_key', 'greetings', 'success_order', 'service', 'terms', 'low_stock_threshold', 'type',
    ];
    private const COLUMNS = [...self::EDITABLE, 'id', 'created_at', 'first_start', 'pay_delivery'];

    private static function checkColumns(array $columns, array $allowed = self::COLUMNS): void
    {
        if (!$columns) throw new ApiError('Вкажіть налаштування.');
        foreach ($columns as $column) {
            if (!in_array($column, $allowed, true)) throw new ApiError('Невідоме поле налаштувань.');
        }
    }

    public static function registerWebhook(mixed $token, mixed $username): void
    {
        if (!is_string($token) || strlen($token) > 255 || !preg_match('/^\d+:[\w-]+$/D', $token)
            || !is_string($username) || !preg_match('/^[a-z0-9_]{1,32}$/iD', $username)) {
            throw new ApiError('Перевірте ім’я та токен бота.');
        }
        $url = preg_replace('/^http:/i', 'https:', rtrim($_ENV['APP_URL'], '/') . '/hook.php');
        try {
            (new Telegram($token, $username))->setWebhook($url, [
                'secret_token' => BotFactory::webhookSecret(),
                'allowed_updates' => ['message', 'callback_query', 'pre_checkout_query'],
            ]);
        } catch (TelegramException $e) {
            ApiError::log($e);
            throw new ApiError('Не вдалося налаштувати вебхук. Перевірте токен бота.', 422);
        }
        try {
            BotText::registerCommands();
        } catch (\Throwable $e) {
            // The commands work even if Telegram does not list them.
            ApiError::log($e);
        }
    }

    public static function getAll()
    {
        return DB::query('SELECT * FROM  `config`')->fetch(PDO::FETCH_ASSOC);
    }

    public static function saveAll(array $config)
    {
        self::checkColumns(array_keys($config), self::EDITABLE);
        foreach (['greetings', 'success_order', 'bot_username', 'api_key', 'terms'] as $field) {
            if (!array_key_exists($field, $config)) continue;
            $value = $config[$field];
            if (!is_string($value) || ($field === 'terms' ? strlen($value) > 65535 : mb_strlen($value) > 255)) {
                throw new ApiError('Перевірте текст налаштувань.');
            }
        }
        if (isset($config['bot_username']) && !preg_match('/^[a-z0-9_]{1,32}$/iD', $config['bot_username'])) {
            throw new ApiError('Перевірте ім’я бота.');
        }
        if (array_key_exists('low_stock_threshold', $config)) {
            $threshold = $config['low_stock_threshold'];
            if (!is_int($threshold) || $threshold < 0 || $threshold > 4294967295) {
                throw new ApiError('Поріг залишку має бути цілим невід’ємним числом.');
            }
        }
        if (array_key_exists('service', $config)) {
            if (!in_array($config['service'], [true, false, 0, 1], true)) throw new ApiError('Некоректний режим обслуговування.');
            $config['service'] = (int) $config['service'];
        }
        $config['type'] = 1;
        if (trim($config['api_key'] ?? '') === '') {
            unset($config['api_key']);
        } else {
            $current = self::getOnly(['api_key', 'bot_username']);
            if ($config['api_key'] !== $current['api_key']) {
                self::registerWebhook($config['api_key'], $config['bot_username'] ?? $current['bot_username']);
            }
        }
        return self::saveOnly($config);
    }

    public static function getOnly(array $params)
    {
        self::checkColumns($params);
        return DB::query('SELECT ' . implode(',', $params) . ' FROM `config`')->fetch(PDO::FETCH_ASSOC);
    }

    public static function saveOnly(array $params)
    {
        self::checkColumns(array_keys($params));
        $sth = DB::prepare('UPDATE `config` SET ' . implode(',', array_map(function ($v) {
            return $v . ' = ?';
        }, array_keys($params))) . ' WHERE `id` = 0');
        return $sth->execute(array_values($params));
    }

    public static function botModeConvert($mode)
    {
        if (is_bool($mode)) {
            if ($mode) return 'digital';
            else return 'real';
        }
        if (is_int($mode)) {
            if ($mode === 1) return 'digital';
            else if ($mode === 0) return 'real';
            else return 'real';
        }
        if (is_string($mode)) {
            if ($mode === 'real') return false;
            else if ($mode === 'digital') return true;
            else return false;
        }
    }
}
