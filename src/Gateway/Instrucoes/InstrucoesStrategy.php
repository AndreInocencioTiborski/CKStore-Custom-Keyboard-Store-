<?php

declare(strict_types=1);

namespace App\Gateway\Instrucoes;

use App\Domain\InstrucoesPagamento;
use App\Gateway\AsaasClient;

interface InstrucoesStrategy
{
    public function obter(AsaasClient $client, string $paymentId): InstrucoesPagamento;
}