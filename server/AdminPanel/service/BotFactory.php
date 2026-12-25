<?php

namespace AdminPanel\Service;

use AdminPanel\Model\Files;
use AdminPanel\Model\Settings;
use AdminPanel\Module\DB;
use GuzzleHttp\Client;
use Longman\TelegramBot\Commands\SystemCommands\GenericmessageCommand;
use Longman\TelegramBot\Commands\SystemCommands\PrecheckoutqueryCommand;
use Longman\TelegramBot\Entities\Message;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Entities\Update;
use Longman\TelegramBot\Request;
use Longman\TelegramBot\Telegram;

final class BotFactory
{
    private static ?Client $client = null;
    private static ?string $token = null;

    public static function setClient(Client $client): void
    {
        self::$client = $client;
        Request::setClient($client);
    }

    public static function client(int $timeout = 30): Client
    {
        return self::$client ?? new Client([
            'base_uri' => 'https://api.telegram.org',
            'connect_timeout' => 3,
            'timeout' => $timeout,
            'allow_redirects' => false,
        ]);
    }

    public static function webhookSecret(): string
    {
        return hash_hmac('sha256', 'telegram-webhook', $_ENV['KEY']);
    }

    // Long-running processes must follow a token saved or replaced in the admin panel.
    public static function refresh(bool $force = false): bool
    {
        $token = Settings::getOnly(['api_key'])['api_key'];
        if (!$token) return false;
        if ($force || $token !== self::$token) self::create();
        return true;
    }

    public static function create(): Telegram
    {
        $config = Settings::getAll();
        Request::setClient(self::client());
        $telegram = new class($config['api_key'], $config['bot_username']) extends Telegram {
            public function executeCommand(string $command): ServerResponse
            {
                // An admin may reply with a command as advice for the buyer.
                $message = $this->update?->getMessage();
                if ($message && Support::recipient($message)) $command = 'genericmessage';
                return parent::executeCommand($command);
            }

            public function processUpdate(Update $update): ServerResponse
            {
                // Longman records the update before dispatch. Payment retries must instead
                // be deduplicated by the charge committed with the order.
                if ($update->getPreCheckoutQuery()) {
                    require_once dirname(__DIR__, 2) . '/BotCommands/PrecheckoutqueryCommand.php';
                    Request::setClient(BotFactory::client(7));
                    return (new PrecheckoutqueryCommand($this, $update))->execute();
                }
                if ($update->getMessage()?->getSuccessfulPayment()) {
                    return (new GenericmessageCommand($this, $update))->execute();
                }
                if ($query = $update->getCallbackQuery()) {
                    $message = $query->getMessage();
                    if (!$message instanceof Message || $message->getChat()?->getType() !== 'private'
                        || $message->getChat()->getId() !== $query->getFrom()?->getId()
                        || $message->getFrom()?->getId() !== $this->getBotId()
                        || !is_string($query->getData()) || strlen($query->getData()) > 64) {
                        return $query->answer();
                    }
                }
                return parent::processUpdate($update);
            }
        };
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
        $telegram->enableLimiter();
        self::$token = $config['api_key'];

        return $telegram;
    }
}
