<?php

namespace Longman\TelegramBot\Commands\SystemCommands;

use Longman\TelegramBot\Commands\SystemCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Request;

use TelegramBot\InlineKeyboardPagination\Exceptions\InlineKeyboardPaginationException;
use TelegramBot\InlineKeyboardPagination\InlineKeyboardPagination;

use AdminPanel\Model\Purchases;
use AdminPanel\Service\Orders;

class OrdersCommand extends SystemCommand
{
    protected $name = 'orders';
    protected $description = 'Замовлення';
    protected $usage = '/orders';
    protected $version = '1.0.0';

    public function execute(): ServerResponse
    {
        $query = $this->getCallbackQuery();
        $buyer = ($query ?? $this->getMessage())->getFrom()->getId();
        if ($query && $query->getMessage()->getChat()->getId() !== $buyer) return Request::emptyResponse();
        $history = Purchases::getWithPositionsByUserID($buyer);
        if (!$history && $query) return Request::emptyResponse();
        $data = ['chat_id' => $buyer, 'parse_mode' => 'html', 'disable_web_page_preview' => true];
        if (!$history) return Request::sendMessage($data + ['text' => 'Замовлень ще немає.']);

        parse_str($query?->getData() ?? '', $params);
        $page = $this->getInlineKeyboardHistory($history, $params['np'] ?? 1);
        $data['text'] = $this->buildMessage($page['items']);
        foreach ($page['items'] as $order) {
            if ($order['status'] === 'delivered') {
                $data['reply_markup']['inline_keyboard'][] = [
                    ['text' => 'Переглянути ще раз', 'callback_data' => 'c=go&id=' . $order['id']],
                ];
            }
        }
        if (count($page['keyboard']) > 1) $data['reply_markup']['inline_keyboard'][] = $page['keyboard'];
        if (!$query) return Request::sendMessage($data);
        return Request::editMessageText($data + ['message_id' => $query->getMessage()->getMessageId()]);
    }

    private function buildMessage(array $items)
    {
        $message = "";
        foreach ($items as $row) {
            $message = "\xF0\x9F\x92\xA1 Замовлення: #<code>" . $row['id'] . "</code>\n";
            $message .= "\xF0\x9F\x95\x90 Дата: " . (date('d.m.Y H:i', strtotime($row['created_at'])));
            if (!$this->getConfig('type')) {
                $message .= "\n\xF0\x9F\x9A\x9A Доставка: ";
                if ($row['delivery']) {
                    if (preg_match('/^(\-?\d+(\.\d+)?),\s*(\-?\d+(\.\d+)?)$/', $row['address'])) {
                        $message .= "\xF0\x9F\x93\x8D <a href=\"https://www.google.com/maps/search/?api=1&query=" . $row['address'] . "\">Геопозиция</a>";
                    } else {
                        $message .= "\xF0\x9F\x9A\x9A <a href=\"https://www.google.com/maps/search/?api=1&query=" . $row['address'] . "\">" . $row['address'] . "</a>";
                    }
                } else {
                    $message .= "\xF0\x9F\x91\xA3 Самовывоз";
                }
                $message .= "\n\xF0\x9F\x93\xB1 Номер: " . $row['number'];
            }

            $message .= "\n\nСтатус: " . $row['status'];
            foreach ($row['positions'] as $pos) {
                $message .= "\n" . htmlspecialchars($pos['product']) . ' | ' . $pos['price'] . ' ⭐. | x' . $pos['quantity'] . ' шт.';
                if (!is_null($pos['dis_percent']) && !is_null($pos['discount'])) {
                    if ($pos['quantity'] >= $pos['discount']) {
                        $message .= " \xE2\x9D\x97\xF0\x9F\x8E\x81 -" . $pos['dis_percent'] . '%';
                    }
                }
                $message .= ' = ' . Orders::total($pos, $pos['quantity']) . ' ⭐.';
            }
            $message .= "\n\n\xF0\x9F\x92\xB0 Разом: " . $row['sum'] . ' ⭐.';
        }
        return $message;
    }

    private function getInlineKeyboardHistory(array $items, $page = 1)
    {
        $ikp = new InlineKeyboardPagination($items, 'hs', 1, 1);
        $ikp->setCallbackDataFormat('c={COMMAND}&rp={OLD_PAGE}&np={NEW_PAGE}');
        try {
            $pagination = $ikp->getPagination($page);
        } catch (InlineKeyboardPaginationException $e) {
            $pagination = $ikp->getPagination(1);
        }
        return $pagination;
    }

    public static function giveOrderReal($success_text, $user_id)
    {
        Request::sendMessage([
            'text' => $success_text,
            'chat_id'      => $user_id,
            'reply_markup' => StartCommand::getKeyboard(0),
        ]);
    }
}
