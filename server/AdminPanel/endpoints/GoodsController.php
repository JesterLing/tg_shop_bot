<?php

namespace AdminPanel\Endpoints;

use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Response;

use AdminPanel\Middleware\ApiError;
use AdminPanel\Model\Categories;
use AdminPanel\Model\Files;
use AdminPanel\Model\Products;

class GoodsController
{
    public function get(ServerRequest $request, Response $response): Response
    {
        $goods = Products::getAll();
        foreach ($goods as &$item) $item['image'] = Files::publicImage($item['image']);
        $response->getBody()->write(json_encode($goods));
        return $response;
    }

    public function getProduct(ServerRequest $request, Response $response): Response
    {
        $params = $request->getQueryParams();
        if (empty($params['id'])) throw new ApiError('Не вказано параметр ID');
        $product = Products::getByID($params['id']);
        if (!$product) throw new ApiError('Товар не знайдено.', 404);
        if ($product['image'] && !Files::publicImage($product['image']['path'])) $product['image'] = null;
        if ($product['content_type'] === 'FILE') $product['content'] = Files::metadata($product['content']);
        $response->getBody()->write(json_encode($product));
        return $response;
    }

    public function add(ServerRequest $request, Response $response): Response
    {
        $params = json_decode($request->getBody()->getContents(), true);
        Products::addNew($this->validate($params));
        $response->getBody()->write(json_encode(['type' => 'success']));
        return $response;
    }

    public function edit(ServerRequest $request, Response $response): Response
    {
        $params = json_decode($request->getBody()->getContents(), true);
        if (!self::integer($params['id'] ?? null, 1)) throw new ApiError('Некоректний номер товару.');
        // Products increments the version in the same UPDATE that matches it.
        if (!self::integer($params['version'] ?? null, 1) || !Products::editByID($this->validate($params))) {
            $response->getBody()->write(json_encode(['type' => 'error', 'message' => 'Товар уже змінено або видалено. Оновіть сторінку.']));
            return $response->withStatus(409);
        }
        $response->getBody()->write(json_encode(['type' => 'success']));
        return $response;
    }

    public function delete(ServerRequest $request, Response $response): Response
    {
        $params = json_decode($request->getBody()->getContents(), true);
        if (!$params || !array_is_list($params)) throw new ApiError('Виберіть товари.');
        foreach ($params as $id) {
            if (!self::integer($id, 1)) throw new ApiError('Некоректний номер товару.');
        }
        Products::deleteByIDs($params);
        $response->getBody()->write(json_encode(['type' => 'success']));
        return $response;
    }

    private static function integer(mixed $value, int $min = 0, int $max = 4294967295): bool
    {
        return (is_int($value) || (is_string($value) && ctype_digit($value))) && $value >= $min && $value <= $max;
    }

    private function validate(array $product): array
    {
        $product += [
            'image' => null, 'hide' => false, 'description' => null, 'divider' => null,
            'discount' => null, 'dis_percent' => null, 'content' => null,
        ];
        if (!self::integer($product['price'] ?? null, 1)) throw new ApiError('Вкажіть цілу ціну від 1 ⭐.');
        if (!self::integer($product['quantity'] ?? null)) throw new ApiError('Кількість має бути цілим невід’ємним числом.');
        foreach (['discount', 'dis_percent'] as $field) {
            if ($product[$field] !== null && !self::integer($product[$field], 0, 100)) {
                throw new ApiError('Вкажіть цілу знижку від 0 до 100.');
            }
        }
        if (!self::integer($product['category'] ?? null, 1) || !Categories::getByID($product['category'])) {
            throw new ApiError('Виберіть категорію.');
        }
        if (!is_string($product['name'] ?? null) || trim($product['name']) === '' || mb_strlen($product['name']) > 255
            || ($product['description'] !== null && (!is_string($product['description']) || mb_strlen($product['description']) > 255))
            || !in_array($product['hide'], [true, false, 0, 1], true)) {
            throw new ApiError('Перевірте дані товару.');
        }

        $type = $product['content_type'] ?? null;
        if (!in_array($type, ['FILE', 'TEXT', 'TEXT_SEPARATED', 'TEXT_LINES'], true)) {
            throw new ApiError('Виберіть тип вмісту.');
        }
        $divider = $product['divider'];
        if ($type === 'TEXT_SEPARATED') {
            if (!is_string($divider) || trim($divider) === '' || mb_strlen($divider) > 255) {
                throw new ApiError('Вкажіть роздільник.');
            }
        } else {
            // The form keeps the divider of a previously selected type.
            $product['divider'] = null;
        }

        if ($product['image'] !== null) {
            $id = $product['image']['id'] ?? null;
            if (!self::integer($id, 1) || !Files::publicImage(Files::getFileByID($id)['path'])) {
                throw new ApiError('Виберіть фото товару.');
            }
        }
        $content = $product['content'];
        if ($type === 'FILE') {
            if (!is_array($content) || !array_is_list($content) || (!$content && $product['quantity'] > 0)) {
                throw new ApiError('Виберіть файли товару.');
            }
            $ids = array_column($content, 'id');
            if (count($ids) !== count($content)) throw new ApiError('Некоректний файл товару.');
            foreach ($ids as $id) {
                if (!self::integer($id, 1)) throw new ApiError('Некоректний файл товару.');
            }
            if (strlen(implode(',', $ids)) > 65535) throw new ApiError('Забагато файлів.');
            $files = Files::getFilesByIDs($ids);
            if (count($files) !== count($ids)) throw new ApiError('Файл не знайдено.');
            foreach ($files as $file) {
                if (!preg_match('/^[a-f0-9]{32}$/D', $file['path'])) throw new ApiError('Некоректний файл товару.');
            }
        } elseif (!is_string($content) || strlen($content) > 65535 || ($content === '' && $product['quantity'] > 0)) {
            throw new ApiError('Перевірте вміст товару.');
        }
        return $product;
    }
}
