<?php

namespace Longman\TelegramBot\Commands\UserCommands;

use Longman\TelegramBot\Commands\UserCommand;
use Longman\TelegramBot\Entities\ServerResponse;

class PaysupportCommand extends UserCommand
{
    protected $name = 'paysupport';
    protected $usage = '/paysupport';

    public function execute(): ServerResponse
    {
        return $this->telegram->executeCommand('support');
    }
}
