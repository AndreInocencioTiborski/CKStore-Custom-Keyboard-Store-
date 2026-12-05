<?php

declare(strict_types=1);

namespace App\Gateway\Instrucoes;

use App\Domain\InstrucoesPagamento;
use App\Gateway\AsaasClient;

final class PixInstrucoes implements InstrucoesStrategy
{
    public function obter(AsaasClient $client, string $paymentId): InstrucoesPagamento
    {
        $r = $client->get('/payments/' . rawurlencode($paymentId) . '/pixQrCode');

        return new InstrucoesPagamento(
            pixPayload: is_string($r['payload'] ?? null) ? $r['payload'] : null,
            pixQrCodeBase64: is_string($r['encodedImage'] ?? null) ? $r['encodedImage'] : null,
            pixExpiraEm: is_string($r['expirationDate'] ?? null) ? $r['expirationDate'] : null,
        );
    }
}