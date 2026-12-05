<?php

declare(strict_types=1);

namespace App\Domain;

final class CobrancaGerada
{
    public function __construct(
        public readonly string $id,
        public readonly FormaPagamento $forma,
        public readonly string $status,
        public readonly Money $valor,
        public readonly ?string $vencimento, // AAAA-MM-DD
        public readonly ?string $faturaUrl,  // página de pagamento hospedada pelo Asaas
        public readonly ?string $boletoUrl,  // PDF do boleto
    ) {
    }
}