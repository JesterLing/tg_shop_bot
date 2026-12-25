<?php

namespace AdminPanel\Service;

interface WorkerTask
{
    public function run(): bool;
}
