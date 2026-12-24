<?php

namespace Tests\Support;

use AdminPanel\Model\Settings;
use AdminPanel\Module\DB;
use PDO;
use PHPUnit\Framework\TestCase;

abstract class DatabaseTestCase extends TestCase
{
    protected FakeTelegram $telegram;
    protected PDO $pdo;
    private array $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = DB::getPdo();
        $this->config = Settings::getAll();
        $this->telegram = new FakeTelegram();
    }

    protected function tearDown(): void
    {
        // Tests may commit their own transactions or use more than one connection.
        if ($this->pdo->inTransaction()) $this->pdo->rollBack();
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
                if ($this->pdo->query("SELECT 1 FROM `$table` LIMIT 1")->fetchColumn()) {
                    $this->pdo->exec("TRUNCATE TABLE `$table`");
                }
            }
            $columns = implode('`,`', array_keys($this->config));
            $values = implode(',', array_fill(0, count($this->config), '?'));
            $this->pdo->prepare("INSERT INTO config (`$columns`) VALUES ($values)")->execute(array_values($this->config));
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            parent::tearDown();
        }
    }
}
