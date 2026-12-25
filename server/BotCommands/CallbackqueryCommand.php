<?php

namespace Longman\TelegramBot\Commands\SystemCommands;

use Longman\TelegramBot\Commands\SystemCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Request;

use Longman\TelegramBot\Conversation;
use Longman\TelegramBot\Entities\InlineKeyboard;

use AdminPanel\Model\Cart;
use AdminPanel\Model\Products;
use AdminPanel\Model\Settings;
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

        if (!$this->getCallbackQuery()?->getMessage()) return Request::emptyResponse();
        $answer         = null;
        $chat_id        = $this->getCallbackQuery()->getMessage()->getChat()->getId();
        $user_id        = $this->getCallbackQuery()->getFrom()->getId();
        $message_id     = $this->getCallbackQuery()->getMessage()->getMessageId();

        if ($this->getCallbackQuery()->getData() == 'null') return $this->getCallbackQuery()->answer();

        parse_str($this->getCallbackQuery()->getData() ?? '', $params);

        $command = $params['c'] ?? '';
        if ($this->getConfig('type', 1) && in_array($command, ['ac', 'dc', 'cc', 'tc', 'ec', 'ecdc'], true)) {
            return $this->getCallbackQuery()->answer();
        }

        foreach (['id', 'rp', 'np', 'qu'] as $key) {
            if (isset($params[$key]) && (!is_string($params[$key]) || !ctype_digit($params[$key])
                || $params[$key] < 1 || $params[$key] > 4294967295)) {
                return $this->getCallbackQuery()->answer(['text' => 'Некоректні параметри.']);
            }
        }

        switch ($command) {
            case 'oc':
                return $this->telegram->executeCommand('categories');
            case 'op':
                if (!isset($params['id'])) return $this->getCallbackQuery()->answer();
                return $this->telegram->executeCommand('product');
            case 'mq':
                if (!isset($params['id']) || !Products::getVisibleByID($params['id'])) {
                    return $this->getCallbackQuery()->answer(['text' => 'Товар недоступний.']);
                }
                $conversation = new Conversation($user_id, $chat_id, 'product');
                $conversation->notes = ['id' => $params['id'], 'rp' => $params['rp'] ?? 1];
                $conversation->update();
                Request::editMessageText([
                    'chat_id' => $chat_id,
                    'message_id' => $message_id,
                    'text' => 'Введіть кількість товару',
                    'reply_markup' => ['inline_keyboard' => []]
                ]);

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
                $terms = Settings::getOnly(['terms'])['terms'];
                Request::sendMessage(['chat_id' => $user_id, 'text' => $terms ?: 'Умови продажу ще не додано.']);
                break;
            case 'go':
                if (!isset($params['id']) || !Orders::view($params['id'], $user_id)) {
                    return $this->getCallbackQuery()->answer(['text' => 'Замовлення недоступне.']);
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
