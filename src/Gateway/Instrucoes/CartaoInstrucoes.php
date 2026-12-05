<?php

declare(strict_types=1);

namespace App\Gateway\Instrucoes;

use App\Domain\InstrucoesPagamento;
use App\Gateway\AsaasClient;

/**
 * Cartão: o pagador digita os dados na página segura do Asaas (invoiceUrl).
 * Nosso servidor nunca recebe número de cartão nem CVV.
 */
final class CartaoInstrucoes implements InstrucoesStrategy
{
    public function obter(AsaasClient $client, string $paymentId): InstrucoesPagamento
    {
        return InstrucoesPagamento::vazia();
    }
}