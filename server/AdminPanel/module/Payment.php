<?php

namespace AdminPanel\Module;

abstract class Payment
{
    abstract public function invoice(array $order): bool;
    abstract public function refund(int $buyer, string $charge): bool;
}
