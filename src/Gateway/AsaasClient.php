<?php

declare(strict_types=1);

namespace App\Gateway;

use App\Config\Config;

final class AsaasClient
{
    public function __construct(
        private readonly string $baseUrl,
        #[\SensitiveParameter] private readonly string $apiKey,
        private readonly string $userAgent,
        private readonly int $timeout = 15,
    ) {
    }

    public static function fromConfig(): self
    {
        return new self(
            rtrim((string) Config::get('ASAAS_BASE_URL'), '/'),
            (string) Config::get('ASAAS_API_KEY'),
            (string) Config::get('ASAAS_USER_AGENT', 'LojaTeclados/1.0 (PHP; sandbox)'),
            Config::getInt('ASAAS_TIMEOUT', 15),
        );
    }

    /** Impede que var_dump/print_r exponham a chave. */
    public function __debugInfo(): array
    {
        return ['baseUrl' => $this->baseUrl];
    }

    /**
     * GET é idempotente: em falha de rede ou erro 5xx, tenta mais uma vez.
     *
     * @param array<string,scalar> $query
     * @return array<string,mixed>
     */
    public function get(string $path, array $query = []): array
    {
        try {
            return $this->enviar('GET', $path, null, $query);
        } catch (AsaasException $e) {
            if ($e->httpStatus === null || $e->httpStatus >= 500) {
                usleep(300_000);

                return $this->enviar('GET', $path, null, $query);
            }

            throw $e;
        }
    }

    /**
     * POST NUNCA é repetido automaticamente: repetir poderia duplicar a cobrança.
     *
     * @param array<string,mixed> $corpo
     * @return array<string,mixed>
     */
    public function post(string $path, array $corpo): array
    {
        return $this->enviar('POST', $path, $corpo);
    }

    /**
     * @param array<string,mixed>|null $corpo
     * @param array<string,scalar> $query
     * @return array<string,mixed>
     */
    private function enviar(string $metodo, string $path, ?array $corpo = null, array $query = []): array
    {
        $url = $this->baseUrl . $path . ($query !== [] ? '?' . http_build_query($query) : '');

        $headers = [
            'Accept: application/json',
            'User-Agent: ' . $this->userAgent,
            'access_token: ' . $this->apiKey,
        ];

        $opcoes = [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_FOLLOWLOCATION => false,
        ];

        if ($metodo === 'POST') {
            // Garante "899.9" (e não 899.90000000000003) ao converter o valor em reais.
            ini_set('serialize_precision', '-1');

            $headers[] = 'Content-Type: application/json';
            $opcoes[CURLOPT_POST]       = true;
            $opcoes[CURLOPT_POSTFIELDS] = json_encode(
                $corpo,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );
        } else {
            // GET sempre com corpo vazio (a API responde 403 se houver corpo).
            $opcoes[CURLOPT_HTTPGET] = true;
        }

        $opcoes[CURLOPT_HTTPHEADER] = $headers;

        $inicio = microtime(true);
        $ch     = curl_init();
        curl_setopt_array($ch, $opcoes);

        $resposta  = curl_exec($ch);
        $status    = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $errno     = curl_errno($ch);
        $erroCurl  = curl_error($ch);
        $duracaoMs = (int) round((microtime(true) - $inicio) * 1000);

        // Falha de transporte (rede, DNS, timeout, SSL)
        if ($resposta === false) {
            error_log(sprintf('[asaas] %s %s falhou: curl(%d) %s em %dms', $metodo, $path, $errno, $erroCurl, $duracaoMs));

            $naoChegouAoServidor = in_array($errno, [CURLE_COULDNT_CONNECT, CURLE_COULDNT_RESOLVE_HOST], true);

            throw new AsaasException(
                $errno === CURLE_OPERATION_TIMEDOUT
                    ? 'O provedor de pagamento demorou para responder.'
                    : 'Não foi possível se comunicar com o provedor de pagamento.',
                null,
                [],
                $metodo === 'POST' && !$naoChegouAoServidor
            );
        }

        // Log sem headers, sem corpo, sem query string (podem conter chave, CPF e e-mail).
        error_log(sprintf('[asaas] %s %s -> %d (%dms)', $metodo, $path, $status, $duracaoMs));

        $json = json_decode((string) $resposta, true);

        if ($status >= 200 && $status < 300) {
            if (!is_array($json)) {
                throw new AsaasException('Resposta inesperada do provedor de pagamento.', $status, [], $metodo === 'POST');
            }

            return $json;
        }

        $erros = [];
        if (is_array($json) && is_array($json['errors'] ?? null)) {
            foreach ($json['errors'] as $erro) {
                if (is_array($erro)) {
                    $erros[] = [
                        'code'        => (string) ($erro['code'] ?? ''),
                        'description' => (string) ($erro['description'] ?? ''),
                    ];
                }
            }
        }

        // No log, só os códigos de erro (as descrições podem citar dados do cliente).
        error_log('[asaas] erro: ' . implode(',', array_column($erros, 'code')));

        throw new AsaasException(
            match (true) {
                $status === 401 => 'Credenciais do provedor de pagamento recusadas.',
                $status === 400 => 'O provedor de pagamento recusou os dados enviados.',
                $status === 404 => 'Recurso não encontrado no provedor de pagamento.',
                $status === 429 => 'Muitas requisições ao provedor de pagamento. Tente novamente em instantes.',
                default         => sprintf('O provedor de pagamento retornou um erro (HTTP %d).', $status),
            },
            $status,
            $erros,
            $metodo === 'POST' && $status >= 500
        );
    }
}