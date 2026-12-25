<?php

namespace AdminPanel\Service;

use AdminPanel\Module\DB;
use DateTimeImmutable;
use DomainException;
use PDO;

final class Stats
{
    public static function get(mixed $from, mixed $to): array
    {
        $start = self::date($from);
        $end = self::date($to);
        if ($start > $end || $start->diff($end)->days >= 366) {
            throw new DomainException('Виберіть період від 1 до 366 днів.');
        }

        $range = [$from, $to . ' 23:59:59'];
        $stmt = DB::prepare("SELECT DATE(paid_at) AS date,
                CAST(SUM(IF(status = 'refunded', 0, sum)) AS UNSIGNED) AS revenue,
                COUNT(IF(status <> 'refunded', 1, NULL)) AS sales,
                COUNT(IF(status = 'refunded', 1, NULL)) AS refunds,
                CAST(SUM(IF(status = 'refunded', sum, 0)) AS UNSIGNED) AS refunded_sum
            FROM orders WHERE paid_at BETWEEN ? AND ?
                AND status IN ('paid', 'delivered', 'refund_failed', 'refunded')
            GROUP BY DATE(paid_at) WITH ROLLUP ORDER BY date");
        $stmt->execute($range);
        $result = ['revenue' => 0, 'sales' => 0, 'refunds' => 0, 'refunded_sum' => 0];
        $days = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if ($row['date'] === null) {
                unset($row['date']);
                $result = $row;
            } else {
                unset($row['refunds'], $row['refunded_sum']);
                $days[] = $row;
            }
        }

        // Use the purchase snapshot and the same per-unit discount rounding as checkout.
        $top = DB::prepare("SELECT p.product, CAST(SUM(p.quantity) AS UNSIGNED) AS quantity,
                CAST(SUM(p.quantity * GREATEST(1, p.price - IF(p.quantity >= p.discount AND p.dis_percent IS NOT NULL,
                    ROUND(p.price * p.dis_percent / 100), 0))) AS UNSIGNED) AS revenue
            FROM orders o JOIN purchases p ON p.order_id = o.id
            WHERE o.paid_at BETWEEN ? AND ? AND o.status IN ('paid', 'delivered', 'refund_failed')
            GROUP BY p.product_id, p.product
            ORDER BY quantity DESC, revenue DESC, p.product, p.product_id LIMIT 10");
        $top->execute($range);
        return $result + ['top' => $top->fetchAll(PDO::FETCH_ASSOC), 'days' => $days];
    }

    private static function date(mixed $value): DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/D', $value)
            || !($date = DateTimeImmutable::createFromFormat('!Y-m-d', $value))
            || $date->format('Y-m-d') !== $value) {
            throw new DomainException('Вкажіть дійсні дати у форматі РРРР-ММ-ДД.');
        }
        return $date;
    }
}
