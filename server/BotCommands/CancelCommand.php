<?php

namespace Longman\TelegramBot\Commands\SystemCommands;

use AdminPanel\Service\BotText;
use Longman\TelegramBot\Commands\SystemCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Conversation;

class CancelCommand extends SystemCommand
{
    protected $name = 'cancel';
    protected $usage = '/cancel';

    public function execute(): ServerResponse
    {
        $message = $this->getMessage();
        $buyer = $message->getFrom()->getId();
        $lang = BotText::buyer($buyer);
        $conversation = new Conversation($buyer, $message->getChat()->getId());
        $text = $conversation->cancel() ? $lang->get('cancelled') : $lang->get('nothing.cancel');
        return $this->replyToChat($text, [
            'reply_markup' => StartCommand::getKeyboard($this->getConfig('type'), $lang),
        ]);
    }
}
