<?php

namespace Acoriss\PaymentGateway;

use Acoriss\PaymentGateway\Exceptions\APIException;
use Acoriss\PaymentGateway\Signer\HmacSha256Signer;
use Acoriss\PaymentGateway\Signer\SignerInterface;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Payment Gateway Client
 *
 * createSession signs the raw JSON body.
 * getPayment signs the payment ID string.
 * getProviders signs the string "providers".
 */
class Client
{
    public const VERSION = '0.3.0';
    private const USER_AGENT = 'acoriss-payment-gateway-php/' . self::VERSION;
    private const BASE_URLS = [
      'sandbox' => 'https://sandbox.checkout.rdcard.net/api/v1/',
      'live' => 'https://checkout.rdcard.net/api/v1/',
    ];

    private const DEFAULT_TIMEOUT = 15.0;
    private const DIRECT_TIMEOUT = 60.0; // a direct session makes several gateway calls before it answers

    private readonly string $apiKey;
    private readonly ?SignerInterface $signer;
    private readonly GuzzleClient $http;
    private readonly LoggerInterface $logger;
    private readonly ?float $directTimeout;

    /**
     * @param array{apiKey:string,apiSecret?:string,environment?:string,baseUrl?:string,signer?:SignerInterface,timeout?:float,httpClient?:GuzzleClient,logger?:LoggerInterface,verify?:bool|string} $config
     * @throws \InvalidArgumentException if apiKey is missing or environment is unknown
     */
    public function __construct(array $config)
    {
        $environment = $config['environment'] ?? 'sandbox';
        $baseUrl = $config['baseUrl'] ?? self::BASE_URLS[$environment] ?? null;
        if (!$baseUrl) {
            throw new \InvalidArgumentException("Unknown environment '{$environment}'. Use 'sandbox' or 'live'.");
        }
        $this->apiKey = $config['apiKey'] ?? throw new \InvalidArgumentException('apiKey is required.');
        $this->signer = $config['signer'] ?? (isset($config['apiSecret']) ? new HmacSha256Signer($config['apiSecret']) : null);
        $this->logger = $config['logger'] ?? new NullLogger();

        $httpOptions = [
          'base_uri' => rtrim($baseUrl, '/') . '/', // without the slash, Guzzle drops the last path segment
          'timeout' => $config['timeout'] ?? self::DEFAULT_TIMEOUT,
        ];

        // An explicit timeout, or a custom client's own, always wins
        $this->directTimeout = isset($config['timeout']) || isset($config['httpClient']) ? null : self::DIRECT_TIMEOUT;

        if (isset($config['verify'])) {
            $httpOptions['verify'] = $config['verify'];
        }

        $this->http = $config['httpClient'] ?? new GuzzleClient($httpOptions);

        $this->logger->debug('PaymentGateway Client initialized', [
          'environment' => $environment,
          'baseUrl' => $baseUrl,
        ]);
    }

    /**
     * Create a new payment session
     *
     * With 'mode' => 'direct', the mobile money prompt is sent to the customer's phone and
     * there is no checkout page: checkoutUrl is null.
     *
     * @param array<string, mixed> $payload Payment session request shape (see README, Types::PaymentSessionRequest or Types::DirectSessionRequest)
     * @param array{signatureOverride?:string} $opts
     * @return array<string, mixed> Decoded JSON payment session response (Types::PaymentSessionResponse)
     * @throws \InvalidArgumentException if payload cannot be JSON encoded
     * @throws \RuntimeException if no signature method is available
     * @throws APIException on API errors or network failures
     */
    public function createSession(array $payload, array $opts = []): array
    {
        $rawBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($rawBody === false) {
            $this->logger->error('Failed to encode payload to JSON', ['payload' => $payload]);

            throw new \InvalidArgumentException('Failed to encode payload to JSON');
        }
        $signature = $opts['signatureOverride'] ?? ($this->signer?->sign($rawBody));
        if (!$signature) {
            $this->logger->error('No signature available for createSession');

            throw new \RuntimeException('No signature available. Provide apiSecret at client init, a custom signer, or pass signatureOverride.');
        }

        $this->logger->debug('Creating payment session', ['amount' => $payload['amount'] ?? null]);

        try {
            $isDirect = ($payload['mode'] ?? null) === 'direct';
            $response = $this->http->post('sessions', [
              ...($isDirect && $this->directTimeout !== null ? ['timeout' => $this->directTimeout] : []),
              'body' => $rawBody,
              'headers' => [
                'Content-Type' => 'application/json',
                'User-Agent' => self::USER_AGENT,
                'X-API-KEY' => $this->apiKey,
                'X-SIGNATURE' => $signature,
              ],
            ]);
            $result = $this->decodeJson($response);
            $this->logger->info('Payment session created', ['sessionId' => $result['id'] ?? null]);

            return $result;
        } catch (GuzzleException $e) {
            $this->logger->error('Failed to create payment session', ['exception' => $e->getMessage()]);
            $this->rethrowApiException($e);
        }
    }

