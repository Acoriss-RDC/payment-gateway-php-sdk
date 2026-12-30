<?php

namespace Acoriss\PaymentGateway\Tests;

use Acoriss\PaymentGateway\Exceptions\APIException;
use PHPUnit\Framework\TestCase;

class ExceptionsTest extends TestCase
{
    public function testApiExceptionBasic(): void
    {
        $e = new APIException('Oops');
        $this->assertSame('Oops', $e->getMessage());
        $this->assertNull($e->getStatus());
        $this->assertNull($e->getData());
        $this->assertNull($e->getHeaders());
    }

    public function testApiExceptionWithDetails(): void
    {
        $e = new APIException('Not found', 404, ['code' => 'NOT_FOUND'], ['x-request-id' => ['123']]);
        $this->assertSame(404, $e->getStatus());
        $this->assertSame(['code' => 'NOT_FOUND'], $e->getData());
        $this->assertSame(['x-request-id' => ['123']], $e->getHeaders());
    }

    /**
     * @dataProvider errorBodies
     */
    public function testMessageFromBody(mixed $body, ?string $expected): void
    {
        $this->assertSame($expected, APIException::messageFromBody($body));
    }

    /**
     * @return list<array{mixed, ?string}>
     */
    public static function errorBodies(): array
    {
        return [
            [['error' => 'Too Many Requests', 'message' => 'Rate limit exceeded.'], 'Rate limit exceeded.'],
            [[['message' => 'Session not found']], 'Session not found'],
            [
                [
                    ['path' => ['amount'], 'message' => 'Too small'],
                    ['path' => ['services', 0, 'name'], 'message' => 'Required'],
                ],
                'amount: Too small; services.0.name: Required',
            ],
            [[], null],
            [['unexpected'], null],
            [['message' => null], null],
            ['<html>Bad gateway</html>', null],
            [null, null],
        ];
    }

    public function testRetryAfter(): void
    {
        $this->assertSame(30, (new APIException('', 429, null, ['Retry-After' => ['30']]))->getRetryAfter());
        $this->assertSame(5, (new APIException('', 429, null, ['retry-after' => ['5']]))->getRetryAfter());
        $this->assertNull((new APIException('', 429, null, ['Retry-After' => ['soon']]))->getRetryAfter());
        $this->assertNull((new APIException(''))->getRetryAfter());
    }
}
