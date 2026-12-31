<?php
declare(strict_types=1);

namespace Sherlook\Commercial;

use InvalidArgumentException;
use RuntimeException;

final class Catalog
{
    private $path;

    public function __construct(string $path)
    {
        $this->path = $path;
    }

    public function all(bool $publishedOnly = false): array
    {
        $raw = file_get_contents($this->path);
        if ($raw === false) {
            throw new RuntimeException('Cannot read catalog');
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['currency'], $data['products']) ||
            !is_string($data['currency']) || !is_array($data['products'])) {
            throw new RuntimeException('Invalid catalog');
        }
        $products = [];
        foreach ($data['products'] as $product) {
            $this->validate($product);
            if (isset($products[$product['id']])) {
                throw new RuntimeException('Duplicate product ID');
            }
            $products[$product['id']] = $product;
        }
        if ($publishedOnly) {
            $products = array_filter($products, function (array $product): bool {
                return $product['published'];
            });
        }
        return ['currency' => $data['currency'], 'products' => $products];
    }

    public function upsert(array $product): void
    {
        $this->validate($product);
        $data = $this->all();
        $data['products'][$product['id']] = $product;
        $this->save($data);
    }

    public function remove(string $id): void
    {
        $data = $this->all();
        unset($data['products'][$id]);
        $this->save($data);
    }

    private function validate($product): void
    {
        if (!is_array($product) ||
            !isset($product['id'], $product['title'], $product['category'], $product['price'], $product['published']) ||
            !is_string($product['id']) || !preg_match('/^[a-z0-9_-]{1,64}$/D', $product['id']) ||
            !is_string($product['title']) || trim($product['title']) === '' ||
            !is_string($product['category']) || trim($product['category']) === '' ||
            !is_int($product['price']) || $product['price'] < 0 || $product['price'] > 1000000000 ||
            !is_bool($product['published'])) {
            throw new InvalidArgumentException('Invalid product');
        }
    }

    private function save(array $data): void
    {
        $data['products'] = array_values($data['products']);
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (file_put_contents($this->path, $json . PHP_EOL, LOCK_EX) === false) {
            throw new RuntimeException('Cannot save catalog');
        }
    }
}
