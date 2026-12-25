<?php

namespace Tests;

use AdminPanel\Endpoints\FilesController;
use AdminPanel\Endpoints\GoodsController;
use AdminPanel\Endpoints\PurchasesController;
use AdminPanel\Middleware\RequestHandlerMiddleware;
use AdminPanel\Model\Files;
use AdminPanel\Model\Products;
use AdminPanel\Model\Purchases;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\UploadedFile;
use GuzzleHttp\Psr7\Utils;
use mindplay\middleman\Dispatcher;
use Tests\Support\DatabaseTestCase;
use Tests\Support\ProductFixture;

final class GoodsSecurityTest extends DatabaseTestCase
{
    use ProductFixture;

    private function dispatch(ServerRequest $request, array $handler, int $status = 200): array
    {
        $dispatcher = new Dispatcher([new RequestHandlerMiddleware(new HttpFactory())]);
        $response = $dispatcher->handle($request->withAttribute('handler', $handler));
        self::assertSame($status, $response->getStatusCode(), (string) $response->getBody());
        $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        if ($status >= 400) {
            self::assertSame('error', $data['type']);
            self::assertNotEmpty($data['message']);
        }
        return $data;
    }

    private function upload(string $bytes, ?string $kind, int $status = 200, ?int $size = null, int $error = UPLOAD_ERR_OK): array
    {
        $file = new UploadedFile(Utils::streamFor($bytes), $size ?? strlen($bytes), $error, 'data.php', 'image/jpeg');
        $request = (new ServerRequest('POST', '/files/upload', ['Content-Type' => 'multipart/form-data']))
            ->withParsedBody(['kind' => $kind])->withUploadedFiles(['files' => [$file]]);
        return $this->dispatch($request, [FilesController::class, 'upload'], $status)['update'][0] ?? [];
    }

