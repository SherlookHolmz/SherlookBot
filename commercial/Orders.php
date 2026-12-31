<?php
declare(strict_types=1);

namespace Sherlook\Commercial;

use RuntimeException;

final class Orders
{
    private $path;

    public function __construct(string $path)
    {
        $this->path = $path;
    }

    public function create(Catalog $catalog, string $productId, int $quantity = 1): array
    {
        $order = Order::quote($catalog, $productId, $quantity);
        $order['id'] = uniqid('order-', true);
        $order['created_at'] = gmdate('c');
        $line = json_encode($order, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
        if (file_put_contents($this->path, $line, FILE_APPEND | LOCK_EX) !== strlen($line)) {
            throw new RuntimeException('Cannot save order');
        }
        return $order;
    }
}
