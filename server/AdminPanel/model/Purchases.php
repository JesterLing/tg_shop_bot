<?php

namespace AdminPanel\Model;

use AdminPanel\Module\DB;
use \PDO;

class Purchases
{
    public static function getAll()
    {
        return DB::query(
            'SELECT 
                orders.*, 
                payments.id as payment_id, 
                payments.service, 
                payments.status AS payment_status,
                user.first_name, 
                user.last_name, 
                user.username 
            FROM 
                orders 
            LEFT JOIN user ON user.id = orders.user_id 
            LEFT JOIN payments ON payments.order_id = orders.id ORDER BY orders.id DESC'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getPositionsByID(int $order_id)
    {
        $sth = DB::prepare('SELECT purchases.*, orders.status FROM purchases JOIN orders ON orders.id = purchases.order_id WHERE purchases.order_id = ? ORDER BY purchases.id');
        $sth->execute([$order_id]);
        return $sth->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getWithPositionsByUserID(int $user_id)
    {
        $sth = DB::prepare(
            'SELECT 
                orders.*, 
                purchases.*, orders.id AS order_id
            FROM 
                orders 
                LEFT JOIN purchases ON purchases.order_id = orders.id 
            WHERE 
                orders.user_id = ? 
            ORDER BY 
                orders.created_at DESC, orders.id DESC'
        );
        $sth->execute([$user_id]);
        $products = $sth->fetchAll(PDO::FETCH_ASSOC);
        $result = array();
        foreach ($products as $row) {
            if (!array_key_exists($row['order_id'], $result)) {
                $result[$row['order_id']] = [
                    'id' => $row['order_id'],
                    'status' => $row['status'],
                    'sum' => $row['sum'],
                    'positions' => [],
                    'created_at' => $row['created_at'],
                    'delivery' => $row['delivery'],
                    'address' => $row['address'],
                    'number' => $row['number']
                ];
            }

            if ($row['id'] === null) continue;
            $result[$row['order_id']]['positions'][] = [
                'id'   => $row['id'],
                'category' => $row['category'],
                'product' => $row['product'],
                'price' => $row['price'],
                'discount' => $row['discount'],
                'dis_percent' => $row['dis_percent'],
                'quantity' => $row['quantity']
            ];
        }
        return $result;
    }

    public static function getPaymentInfoByID(int $id)
    {
        $sth = DB::prepare('SELECT * FROM `payments` WHERE id = ?');
        $sth->execute([$id]);
        return $sth->fetch(PDO::FETCH_ASSOC);
    }

    public static function addNew(int $user_id, int $sum, $address = null, $number = null, $delivery = null): int
    {
        $sth = DB::prepare('INSERT INTO orders (payload, user_id, address, number, delivery, sum) VALUES (?, ?, ?, ?, ?, ?)');
        $sth->execute([bin2hex(random_bytes(16)), $user_id, $address, $number, $delivery, $sum]);
        return (int) DB::lastInsertId();
    }

    public static function fillWithPositionsReal(int $user_id, int $order_id)
    {
        $products = Cart::getAllByUserID($user_id);
        try {
            DB::getPdo()->beginTransaction();
            $sth = DB::getPdo()->prepare('INSERT INTO purchases (order_id, category, product, quantity, discount, dis_percent, price) VALUES (:order_id, :category, :product, :quantity, :discount, :dis_percent, :price)');
            foreach ($products as $product) {
                $sth->bindParam(':order_id', $order_id, PDO::PARAM_INT);
                $sth->bindParam(':category', $product['cname'], PDO::PARAM_STR);
                $sth->bindParam(':product', $product['pname'], PDO::PARAM_STR);
                $sth->bindParam(':quantity', $product['quantity'], PDO::PARAM_INT);
                $sth->bindParam(':discount', $product['discount'], PDO::PARAM_INT);
                $sth->bindParam(':dis_percent', $product['dis_percent'], PDO::PARAM_INT);
                $sth->bindParam(':price', $product['price'], PDO::PARAM_INT);
                $sth->execute();
            }
            DB::getPdo()->commit();
        } catch (\Exception $ex) {
            DB::getPdo()->rollback();
            throw $ex;
        }
        Cart::clearAll($user_id);
    }

    public static function deleteByID(int $order_id)
    {
        DB::prepare('DELETE FROM purchases WHERE order_id = ?')->execute([$order_id]);
        DB::prepare('DELETE FROM orders WHERE id = ?')->execute([$order_id]);
    }
}
