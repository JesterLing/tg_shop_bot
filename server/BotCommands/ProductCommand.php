<?php

namespace Longman\TelegramBot\Commands\UserCommands;

use Longman\TelegramBot\Commands\UserCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Conversation;

use Longman\TelegramBot\Entities\InlineKeyboard;

use AdminPanel\Model\Products;
use AdminPanel\Model\Cart;
use AdminPanel\Service\Orders;
use AdminPanel\Service\OrderError;
use AdminPanel\Service\BotText;
use AdminPanel\Service\CatalogMessage;

class ProductCommand extends UserCommand
{

    protected $name = 'product';
    protected $description = 'Продукт';
    protected $usage = '/product';
    protected $version = '1.0.0';

    public function execute(): ServerResponse
    {
        $query = $this->getCallbackQuery();
        $buyer = ($query ?? $this->getMessage())->getFrom()->getId();
        $lang = BotText::buyer($buyer);
        if ($query) {
            parse_str($query->getData(), $params);
        } else {
            $conversation = new Conversation($buyer, $this->getMessage()->getChat()->getId());
            if ($conversation->getCommand() !== 'product') return $this->replyToChat($lang->get('product.choose'));
            $quantity = trim((string) $this->getMessage()->getText(true));
            if (!ctype_digit($quantity) || $quantity < 1 || $quantity > 4294967295) {
                return $this->replyToChat($lang->get('quantity.prompt'));
            }
            $params = ['qu' => (int) $quantity] + $conversation->notes;
        }

        $product = Products::getVisibleByID($params['id']);
        if (!$product) {
            if ($query) return $query->answer(['text' => $lang->get('product.hidden')]);
            $conversation->stop();
            return $this->replyToChat($lang->get('product.hidden'));
        }
        $quantity = (int) ($params['qu'] ?? 1);
        try {
            if (isset($params['qu'], $product['quantity']) && $quantity > $product['quantity']) {
                throw new OrderError('quantity.excess');
            }
            $message = $this->buildProduct($lang, $product, $quantity, $params['rp'] ?? 1);
        } catch (OrderError $e) {
            return $query ? $query->answer(['text' => $lang->get($e->key)]) : $this->replyToChat($lang->get($e->key));
        }
        if (!$query) $conversation->stop();
        $message += ['chat_id' => $buyer, 'parse_mode' => 'HTML'];
        $result = CatalogMessage::show($message, $query?->getMessage(), $product['image']['path'] ?? null);
        return $query ? $query->answer() : $result;
    }

    private function buildProduct(BotText $lang, array $product_info, int $quantity, int $returnPage): array
    {
        $lines = [$lang->get('product', ['name' => htmlspecialchars($product_info['name'])])];
        if (isset($product_info['quantity'])) $lines[] = $lang->get('stock', ['count' => $product_info['quantity']]);
        $price = $lang->get('price', ['price' => $product_info['price']]);
        if (isset($product_info['dis_percent'], $product_info['discount'])) {
            $price .= $lang->get('discount', ['percent' => $product_info['dis_percent']]);
            if ($product_info['discount']) $price .= $lang->get('threshold', ['count' => $product_info['discount']]);
        }
        $lines[] = $price;
        if (isset($product_info['description'])) {
            $lines[] = $lang->get('description', ['text' => htmlspecialchars($product_info['description'])]);
        }
        $message['text'] = implode("\n", $lines);

        if ($this->getConfig('type')) {
            $id = $product_info['id'];
            $back = ['text' => $lang->get('back'), 'callback_data' => 'c=oc&id=' . $product_info['category'] . '&np=' . $returnPage];
            if ($product_info['quantity'] === 0) {
                $message['reply_markup'] = new InlineKeyboard([$back]);
                return $message;
            }
            $amount = Orders::total($product_info, $quantity);
            $message['text'] .= "\n" . $lang->get('agree');
            $message['reply_markup'] = new InlineKeyboard(
                [['text' => $lang->get('buy', ['amount' => $amount]), 'callback_data' => "c=so&id=$id&qu=$quantity"],
                 ['text' => $lang->get('terms'), 'callback_data' => 'c=terms']],
                [['text' => $lang->get('quantity.minus'), 'callback_data' => "c=op&id=$id&rp=$returnPage&qu=" . max(1, $quantity - 1)],
                 ['text' => $lang->get('quantity', ['count' => $quantity]), 'callback_data' => 'c=null'],
                 ['text' => $lang->get('quantity.plus'), 'callback_data' => "c=op&id=$id&rp=$returnPage&qu=" . ($quantity + 1)]],
                [['text' => $lang->get('quantity.edit'), 'callback_data' => "c=mq&id=$id&rp=$returnPage"]],
                [$back]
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
