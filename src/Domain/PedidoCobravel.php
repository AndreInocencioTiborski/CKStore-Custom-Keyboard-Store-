<?php

declare(strict_types=1);

namespace App\Domain;

final class PedidoCobravel
{
    public function __construct(
        public readonly int $id,
        public readonly string $codigo,
        public readonly string $status,
        public readonly Money $total,
        public readonly Pagador $pagador,
        public readonly ?string $asaasCustomerId,
    ) {
    }
}