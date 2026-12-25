<?php

namespace Longman\TelegramBot\Commands\UserCommands;

use AdminPanel\Service\BotText;
use Longman\TelegramBot\Commands\UserCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use AdminPanel\Service\Support;
use Longman\TelegramBot\Request;

class SupportCommand extends UserCommand
{
    protected $name = 'support';
    protected $usage = '/support';

    public function execute(): ServerResponse
    {
        $message = $this->getMessage();
        $buyer = $message->getFrom()->getId();
        if ($message->getChat()->getType() !== 'private' || $message->getChat()->getId() !== $buyer) {
            return Request::emptyResponse();
        }
        Support::open($buyer, strtolower((string) $message->getCommand()) === 'paysupport');
        return $this->replyToChat(BotText::buyer($buyer)->get('support.prompt'));
    }
}
