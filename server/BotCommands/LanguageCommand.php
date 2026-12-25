<?php

namespace Longman\TelegramBot\Commands\UserCommands;

use AdminPanel\Service\BotText;
use Longman\TelegramBot\Commands\UserCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Entities\InlineKeyboard;

class LanguageCommand extends UserCommand
{
    protected $name = 'language';
    protected $usage = '/language';

    public function execute(): ServerResponse
    {
        $lang = BotText::buyer($this->getMessage()->getFrom()->getId());
        $buttons = [];
        foreach (BotText::LANGUAGES as $code) {
            $buttons[] = ['text' => (new BotText($code))->get('language.name'), 'callback_data' => 'c=lang&lang=' . $code];
        }
        return $this->replyToChat($lang->get('language.choose'), ['reply_markup' => new InlineKeyboard($buttons)]);
    }
}