    /**
     * Retrieve a payment session by ID
     *
     * @param string $paymentId The payment session ID
     * @param array{signatureOverride?:string} $opts
     * @return array<string, mixed> Decoded JSON retrieve payment response (Types::RetrievePaymentResponse)
     * @throws \RuntimeException if no signature method is available
     * @throws APIException on API errors or network failures
     */
    public function getPayment(string $paymentId, array $opts = []): array
    {
        $signature = $opts['signatureOverride'] ?? ($this->signer?->sign($paymentId));
        if (!$signature) {
            $this->logger->error('No signature available for getPayment');

            throw new \RuntimeException('No signature available. Provide apiSecret at client init, a custom signer, or pass signatureOverride.');
        }

        $this->logger->debug('Retrieving payment', ['paymentId' => $paymentId]);

        try {
            $response = $this->http->get('sessions/' . rawurlencode($paymentId), [
              'headers' => [
                'User-Agent' => self::USER_AGENT,
                'X-API-KEY' => $this->apiKey,
                'X-SIGNATURE' => $signature,
              ],
            ]);
            $result = $this->decodeJson($response);
            $this->logger->info('Payment retrieved', ['paymentId' => $paymentId, 'status' => $result['status'] ?? null]);

            return $result;
        } catch (GuzzleException $e) {
            $this->logger->error('Failed to retrieve payment', ['paymentId' => $paymentId, 'exception' => $e->getMessage()]);
            $this->rethrowApiException($e);
        }
    }

    /**
     * List the mobile money operators available now, for direct sessions
     *
     * Provider IDs can change: call this each time, never hardcode or store them.
     *
     * @param array{signatureOverride?:string} $opts
     * @return list<array{providerId:string,providerName:string,country:string,image:string|null}>
     * @throws \RuntimeException if no signature method is available
     * @throws APIException on API errors or network failures
     */
    public function getProviders(array $opts = []): array
    {
        $signature = $opts['signatureOverride'] ?? ($this->signer?->sign('providers'));
        if (!$signature) {
            $this->logger->error('No signature available for getProviders');

            throw new \RuntimeException('No signature available. Provide apiSecret at client init, a custom signer, or pass signatureOverride.');
        }

        try {
            $response = $this->http->get('providers', [
              'headers' => [
                'User-Agent' => self::USER_AGENT,
                'X-API-KEY' => $this->apiKey,
                'X-SIGNATURE' => $signature,
              ],
            ]);

            /** @var list<array{providerId:string,providerName:string,country:string,image:string|null}> */
            return $this->decodeJson($response);
        } catch (GuzzleException $e) {
            $this->logger->error('Failed to list providers', ['exception' => $e->getMessage()]);
            $this->rethrowApiException($e);
        }
    }

    /**
     * Verify webhook signature
     *
     * @deprecated 0.2.0 The platform does not sign webhooks, so this rejects every real one.
     *             Confirm the payment with getPayment() instead.
     *
     * @param string $payload The raw webhook payload
     * @param string $signature The signature from webhook headers
     * @return bool True if signature is valid
     * @throws \RuntimeException if no signer is configured
     */
    public function verifyWebhookSignature(string $payload, string $signature): bool
    {
        if (!$this->signer) {
            $this->logger->error('Attempted to verify webhook signature but no signer is configured.');

            throw new \RuntimeException('No signer available. Provide apiSecret at client init or a custom signer.');
        }

        $expectedSignature = $this->signer->sign($payload);
        $isValid = hash_equals($expectedSignature, $signature);

        $this->logger->debug('Webhook signature verification', ['valid' => $isValid]);

        return $isValid;
    }

    /**
     * @return array<string, mixed>
     * @throws APIException
     */
    private function decodeJson(ResponseInterface $response): array
    {
        $body = (string) $response->getBody();
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            $this->logger->error('Invalid JSON response received from API', ['statusCode' => $response->getStatusCode(), 'body' => $body]);

            throw new APIException('Invalid JSON response', $response->getStatusCode(), $body, $response->getHeaders());
        }

        return $decoded;
    }

    /**
     * @throws APIException
     */
    private function rethrowApiException(GuzzleException $e): never
    {
        $response = method_exists($e, 'getResponse') ? $e->getResponse() : null;
        $status = $response?->getStatusCode();
        $headers = $response?->getHeaders();
        $data = null;
        if ($response) {
            $raw = (string) $response->getBody();
            $json = json_decode($raw, true);
            $data = $json ?? $raw;
        }
        $message = APIException::messageFromBody($data) ?? $e->getMessage();

        throw new APIException($message ?: 'Request failed', $status, $data, $headers, $e);
    }
}
