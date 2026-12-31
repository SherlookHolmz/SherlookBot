<?php
declare(strict_types=1);

require __DIR__ . '/../Catalog.php';
require __DIR__ . '/../Order.php';
require __DIR__ . '/../Orders.php';

use Sherlook\Commercial\Catalog;
use Sherlook\Commercial\Order;

function check(bool $condition): void
{
    if (!$condition) {
        throw new RuntimeException('Test failed');
    }
}

$path = tempnam(sys_get_temp_dir(), 'catalog-test-');
if ($path === false) {
    throw new RuntimeException('Cannot create test file');
}
try {
    copy(__DIR__ . '/../catalog.example.json', $path);
    $catalog = new Catalog($path);
    check(count($catalog->all(true)['products']) === 0);
    $product = $catalog->all()['products']['panel-basic'];
    $product['published'] = true;
    $product['price'] = 125000;
    $catalog->upsert($product);
    $quote = Order::quote($catalog, 'panel-basic', 2);
    check($quote['total'] === 250000 && $quote['status'] === 'pending');
    $ordersPath = $path . '.orders';
    try {
        $order = (new \Sherlook\Commercial\Orders($ordersPath))->create($catalog, 'panel-basic', 2);
        check($order['total'] === 250000);
        check(json_decode(trim(file_get_contents($ordersPath)), true)['id'] === $order['id']);
        $orders = new \Sherlook\Commercial\Orders($ordersPath);
        check(count($orders->all()) === 1);
        check($orders->changeStatus($order['id'], 'completed')['status'] === 'completed');
        check($orders->all()[$order['id']]['status'] === 'completed');
        try {
            $orders->changeStatus($order['id'], 'cancelled');
            throw new RuntimeException('Expected closed order');
        } catch (InvalidArgumentException $expected) {
        }
    } finally {
        if (is_file($ordersPath)) {
            unlink($ordersPath);
        }
    }
    $catalog->remove('panel-basic');
    try {
        Order::quote($catalog, 'panel-basic');
        throw new RuntimeException('Expected unavailable product');
    } catch (InvalidArgumentException $expected) {
    }
    echo "Commercial tests passed\n";
} finally {
    unlink($path);
}
