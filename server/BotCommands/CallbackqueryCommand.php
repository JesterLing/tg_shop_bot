<?php

namespace Longman\TelegramBot\Commands\SystemCommands;

use Longman\TelegramBot\Commands\SystemCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Request;

use Longman\TelegramBot\Conversation;
use Longman\TelegramBot\Entities\InlineKeyboard;

use AdminPanel\Model\Cart;
use AdminPanel\Model\Products;
use AdminPanel\Model\Users;
use AdminPanel\Service\BotText;
use AdminPanel\Service\CatalogMessage;
use AdminPanel\Service\Orders;

/**
 * Callback query command
 */
class CallbackqueryCommand extends SystemCommand
{
    /**
     * @var callable[]
     */
    protected static $callbacks = [];

    /**
     * @var string
     */
    protected $name = 'callbackquery';

    /**
     * @var string
     */
    protected $description = 'Обработка callback query';

    /**
     * @var string
     */
    protected $version = '1.2.0';

    /**
     * Command execute method
     *
     * @return ServerResponse
     */
    public function execute(): ServerResponse
    {

        $query = $this->getCallbackQuery();
        if (!$query?->getMessage()) return Request::emptyResponse();
        $answer = null;
        $chat_id = $query->getMessage()->getChat()->getId();
        $user_id = $query->getFrom()->getId();
        $message_id = $query->getMessage()->getMessageId();
        $lang = BotText::buyer($user_id);
        $data = $query->getData();
        if ($data === 'null' || $data === 'c=null') return $query->answer();
        if (preg_match('/^c=lang&lang=([a-z]{2})$/D', $data, $match) && in_array($match[1], BotText::LANGUAGES, true)) {
            Users::setLanguage($user_id, $match[1]);
            $lang = new BotText($match[1]);
            Request::sendMessage([
                'chat_id' => $user_id, 'text' => $lang->get('language.saved'),
                'reply_markup' => StartCommand::getKeyboard(1, $lang),
            ]);
            return $query->answer();
        }

        if (!preg_match('/^c=[a-z]+(?:&(?:id|cid|rp|np|qu|price)=[1-9][0-9]{0,9})*$/D', $data)) {
            return $query->answer(['text' => $lang->get('invalid')]);
        }
        parse_str($data, $params);
        $command = $params['c'];
        unset($params['c']);
        if (count($params) !== substr_count($data, '&')
            || (in_array($command, ['op', 'mq', 'so', 'go'], true) && !isset($params['id']))
            || ($command === 'so' && !isset($params['qu']))) {
            return $query->answer(['text' => $lang->get('invalid')]);
        }
        foreach ($params as $value) {
            if ($value > 4294967295) return $query->answer(['text' => $lang->get('invalid')]);
        }
        if ($this->getConfig('type', 1) && in_array($command, ['ac', 'dc', 'cc', 'tc', 'ec', 'ecdc'], true)) {
            return $query->answer();
        }

        switch ($command) {
            case 'oc':
                return $this->telegram->executeCommand('categories');
            case 'op':
                return $this->telegram->executeCommand('product');
            case 'mq':
                if (!Products::getVisibleByID($params['id'])) {
                    return $this->getCallbackQuery()->answer(['text' => $lang->get('product.hidden')]);
                }
                $conversation = new Conversation($user_id, $chat_id, 'product');
                $conversation->notes = ['id' => $params['id'], 'rp' => $params['rp'] ?? 1];
                $conversation->update();
                CatalogMessage::show([
                    'chat_id' => $chat_id, 'text' => $lang->get('quantity.prompt'),
                    'reply_markup' => ['inline_keyboard' => []],
                ], $query->getMessage());

                break;
            case 'ac':    // add to cart

                Cart::addPosition($user_id, $params['id']);
                $quantity = Cart::getPositionQuantity($user_id, $params['id']);

                Request::editMessageReplyMarkup([
                    'chat_id'    => $chat_id,
                    'message_id' => $message_id,
                    'reply_markup' => new InlineKeyboard(
                        [['text' => "\xF0\x9F\x9B\x92 Перейти в корзину", 'callback_data' => 'c=tc']],
                        [['text' => "\xE2\x9E\x96", 'callback_data' => 'c=dc&id=' . $params['id'] . '&cid=' . $params['cid'] . '&rp=' . $params['rp']], ['text' => 'В корзине: ' . $quantity . ' шт', 'callback_data' => 'c=null'], ['text' => "\xE2\x9E\x95", 'callback_data' => 'c=ac&id=' . $params['id'] . '&cid=' . $params['cid'] . '&rp=' . $params['rp']]],
                        [['text' => 'Назад', 'callback_data' => 'c=oc&id=' . $params['cid'] . '&np=' . $params['rp']]]
                    )
                ]);

                break;
            case 'dc': // delete from cart

                Cart::delPosition($user_id, $params['id']);
                $quantity = Cart::getPositionQuantity($user_id, $params['id']);
                if (empty($quantity)) {
                    Request::editMessageReplyMarkup([
                        'chat_id'    => $chat_id,
                        'message_id' => $message_id,
                        'reply_markup' => new InlineKeyboard(
                            [['text' => "\xF0\x9F\x9B\x92 Добавить в корзину", 'callback_data' => 'c=ac&id=' . $params['id']]],
                            [['text' => 'Назад', 'callback_data' => 'c=oc&id=' . $params['cid'] . '&np=' . $params['rp']]]
                        )
                    ]);
                } else {
                    Request::editMessageReplyMarkup([
                        'chat_id'    => $chat_id,
                        'message_id' => $message_id,
                        'reply_markup' => new InlineKeyboard(
                            [['text' => "\xF0\x9F\x9B\x92 Перейти в корзину", 'callback_data' => 'c=tc']],
                            [['text' => "\xE2\x9E\x96", 'callback_data' => 'c=dc&id=' . $params['id'] . '&cid=' . $params['cid'] . '&rp=' . $params['rp']], ['text' => 'В корзине: ' . $quantity . ' шт', 'callback_data' => 'c=null'], ['text' => "\xE2\x9E\x95", 'callback_data' => 'c=ac&id=' . $params['id'] . '&cid=' . $params['cid'] . '&rp=' . $params['rp']]],
                            [['text' => 'Назад', 'callback_data' => 'c=oc&id=' . $params['cid'] . '&np=' . $params['rp']]]
                        )
                    ]);
                }
                break;
            case 'cc':   // clear cart

                Cart::clearAll($user_id);
                Request::editMessageText([
                    'chat_id'    => $chat_id,
                    'message_id' => $message_id,
                    'text'       => 'Корзина пуста'
                ]);

                break;
            case 'tc':   // open cart

                $this->telegram->executeCommand('cart');

                break;
            case 'ec':   // edit cart

                $data = [
                    'chat_id'    => $chat_id,
                    'message_id' => $message_id,
                ];
                if ($params['ac'] == 'del') {
                    $quantity = Cart::getPositionQuantity($user_id, $params['id']);
                    Cart::delPosition($user_id, $params['id'], $quantity);
                    $params['np'] = $params['rp'];
                }
                if ($params['ac'] == 'pls') {
                    Cart::addPosition($user_id, $params['id']);
                }
                if ($params['ac'] == 'min') {
                    Cart::delPosition($user_id, $params['id']);
                    $quantity = Cart::getPositionQuantity($user_id, $params['id']);
                    if (is_null($quantity)) $params['np'] = $params['rp'];
                }
                $cart = Cart::getAllByUserID($user_id);
                if (empty($cart)) {
                    $data['text'] = 'Корзина пуста';
                    Request::editMessageText($data);
                    break;
                }
                if (empty($params['np'])) $params['np'] = 1;
                if ($pagination = CartCommand::getInlineKeyboardEditCart($cart, $params['np'])) {
                    $data['text'] = CartCommand::buildEditCart($pagination['items'][0]);
                    $quantity = Cart::getPositionQuantity($user_id, $pagination['items'][0]['id']);
                    $data['reply_markup']['inline_keyboard'] = [
                        [
                            ['text' => "\xE2\x9E\x96", 'callback_data' => 'c=ec&ac=min&id=' . $pagination['items'][0]['id'] . '&np=' . $params['np']],
                            ['text' => "\xE2\x9D\x8C Убрать", 'callback_data' => 'c=ec&ac=del&id=' . $pagination['items'][0]['id'] . '&np=' . $params['np']],
                            ['text' => "\xE2\x9E\x95", 'callback_data' => 'c=ec&ac=pls&id=' . $pagination['items'][0]['id'] . '&np=' . $params['np']]
                        ],
                        [['text' => "\xF0\x9F\x94\x99 Назад в корзину", 'callback_data' => 'c=tc']]
                    ];

                    if (count($pagination['keyboard']) > 1) $data['reply_markup']['inline_keyboard'][] = $pagination['keyboard'];
                    Request::editMessageText($data);
                }

                break;
            case 'terms':
                $this->telegram->executeCommand('terms');
                break;
            case 'go':
                if (!Orders::view($params['id'], $user_id)) {
                    return $this->getCallbackQuery()->answer(['text' => $lang->get('order.unavailable')]);
                }
                break;
            case 'so':
                return $this->telegram->executeCommand('payment');

            case 'hs':

                $this->telegram->executeCommand('orders');

                break;

            case 'ecdc':
                Cart::delPosition($user_id, $params['id']);
                $quantity = Cart::getPositionQuantity($user_id, $params['id']);
                if (empty($quantity)) {
                    $this->getCallbackQuery()->answer([
                        'text'       => 'Уже минимальное количество',
                        'show_alert' => true,
                        'cache_time' => 0,
                    ]);
                } else {
                    Request::editMessageReplyMarkup([
                        'chat_id'    => $chat_id,
                        'message_id' => $message_id,
                        'reply_markup' => new InlineKeyboard(
                            [
                                ['text' => "\xE2\x9E\x96", 'callback_data' => 'c=dc&id=' . $params['id'] . '&rp=' . $params['rp']],
                                ['text' => 'В корзине: ' . $quantity . ' шт', 'callback_data' => 'c=null'],
                                ['text' => "\xE2\x9E\x95", 'callback_data' => 'c=ac&id=' . $params['id'] . '&rp=' . $params['rp']]
                            ],
                            [['text' => "\xE2\x9D\x8C Убрать", 'callback_data' => 'c=ecdl&id=' . $params['id'] . '&rp=' . $params['rp']]],
                            [['text' => "\xF0\x9F\x94\x99 Назад в корзину", 'callback_data' => 'c=tc']]
                        )
                    ]);
                }

                break;

        }

        // Call all registered callbacks.
        foreach (self::$callbacks as $callback) {
            $answer = $callback($this->getCallbackQuery());
        }

        return ($answer instanceof ServerResponse) ? $answer : $this->getCallbackQuery()->answer();
    }

    /**
     * Add a new callback handler for callback queries.
     *
     * @param $callback
     */
    public static function addCallbackHandler($callback): void
    {
        self::$callbacks[] = $callback;
    }
}
