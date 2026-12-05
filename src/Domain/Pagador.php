<?php

declare(strict_types=1);

namespace App\Domain;

final class Pagador
{
    public function __construct(
        public readonly string $nome,
        public readonly string $email,
        public readonly string $cpfCnpj,   // somente dígitos
        public readonly ?string $telefone, // somente dígitos (10 ou 11)
    ) {
    }
}