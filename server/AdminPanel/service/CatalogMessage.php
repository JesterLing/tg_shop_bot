<?php

namespace AdminPanel\Service;

use AdminPanel\Model\Files;
use Longman\TelegramBot\Entities\Message;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Request;

final class CatalogMessage
{
    public static function show(array $data, ?Message $previous, ?string $image = null): ServerResponse
    {
        $response = null;
        if ($path = Files::publicImage($image)) {
            $file = dirname(__DIR__, 3) . '/public' . $path;
            if (!is_link(dirname($file)) && !is_link($file) && is_file($file) && is_readable($file)) {
                $photo = $data;
                $caption = $photo['text'];
                unset($photo['text']);
                // Escaped entities can expand a short description past the caption limit.
                if (mb_strlen($caption) > 1024) {
                    $caption = htmlspecialchars_decode($caption, ENT_QUOTES);
                    unset($photo['parse_mode']);
                }
                $photo['caption'] = mb_substr($caption, 0, 1024);
                // Only the card of the same product follows a photo, so there is no need to upload it again.
                if ($previous?->getPhoto()) {
                    return Request::editMessageCaption($photo + ['message_id' => $previous->getMessageId()]);
                }
                try {
                    $response = Request::sendPhoto($photo + ['photo' => Request::encodeFile($file)]);
                } catch (\Throwable) {
                    // The text card still works if a photo disappears during upload.
                }
            }
        }
        if (!$response?->isOk()) {
            if ($previous && !$previous->getPhoto()) {
                return Request::editMessageText($data + ['message_id' => $previous->getMessageId()]);
            }
            $response = Request::sendMessage($data);
        }
        // Telegram cannot turn a media message into text. Replace it only after a successful send.
        if ($previous && $response->isOk()) {
            try {
                Request::deleteMessage(['chat_id' => $data['chat_id'], 'message_id' => $previous->getMessageId()]);
            } catch (\Throwable) {
                // Older messages may no longer be removable.
            }
        }
        return $response;
    }
}
