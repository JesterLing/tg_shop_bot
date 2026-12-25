<?php

namespace Tests;

use AdminPanel\Endpoints\StatsController;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Tests\Support\DatabaseTestCase;

final class StatsTest extends DatabaseTestCase
{
    private function get(array $params, int $status = 200): array
    {
        $request = (new ServerRequest('GET', '/stats'))->withQueryParams($params);
        $response = (new StatsController())->get($request, new Response());
        self::assertSame($status, $response->getStatusCode());
        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function testStrictDatesAndInclusiveLimit(): void
    {
        foreach ([
            [], ['from' => '2024-01-01'], ['to' => '2024-01-01'],
            ['from' => [], 'to' => '2024-01-01'],
            ['from' => '2023-02-29', 'to' => '2023-03-01'],
            ['from' => '2024-1-01', 'to' => '2024-02-01'],
            ['from' => '2024-01-01', 'to' => '2024-02-01 01:00'],
            ['from' => '2024-02-02', 'to' => '2024-02-01'],
            ['from' => '2024-01-01', 'to' => '2025-01-01'],
        ] as $params) {
            $error = $this->get($params, 422);
            self::assertSame('error', $error['type']);
            self::assertNotEmpty($error['message']);
        }
        self::assertSame([
            'revenue' => 0, 'sales' => 0, 'refunds' => 0, 'refunded_sum' => 0, 'top' => [], 'days' => [],
        ], $this->get(['from' => '2024-01-01', 'to' => '2024-12-31']));
    }

    public function testPaidDateRefundsDiscountsAndMultipleLines(): void
    {
        $this->pdo->exec('INSERT INTO user (id) VALUES (42)');
        $this->pdo->exec("INSERT INTO orders (id, user_id, payload, status, sum, paid_at) VALUES
            (1, 42, 'a', 'paid', 234, '2024-02-29 00:00:00'),
            (2, 42, 'b', 'delivered', 125, '2024-03-01 23:59:59'),
            (3, 42, 'c', 'refund_failed', 10, '2024-02-29 01:00:00'),
            (4, 42, 'd', 'refunded', 50, '2024-02-29 12:34:56'),
            (5, 42, 'e', 'paid', 500, '2024-02-28 23:59:59'),
            (6, 42, 'f', 'delivered', 600, '2024-03-02 00:00:00'),
            (7, 42, 'g', 'pending', 700, NULL),
            (8, 42, 'h', 'expired', 800, NULL)");
        $this->pdo->exec("INSERT INTO purchases (order_id, product_id, category, product, quantity, price, discount, dis_percent) VALUES
            (1, 1, 'Книги', 'Книга', 2, 125, 2, 10),
            (1, 2, 'Фото', 'Фото', 1, 10, NULL, NULL),
            (2, 1, 'Книги', 'Книга', 1, 125, 2, 10),
            (3, 2, 'Фото', 'Фото', 1, 10, NULL, NULL),
            (4, 3, 'Фото', 'Архів', 5, 10, NULL, NULL),
            (5, 2, 'Фото', 'Фото', 50, 10, NULL, NULL),
            (6, 2, 'Фото', 'Фото', 60, 10, NULL, NULL)");
        self::assertSame([
            'revenue' => 369, 'sales' => 3, 'refunds' => 1, 'refunded_sum' => 50,
            'top' => [
                ['product' => 'Книга', 'quantity' => 3, 'revenue' => 349],
                ['product' => 'Фото', 'quantity' => 2, 'revenue' => 20],
            ],
            'days' => [
                ['date' => '2024-02-29', 'revenue' => 244, 'sales' => 2],
                ['date' => '2024-03-01', 'revenue' => 125, 'sales' => 1],
            ],
        ], $this->get(['from' => '2024-02-29', 'to' => '2024-03-01']));
    }

    public function testFullDiscountCostsOneStarPerUnitAsAtCheckout(): void
    {
        $this->pdo->exec('INSERT INTO user (id) VALUES (42)');
        $this->pdo->exec("INSERT INTO orders (id, user_id, payload, status, sum, paid_at)
            VALUES (1, 42, 'a', 'delivered', 2, '2024-02-29 00:00:00')");
        $this->pdo->exec("INSERT INTO purchases (order_id, category, product, quantity, price, discount, dis_percent)
            VALUES (1, 'Книги', 'Книга', 2, 125, 2, 100)");
        $result = $this->get(['from' => '2024-02-29', 'to' => '2024-02-29']);
        self::assertSame(2, $result['revenue']);
        self::assertSame(2, $result['top'][0]['revenue']);
    }

    public function testTopTenByQuantity(): void
    {
        $this->pdo->exec('INSERT INTO user (id) VALUES (42)');
        $this->pdo->exec("INSERT INTO orders (id, user_id, payload, status, sum, paid_at)
            VALUES (1, 42, 'a', 'paid', 66, '2025-01-01 12:00:00')");
        $stmt = $this->pdo->prepare("INSERT INTO purchases (order_id, category, product, quantity, price)
            VALUES (1, 'Фото', ?, ?, 1)");
        for ($i = 1; $i <= 11; $i++) {
            $stmt->execute(['Фото ' . $i, $i]);
        }
        $result = $this->get(['from' => '2025-01-01', 'to' => '2025-01-01']);
        self::assertSame(1, $result['sales']);
        self::assertSame(range(11, 2), array_column($result['top'], 'quantity'));
    }
}
