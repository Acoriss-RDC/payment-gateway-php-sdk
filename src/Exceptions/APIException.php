<?php

namespace Acoriss\PaymentGateway\Exceptions;

use Throwable;

class APIException extends \RuntimeException
{
    private ?int $status;
    private mixed $data;
    /** @var array<string, list<string>>|null */
    private ?array $headers;

    /**
     * @param array<string, list<string>>|null $headers
     */
    public function __construct(string $message, ?int $status = null, mixed $data = null, ?array $headers = null, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->status = $status;
        $this->data = $data;
        $this->headers = $headers;
    }

    /**
     * Extracts a readable message from an API error body: either {"message": ...}
     * or a list of issues such as [{"path": ["amount"], "message": ...}].
     *
     * @internal
     */
    public static function messageFromBody(mixed $data): ?string
    {
        if (!is_array($data)) {
            return null;
        }

        $messages = [];
        foreach (array_is_list($data) ? $data : [$data] as $issue) {
            if (!is_array($issue) || !is_string($issue['message'] ?? null)) {
                continue;
            }
            $path = is_array($issue['path'] ?? null) ? implode('.', $issue['path']) : '';
            $messages[] = $path === '' ? $issue['message'] : $path . ': ' . $issue['message'];
        }

        return $messages === [] ? null : implode('; ', $messages);
    }

    public function getStatus(): ?int
    {
        return $this->status;
    }

    public function getData(): mixed
    {
        return $this->data;
    }

    /**
     * Seconds to wait before retrying, from the Retry-After header (sent with 429).
     */
    public function getRetryAfter(): ?int
    {
        foreach ($this->headers ?? [] as $name => $values) {
            if (strtolower($name) === 'retry-after' && ctype_digit($values[0] ?? '')) {
                return (int) $values[0];
            }
        }

        return null;
    }

    /**
     * @return array<string, list<string>>|null
     */
    public function getHeaders(): ?array
    {
        return $this->headers;
    }
}
