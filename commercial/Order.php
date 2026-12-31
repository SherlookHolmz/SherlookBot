<?php
declare(strict_types=1);

namespace Sherlook\Commercial;

use InvalidArgumentException;

final class Order
{
    public static function quote(Catalog $catalog, string $productId, int $quantity = 1): array
    {
        if ($quantity < 1 || $quantity > 1000) {
            throw new InvalidArgumentException('Invalid quantity');
        }
        $data = $catalog->all(true);
        if (!isset($data['products'][$productId])) {
            throw new InvalidArgumentException('Product unavailable');
        }
        $product = $data['products'][$productId];
        return [
            'product_id' => $product['id'],
            'title' => $product['title'],
            'category' => $product['category'],
            'quantity' => $quantity,
            'unit_price' => $product['price'],
            'total' => $product['price'] * $quantity,
            'currency' => $data['currency'],
            'status' => 'pending',
        ];
    }
}
