# Acoriss Payment Gateway PHP SDK

[![CI Status](https://github.com/Acoriss-RDC/payment-gateway-php-sdk/workflows/CI/badge.svg)](https://github.com/Acoriss-RDC/payment-gateway-php-sdk/actions)
[![PHP Version](https://img.shields.io/badge/php-%3E%3D8.1-blue.svg)](https://php.net)
[![License](https://img.shields.io/badge/license-MIT-green.svg)](https://opensource.org/licenses/MIT)

A PHP SDK for interacting with the Acoriss Payment Gateway API. Mirrors the functionality of the existing Node.js SDK: creating payment sessions and retrieving payments.

## Installation

Require via Composer:

```bash
composer require acoriss/payment-gateway
```

For local development, run `composer install` in this repository.

## Quick Start

```php
use Acoriss\PaymentGateway\Client;

$client = new Client([
    'apiKey' => 'your-api-key',
    'apiSecret' => 'your-api-secret', // enables automatic HMAC-SHA256 signing
    // 'environment' => 'live', // default is 'sandbox'
]);

$session = $client->createSession([
    'amount' => 5000, // 5,000 USD, not cents
    'currency' => 'USD',
    'customer' => [
        'email' => 'john@example.com',
        'name' => 'John Doe'
    ],
    'description' => 'Order #1234',
    'transactionId' => 'order_1234', // unique for each session
    'callbackUrl' => 'https://example.com/api/callback',
    'cancelUrl' => 'https://example.com/cancel',
    'successUrl' => 'https://example.com/success',
    'serviceId' => 'your-service-id', // Optional: categorize the payment
]);

echo $session['checkoutUrl'];

$payment = $client->getPayment($session['id']);
echo $payment['status']; // 'P' pending, 'S' succeeded, 'C' canceled
```

`transactionId` and the three URLs are required by the API. The URLs must be public: `localhost` and private addresses are rejected. The gateway's status is passed through as is, so handle unknown values as not paid.

## Configuration Options

| Key | Type | Description |
| --- | ---- | ----------- |
| apiKey | string | Required API key |
| apiSecret | string | Optional secret for HMAC signing |
| environment | `sandbox|live` | Chooses base URL if `baseUrl` not provided |
| baseUrl | string | Overrides environment base URL |
| signer | `SignerInterface` | Custom signing strategy |
| timeout | float | Timeout in seconds (default 15) |
| logger | `LoggerInterface` | PSR-3 logger for debugging (default: NullLogger) |
| verify | bool\|string | SSL certificate verification (default: true) |

## Features

### Signing

- `createSession` signs the raw JSON request body.
- `getPayment` signs only the payment ID string.
- Provide either `apiSecret`, a custom `SignerInterface`, or pass `signatureOverride` per call.

### Webhooks

Webhooks are not signed. When you receive one, confirm the payment before fulfilling the order:

```php
$payment = $client->getPayment($sessionId);

if ($payment['status'] === 'S') {
    // Paid: fulfil the order for $payment['transactionId']
}
```

`verifyWebhookSignature()` is deprecated: it rejects every webhook the platform sends.

### PSR-3 Logging

Add a PSR-3 compatible logger for debugging:

```php
use Monolog\Logger;
use Monolog\Handler\StreamHandler;

$logger = new Logger('payment-gateway');
$logger->pushHandler(new StreamHandler('path/to/your.log', Logger::DEBUG));

$client = new Client([
    'apiKey' => 'your-api-key',
    'apiSecret' => 'your-api-secret',
    'logger' => $logger,
]);
```

Logs include:
- Debug: Client initialization, request details
- Info: Successful operations
- Error: Failures and exceptions

## Error Handling

All API/network errors throw `Acoriss\PaymentGateway\Exceptions\APIException` exposing:

```php
try {
    $client->createSession($payload);
} catch (\Acoriss\PaymentGateway\Exceptions\APIException $e) {
    echo $e->getMessage();
    var_dump($e->getStatus(), $e->getData(), $e->getHeaders());
    var_dump($e->getRetryAfter()); // seconds, on 429 responses
}
```

The message includes the field at fault, for example `amount: Too small`.

## Development

### Running Tests

```bash
composer install
composer test
```

### Static Analysis

Run PHPStan for type safety:

```bash
composer analyse
```

### Code Style

Format code with PHP-CS-Fixer:

```bash
# Fix code style
composer format

# Check without fixing
composer format-check
```

## Versioning & Compatibility

SDK targets PHP >= 8.1 and Guzzle 7.x.

## License

MIT
