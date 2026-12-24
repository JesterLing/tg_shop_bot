<?php

namespace AdminPanel\Model;

use AdminPanel\Module\DB;
use \PDO;

class Settings
{
    public static function getAll()
    {
        return DB::query('SELECT * FROM  `config`')->fetch(PDO::FETCH_ASSOC);
    }

    public static function saveAll(array $config)
    {
        $values = array_intersect_key($config, array_flip([
            'bot_username', 'api_key', 'greetings', 'success_order', 'service', 'terms', 'low_stock_threshold',
        ]));
        if (isset($values['service'])) $values['service'] = (int) (bool) $values['service'];
        return self::saveOnly($values + ['type' => 1]);
    }

    public static function getOnly(array $params)
    {
        return DB::query('SELECT ' . implode(',', $params) . ' FROM `config`')->fetch(PDO::FETCH_ASSOC);
    }

    public static function saveOnly(array $params)
    {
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
