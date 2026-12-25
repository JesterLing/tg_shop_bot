<?php

namespace Longman\TelegramBot\Commands\SystemCommands;

use Longman\TelegramBot\Commands\SystemCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Conversation;
use Longman\TelegramBot\Entities\Keyboard;
use Longman\TelegramBot\Entities\KeyboardButton;
use Longman\TelegramBot\Request;

use AdminPanel\Model\Purchases;
use AdminPanel\Model\Cart;
use AdminPanel\Service\Orders;
use AdminPanel\Service\BotText;
use AdminPanel\Service\OrderError;

class PaymentCommand extends SystemCommand
{

    protected $name = 'payment';
    protected $description = 'Оплата';
    protected $usage = '/payment';
    protected $version = '1.0.0';
    protected $conversation;

    public function execute(): ServerResponse
    {
        if ($this->getConfig('type', 1)) {
            $query = $this->getCallbackQuery();
            $lang = BotText::buyer(($query ?? $this->getMessage())->getFrom()->getId());
            if (!$query) return $this->replyToChat($lang->get('unavailable') . ' ' . $lang->get('product.choose'));
            parse_str($query->getData(), $params);
            try {
                Orders::buy($query->getFrom()->getId(), (int) ($params['id'] ?? 0), $params['qu'] ?? null);
            } catch (OrderError $e) {
                return $query->answer(['text' => $lang->get($e->key), 'show_alert' => true]);
            }
            return $query->answer();
        }

        if ($this->getCallbackQuery() !== null) {
            $message = $this->getCallbackQuery()->getMessage();
            $user_id = $this->getCallbackQuery()->getFrom()->getId();
        } else {
            $message = $this->getMessage();
            $user_id = $message->getFrom()->getId();
        }

        $chat    = $message->getChat();
        $text    = trim($message->getText(true));
        $chat_id = $chat->getId();

        $this->conversation = new Conversation($user_id, $chat_id, $this->getName());

        $notes = &$this->conversation->notes;
        !is_array($notes) && $notes = [];

        if (empty($notes['state'])) {
            $notes['state'] = 0;
        }

        $result = Request::emptyResponse();

        if ($text == 'Отмена') {
            return $this->telegram->executeCommand('cancel');
        }

        switch ($notes['state']) {
            case 0:

                if ($message->getContact() !== null) {

                    $notes['phone'] = $message->getContact()->getPhoneNumber();
                } elseif ($text !== '' && preg_match("/^\+380\d{3}\d{2}\d{2}\d{2}$/", $text)) {

                    $notes['phone'] = $text;
                    $text = '';
                } else {

                    $notes['state'] = 0;
                    $this->conversation->update();
                    Request::editMessageReplyMarkup([
                        'chat_id'    => $chat_id,
                        'message_id' => $message->getMessageId(),
                        'reply_markup' => ['inline_keyboard' => []]
                    ]);
                    $data = [
                        'text' => 'Нажми поделится номером телефона или введи номер вручную в формате <b>+380*********</b>:',
                        'chat_id'      => $chat_id,
                        'parse_mode' => 'html',
                        'reply_markup' => (new Keyboard((new KeyboardButton('Поделится номером телефона'))->setRequestContact(true), ['Отмена']))->setResizeKeyboard(true)->setOneTimeKeyboard(true),
                    ];

                    $result = Request::sendMessage($data);
                    break;
                }

            case 1:
                if ($text == 'По адресу') {
                    $notes['delivery'] = 1;
                } elseif ($text == 'Самовывоз') {
                    $notes['delivery'] = 0;
                } else {
                    $notes['state'] = 1;
                    $this->conversation->update();

                    $data = [
                        'text' => "Как доставить товар?\nДоставка на адрес доплачивается по тарифам такси",
                        'chat_id'      => $chat_id,
                        'reply_markup' => (new Keyboard(['По адресу', 'Самовывоз'], ['Отмена']))->setResizeKeyboard(true)->setOneTimeKeyboard(true),
                    ];

                    $result = Request::sendMessage($data);
                    break;
                }
                $text = '';
            case 2:

                if ($notes['delivery']) {
                    if ($message->getLocation() !== null) {
                        $notes['address'] = $message->getLocation()->getLongitude() . ',' . $message->getLocation()->getLatitude();
                    } else if ($text !== '') {
                        $notes['address'] = $text;
                        $text = '';
                    } else {

                        $notes['state'] = 2;
                        $this->conversation->update();

                        $data = [
                            'text' => 'Введите адрес для доставки или поделитесь своим текущим местоположением:',
                            'chat_id'      => $chat_id,
                            'reply_markup' => (new Keyboard((new KeyboardButton('Поделится местоположением'))->setRequestLocation(true), ['Отмена']))->setResizeKeyboard(true)->setOneTimeKeyboard(true),
                        ];

                        $result = Request::sendMessage($data);
                        break;
                    }
                }

            case 3:
                if (!$this->getConfig('pay_delivery')) {
                    return Request::sendMessage(['chat_id' => $chat_id, 'text' => 'Оплата тимчасово недоступна.']);
                }
                if ($text !== 'При получении') {
                    $notes['state'] = 3;
                    $this->conversation->update();
                    return Request::sendMessage([
                        'text' => 'Оплата',
                        'chat_id' => $chat_id,
                        'reply_markup' => (new Keyboard(['При получении'], ['Отмена']))->setResizeKeyboard(true),
                    ]);
                }

                $amount = Cart::getCartSum($user_id);
                $order_id = Purchases::addNew($user_id, $amount, $notes['address'] ?? null, $notes['phone'], $notes['delivery']);
                $this->conversation->stop();
                Purchases::fillWithPositionsReal($user_id, $order_id);
                OrdersCommand::giveOrderReal($this->getConfig('success_order'), $user_id);
                break;
        }

        return $result;
    }
}
