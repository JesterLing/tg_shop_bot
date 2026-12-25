<?php

namespace AdminPanel\Endpoints;

use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Response;

use AdminPanel\Model\Purchases;
use AdminPanel\Model\Files;
use AdminPanel\Service\BotFactory;
use AdminPanel\Service\Orders;

final class PurchasesController
{
    public function refund(ServerRequest $request, Response $response): Response
    {
        try {
            BotFactory::create();
            Orders::refund((int) ($request->getQueryParams()['id'] ?? 0), 'Повернення адміністратором');
            $result = ['type' => 'success'];
        } catch (\DomainException $e) {
            $response = $response->withStatus(409);
            $result = ['type' => 'error', 'message' => $e->getMessage()];
        }
        $response->getBody()->write(json_encode($result));
        return $response;
    }

    public function get(ServerRequest $request, Response $response): Response
    {
        $result = [];
        $purchases = Purchases::getAll();
        foreach ($purchases as $entry) {
            $result[] = [
                'id' => $entry['id'],
                'user' => ['user_id' =>  $entry['user_id'], 'username' => $entry['username'], 'first_name' => $entry['first_name'], 'last_name' => $entry['last_name']],
                'number' => $entry['number'],
                'delivery' => $entry['delivery'],
                'address' => $entry['address'],
                'sum' => $entry['sum'],
                'status' => $entry['status'],
                'date' => strtotime($entry['created_at']),
                'payment' => [
                    'id' => $entry['payment_id'],
                    'service' => $entry['payment_id'] === null ? null : 'Telegram Stars',
                    'status' => $entry['payment_status'],
                ],
            ];
        }
        $response->getBody()->write(json_encode($result));
        return $response;
    }

    public function getPurchase(ServerRequest $request, Response $response): Response
    {
        $params = $request->getQueryParams();
        $purchase = Purchases::getPositionsByID($params['id']);
        if (empty($purchase)) throw new \InvalidArgumentException('Покупку з ID ' . $params['id'] . ' не знайдено');
        foreach ($purchase as &$entry) {
            if ($entry['content_type'] === 'FILE' && $entry['content'] !== null) {
                $ids = explode(",", $entry['content']);
                $files = Files::getFilesByIDs($ids);
                $entry['content'] = $files;
            }
        }
        $response->getBody()->write(json_encode($purchase));
        return $response;
    }

    public function getPayment(ServerRequest $request, Response $response): Response
    {
        $params = $request->getQueryParams();
        $payment = Purchases::getPaymentInfoByID($params['id']);
        if (empty($payment)) throw new \InvalidArgumentException('Платіж з ID ' . $params['id'] . ' не знайдено');
        if ($payment['additionally'] !== null) $payment['additionally'] = json_decode($payment['additionally']);
        $response->getBody()->write(json_encode($payment));
        return $response;
    }
}
