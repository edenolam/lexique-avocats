<?php

declare(strict_types=1);

namespace App\Presentation\Http;

final readonly class Request
{
    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $query
     * @param array<string, mixed> $parsedBody
     * @param array<string, string> $routeParameters
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $headers = [],
        public array $query = [],
        public array $parsedBody = [],
        public array $routeParameters = [],
        public string $clientIp = 'unknown',
        public string $rawBody = '',
        public string $requestId = '',
    ) {
    }

    /** @param array<string, string> $routeParameters */
    public function withRouteParameters(array $routeParameters): self
    {
        return new self(
            $this->method,
            $this->path,
            $this->headers,
            $this->query,
            $this->parsedBody,
            $routeParameters,
            $this->clientIp,
            $this->rawBody,
            $this->requestId,
        );
    }

    public static function fromGlobals(): self
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

        $parsedBody = $_POST;
        $rawBody = file_get_contents('php://input') ?: '';
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_contains(strtolower($contentType), 'application/json')) {
            $decoded = json_decode($rawBody ?: '{}', true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                throw new \InvalidArgumentException('Le corps JSON doit être un objet.');
            }
            $parsedBody = $decoded;
        }

        $headers = self::headersFromGlobals();
        $incomingRequestId = $headers['x-request-id'] ?? '';
        $requestId = preg_match('/^[a-zA-Z0-9-]{8,64}$/', $incomingRequestId) === 1
            ? $incomingRequestId
            : bin2hex(random_bytes(16));

        return new self(
            method: strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            path: is_string($path) ? $path : '/',
            headers: $headers,
            query: $_GET,
            parsedBody: $parsedBody,
            clientIp: is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : 'unknown',
            rawBody: $rawBody,
            requestId: $requestId,
        );
    }

    /** @return array<string, string> */
    private static function headersFromGlobals(): array
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_') && is_string($value)) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = $value;
            }
        }

        return $headers;
    }
}
