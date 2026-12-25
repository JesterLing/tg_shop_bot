<?php

namespace Longman\TelegramBot\Commands\SystemCommands;

use Longman\TelegramBot\Commands\SystemCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Entities\InlineKeyboard;

use AdminPanel\Model\Admins;
use AdminPanel\Service\BotText;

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
            return $this->replyToChat(BotText::buyer($user_id)->get('private'));
        }
        $secret = bin2hex(random_bytes(16));
        if (!Admins::editByID($user_id, $secret, gmdate('Y-m-d H:i:s', time() + 300))) {
            return $this->replyToChat(BotText::buyer($user_id)->get('forbidden'));
        }
        $url = rtrim($_ENV['APP_URL'], '/') . '/auth/' . $secret;

        return $this->replyToChat((new BotText())->get('admin.link'), [
            'parse_mode' => 'html',
            'reply_markup' => new InlineKeyboard([
                ['text' => (new BotText())->get('admin.open'), 'url' => $url]
            ]),
        ]);
    }
}
