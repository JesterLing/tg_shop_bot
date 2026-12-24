<?php

namespace Tests\Support;

use AdminPanel\Model\Categories;
use AdminPanel\Module\DB;

trait ProductFixture
{
    protected function productData(): array
    {
        Categories::addNew(['name' => 'Книги', 'hide' => false]);
        return [
            'category' => (int) DB::lastInsertId(),
            'name' => 'Тест & приклад',
            'description' => 'Опис <товару>',
            'price' => 125,
            'quantity' => 2,
            'image' => null,
            'discount' => 2,
            'dis_percent' => 10,
            'hide' => false,
            'content_type' => 'TEXT',
            'divider' => null,
            'content' => 'private data',
        ];
    }
}
