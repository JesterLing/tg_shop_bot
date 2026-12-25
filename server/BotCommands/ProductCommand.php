<?php

namespace Longman\TelegramBot\Commands\UserCommands;

use Longman\TelegramBot\Commands\UserCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Request;
use Longman\TelegramBot\Conversation;

use TelegramBot\InlineKeyboardPagination\InlineKeyboardPagination;
use Longman\TelegramBot\Entities\InlineKeyboard;

use AdminPanel\Model\Products;
use AdminPanel\Model\Cart;
use AdminPanel\Service\Orders;

class ProductCommand extends UserCommand
{

    protected $name = 'product';
    protected $description = 'Продукт';
    protected $usage = '/product';
    protected $version = '1.0.0';

    public function execute(): ServerResponse
    {
        if ($this->getCallbackQuery() !== null) {

            $params = InlineKeyboardPagination::getParametersFromCallbackData($this->getCallbackQuery()->getData());

            $product = Products::getVisibleByID($params['id']);
            if (!$product) {
                return $this->getCallbackQuery()->answer(['text' => 'Товар недоступний.']);
            }
            $quantity = $params['qu'] ?? 1;
            if ($product['quantity'] !== null && $quantity > $product['quantity'] && isset($params['qu'])) {
                return $this->getCallbackQuery()->answer(['text' => 'Недостатньо товару.']);
            }
            $message = $this->buildProduct($product, $quantity, $params['rp'] ?? 1);

            $message['chat_id'] = $this->getCallbackQuery()->getMessage()->getChat()->getId();
            $message['message_id'] = $this->getCallbackQuery()->getMessage()->getMessageId();
            $message['disable_web_page_preview'] = false;
            $message['parse_mode'] = 'HTML';
            Request::editMessageText($message);
            return $this->getCallbackQuery()->answer();
        } else {

            $conversation = new Conversation($this->getMessage()->getFrom()->getId(), $this->getMessage()->getChat()->getId());
            if ($conversation->getCommand() == $this->getName()) {
                $quantity = trim($this->getMessage()->getText(true));
                if (ctype_digit($quantity) && $quantity <= 4294967295) {
                    if ($quantity < 1) {
                        return $this->replyToChat('Введіть цілу кількість від 1.');
                    }
                    $product = Products::getVisibleByID($conversation->notes['id']);
                    if (!$product) {
                        $conversation->stop();
                        return $this->replyToChat('Товар недоступний.');
                    }
                    if (!is_null($product['quantity'])) {
                        if ($quantity > $product['quantity']) {
                            return $this->replyToChat('Недостатньо товару. Введіть меншу кількість.');
                        }
                    }
                    $conversation->notes['quantity'] = $quantity;
                    $conversation->update();

                    $message = $this->buildProduct($product, $conversation->notes['quantity'], $conversation->notes['rp'] ?? 1);

                    $message['chat_id'] = $this->getMessage()->getChat()->getId();
                    $message['disable_web_page_preview'] = false;
                    $message['parse_mode'] = 'HTML';
                    $conversation->stop();
                    return Request::sendMessage($message);
                } else {
                    return $this->replyToChat('Введіть кількість товару.');
                }
            }
            return $this->replyToChat('Виберіть товар у каталозі.');
        }
    }

    private function buildProduct(array $product_info, $quantity = null, $returnPage = 1)
    {
        $message['text'] = '';
        $message['text'] .= "\xF0\x9F\x93\x83 Товар: " . htmlspecialchars($product_info['name']) . "\r\n";
        if (!is_null($product_info['quantity'])) $message['text'] .= "\xF0\x9F\x92\xAF Кількість: " . $product_info['quantity'] . " шт.\r\n";
        $message['text'] .= "\xF0\x9F\x92\xB0 Ціна: " . $product_info['price'] . ' ⭐';
        if (!is_null($product_info['dis_percent']) && !is_null($product_info['discount'])) {
            $message['text'] .= "\xE2\x9D\x97\xF0\x9F\x8E\x81 -" . $product_info['dis_percent'] . '%';
            if ($product_info['discount'] != 0) $message['text'] .= ' при купівлі від ' . $product_info['discount'] . ' шт.';
        }
        $message['text'] .= "\r\n";
        if (!is_null($product_info['description'])) $message['text'] .= "\xF0\x9F\x93\x83 Опис: " . htmlspecialchars($product_info['description']) . "\r\n";

        if ($this->getConfig('type')) {
            if ($product_info['quantity'] === 0) {
                $message['reply_markup'] = new InlineKeyboard(
                    [['text' => 'Назад', 'callback_data' => 'c=oc&id=' . $product_info['category'] . '&np=' . $returnPage]]
                );
                return $message;
            }
            try {
                $amount = Orders::total($product_info, (int) $quantity);
            } catch (\DomainException $e) {
                return ['text' => $e->getMessage()];
            }
            $message['text'] .= "Купуючи товар, ви погоджуєтеся з умовами продажу.";
            $message['reply_markup'] = new InlineKeyboard(
                [['text' => "🛒 Купити за $amount ⭐", 'callback_data' => 'c=so&id=' . $product_info['id'] . '&qu=' . $quantity],
                 ['text' => 'Умови продажу', 'callback_data' => 'c=terms']],
                [['text' => "\xE2\x9E\x96", 'callback_data' => 'c=op&id=' . $product_info['id'] . '&qu=' . max(1, $quantity - 1) . '&cid=' . $product_info['category'] . '&rp=' . $returnPage], ['text' => 'Кількість: ' . $quantity . ' шт', 'callback_data' => 'c=null'], ['text' => "\xE2\x9E\x95", 'callback_data' => 'c=op&id=' . $product_info['id'] . '&qu=' . ($quantity + 1) . '&cid=' . $product_info['category'] . '&rp=' . $returnPage]],
                [['text' => 'Вказати кількість', 'callback_data' => 'c=mq&id=' . $product_info['id'] . '&cid=' . $product_info['category'] . '&rp=' . $returnPage]],
                [['text' => 'Назад', 'callback_data' => 'c=oc&id=' . $product_info['category'] . '&np=' . $returnPage]]
            );
        } else {
            $quantity = Cart::getPositionQuantity($this->getCallbackQuery()->getFrom()->getId(), $product_info['id']);
            if (is_null($quantity)) {
                $message['reply_markup'] = new InlineKeyboard(
                    [['text' => "\xF0\x9F\x9B\x92 Добавить в корзину", 'callback_data' => 'c=ac&id=' . $product_info['id'] . '&rp=' . $returnPage . '&cid=' . $product_info['category']]],
                    [['text' => 'Назад', 'callback_data' => 'c=oc&id=' . $product_info['category'] . '&np=' . $returnPage]]
                );
            } else {
                $message['reply_markup'] = new InlineKeyboard(
                    [['text' => "\xF0\x9F\x9B\x92 Перейти в корзину", 'callback_data' => 'c=tc']],
                    [['text' => "\xE2\x9E\x96", 'callback_data' => 'c=dc&id=' . $product_info['id'] . '&cid=' . $product_info['category'] . '&rp=' . $returnPage], ['text' => 'В корзине: ' . $quantity . ' шт', 'callback_data' => 'c=null'], ['text' => "\xE2\x9E\x95", 'callback_data' => 'c=ac&id=' . $product_info['id'] . '&cid=' . $product_info['category'] . '&rp=' . $returnPage]],
                    [['text' => 'Назад', 'callback_data' => 'c=oc&id=' . $product_info['category'] . '&np=' . $returnPage]]
                );
            }
        }
        return $message;
    }
}
