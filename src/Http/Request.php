<?php

declare(strict_types=1);

namespace App\Http;

final class Request
{
        private const LIMITE_CORPO = 65536; // 64 KB: mais que suficiente para pedidos e webhooks
    /**
     * @param array<string,mixed>  $query
     * @param array<string,string> $headers chaves em minúsculas
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $headers,
        private readonly string $rawBody,
    ) {
    }

    public static function fromGlobals(): self
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = '/' . trim(rawurldecode($path), '/');

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }

        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $path,
            $_GET,
            $headers,
                        (string) file_get_contents('php://input', false, null, 0, self::LIMITE_CORPO + 1),
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function rawBody(): string
    {
        return $this->rawBody;
    }

    /** @return array<string,mixed> */
    public function json(): array
    {
        if (strlen($this->rawBody) > self::LIMITE_CORPO) {
            throw new HttpException(413, 'Corpo da requisição grande demais.');
        }
        
        if (trim($this->rawBody) === '') {
            throw new HttpException(400, 'Corpo da requisição vazio. Envie um JSON.');
        }

        try {
            $data = json_decode($this->rawBody, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new HttpException(400, 'JSON inválido no corpo da requisição.');
        }

        if (!is_array($data)) {
            throw new HttpException(400, 'O corpo da requisição deve ser um objeto JSON.');
        }

        return $data;
    }
}