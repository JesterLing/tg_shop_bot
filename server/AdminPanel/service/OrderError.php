<?php

namespace AdminPanel\Service;

final class OrderError extends \DomainException
{
    public function __construct(public readonly string $key)
    {
        parent::__construct((new BotText())->get($key));
    }
}
