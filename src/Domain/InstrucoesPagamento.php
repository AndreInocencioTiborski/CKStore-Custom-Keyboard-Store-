<?php

declare(strict_types=1);

namespace App\Domain;

final class InstrucoesPagamento
{
    public function __construct(
        public readonly ?string $pixPayload = null,      // "copia e cola"
        public readonly ?string $pixQrCodeBase64 = null, // imagem do QR Code
        public readonly ?string $pixExpiraEm = null,
        public readonly ?string $linhaDigitavel = null,  // boleto
        public readonly ?string $codigoBarras = null,    // boleto
    ) {
    }

    public static function vazia(): self
    {
        return new self();
    }
}