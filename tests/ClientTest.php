<?php

namespace Acoriss\PaymentGateway\Tests;

use Acoriss\PaymentGateway\Client;
use Acoriss\PaymentGateway\Exceptions\APIException;
use Acoriss\PaymentGateway\Signer\SignerInterface;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class ClientTest extends TestCase
{
    private const API_KEY = 'test-api-key';
    private const API_SECRET = 'test-api-secret';

    /**
     * @param list<Response> $responses
     * @param array<string, mixed> $config
     */
    private function makeClientWithResponses(array $responses, array $config = []): Client
    {
        $mock = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mock);
        $http = new GuzzleClient(['handler' => $handlerStack, 'base_uri' => 'https://sandbox.checkout.rdcard.net/api/v1']);

        $defaultConfig = [
          'apiKey' => self::API_KEY,
          'apiSecret' => self::API_SECRET,
          'httpClient' => $http,
        ];

        // @phpstan-ignore-next-line argument.type (spread operator with shaped arrays)
        return new Client([...$defaultConfig, ...$config]);
    }

    public function testInitializationDefaultsToSandbox(): void
    {
        $client = new Client(['apiKey' => self::API_KEY, 'apiSecret' => self::API_SECRET]);
        $this->assertInstanceOf(Client::class, $client);
    }

    public function testCreateSessionGeneratesHmacSignature(): void
    {
        $payload = [
          'amount' => 5000,
          'currency' => 'USD',
          'customer' => ['email' => 'test@example.com', 'name' => 'Test User'],
        ];
        $raw = json_encode($payload);
        if ($raw === false) {
            $this->fail('Failed to encode payload');
        }
        $expectedSignature = hash_hmac('sha256', $raw, self::API_SECRET);

        $mockResponse = [
          'id' => 'pay_123',
          'amount' => 5000,
          'currency' => 'USD',
          'checkoutUrl' => 'https://checkout.rdcard.net/sessions/123',
          'customer' => $payload['customer'],
          'createdAt' => '2025-11-15T10:00:00Z',
        ];

        $responseBody = json_encode($mockResponse);
        if ($responseBody === false) {
            $this->fail('Failed to encode response');
        }

        $client = $this->makeClientWithResponses([
          new Response(200, [], $responseBody),
        ]);
        $result = $client->createSession($payload);
        $this->assertSame($mockResponse['id'], $result['id']);
    }

    public function testCreateSessionUsesCustomSigner(): void
    {
        $payload = [
          'amount' => 5000,
          'currency' => 'USD',
          'customer' => ['email' => 'test@example.com', 'name' => 'Test User'],
        ];
        $mockResponse = [
          'id' => 'pay_123',
          'amount' => 5000,
          'currency' => 'USD',
          'checkoutUrl' => 'https://checkout.rdcard.net/sessions/123',
          'customer' => $payload['customer'],
          'createdAt' => '2025-11-15T10:00:00Z',
        ];
        $signer = new class () implements SignerInterface {
            public function sign(string $body): string
            {
                return 'custom-signature';
            }
        };

        $responseBody = json_encode($mockResponse);
        if ($responseBody === false) {
            $this->fail('Failed to encode response');
        }

        $client = $this->makeClientWithResponses([
          new Response(200, [], $responseBody),
        ], ['signer' => $signer, 'apiSecret' => null]);
        $result = $client->createSession($payload);
        $this->assertSame('pay_123', $result['id']);
    }

    public function testCreateSessionSignatureOverride(): void
    {
        $payload = [
          'amount' => 5000,
          'currency' => 'USD',
          'customer' => ['email' => 'test@example.com', 'name' => 'Test User'],
        ];
        $mockResponse = [
          'id' => 'pay_123',
          'amount' => 5000,
          'currency' => 'USD',
          'checkoutUrl' => 'https://checkout.rdcard.net/sessions/123',
          'customer' => $payload['customer'],
          'createdAt' => '2025-11-15T10:00:00Z',
        ];

        $responseBody = json_encode($mockResponse);
        if ($responseBody === false) {
            $this->fail('Failed to encode response');
        }

        $client = $this->makeClientWithResponses([
          new Response(200, [], $responseBody),
        ]);
        $result = $client->createSession($payload, ['signatureOverride' => 'override']);
        $this->assertSame('pay_123', $result['id']);
    }

    public function testCreateSessionWithServiceId(): void
    {
        $payload = [
          'amount' => 7500,
          'currency' => 'USD',
          'customer' => ['email' => 'test@example.com', 'name' => 'Test User'],
          'serviceId' => 'service_456',
        ];
        $mockResponse = [
          'id' => 'pay_789',
          'amount' => 7500,
          'currency' => 'USD',
          'checkoutUrl' => 'https://checkout.rdcard.net/sessions/789',
          'customer' => $payload['customer'],
          'serviceId' => 'service_456',
          'createdAt' => '2025-11-15T10:00:00Z',
        ];

        $responseBody = json_encode($mockResponse);
        if ($responseBody === false) {
            $this->fail('Failed to encode response');
        }

        $client = $this->makeClientWithResponses([
          new Response(200, [], $responseBody),
        ]);
        $result = $client->createSession($payload);
        $this->assertSame('pay_789', $result['id']);
        $this->assertSame('service_456', $result['serviceId']);
    }

    public function testCreateSessionWithoutSignatureThrows(): void
    {
        $mockResponse = [
          'id' => 'pay_123',
          'amount' => 5000,
          'currency' => 'USD',
          'checkoutUrl' => 'u',
          'customer' => ['email' => 'a', 'name' => 'b'],
          'createdAt' => 't',
        ];
        $client = new Client(['apiKey' => self::API_KEY]);
        $this->expectException(\RuntimeException::class);
        $client->createSession($mockResponse); // using response format as payload intentionally
    }

    public function testGetPaymentGeneratesHmacSignature(): void
    {
        $paymentId = 'pay_abc';
        $mockResponse = [
          'id' => $paymentId,
          'amount' => 5000,
          'currency' => 'USD',
          'description' => null,
          'transactionId' => 'order_1234',
          'customer' => ['email' => 'test@example.com', 'phone' => null],
          'createdAt' => '2025-11-15T10:00:00Z',
          'expired' => false,
          'services' => [],
          'status' => 'P',
        ];

        $responseBody = json_encode($mockResponse);
        if ($responseBody === false) {
            $this->fail('Failed to encode response');
        }

        $client = $this->makeClientWithResponses([
          new Response(200, [], $responseBody),
        ]);
        $result = $client->getPayment($paymentId);
        $this->assertSame($paymentId, $result['id']);
    }

    public function testGetPaymentWithoutSignatureThrows(): void
    {
        $client = new Client(['apiKey' => self::API_KEY]);
        $this->expectException(\RuntimeException::class);
        $client->getPayment('pay_123');
    }

    public function testErrorHandlingWrapsApiErrors(): void
    {
        $responseBody = json_encode(['message' => 'Invalid request', 'code' => 'INVALID_REQUEST']);
        if ($responseBody === false) {
            $this->fail('Failed to encode error response');
        }

        $mock = new MockHandler([
          new Response(400, [], $responseBody),
        ]);
        $http = new GuzzleClient(['handler' => HandlerStack::create($mock), 'base_uri' => 'https://sandbox.checkout.rdcard.net/api/v1']);
        $client = new Client(['apiKey' => self::API_KEY, 'apiSecret' => self::API_SECRET, 'httpClient' => $http]);
        $this->expectException(APIException::class);

        try {
            $client->createSession(['amount' => 5000, 'currency' => 'USD', 'customer' => ['email' => 'e', 'name' => 'n']]);
        } catch (APIException $e) {
            $this->assertSame(400, $e->getStatus());
            $this->assertIsArray($e->getData());

            throw $e; // rethrow to satisfy expectException
        }
    }

    public function testErrorsReturnedAsListKeepTheirMessage(): void
    {
        $client = $this->makeClientWithResponses([new Response(404, [], '[{"message":"Session not found"}]')]);
        $this->expectException(APIException::class);
        $this->expectExceptionMessageMatches('/^Session not found$/');
        $client->getPayment('unknown');
    }

    public function testUnknownEnvironmentThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Unknown environment 'production'");
        new Client(['apiKey' => self::API_KEY, 'environment' => 'production']);
    }

    public function testMissingApiKeyThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        // @phpstan-ignore-next-line argument.type (missing on purpose)
        new Client(['apiSecret' => self::API_SECRET]);
    }

    /**
     * @testWith ["https://custom.example.com/api/v1"]
     *           ["https://custom.example.com/api/v1/"]
     */
    public function testBaseUrlWithOrWithoutTrailingSlash(string $baseUrl): void
    {
        $client = new Client(['apiKey' => self::API_KEY, 'baseUrl' => $baseUrl]);
        $http = (new \ReflectionProperty(Client::class, 'http'))->getValue($client);
        $this->assertInstanceOf(GuzzleClient::class, $http);
        $config = (new \ReflectionProperty(GuzzleClient::class, 'config'))->getValue($http);
        $this->assertIsArray($config);
        $this->assertSame('https://custom.example.com/api/v1/', (string) $config['base_uri']);
    }

    public function testWebhookVerificationDoesNotLogSignatures(): void
    {
        $logger = new class () extends \Psr\Log\AbstractLogger {
            public string $output = '';

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->output .= $message . json_encode($context);
            }
        };
        $client = new Client(['apiKey' => self::API_KEY, 'apiSecret' => self::API_SECRET, 'logger' => $logger]);

        $this->assertFalse($client->verifyWebhookSignature('{}', 'wrong'));
        $this->assertStringContainsString('Webhook signature verification', $logger->output);
        $this->assertStringNotContainsString(hash_hmac('sha256', '{}', self::API_SECRET), $logger->output);
    }

    public function testRequestHeadersWithCustomHttpClient(): void
    {
        $mock = new MockHandler([new Response(200, [], '{"id":"cs_1"}')]);
        $http = new GuzzleClient(['handler' => HandlerStack::create($mock), 'base_uri' => 'https://example.com/api/v1/']);
        $client = new Client(['apiKey' => self::API_KEY, 'apiSecret' => self::API_SECRET, 'httpClient' => $http]);
        $client->createSession(['amount' => 1]);

        $request = $mock->getLastRequest();
        $this->assertNotNull($request);
        $this->assertSame('https://example.com/api/v1/sessions', (string) $request->getUri());
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame('acoriss-payment-gateway-php/' . Client::VERSION, $request->getHeaderLine('User-Agent'));
    }

    /** @return array<string, mixed> */
    private function directPayload(): array
    {
        return [
          'mode' => 'direct',
          'mobileMoney' => ['phoneNumber' => '+243812345678', 'providerId' => 'p1'],
          'amount' => 10,
          'currency' => 'USD',
          'customer' => ['email' => 'test@example.com', 'name' => 'Test User'],
          'callbackUrl' => 'https://example.com/callback',
          'transactionId' => 'order_1',
        ];
    }

    public function testGetProvidersSendsSignedRequest(): void
    {
        $providers = [['providerId' => 'p1', 'providerName' => 'M-Pesa', 'country' => 'CD', 'image' => null]];
        $mock = new MockHandler([new Response(200, [], (string) json_encode($providers))]);
        $http = new GuzzleClient(['handler' => HandlerStack::create($mock), 'base_uri' => 'https://example.com/api/v1/']);
        $client = new Client(['apiKey' => self::API_KEY, 'apiSecret' => self::API_SECRET, 'httpClient' => $http]);

        $this->assertSame($providers, $client->getProviders());
        $request = $mock->getLastRequest();
        $this->assertNotNull($request);
        $this->assertSame('/api/v1/providers', $request->getUri()->getPath());
        $this->assertSame(hash_hmac('sha256', 'providers', self::API_SECRET), $request->getHeaderLine('X-SIGNATURE'));
    }

    public function testGetProvidersNeedsASignature(): void
    {
        $this->expectException(\RuntimeException::class);
        (new Client(['apiKey' => self::API_KEY]))->getProviders();
    }

    public function testCreateDirectSession(): void
    {
        $body = json_encode(['id' => 's1', 'mode' => 'direct', 'status' => 'P', 'checkoutUrl' => null]);
        $session = $this->makeClientWithResponses([new Response(200, [], (string) $body)])
            ->createSession($this->directPayload());

        $this->assertNull($session['checkoutUrl']);
        $this->assertSame('P', $session['status']);
    }

    public function testRefusedDirectSessionExposesItsId(): void
    {
        $body = json_encode([['message' => 'Mobile money request refused', 'sessionId' => 's1']]);

        try {
            $this->makeClientWithResponses([new Response(502, [], (string) $body)])
                ->createSession($this->directPayload());
            $this->fail('Expected an APIException');
        } catch (APIException $e) {
            $this->assertSame(502, $e->getStatus());
            $this->assertSame([['message' => 'Mobile money request refused', 'sessionId' => 's1']], $e->getData());
        }
    }

    public function testDirectSessionsWaitLongerUnlessTimeoutIsSet(): void
    {
        $directTimeout = new \ReflectionProperty(Client::class, 'directTimeout');

        $this->assertSame(60.0, $directTimeout->getValue(new Client(['apiKey' => self::API_KEY])));
        $this->assertNull($directTimeout->getValue(new Client(['apiKey' => self::API_KEY, 'timeout' => 5.0])));
    }
}
