<?php

namespace AdminPanel\Service;

use AdminPanel\Module\DB;
use Longman\TelegramBot\Conversation;
use Longman\TelegramBot\Entities\Message;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Request;
use PDO;

final class Support
{
    private static function lockBuyer(int $buyer): void
    {
        $stmt = DB::prepare('SELECT id FROM user WHERE id = ? FOR UPDATE');
        $stmt->execute([$buyer]);
        $stmt->fetchColumn();
    }

    public static function open(int $buyer, bool $payment): void
    {
        DB::transaction(function () use ($buyer, $payment) {
            self::lockBuyer($buyer);
            new Conversation($buyer, $buyer, $payment ? 'paysupport' : 'support');
        });
    }

    private static function claim(int $buyer): ?string
    {
        // Count the single consumed conversation, independent of admin count or HTTP failures.
        return DB::transaction(function () use ($buyer) {
            self::lockBuyer($buyer);
            $stmt = DB::prepare("SELECT id, command FROM conversation
                WHERE user_id = ? AND chat_id = ? AND status = 'active'
                AND command IN ('support', 'paysupport') LIMIT 1 FOR UPDATE");
            $stmt->execute([$buyer, $buyer]);
            $conversation = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$conversation) return null;
            $stmt = DB::prepare("SELECT COUNT(*) FROM conversation
                WHERE user_id = ? AND command IN ('support', 'paysupport') AND status = 'stopped'
                AND updated_at > NOW() - INTERVAL 10 MINUTE");
            $stmt->execute([$buyer]);
            $limited = $stmt->fetchColumn() >= 5;
            DB::prepare('UPDATE conversation SET status = ?, updated_at = NOW() WHERE id = ?')
                ->execute([$limited ? 'cancelled' : 'stopped', $conversation['id']]);
            return $limited ? 'limit' : $conversation['command'];
        });
    }

    public static function submit(Message $message): ServerResponse
    {
        $user = $message->getFrom();
        $buyer = $user->getId();
        $command = self::claim($buyer);
        if (!$command) return Request::emptyResponse();
        $lang = BotText::buyer($buyer);
        if ($command === 'limit') {
            return Request::sendMessage(['chat_id' => $buyer, 'text' => $lang->get('support.limit')]);
        }

        $header = (new BotText())->get('support.header', [
            'command' => '/' . $command, 'id' => $buyer,
            'name' => trim($user->getFirstName() . ' ' . $user->getLastName()),
        ]);
        $sent = false;
        $admins = DB::query('SELECT DISTINCT user_id FROM admins')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($admins as $admin) {
            try {
                $ids = self::sendToAdmin($admin, $header, $message);
                foreach ($ids as $id) {
                    DB::prepare('INSERT INTO support_messages (user_id, admin_chat_id, admin_message_id)
                        VALUES (?, ?, ?)')->execute([$buyer, $admin, $id]);
                    $sent = true;
                }
            } catch (\Throwable) {
                // Continue even if one administrator is unreachable.
            }
        }
        return Request::sendMessage([
            'chat_id' => $buyer, 'text' => $sent ? $lang->get('support.sent') : $lang->get('support.failed'),
        ]);
    }

    private static function sendToAdmin(int $admin, string $header, Message $message): array
    {
        $text = $message->getText();
        $combined = $text !== null && mb_strlen($header . "\n\n" . $text) <= 4096;
        $result = Request::sendMessage([
            'chat_id' => $admin, 'text' => $combined ? $header . "\n\n" . $text : $header,
            'link_preview_options' => ['is_disabled' => true],
        ]);
        if (!$result->isOk() || !($id = $result->getResult()->getMessageId())) return [];
        if ($combined) return [$id];

        $data = ['chat_id' => $admin, 'reply_parameters' => ['message_id' => $id]];
        if ($text !== null) {
            $copy = Request::sendMessage($data + ['text' => $text, 'link_preview_options' => ['is_disabled' => true]]);
        } else {
            if ($message->getCaption() !== null) $data['caption'] = $message->getCaption();
            $copy = Request::copyMessage($data + [
                'from_chat_id' => $message->getChat()->getId(), 'message_id' => $message->getMessageId(),
            ]);
        }
        if (!$copy->isOk() || !($copyId = $copy->getResult()->getMessageId())) return [];
        return [$copyId, $id];
    }

    public static function recipient(Message $message): ?int
    {
        $admin = $message->getFrom()?->getId();
        $reply = $message->getReplyToMessage();
        if (!$reply || $message->getChat()->getId() !== $admin || $reply->getChat()?->getId() !== $admin) return null;
        $stmt = DB::prepare('SELECT s.user_id FROM support_messages s JOIN admins a ON a.user_id = s.admin_chat_id
            WHERE s.admin_chat_id = ? AND s.admin_message_id = ?');
        $stmt->execute([$admin, $reply->getMessageId()]);
        return $stmt->fetchColumn() ?: null;
    }

    public static function reply(Message $message, int $buyer): ServerResponse
    {
        $admin = $message->getFrom()->getId();
        try {
            $copy = Request::copyMessage([
                'chat_id' => $buyer, 'from_chat_id' => $admin, 'message_id' => $message->getMessageId(),
            ]);
            if ($copy->isOk()) return $copy;
        } catch (\Throwable) {
            // Do not expose transport details.
        }
        return Request::sendMessage(['chat_id' => $admin, 'text' => (new BotText())->get('support.reply_failed')]);
    }
}
