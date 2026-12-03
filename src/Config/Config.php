<?php

declare(strict_types=1);

namespace App\Config;

use Dotenv\Dotenv;
use Dotenv\Exception\InvalidPathException;
use Dotenv\Exception\ValidationException;
use RuntimeException;

final class Config
{
    private static bool $loaded = false;

    public static function load(string $basePath): void
    {
        if (self::$loaded) {
            return;
        }

        $dotenv = Dotenv::createImmutable($basePath);

        try {
            $dotenv->load();
            $dotenv->required([
                'APP_ENV',
                'DB_HOST',
                'DB_PORT',
                'DB_NAME',
                'DB_USER',
                'ASAAS_BASE_URL',
                'ASAAS_API_KEY',
            ])->notEmpty();
            // Senha do banco pode ser vazia (ex.: XAMPP), mas a variável precisa existir.
            $dotenv->required('DB_PASS');
        } catch (InvalidPathException) {
            throw new RuntimeException('Arquivo .env não encontrado. Copie o .env.example para .env.');
        } catch (ValidationException $e) {
            // A mensagem lista apenas NOMES de variáveis ausentes, nunca valores.
            throw new RuntimeException('Configuração inválida no .env: ' . $e->getMessage());
        }

        self::assertAsaasEnvironment();
        self::$loaded = true;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        return (string) $value;
    }

    public static function getInt(string $key, int $default = 0): int
    {
        $value = self::get($key);

        return $value === null ? $default : (int) $value;
    }

    public static function isDebug(): bool
    {
        return filter_var(self::get('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Trava de segurança: impede misturar ambientes do Asaas.
     */
    private static function assertAsaasEnvironment(): void
    {
        $baseUrl = (string) self::get('ASAAS_BASE_URL');
        $apiKey  = (string) self::get('ASAAS_API_KEY');

        if (!str_starts_with($baseUrl, 'https://')) {
            throw new RuntimeException('ASAAS_BASE_URL deve usar HTTPS.');
        }

        $urlIsSandbox = str_contains($baseUrl, 'sandbox');

        if ($urlIsSandbox && str_starts_with($apiKey, '$aact_prod_')) {
            throw new RuntimeException('Chave de PRODUÇÃO configurada com URL de Sandbox.');
        }

        if (!$urlIsSandbox && str_starts_with($apiKey, '$aact_hmlg_')) {
            throw new RuntimeException('Chave de SANDBOX configurada com URL de Produção.');
        }

        // Neste trabalho acadêmico, ambiente local só pode falar com o Sandbox.
        if (self::get('APP_ENV') === 'local' && !$urlIsSandbox) {
            throw new RuntimeException('APP_ENV=local exige a URL do Sandbox do Asaas.');
        }
    }
}