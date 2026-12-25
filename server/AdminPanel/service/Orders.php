<?php

namespace AdminPanel\Service;

use AdminPanel\Model\Products;
use AdminPanel\Model\Purchases;
use AdminPanel\Model\Settings;
use AdminPanel\Module\DB;
use AdminPanel\Module\PaymentStatus;
use AdminPanel\Payments\Stars;
use DomainException;
use PDO;
use Throwable;

final class Orders
{
    private static function transaction(callable $action): mixed
    {
        $pdo = DB::getPdo();
        $pdo->beginTransaction();
        try {
            $result = $action();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    private static function row(string $query, array $params): ?array
    {
        $stmt = DB::prepare($query);
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function total(array $product, int $quantity): int
    {
        $price = $product['price'];
        if (isset($product['discount'], $product['dis_percent']) && $quantity >= $product['discount']) {
            $price -= intdiv($price * max(0, min(100, $product['dis_percent'])) + 50, 100);
        }
        $price = max(1, $price);
        if ($quantity < 1 || $quantity > intdiv(4294967295, $price)) {
            throw new OrderError('quantity.invalid');
        }
        return $price * $quantity;
    }

    public static function buy(int $buyer, int $productId, mixed $quantity): void
    {
        $order = self::reserve($buyer, $productId, $quantity);
        try {
            $order['quantity'] = BotText::buyer($buyer)->get('invoice.quantity', ['count' => $order['quantity']]);
            $sent = (new Stars())->invoice($order);
        } catch (Throwable) {
            $sent = false;
        }
        if (!$sent) {
            self::expire($order['id'], true);
            throw new OrderError('invoice.failed');
        }
    }

    public static function reserve(int $buyer, int $productId, mixed $quantity): array
    {
        if ((!is_int($quantity) && !(is_string($quantity) && ctype_digit($quantity)))
            || $quantity < 1 || $quantity > 4294967295) {
            throw new OrderError('quantity.invalid');
        }
        $quantity = (int) $quantity;
        return self::transaction(function () use ($buyer, $productId, $quantity) {
            // Serialize the pending limit even when the buyer orders different products.
            if (!self::row('SELECT id FROM user WHERE id = ? FOR UPDATE', [$buyer])
                || Settings::getOnly(['service'])['service']) {
                throw new OrderError('unavailable');
            }
            $pending = self::row("SELECT COUNT(*) AS total FROM orders WHERE user_id = ? AND status = 'pending'", [$buyer]);
            if ($pending['total'] >= 3) throw new OrderError('pending.limit');

            $product = self::take($productId, $quantity);
            $sum = self::total($product, $quantity);
            $id = Purchases::addNew($buyer, $sum);
            DB::prepare('UPDATE orders SET reserved_until = NOW() + INTERVAL 15 MINUTE WHERE id = ?')->execute([$id]);
            self::position($id, $product, $quantity);
            return self::row('SELECT * FROM orders WHERE id = ?', [$id])
                + ['product' => $product['pname'], 'quantity' => $quantity];
        });
    }

    private static function position(int $id, array $product, int $quantity): void
    {
        DB::prepare('INSERT INTO purchases
            (order_id, product_id, category, product, quantity, discount, dis_percent, price, content_type, content)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
                $id, $product['id'], $product['cname'], $product['pname'], $quantity,
                $product['discount'], $product['dis_percent'], $product['price'],
                $product['content_type'] === 'FILE' ? 'FILE' : 'TEXT', $product['content'],
            ]);
    }

    private static function separator(array $product): string
    {
        if ($product['content_type'] === 'TEXT_SEPARATED') return $product['divider'];
        return str_contains($product['content'], "\r\n") ? "\r\n" : "\n";
    }

    private static function take(int $id, int $quantity): array
    {
        $product = self::row('SELECT * FROM products WHERE id = ? FOR UPDATE', [$id]);
        if (!$product || $product['hide'] || !$product['content_type'] || trim((string) $product['content']) === '') {
            throw new OrderError('product.hidden');
        }
        $category = $product['cat_id'];
        $seen = [];
        while ($category !== null) {
            $row = self::row('SELECT * FROM categories WHERE id = ? FOR SHARE', [$category]);
            if (!$row || $row['hide'] || isset($seen[$category])) throw new OrderError('product.hidden');
            $seen[$category] = true;
            $product['cname'] ??= $row['cname'];
            $category = $row['parent_id'];
        }

        $units = Products::units($product);
        $stock = $units === null ? $product['quantity'] : count($units);
        if ($stock !== null && $quantity > $stock) throw new OrderError('quantity.excess');
        $remaining = $product['content'];
        if ($units !== null) {
            $divider = self::separator($product);
            $product['content'] = implode($divider, array_splice($units, 0, $quantity));
            $remaining = implode($divider, $units);
        }
        $product['quantity'] = $stock === null ? null : $stock - $quantity;
        self::stock($id, $product['quantity'], $remaining);
        return $product;
    }

    private static function stock(int $id, ?int $quantity, string $content): void
    {
        DB::prepare('UPDATE products SET quantity = ?, content = ?, version = version + 1 WHERE id = ?')
            ->execute([$quantity, $content, $id]);
    }

    private static function release(int $id): void
    {
        foreach (Purchases::getPositionsByID($id) as $item) {
            $product = self::row('SELECT * FROM products WHERE id = ? FOR UPDATE', [$item['product_id']]);
            if (!$product || $item['content'] === null) continue;
            $units = Products::units($product);
            $quantity = $product['quantity'];
            $content = $product['content'];
            if ($units !== null) {
                $divider = self::separator($product);
                $content = $item['content'] . ($units ? $divider . implode($divider, $units) : '');
                $quantity = count($units);
            }
            self::stock($product['id'], $quantity === null ? null : $quantity + $item['quantity'], $content);
        }
        DB::prepare('UPDATE purchases SET content = NULL WHERE order_id = ?')->execute([$id]);
    }

    public static function expire(int $id, bool $invoiceFailed = false): bool
    {
        return self::transaction(function () use ($id, $invoiceFailed) {
            $stmt = DB::prepare("UPDATE orders SET status = 'expired' WHERE id = ? AND status = 'pending'
                AND (reserved_until <= NOW() OR ? = 1)");
            $stmt->execute([$id, (int) $invoiceFailed]);
            if (!$stmt->rowCount()) return false;
            self::release($id);
            return true;
        });
    }

    public static function approve(int $buyer, string $payload, string $currency, int $amount): bool
    {
        if ($currency !== 'XTR' || !preg_match('/^[a-f0-9]{32}$/D', $payload)) return false;
        return self::transaction(function () use ($buyer, $payload, $amount) {
            $order = self::row("SELECT id FROM orders WHERE payload = ? AND user_id = ? AND sum = ?
                AND status = 'pending' AND reserved_until > NOW() FOR UPDATE NOWAIT", [$payload, $buyer, $amount]);
            if (!$order) return false;
            DB::prepare('UPDATE orders SET reserved_until = reserved_until + INTERVAL 10 MINUTE WHERE id = ?')
                ->execute([$order['id']]);
            return true;
        });
    }

    public static function paid(int $buyer, string $payload, string $currency, int $amount, string $charge): void
    {
        if ($currency !== 'XTR' || $charge === '' || !preg_match('/^[a-f0-9]{32}$/D', $payload)) return;
        $unknown = false;
        $sale = self::transaction(function () use ($buyer, $payload, $amount, $charge, &$unknown) {
            // Acquire the payment's foreign key lock before the product, as in reserve().
            if (!self::row('SELECT id FROM user WHERE id = ? FOR SHARE', [$buyer])) return null;
            $order = self::row('SELECT * FROM orders WHERE payload = ? AND user_id = ? AND sum = ? FOR UPDATE',
                [$payload, $buyer, $amount]);
            if (!$order) {
                $unknown = true;
                return null;
            }
            $stock = self::row('SELECT p.id FROM products p JOIN purchases i ON i.product_id = p.id
                WHERE i.order_id = ? FOR UPDATE', [$order['id']]);
            if (self::row('SELECT id FROM payments WHERE telegram_payment_charge_id = ?', [$charge])) return null;

            $id = $order['id'];
            $item = Purchases::getPositionsByID($id)[0] ?? null;
            $available = $item !== null;
            if ($order['status'] !== 'pending' && $item) {
                // A distinct second charge needs its own order, never the first buyer's keys.
                if ($order['status'] !== 'expired') {
                    $id = Purchases::addNew($buyer, $amount);
                    DB::prepare('INSERT INTO purchases
                        (order_id, product_id, category, product, quantity, discount, dis_percent, price, content_type)
                        SELECT ?, product_id, category, product, quantity, discount, dis_percent, price, content_type
                        FROM purchases WHERE id = ?')->execute([$id, $item['id']]);
                }
                try {
                    $product = self::take($item['product_id'], $item['quantity']);
                    DB::prepare('UPDATE purchases SET content = ?, content_type = ? WHERE order_id = ?')
                        ->execute([$product['content'], $product['content_type'] === 'FILE' ? 'FILE' : 'TEXT', $id]);
                } catch (DomainException) {
                    $available = false;
                }
            }
            $state = $available ? [] : ['refund' => 'Товар уже недоступний'];
            DB::prepare('INSERT INTO payments (user_id, order_id, amount, telegram_payment_charge_id, status, additionally)
                VALUES (?, ?, ?, ?, ?, ?)')->execute([$buyer, $id, $amount, $charge, PaymentStatus::PAID, json_encode($state)]);
            DB::prepare("UPDATE orders SET status = 'paid', paid_at = NOW(), next_attempt_at = NOW() WHERE id = ?")
                ->execute([$id]);
            $low = null;
            if ($available && $stock) {
                // Count unpaid holds as unsold to alert only on the sale crossing the threshold.
                $remaining = self::row("SELECT quantity + COALESCE((
                    SELECT SUM(i.quantity) FROM purchases i JOIN orders o ON o.id = i.order_id
                    WHERE i.product_id = products.id AND o.status = 'pending'
                ), 0) AS stock FROM products WHERE id = ?", [$stock['id']])['stock'];
                $threshold = Settings::getOnly(['low_stock_threshold'])['low_stock_threshold'];
                if ($remaining !== null && $remaining < $threshold && $remaining + $item['quantity'] >= $threshold) {
                    $low = 'Малий залишок «' . $item['product'] . '» — ' . $remaining . ' шт.';
                }
            }
            return [$id, $low];
        });
        if ($unknown) {
            error_log("Stars payment without an order: $charge");
            Notifier::admins("Отримано $amount ⭐ від покупця $buyer, але замовлення не знайдено. Платіж: $charge");
        }
        if (!$sale) return;

        [$id, $low] = $sale;
        self::deliver($id);
        Notifier::admins("Нова оплата #$id на $amount ⭐");
        if ($low !== null) Notifier::admins($low);
    }

    // A connection-scoped lock serializes sends, replays and refunds without an
    // open transaction during HTTP. MySQL drops it if the process dies.
    private static function exclusive(int $id, callable $action): bool
    {
        $pdo = DB::getPdo();
        $key = 'order:' . $id . ':' . substr($_ENV['DB_DATABASE'], 0, 40);
        if (!self::row('SELECT GET_LOCK(?, 0) AS acquired', [$key])['acquired']) return false;
        try {
            $order = self::row('SELECT o.*, p.id AS payment_id, p.telegram_payment_charge_id, p.additionally, p.status AS payment_status,
                o.next_attempt_at <= NOW() AS due, o.paid_at + INTERVAL 5 MINUTE <= NOW() AS overdue
                FROM orders o JOIN payments p ON p.order_id = o.id AND p.user_id = o.user_id
                WHERE o.id = ? AND p.refunded_at IS NULL AND p.amount = o.sum', [$id]);
            if (!$order) return false;
            $state = json_decode($order['additionally'] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            return $action($order, $state);
        } finally {
            $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$key]);
        }
    }

    private static function parts(int $id): array
    {
        $parts = [];
        foreach (Purchases::getPositionsByID($id) as $item) {
            if ($item['content'] === null) return [];
            if ($item['content_type'] === 'FILE') {
                foreach (explode(',', $item['content']) as $file) $parts[] = ['FILE', $file];
            } else {
                $parts[] = ['TEXT', $item['content']];
            }
        }
        return $parts;
    }

    public static function view(int $id, int $buyer): bool
    {
        return self::exclusive($id, function ($order, $state) use ($buyer, $id) {
            if ($order['user_id'] !== $buyer || $order['status'] !== 'delivered' || isset($state['refund'])) return false;
            $parts = self::parts($id);
            foreach ($parts as [$type, $content]) {
                try {
                    if (!TelegramGateway::sendPart($buyer, $type, $content)->isOk()) return false;
                } catch (Throwable) {
                    return false;
                }
            }
            return (bool) $parts;
        });
    }

    private static function progress(array $order, array $state): void
    {
        DB::prepare('UPDATE payments SET additionally = ? WHERE id = ? AND refunded_at IS NULL')
            ->execute([json_encode($state, JSON_THROW_ON_ERROR), $order['payment_id']]);
    }

    public static function deliver(int $id): bool
    {
        return self::exclusive($id, function ($order, $state) use ($id) {
            if (isset($state['refund']) && ($order['status'] === 'paid' || $order['payment_status'] === PaymentStatus::PROCESSING)) {
                self::finishRefund($order, $state);
                return true;
            }
            if ($order['status'] !== 'paid' || !$order['due']) return false;
            $parts = self::parts($id);
            $sent = $state['sent'] ?? 0;
            if ($sent < count($parts) && $order['delivery_attempts'] < 3 && !$order['overdue']) {
                $claim = DB::prepare("UPDATE orders SET delivery_attempts = delivery_attempts + 1,
                    next_attempt_at = LEAST(NOW() + INTERVAL 90 SECOND, paid_at + INTERVAL 5 MINUTE)
                    WHERE id = ? AND status = 'paid' AND next_attempt_at <= NOW() AND delivery_attempts < 3");
                $claim->execute([$id]);
                if (!$claim->rowCount()) return false;
                ++$order['delivery_attempts'];
                while ($sent < count($parts)) {
                    // A crash between the send and its acknowledgement is also an unknown outcome.
                    $unknown = $state['unknown'] ?? false;
                    $state['unknown'] = true;
                    self::progress($order, $state);
                    try {
                        $response = TelegramGateway::sendPart($order['user_id'], ...$parts[$sent]);
                    } catch (Throwable) {
                        break;
                    }
                    if (!$response->isOk()) {
                        $code = $response->getErrorCode();
                        if ($code >= 400 && $code < 500 && $code !== 408) {
                            $state['unknown'] = $unknown;
                            self::progress($order, $state);
                        }
                        break;
                    }
                    $state['unknown'] = $unknown;
                    $state['sent'] = ++$sent;
                    self::progress($order, $state);
                }
            }
            if ($parts && $sent === count($parts)) {
                DB::prepare("UPDATE orders SET status = 'delivered', delivered_at = NOW(), next_attempt_at = NULL
                    WHERE id = ? AND status = 'paid'")->execute([$id]);
                Notifier::thanks($order['user_id']);
            } elseif (!$parts || $order['delivery_attempts'] >= 3 || $order['overdue']) {
                $state['refund'] = 'Не вдалося видати товар';
                self::finishRefund($order, $state);
                Notifier::admins("Не вдалося видати замовлення #$id.");
            }
            return true;
        });
    }

    public static function refund(int $orderId, string $reason): void
    {
        $done = self::exclusive($orderId, function ($order, $state) use ($reason) {
            if (!in_array($order['status'], ['paid', 'delivered', 'refund_failed'], true)
                || !$order['telegram_payment_charge_id']) return false;
            $state['refund'] = $reason;
            if (!self::finishRefund($order, $state)) {
                throw new DomainException('Не вдалося повернути кошти. Спробуйте ще раз.');
            }
            return true;
        });
        if (!$done) throw new DomainException('Це замовлення зараз не можна повернути.');
    }

    private static function finishRefund(array $order, array $state): bool
    {
        $id = $order['id'];
        if ($order['status'] === 'paid') {
            $state['restock'] = empty($state['sent']) && ($state['unknown'] ?? true) === false;
        }
        // Persist the intent before the call so a worker can reconcile an interrupted refund.
        DB::prepare('UPDATE payments SET status = ?, additionally = ?, last_check = NOW()
            WHERE id = ? AND refunded_at IS NULL')
            ->execute([PaymentStatus::PROCESSING, json_encode($state, JSON_THROW_ON_ERROR), $order['payment_id']]);
        $ok = (new Stars())->refund($order['user_id'], $order['telegram_payment_charge_id']);
        self::transaction(function () use ($id, $order, $state, $ok) {
            $stmt = DB::prepare("UPDATE orders SET status = ?, next_attempt_at = NULL, last_error = ?
                WHERE id = ? AND status IN ('paid', 'delivered', 'refund_failed')");
            $stmt->execute([$ok ? 'refunded' : 'refund_failed', $ok ? null : 'refund_failed', $id]);
            if ($stmt->rowCount() && $ok && !empty($state['restock'])) self::release($id);
            DB::prepare('UPDATE payments SET status = ?, refunded_at = IF(?, NOW(), NULL), last_check = NOW()
                WHERE id = ? AND status = ?')->execute([
                    $ok ? PaymentStatus::CANCELED : PaymentStatus::ERROR, (int) $ok,
                    $order['payment_id'], PaymentStatus::PROCESSING,
                ]);
        });
        if (!$ok) Notifier::admins("Не вдалося повернути Stars за замовлення #$id.");
        return $ok;
    }
}
