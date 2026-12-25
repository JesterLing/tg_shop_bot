<?php

namespace Longman\TelegramBot\Commands\SystemCommands;

use AdminPanel\Service\Orders;
use AdminPanel\Service\BotText;
use Longman\TelegramBot\Commands\SystemCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Request;

class PrecheckoutqueryCommand extends SystemCommand
{
    protected $name = 'precheckoutquery';

    public function execute(): ServerResponse
    {
        $query = $this->getPreCheckoutQuery();
        if (!$query) return Request::emptyResponse();
        try {
            $ok = Orders::approve($query->getFrom()->getId(), $query->getInvoicePayload(),
                $query->getCurrency(), $query->getTotalAmount());
        } catch (\Throwable) {
            $ok = false;
        }
        if ($ok) return $query->answer(true);
        $user = $query->getFrom();
        try {
            $lang = BotText::buyer($user->getId(), $user->getLanguageCode());
        } catch (\Throwable) {
            $lang = new BotText($user->getLanguageCode() ?? 'uk');
        }
        return $query->answer(false, ['error_message' => $lang->get('invoice.invalid')]);
    }
}
