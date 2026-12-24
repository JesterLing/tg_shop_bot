<?php

namespace AdminPanel\Service;

use AdminPanel\Model\Files;
use AdminPanel\Model\Settings;
use AdminPanel\Module\DB;
use Longman\TelegramBot\Telegram;

final class BotFactory
{
    public static function webhookSecret(): string
    {
        return hash_hmac('sha256', 'telegram-webhook', $_ENV['KEY']);
    }

    public static function create(): Telegram
    {
        $config = Settings::getAll();
        $telegram = new Telegram($config['api_key'], $config['bot_username']);
        $telegram->addCommandsPath(dirname(__DIR__, 2) . '/BotCommands');
        $telegram->enableExternalMySql(DB::getPdo());
        $telegram->setDownloadPath(dirname(__DIR__, 3) . '/public/Download');
        $telegram->setUploadPath(Files::PRIVATE_DIR);

        $mode = ['type' => $config['type']];
        $telegram->setCommandConfig('start', $mode + ['greetings' => $config['greetings']]);
        foreach (['cancel', 'product', 'cart', 'profile', 'orders', 'callbackquery'] as $command) {
            $telegram->setCommandConfig($command, $mode);
        }
        $telegram->setCommandConfig('payment', $mode + [
            'success_order' => $config['success_order'],
            'pay_delivery' => $config['pay_delivery'],
        ]);
        $telegram->setCommandConfig('support', ['support' => 'Підтримка тимчасово недоступна.']);
        $telegram->enableLimiter();

        return $telegram;
    }
}
