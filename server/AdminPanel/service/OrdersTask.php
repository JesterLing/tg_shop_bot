<?php

namespace AdminPanel\Service;

use AdminPanel\Module\DB;
use AdminPanel\Module\PaymentStatus;
use PDO;

final class OrdersTask implements WorkerTask
{
    public function run(): bool
    {
        $worked = false;
        $expired = DB::query("SELECT id FROM orders WHERE status = 'pending' AND reserved_until <= NOW()
            ORDER BY reserved_until LIMIT 25")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($expired as $id) {
            $worked = Orders::expire($id) || $worked;
        }
        $stmt = DB::prepare("SELECT o.id FROM orders o JOIN payments p ON p.order_id = o.id
            WHERE (o.status = 'paid' AND o.next_attempt_at <= NOW()) OR p.status = ?
            ORDER BY o.next_attempt_at LIMIT 10");
        $stmt->execute([PaymentStatus::PROCESSING]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            if (Orders::deliver($id)) return true;
        }
        return $worked;
    }
}
