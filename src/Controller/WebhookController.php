<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Service\WebhookService;
use Closure;

final class WebhookController
{
    /** @param Closure():WebhookService $fabrica cria o serviço só quando necessário */
    public function __construct(
        private readonly Closure $fabrica,
        private readonly string $tokenEsperado,
    ) {
    }

    /** @param array<string,string> $params */
    public function asaas(Request $request, array $params): Response
    {
        $this->autenticar($request);

        $resultado = ($this->fabrica)()->receber($request->json());

        // O Asaas só precisa de um 2xx; o corpo ajuda nos testes.
        return Response::json([
            'recebido'  => true,
            'duplicado' => $resultado['duplicado'],
            'estado'    => $resultado['estado'],
        ]);
    }

    private function autenticar(Request $request): void
    {
        // Sem token forte configurado, o webhook fica desligado (não aceita nada).
        if (
            strlen($this->tokenEsperado) < 32
            || str_starts_with($this->tokenEsperado, 'troque-')
            || preg_match('/\s/', $this->tokenEsperado) === 1
        ) {
            error_log('[webhook] ASAAS_WEBHOOK_TOKEN ausente ou fraco: webhook desativado.');

            throw new HttpException(503, 'Webhook indisponível.');
        }

        $recebido = $request->header('asaas-access-token') ?? '';

        if (!hash_equals($this->tokenEsperado, $recebido)) {
            error_log('[webhook] token inválido ou ausente.'); // nunca registra o valor recebido

            throw new HttpException(401, 'Não autorizado.');
        }
    }
}