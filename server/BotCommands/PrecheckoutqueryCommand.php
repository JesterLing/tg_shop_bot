<?php

namespace Longman\TelegramBot\Commands\SystemCommands;

use AdminPanel\Service\Orders;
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
        return $query->answer($ok, $ok ? [] : ['error_message' => 'Рахунок недійсний. Оформіть покупку ще раз.']);
    }
}
