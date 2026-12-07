<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Pagamento;
use App\Gateway\PaymentGateway;
use App\Repository\EventoPagamentoRepository;
use App\Repository\PagamentoRepository;
use Throwable;

final class SincronizacaoService
{
    private const INTERVALO_SEGUNDOS = 15;

    public function __construct(
        private readonly PagamentoRepository $pagamentos,
        private readonly PaymentGateway $gateway,
        private readonly EventoPagamentoRepository $eventos,
        private readonly ConciliacaoService $conciliacao,
    ) {
    }

    /** Confere o status no Asaas e aplica a conciliação. Nunca lança exceção: a tela segue com o último estado. */
    public function sincronizar(Pagamento $pagamento): void
    {
        if (!in_array($pagamento->status, ['PENDING', 'CONFIRMED'], true)) {
            return;
        }

        if (!$this->pagamentos->reservarConsulta($pagamento->id, self::INTERVALO_SEGUNDOS)) {
            return; // consultado há pouco
        }

        try {
            $status = $this->gateway->consultarStatus($pagamento->asaasPaymentId);

            $registro = $this->eventos->registrar(
                'consulta:' . $pagamento->asaasPaymentId . ':' . $status,
                'CONSULTA_' . $status,
                $pagamento->asaasPaymentId,
                ['payment' => ['id' => $pagamento->asaasPaymentId, 'status' => $status]],
                'CONSULTA_API'
            );

            // Este status já foi observado e tratado antes.
            if (!$registro['novo'] && in_array($registro['status'], ['PROCESSADO', 'IGNORADO'], true)) {
                return;
            }

            $resultado = $this->conciliacao->aplicar($pagamento->asaasPaymentId, $status);

            $this->eventos->marcar($registro['id'], $resultado['estado'], $resultado['detalhe'], $resultado['pagamento_id']);
        } catch (Throwable $e) {
            error_log(sprintf('[sincronizacao] falha na consulta do pagamento #%d: %s', $pagamento->id, $e::class));
        }
    }
}