# EasyTransac e-commerce PHP

Payment logic shared by the EasyTransac modules for WooCommerce, PrestaShop and OpenCart. Each module keeps only what
belongs to its platform (screens, database, hooks) and delegates the rest to this library:

- **Notifications**: signature check (form and JSON with `X-Signature`), parsing into an `Event`.
- **Order state machine**: paid, pending, failed, refunded, to review. A settled order never goes back; amount,
  currency or order mismatches are held for review.
- **Event processing**: lock and idempotency, so that a replayed or duplicated notification is applied once.
- **API gateway** on top of the [EasyTransac PHP SDK](https://github.com/easytransac/easytransac-sdk-php): payment page,
  Drop-in session, saved card payment, status, refund, cancellation, installments and subscriptions.
- **Support**: money in cents, countries, languages and phone numbers in the formats of the API, client IP.

An order only changes on a signed notification or on a status read back from the API: the customer's return to the shop
is never trusted.

## Requirements

PHP 7.4 or later, `ext-curl`, `ext-json`, `ext-openssl`.

## Installation

```
composer require easytransac/ecommerce-php
```

The modules ship this library inside their package: merchants install the module, not this library.

## Integration

A module implements `EasyTransac\Commerce\Order\OrderStore` (read an order, apply a decision, lock) and wires the
pieces:

```php
use EasyTransac\Commerce\Api\Gateway;
use EasyTransac\Commerce\Api\Settings;
use EasyTransac\Commerce\Notification\NotificationReader;
use EasyTransac\Commerce\Order\EventProcessor;

$reader = new NotificationReader(['card' => $cardKey, 'sepa' => $sepaKey]);
$event = $reader->read($_POST, file_get_contents('php://input'), $_SERVER);
(new EventProcessor($store))->process($event);
```

See the WooCommerce, PrestaShop and OpenCart modules for complete integrations.

## Tests

```
composer install
vendor/bin/phpunit
```

## License

MIT, see [LICENSE](LICENSE).
