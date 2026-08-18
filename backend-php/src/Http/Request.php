<?php declare(strict_types=1);
namespace FairShare\Http;

final class Request
{
    public array $params = [];
    private ?array $json = null;

    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $headers,
        private readonly string $rawBody,
        public readonly array $cookies,
    ) {}

    public static function capture(): self
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) if (str_starts_with($key, 'HTTP_')) $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string)$value;
        if (isset($_SERVER['CONTENT_TYPE'])) $headers['content-type'] = (string)$_SERVER['CONTENT_TYPE'];
        return new self(strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'), parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', $_GET, $headers, file_get_contents('php://input') ?: '', $_COOKIE);
    }

    public function json(): array
    {
        if ($this->json !== null) return $this->json;
        if ($this->rawBody === '') return $this->json = [];
        $data = json_decode($this->rawBody, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new \InvalidArgumentException('JSON body must be an object.');
        return $this->json = $data;
    }

    public function header(string $name): ?string { return $this->headers[strtolower($name)] ?? null; }
}
