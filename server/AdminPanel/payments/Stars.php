<?php

namespace AdminPanel\Payments;

use AdminPanel\Module\Payment;
use AdminPanel\Service\TelegramGateway;
use Longman\TelegramBot\Request;

final class Stars extends Payment
{
    public function invoice(array $order): bool
    {
        $title = mb_substr($order['product'], 0, 32);
        return Request::sendInvoice([
            'chat_id' => $order['user_id'],
            'title' => $title,
            'description' => $order['product'] . ' × ' . $order['quantity'],
            'payload' => $order['payload'],
            'provider_token' => '',
            'currency' => 'XTR',
            'prices' => [['label' => $title, 'amount' => $order['sum']]],
        ])->isOk();
    }

    public function refund(int $buyer, string $charge): bool
    {
        return TelegramGateway::refundStarPayment($buyer, $charge);
    }
}
