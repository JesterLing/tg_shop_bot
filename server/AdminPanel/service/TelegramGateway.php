<?php

namespace AdminPanel\Service;

use AdminPanel\Model\Files;
use AdminPanel\Model\Settings;
use GuzzleHttp\Psr7\Stream;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Request;

final class TelegramGateway
{
    public static function refundStarPayment(int $buyer, string $charge): bool
    {
        try {
            // Longman 0.86 does not have refundStarPayment. Keep transport exceptions local.
            $token = Settings::getOnly(['api_key'])['api_key'];
            $response = BotFactory::client()->post('/bot' . $token . '/refundStarPayment', [
                'http_errors' => false,
                'form_params' => ['user_id' => $buyer, 'telegram_payment_charge_id' => $charge],
            ]);
            $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
            return (($data['ok'] ?? false) === true && ($data['result'] ?? false) === true)
                || preg_match('/\b(?:CHARGE_|PAYMENT_)?ALREADY[ _]REFUNDED\b/i', $data['description'] ?? '') === 1;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function sendPart(int $buyer, string $type, string $content): ServerResponse
    {
        if ($type === 'FILE') {
            $file = Files::getFileByID((int) $content);
            $path = $file['path'];
            $source = Files::PRIVATE_DIR . '/' . $path;
            if (!preg_match('/^[\w.-]+$/D', $path) || is_link($source) || !is_file($source)) {
                throw new \RuntimeException('Missing private file');
            }
            $stream = fopen($source, 'rb');
            $name = preg_replace('/[^\pL\pN ._-]/u', '_', $file['name']);
        } elseif (mb_strlen($content) > 4096) {
            $stream = fopen('php://memory', 'w+b');
            fwrite($stream, $content);
            rewind($stream);
            $name = BotText::buyer($buyer)->get('purchase.file');
        } else {
            return Request::sendMessage([
                'chat_id' => $buyer, 'text' => $content, 'link_preview_options' => ['is_disabled' => true],
            ]);
        }
        return Request::sendDocument([
            'chat_id' => $buyer,
            'document' => new Stream($stream, ['metadata' => ['uri' => $name]]),
        ]);
    }
}
