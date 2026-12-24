<?php

namespace Tests;

use AdminPanel\Model\Files;
use AdminPanel\Model\Products;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DatabaseTestCase;
use Tests\Support\ProductFixture;

final class ProductsTest extends DatabaseTestCase
{
    use ProductFixture;

    public static function contentTypes(): array
    {
        return [
            'text' => ['TEXT', null, 'Ключ', 'Інший ключ'],
            'separated' => ['TEXT_SEPARATED', '---', 'one---two', 'three---four'],
            'lines' => ['TEXT_LINES', '2', "one\r\ntwo\r\nthree\r\nfour", "a\nb\nc\nd"],
            'files' => ['FILE', null, null, null],
        ];
    }

    #[DataProvider('contentTypes')]
    public function testAddReadAndEdit(string $type, ?string $divider, ?string $content, ?string $edited): void
    {
        $product = $this->productData();
        $photo = Files::insertFile('photo.png', 55, '/Upload/photo.png');
        $product['image'] = ['id' => $photo];
        if ($type === 'FILE') {
            $one = Files::getFileByID(Files::insertFile('one.txt', 1, 'one.txt'));
            $two = Files::getFileByID(Files::insertFile('two.txt', 2, 'two.txt'));
            $content = [$two, $one];
            $edited = [$one];
        }
        $product['content_type'] = $type;
        $product['content'] = $content;
        $product['divider'] = $divider;
        self::assertTrue(Products::addNew($product));
        $id = (int) $this->pdo->lastInsertId();
        $saved = Products::getByID($id);
        self::assertSame($product['category'], $saved['category']);
        self::assertSame($product['name'], $saved['name']);
        self::assertSame(125, $saved['price']);
        self::assertSame(1, $saved['version']);
        self::assertSame($photo, $saved['image']['id']);
        self::assertSame($type, $saved['content_type']);
        self::assertSame($divider, $saved['divider']);
        self::assertSame($content, $saved['content']);

        $saved['content'] = $edited;
        $saved['price'] = 147;
        $saved['name'] = 'Нова назва';
        $saved['image'] = null;
        self::assertTrue(Products::editByID($saved));
        $updated = Products::getByID($id);
        self::assertSame(147, $updated['price']);
        self::assertSame('Нова назва', $updated['name']);
        self::assertSame($edited, $updated['content']);
        self::assertSame($type, $updated['content_type']);
        self::assertSame($divider, $updated['divider']);
        self::assertNull($updated['image']);
        self::assertSame(2, $updated['version']);
    }

    public function testFractionalPriceIsRejected(): void
    {
        $product = $this->productData();
        $product['price'] = 1.5;
        $this->expectException(\InvalidArgumentException::class);
        Products::addNew($product);
    }
}
