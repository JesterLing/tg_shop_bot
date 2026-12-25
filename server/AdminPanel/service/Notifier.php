<?php

namespace AdminPanel\Service;

use AdminPanel\Model\Settings;
use AdminPanel\Module\DB;
use Longman\TelegramBot\Request;

final class Notifier
{
    public static function admins(string $message): void
    {
        try {
            $ids = DB::query('SELECT DISTINCT user_id FROM admins')->fetchAll(\PDO::FETCH_COLUMN);
            foreach ($ids as $id) {
                try {
                    Request::sendMessage(['chat_id' => $id, 'text' => $message]);
                } catch (\Throwable) {
                    // A blocked admin must not prevent the other notifications.
                }
            }
        } catch (\Throwable) {
            error_log('Could not load shop administrators');
        }
    }

    public static function thanks(int $buyer): void
    {
        try {
            $text = Settings::getOnly(['success_order'])['success_order'];
            if ($text === (new BotText())->get('thanks')) $text = BotText::buyer($buyer)->get('thanks');
            if ($text !== '') Request::sendMessage(['chat_id' => $buyer, 'text' => $text]);
        } catch (\Throwable) {
            // Delivery was already confirmed.
        }
    }
}
