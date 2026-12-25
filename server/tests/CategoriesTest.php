<?php

namespace Tests;

use AdminPanel\Endpoints\CategoriesController;
use AdminPanel\Middleware\ApiError;
use AdminPanel\Model\Products;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Tests\Support\DatabaseTestCase;
use Tests\Support\ProductFixture;

final class CategoriesTest extends DatabaseTestCase
{
    use ProductFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec("INSERT INTO categories (id, cname, hide, `order`, parent_id) VALUES
            (1, 'A', 0, 0, NULL), (2, 'B', 0, 1, NULL), (3, 'B1', 0, 0, 2), (4, 'B2', 0, 1, 2), (5, 'B2a', 0, 0, 4)");
    }

    private function call(string $method, array $body = []): array
    {
        $request = new ServerRequest('POST', '/categories', [], json_encode($body));
        return json_decode((string) (new CategoriesController())->$method($request, new Response())->getBody(), true);
    }

    private function ids(array $tree): array
    {
        return array_map(fn ($c) => isset($c['children']) ? [$c['id'] => $this->ids($c['children'])] : $c['id'], $tree);
    }

    public function testOrderIsSavedForCategoriesWithChildren(): void
    {
        self::assertSame([1, [2 => [3, [4 => [5]]]]], $this->ids($this->call('get')));
        $this->call('order', [
            ['id' => 2, 'children' => [['id' => 4, 'children' => [['id' => 5]]], ['id' => 3]]],
            ['id' => 1, 'children' => []],
        ]);
        self::assertSame([[2 => [[4 => [5]], 3]], 1], $this->ids($this->call('get')));
        $this->call('order', [['id' => 1, 'children' => [['id' => 2, 'children' => [['id' => 3], ['id' => 4], ['id' => 5]]]]]]);
        self::assertSame([[1 => [[2 => [3, 4, 5]]]]], $this->ids($this->call('get')));
    }

    public function testDeleteRemovesTheWholeBranchButNeverGoods(): void
    {
        $product = $this->productData();
        $product['category'] = 5;
        Products::addNew($product);
        try {
            $this->call('delete', ['id' => 2]);
            self::fail('A category with goods was deleted');
        } catch (ApiError $e) {
            self::assertSame(409, $e->getCode());
        }
        self::assertSame(6, $this->pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn());
        $this->pdo->exec('DELETE FROM products');
        $this->call('delete', ['id' => 2]);
        self::assertSame([1, 6], $this->pdo->query('SELECT id FROM categories ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN));
    }
}