    private function image(string $extension): string
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        match ($extension) {
            'jpg' => imagejpeg($image),
            'png' => imagepng($image),
            'webp' => imagewebp($image),
            'gif' => imagegif($image),
        };
        return ob_get_clean();
    }

    public function testOnlyDecodedImagesArePublishedWithServerExtensions(): void
    {
        foreach (['png' => IMAGETYPE_PNG, 'jpg' => IMAGETYPE_JPEG, 'webp' => IMAGETYPE_WEBP] as $ext => $type) {
            $upload = $this->upload($this->image($ext) . 'untrusted-suffix', 'image');
            self::assertMatchesRegularExpression('~^/Upload/[a-f0-9]{32}\.' . $ext . '$~D', $upload['path']);
            $path = dirname(__DIR__, 2) . '/public' . $upload['path'];
            try {
                self::assertSame($type, getimagesize($path)[2]);
                self::assertSame(filesize($path), $upload['size']);
                self::assertStringNotContainsString('untrusted-suffix', file_get_contents($path));
            } finally {
                if (is_file($path)) unlink($path);
            }
        }
    }

    public function testInvalidUploadsAreRejectedBeforePublication(): void
    {
        $this->upload('file', 'file', 400, 50 * 1024 * 1024 + 1);
        $this->upload('file', null, 400, 4, UPLOAD_ERR_PARTIAL);
        $this->upload($this->image('png'), 'image', 400, 10 * 1024 * 1024 + 1);
        $this->upload(substr($this->image('png'), 0, 26), 'image', 400);
        $this->upload($this->image('gif'), 'image', 400);
        $this->upload('file', 'photo', 400);
        $this->dispatch(new ServerRequest('POST', '/files/upload'), [FilesController::class, 'upload'], 400);
        self::assertSame(0, $this->pdo->query('SELECT COUNT(*) FROM files')->fetchColumn());
    }

    private function save(array $product, int $status = 200): void
    {
        $edit = isset($product['id']);
        $request = new ServerRequest($edit ? 'PUT' : 'POST', '/goods', ['Content-Type' => 'application/json'], json_encode($product));
        $this->dispatch($request, [GoodsController::class, $edit ? 'edit' : 'add'], $status);
    }

    public function testProductAndOrderReturnMetadataOnlyAndCannotSwapPrivateFileWithPhoto(): void
    {
        $item = $this->upload('private data', null);
        self::assertNull($item['path']);
        $private = Files::getFileByID($item['id'])['path'];
        $image = $this->upload($this->image('png'), 'image');
        try {
            $product = ['content_type' => 'FILE', 'content' => [$item], 'image' => $image] + $this->productData();
            $this->save(['image' => $item] + $product, 400);
            $this->save(['content' => [$image]] + $product, 400);
            $this->save(['content' => [['id' => 999]]] + $product, 400);
            $this->save(['content' => [['id' => null]]] + $product, 400);
            $this->save(['content' => [[]]] + $product, 400);
            $this->save($product);
            $id = $this->pdo->lastInsertId();
            $request = (new ServerRequest('GET', '/goods/' . $id))->withQueryParams(['id' => $id]);
            $goods = $this->dispatch($request, [GoodsController::class, 'getProduct']);
            self::assertSame($image['path'], $goods['image']['path']);
            self::assertSame(['id', 'name', 'size'], array_keys($goods['content'][0]));
            self::assertStringNotContainsString($private, json_encode($goods));
            $this->save($goods);
            $this->pdo->exec("UPDATE products SET image = " . $item['id']);
            self::assertNull($this->dispatch($request, [GoodsController::class, 'getProduct'])['image']);
            self::assertNull($this->dispatch($request, [GoodsController::class, 'get'])[0]['image']);

            $this->pdo->exec('INSERT INTO user (id) VALUES (42)');
            $order = Purchases::addNew(42, 10);
            $this->pdo->prepare("INSERT INTO purchases (order_id, category, product, quantity, price, content_type, content)
                VALUES (?, 'Test', 'Test', 1, 10, 'FILE', ?)")->execute([$order, $item['id']]);
            $request = (new ServerRequest('GET', '/purchases/' . $order))->withQueryParams(['id' => $order]);
            $positions = $this->dispatch($request, [PurchasesController::class, 'getPurchase']);
            self::assertSame($goods['content'], $positions[0]['content']);
            self::assertStringNotContainsString($private, json_encode($positions));
        } finally {
            unlink(Files::PRIVATE_DIR . '/' . $private);
            unlink(dirname(__DIR__, 2) . '/public' . $image['path']);
        }
    }

    public function testDeleteRequiresAListOfIdsAndJson(): void
    {
        $this->save($this->productData());
        $id = (int) $this->pdo->lastInsertId();
        $handler = [GoodsController::class, 'delete'];
        $request = new ServerRequest('DELETE', '/goods', [], json_encode([$id]));
        $this->dispatch($request, $handler, 415);
        $json = $request->withHeader('Content-Type', 'application/json');
        $this->dispatch($json->withBody(Utils::streamFor('[]')), $handler, 400);
        $this->dispatch($json->withBody(Utils::streamFor('[false]')), $handler, 400);
        self::assertSame($id, Products::getByID($id)['id']);
        $this->dispatch($json, $handler);
        self::assertFalse(Products::getByID($id));
    }

    public function testValidationAppliesToBothAddAndEditAndStaleFormsCannotRestoreStock(): void
    {
        $product = $this->productData();
        $this->save($product);
        $id = (int) $this->pdo->lastInsertId();
        $saved = Products::getByID($id);
        foreach ([
            ['price' => 0], ['price' => 1.2], ['price' => true], ['price' => '2e2'], ['price' => 4294967296],
            ['quantity' => -1], ['quantity' => 2.5], ['quantity' => null], ['discount' => -1], ['discount' => 101],
            ['dis_percent' => 101], ['dis_percent' => -1], ['dis_percent' => 0.5], ['content_type' => 'UNKNOWN'],
            ['content_type' => 'TEXT_SEPARATED', 'divider' => ''],
            ['content_type' => 'FILE'], ['content_type' => 'FILE', 'content' => []], ['name' => ''],
            ['category' => 999], ['image' => 'x'], ['content' => []],
        ] as $invalid) {
            $this->save($invalid + $product, 400);
            $this->save($invalid + $saved, 400);
        }
        self::assertSame(1, $this->pdo->query('SELECT COUNT(*) FROM products')->fetchColumn());
        self::assertSame($saved, Products::getByID($id));
        $this->save(['price' => 1, 'discount' => 0, 'dis_percent' => 100, 'quantity' => 0,
            'content_type' => 'TEXT_SEPARATED', 'content' => '', 'divider' => '---'] + $saved);
        $after = Products::getByID($id);
        self::assertSame(2, $after['version']);
        self::assertSame(0, $after['quantity']);
        $this->save($saved, 409);
        $this->save(['version' => 2.1] + $saved, 409);
        unset($saved['version']);
        $this->save($saved, 409);
        self::assertSame($after, Products::getByID($id));
        $this->save(['content_type' => 'TEXT_LINES', 'divider' => '---', 'content' => "a\nb"] + $after);
        self::assertNull(Products::getByID($id)['divider']);
    }
}
