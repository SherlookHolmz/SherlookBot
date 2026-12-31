<?php
declare(strict_types=1);

require __DIR__ . '/Catalog.php';
require __DIR__ . '/Order.php';
require __DIR__ . '/Orders.php';

use Sherlook\Commercial\Catalog;
use Sherlook\Commercial\Orders;

try {
    if ($argc < 4) {
        throw new InvalidArgumentException('Usage: php cli.php CATALOG ORDERS list|put|remove|price|publish|order|orders|status [arguments]');
    }
    $catalog = new Catalog($argv[1]);
    $command = $argv[3];
    $result = null;
    if ($command === 'list') {
        $result = $catalog->all();
    } elseif ($command === 'put' && isset($argv[4])) {
        $product = json_decode($argv[4], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($product)) {
            throw new InvalidArgumentException('Expected product JSON');
        }
        $catalog->upsert($product);
    } elseif ($command === 'remove' && isset($argv[4])) {
        $catalog->remove($argv[4]);
    } elseif (($command === 'price' || $command === 'publish') && isset($argv[4], $argv[5])) {
        $products = $catalog->all()['products'];
        if (!isset($products[$argv[4]])) {
            throw new InvalidArgumentException('Unknown product');
        }
        $product = $products[$argv[4]];
        if ($command === 'price') {
            if (!ctype_digit($argv[5]) || strlen($argv[5]) > 10) {
                throw new InvalidArgumentException('Expected integer price');
            }
            $product['price'] = (int) $argv[5];
        } else {
            if (!in_array($argv[5], ['0', '1'], true)) {
                throw new InvalidArgumentException('Expected 0 or 1');
            }
            $product['published'] = $argv[5] === '1';
        }
        $catalog->upsert($product);
    } elseif ($command === 'orders') {
        $result = array_values((new Orders($argv[2]))->all());
    } elseif ($command === 'status' && isset($argv[4], $argv[5])) {
        $result = (new Orders($argv[2]))->changeStatus($argv[4], $argv[5]);
    } elseif ($command === 'order' && isset($argv[4], $argv[5])) {
        if (!ctype_digit($argv[5]) || strlen($argv[5]) > 4) {
            throw new InvalidArgumentException('Expected integer quantity');
        }
        $result = (new Orders($argv[2]))->create($catalog, $argv[4], (int) $argv[5]);
    } else {
        throw new InvalidArgumentException('Unknown command or missing arguments');
    }
    echo json_encode($result ?? ['ok' => true], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
