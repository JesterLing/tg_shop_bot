<?php
namespace Longman\TelegramBot\Commands\SystemCommands;

use Longman\TelegramBot\Commands\SystemCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use AdminPanel\Service\Orders;
use AdminPanel\Service\BotText;
use AdminPanel\Service\Support;
use Longman\TelegramBot\Request;
use Longman\TelegramBot\Conversation;

class GenericmessageCommand extends SystemCommand
{
    /**
     * @var string
     */
    protected $name = 'genericmessage';

    /**
     * @var string
     */
    protected $description = 'Handle generic message';

    /**
     * @var string
     */
    protected $version = '1.0.0';

    /**
     * Main command execution
     *
     * @return ServerResponse
     */
    public function execute(): ServerResponse
    {
        $message = $this->getMessage();
        if ($payment = $message->getSuccessfulPayment()) {
            Orders::paid($message->getFrom()->getId(), $payment->getInvoicePayload(),
                $payment->getCurrency(), $payment->getTotalAmount(), $payment->getTelegramPaymentChargeId());
            return Request::emptyResponse();
        }
        $buyer = $message->getFrom()?->getId();
        if ($message->getChat()->getType() !== 'private' || $message->getChat()->getId() !== $buyer) {
            return Request::emptyResponse();
        }
        if ($recipient = Support::recipient($message)) return Support::reply($message, $recipient);

        $conversation = new Conversation($buyer, $buyer);
        if ($menu = BotText::menuCommand($message->getText())) {
            $conversation->cancel();
            return $this->telegram->executeCommand($menu);
        }
        $command = $conversation->getCommand();
        if (in_array($command, ['support', 'paysupport'], true)) return Support::submit($message);
        if ($command === 'product') return $this->telegram->executeCommand('product');
        return Request::emptyResponse();
    }
}
