<?php

declare(strict_types=1);

namespace App\Http;

final class Response
{
    /** @param array<string,string> $headers */
    private function __construct(
        private readonly string $body,
        private readonly int $status,
        private readonly array $headers,
    ) {
    }

    /** @param array<string,string> $headers */
    public static function json(array $data, int $status = 200, array $headers = []): self
    {
        $body = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        $defaults = [
            'Content-Type'           => 'application/json; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'no-store', // pedidos e pagamentos não podem ficar em cache
            'Referrer-Policy'        => 'no-referrer',
            'X-Frame-Options'        => 'DENY',
        ];

        return new self($body, $status, $headers + $defaults);
    }

        /** Redirecionamento para um destino fixo definido pelo próprio código (nunca por entrada do usuário). */
    public static function redirect(string $destino, int $status = 302): self
    {
        return new self('', $status, ['Location' => $destino]);
    }

    public function send(): void
    {
        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        echo $this->body;
    }
}