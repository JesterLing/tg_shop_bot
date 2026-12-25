<?php

namespace Longman\TelegramBot\Commands\SystemCommands;

use Longman\TelegramBot\Commands\SystemCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Entities\InlineKeyboard;

use AdminPanel\Model\Admins;

class AdminCommand extends SystemCommand
{

    protected $name = 'admin';
    protected $description = 'Адмінпанель';
    protected $usage = '/admin';
    protected $version = '1.0.0';

    public function execute(): ServerResponse
    {
        $user_id = $this->getMessage()->getFrom()->getId();
        if ($this->getMessage()->getChat()->getType() !== 'private') {
            return $this->replyToChat('Вхід доступний лише в приватному чаті з ботом.');
        }
        $secret = bin2hex(random_bytes(16));
        if (!Admins::editByID($user_id, $secret, gmdate('Y-m-d H:i:s', time() + 300))) {
            return $this->replyToChat('У вас немає прав адміністратора.');
        }
        $url = rtrim($_ENV['APP_URL'], '/') . '/auth/' . $secret;

        return $this->replyToChat('Одноразове посилання для входу в адмінпанель діє 5 хвилин.', [
            'parse_mode' => 'html',
            'reply_markup' => new InlineKeyboard([
                ['text' => "\xF0\x9F\x94\x91 Перейти", 'url' => $url]
            ]),
        ]);
    }
}
