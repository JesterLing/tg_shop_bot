<?php

namespace Longman\TelegramBot\Commands\UserCommands;

use Longman\TelegramBot\Commands\UserCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Request;

use TelegramBot\InlineKeyboardPagination\InlineKeyboardPagination;

use AdminPanel\Model\Categories;
use AdminPanel\Model\Products;
use AdminPanel\Service\BotText;
use AdminPanel\Service\CatalogMessage;

class CategoriesCommand extends UserCommand
{
    protected $name = 'categories';
    protected $description = 'Каталог';
    protected $usage = '/categories';
    protected $version = '1.0.0';

    public function execute(): ServerResponse
    {
        $query = $this->getCallbackQuery();
        $buyer = ($query ?? $this->getMessage())->getFrom()->getId();
        $lang = BotText::buyer($buyer);
        parse_str($query?->getData() ?? '', $params);
        $id = $params['id'] ?? null;
        $page = (int) ($params['np'] ?? 1);
        $title = $lang->get('catalog');
        if (!$id) {
            $items = Categories::getAllRoot();
        } else {
            if (!Categories::isVisible($id)) return $query->answer(['text' => $lang->get('category.hidden')]);
            $items = Categories::getWithChildByID($id);
            $key = array_search($id, array_column($items, 'id'));
            if ($key === false) return $query->answer(['text' => $lang->get('category.hidden')]);
            $category = $items[$key];
            $title = $lang->get('category', ['name' => $category['cname']]);
            unset($items[$key]);
            usort($items, fn ($a, $b) => $a['order'] <=> $b['order']);
            $items = array_merge($items, Products::getByCtgID($id));
        }
        if (!$items) {
            return $query ? $query->answer(['text' => $lang->get('empty'), 'show_alert' => true])
                : $this->replyToChat($lang->get('empty'));
        }

        $pagination = new InlineKeyboardPagination($items, 'oc', 1, 5);
        $pagination->setCallbackDataFormat('c={COMMAND}&np={NEW_PAGE}' . ($id ? '&id=' . $id : ''));
        if ($page > $pagination->getNumberOfPages()) $page = 1;
        $result = $pagination->getPagination($page);
        $buttons = [];
        foreach ($result['items'] as $row) {
            if (isset($row['cname'])) {
                $text = $row['total'] ? $lang->get('category.count', ['name' => $row['cname'], 'count' => $row['total']]) : $row['cname'];
                $command = 'oc';
            } else {
                $text = $lang->get('list.item', ['name' => $row['pname'], 'price' => $row['price']]);
                if (isset($row['quantity'])) $text .= $lang->get('list.stock', ['count' => $row['quantity']]);
                if (isset($row['dis_percent'])) $text .= $lang->get('discount', ['percent' => $row['dis_percent']]);
                $command = 'op';
            }
            $buttons[] = [['text' => $text, 'callback_data' => 'c=' . $command . '&id=' . $row['id'] . '&rp=' . $page]];
        }
        if ($id) {
            $parent = $category['parent_id'];
            $back = 'c=oc' . ($parent ? '&id=' . $parent : '') . '&np=' . ($params['rp'] ?? 1);
            $buttons[] = [['text' => $lang->get('back'), 'callback_data' => $back]];
        }
        if (count($result['keyboard']) > 1) $buttons[] = $result['keyboard'];
        $data = ['text' => $title, 'reply_markup' => ['inline_keyboard' => $buttons]];
        if (!$query) return Request::sendMessage(['chat_id' => $this->getMessage()->getChat()->getId()] + $data);
        CatalogMessage::show(['chat_id' => $buyer] + $data, $query->getMessage());
        return $query->answer();
    }
}
