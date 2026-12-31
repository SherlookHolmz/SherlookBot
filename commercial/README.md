# Commercial catalog

Standalone PHP 7.4+ catalog and pending-order component. It has no Telegram, payment, or service-delivery integration.

## Local use

Copy `catalog.example.json` to a writable location outside the public web directory. Supply the catalog and order file paths to each command.

```text
php cli.php catalog.json orders.jsonl list
php cli.php catalog.json orders.jsonl price panel-basic 120000
php cli.php catalog.json orders.jsonl publish panel-basic 1
php cli.php catalog.json orders.jsonl order panel-basic 2
php cli.php catalog.json orders.jsonl orders
php cli.php catalog.json orders.jsonl status ORDER_ID completed
php cli.php catalog.json orders.jsonl remove panel-basic
```

Use `put` followed by a JSON product object to create or replace a product. Required fields are `id`, `title`, `category`, integer `price`, and boolean `published`. Prices use the currency specified at the catalog root. The example product is unpublished by default.

Run tests with `php tests/run.php`.

## Integration status

Orders are stored as JSON lines with pending status and a price snapshot. The CLI is intended for local administration and demonstration. The component does not collect payments or deliver products. Integrating it into the bot requires the bot source and its existing persistence and UI conventions.

Catalog updates use a read-modify-write sequence. Concurrent administration can lose updates, so use a single writer until a transactional storage adapter is available.

Use `status ORDER_ID cancelled` to cancel a pending order. Completed and cancelled orders cannot be reopened. Status changes are recorded in the order log.
