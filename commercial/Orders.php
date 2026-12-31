<?php
declare(strict_types=1);

namespace Sherlook\Commercial;

use RuntimeException;
use InvalidArgumentException;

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
    public function all(): array
    {
        if (!is_file($this->path)) {
            return [];
        }
        $stream = fopen($this->path, 'r');
        if ($stream === false) {
            throw new RuntimeException('Cannot open orders');
        }
        try {
            if (!flock($stream, LOCK_SH)) {
                throw new RuntimeException('Cannot lock orders');
            }
            return $this->readOrders($stream);
        } finally {
            fclose($stream);
        }
    }

    public function changeStatus(string $id, string $status): array
    {
        if (!in_array($status, ['completed', 'cancelled'], true)) {
            throw new InvalidArgumentException('Invalid target status');
        }
        $stream = fopen($this->path, 'r+');
        if ($stream === false) {
            throw new RuntimeException('Cannot open orders');
        }
        try {
            if (!flock($stream, LOCK_EX)) {
                throw new RuntimeException('Cannot lock orders');
            }
            $orders = $this->readOrders($stream);
            if (!isset($orders[$id])) {
                throw new InvalidArgumentException('Unknown order');
            }
            $order = $orders[$id];
            if ($order['status'] === $status) {
                return $order;
            }
            if ($order['status'] !== 'pending') {
                throw new InvalidArgumentException('Order is already closed');
            }
            $event = json_encode([
                'type' => 'status',
                'order_id' => $id,
                'status' => $status,
                'updated_at' => gmdate('c'),
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
            if (fseek($stream, 0, SEEK_END) !== 0 || fwrite($stream, $event) !== strlen($event) || !fflush($stream)) {
                throw new RuntimeException('Cannot update order');
            }
            $order['status'] = $status;
            return $order;
        } finally {
            fclose($stream);
        }
    }

    private function readOrders($stream): array
    {
        $orders = [];
        rewind($stream);
        while (($line = fgets($stream)) !== false) {
            if (trim($line) === '') {
                continue;
            }
            $record = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            if (($record['type'] ?? '') === 'status') {
                $id = $record['order_id'];
                if (!isset($orders[$id])) {
                    throw new RuntimeException('Unknown order in status record');
                }
                $orders[$id]['status'] = $record['status'];
            } elseif (isset($record['id'], $record['status'])) {
                $orders[$record['id']] = $record;
            } else {
                throw new RuntimeException('Invalid order record');
            }
        }
        if (!feof($stream)) {
            throw new RuntimeException('Cannot read orders');
        }
        return $orders;
    }
}
