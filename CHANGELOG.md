# Changelog

All notable changes to the Acoriss Payment Gateway PHP SDK will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.3.0] - 2026-12-30

### Added
- Direct mode: `createSession(['mode' => 'direct', 'mobileMoney' => [...]])` sends the mobile money prompt to the customer's phone, without the checkout page
- `getProviders()`: the mobile money operators available now
- `mode` in session and payment responses

### Changed
- Creating a direct session waits up to 60 seconds by default, because it makes several gateway calls. Other calls still wait 15 seconds
- Array shapes: `checkoutUrl` can be null, in direct mode only

## [0.2.0] - 2026-12-30

### Added
- `APIException::getRetryAfter()`: seconds to wait, from the `Retry-After` header
- Requests identify the SDK and its version in the `User-Agent` header

### Changed
- An unknown `environment` throws `InvalidArgumentException` instead of silently using the sandbox
- A missing `apiKey` throws `InvalidArgumentException`, as documented
- Array shapes match the API: required fields, decimal amounts, nullable fields and `customer.name`

### Deprecated
- `verifyWebhookSignature()`: the platform does not sign webhooks. Confirm payments with `getPayment()`

### Removed
- The documented `retries` option, which never had any effect

### Fixed
- Errors returned as a list show the API's message and the field at fault
- `baseUrl` works without a trailing slash
- JSON requests always send their `Content-Type`, including with a custom `httpClient`
- Documentation: amounts are in currency units, not cents

### Security
- Webhook signatures are no longer written to the logs

## [0.1.4] - 2025-12-16

### Added
- PSR-3 logging support via optional `logger` configuration parameter
- `verifyWebhookSignature()` method for webhook signature validation
- Comprehensive PHPDoc annotations with `@throws` declarations
- Type hints using `Types::` references for better IDE autocomplete
- Support for `verify` SSL configuration option in HTTP client
- Support for `serviceId` parameter in session creation
- PHPStan static analysis at level 8
- PHP-CS-Fixer for code style consistency
- GitHub Actions CI/CD pipeline
- Composer scripts: `analyse`, `format`, `format-check`

### Changed
- Enhanced error messages with contextual logging
- Return type `void` changed to `never` for `rethrowApiException()` method
- Improved `Types.php` documentation with Config type shape
- `composer.lock` is now committed for reproducible development environments

### Fixed
- Type safety improvements throughout codebase

## [0.1.1] - 2025-11-19

### Added
- Initial release of Acoriss Payment Gateway PHP SDK
- Payment session creation via `createSession()`
- Payment retrieval via `getPayment()`
- HMAC-SHA256 request signing
- Custom signer interface support
- Comprehensive error handling with `APIException`
- PHPUnit test suite
- Support for sandbox and live environments
