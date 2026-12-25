<?php

namespace Longman\TelegramBot\Commands\UserCommands;

use AdminPanel\Service\BotText;
use Longman\TelegramBot\Commands\UserCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use AdminPanel\Model\Settings;
use Longman\TelegramBot\Request;

class TermsCommand extends UserCommand
{
    protected $name = 'terms';
    protected $usage = '/terms';

    public function execute(): ServerResponse
    {
        $buyer = ($this->getCallbackQuery() ?? $this->getMessage())->getFrom()->getId();
        $terms = Settings::getOnly(['terms'])['terms'] ?? '';
        if (trim($terms) === '') $terms = BotText::buyer($buyer)->get('terms.empty');
        foreach (mb_str_split($terms, 4096) as $chunk) {
            $response = Request::sendMessage([
                'chat_id' => $buyer, 'text' => $chunk, 'link_preview_options' => ['is_disabled' => true],
            ]);
            if (!$response->isOk()) break;
        }
        return $response;
    }
}
