<?php

namespace Longman\TelegramBot\Commands\SystemCommands;

use AdminPanel\Service\BotText;
use Longman\TelegramBot\Commands\SystemCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use AdminPanel\Model\Users;
use Longman\TelegramBot\Request;

class ProfileCommand extends SystemCommand
{
    protected $name = 'profile';
    protected $usage = '/profile';

    public function execute(): ServerResponse
    {
        if (!$this->getConfig('type')) return Request::emptyResponse();
        $buyer = $this->getMessage()->getFrom()->getId();
        $user = Users::getByID($buyer);
        $name = isset($user['username']) ? '@' . $user['username'] : trim($user['first_name'] . ' ' . $user['last_name']);
        $link = '<a href="tg://user?id=' . $buyer . '">' . htmlspecialchars($name ?: (string) $buyer) . '</a>';
        return $this->replyToChat(BotText::buyer($buyer)->get('profile', [
            'user' => $link, 'count' => $user['orders'],
        ]), ['parse_mode' => 'html']);
    }
}
