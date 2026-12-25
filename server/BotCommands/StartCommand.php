<?php

namespace Longman\TelegramBot\Commands\SystemCommands;

use AdminPanel\Service\BotText;
use Longman\TelegramBot\Commands\SystemCommand;
use Longman\TelegramBot\Conversation;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Entities\Keyboard;

class StartCommand extends SystemCommand
{
    protected $name = 'start';
    protected $usage = '/start';

    public function execute(): ServerResponse
    {
        $buyer = $this->getMessage()->getFrom()->getId();
        (new Conversation($buyer, $this->getMessage()->getChat()->getId()))->cancel();
        $lang = BotText::buyer($buyer);
        $greeting = $this->getConfig('greetings');
        if ($greeting === '' || $greeting === (new BotText())->get('greeting')) $greeting = $lang->get('greeting');
        return $this->replyToChat($greeting, [
            'reply_markup' => self::getKeyboard($this->getConfig('type'), $lang),
        ]);
    }

    public static function getKeyboard($type, ?BotText $lang = null): Keyboard
    {
        $lang ??= new BotText();
        return (new Keyboard(
            [$lang->get('menu.catalog'), $type ? $lang->get('menu.profile') : '🛒 Корзина'],
            [$lang->get('menu.orders'), $lang->get('menu.support')]
        ))->setResizeKeyboard(true);
    }
}
