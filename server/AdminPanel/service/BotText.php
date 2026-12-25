<?php

namespace AdminPanel\Service;

use AdminPanel\Model\Users;
use Longman\TelegramBot\Request;

final class BotText
{
    public const LANGUAGES = ['uk', 'en', 'ru'];
    public const MENU = [
        'categories' => 'menu.catalog', 'profile' => 'menu.profile',
        'orders' => 'menu.orders', 'support' => 'menu.support',
    ];

    private array $texts;

    public function __construct(string $language = 'uk')
    {
        static $cache = [];
        $code = strtolower(explode('-', $language, 2)[0]);
        if (!in_array($code, self::LANGUAGES, true)) $code = 'uk';
        $this->texts = $cache[$code] ??= require dirname(__DIR__, 2) . "/lang/$code.php";
    }

    public static function buyer(int $id, ?string $telegram = null): self
    {
        return new self(Users::language($id, $telegram));
    }

    public function get(string $key, array $values = []): string
    {
        $replace = [];
        foreach ($values as $name => $value) $replace['{' . $name . '}'] = $value;
        return strtr($this->texts[$key], $replace);
    }

    public static function registerCommands(): void
    {
        foreach (['', ...self::LANGUAGES] as $code) {
            $lang = new self($code);
            $commands = [
                ['command' => 'start', 'description' => $lang->get('command.start')],
                ['command' => 'language', 'description' => $lang->get('command.language')],
                ['command' => 'terms', 'description' => $lang->get('terms')],
                ['command' => 'support', 'description' => $lang->get('command.support')],
                ['command' => 'paysupport', 'description' => $lang->get('command.paysupport')],
            ];
            // The list without a language code is shown to everyone else.
            Request::setMyCommands(['commands' => $commands] + ($code ? ['language_code' => $code] : []));
        }
    }

    public static function menuCommand(?string $text): ?string
    {
        foreach (self::LANGUAGES as $language) {
            $lang = new self($language);
            foreach (self::MENU as $command => $key) {
                if ($lang->get($key) === $text) return $command;
            }
        }
        return null;
    }
}
