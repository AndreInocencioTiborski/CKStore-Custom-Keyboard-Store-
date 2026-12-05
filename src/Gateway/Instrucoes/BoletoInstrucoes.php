<?php

declare(strict_types=1);

namespace App\Gateway\Instrucoes;

use App\Domain\InstrucoesPagamento;
use App\Gateway\AsaasClient;

final class BoletoInstrucoes implements InstrucoesStrategy
{
    public function obter(AsaasClient $client, string $paymentId): InstrucoesPagamento
    {
        $r = $client->get('/payments/' . rawurlencode($paymentId) . '/identificationField');

        return new InstrucoesPagamento(
            linhaDigitavel: is_string($r['identificationField'] ?? null) ? $r['identificationField'] : null,
            codigoBarras: is_string($r['barCode'] ?? null) ? $r['barCode'] : null,
        );
    }
}