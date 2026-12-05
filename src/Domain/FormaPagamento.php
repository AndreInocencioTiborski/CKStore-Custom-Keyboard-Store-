<?php

declare(strict_types=1);

namespace App\Domain;

enum FormaPagamento: string
{
    case PIX = 'PIX';
    case BOLETO = 'BOLETO';
    case CREDIT_CARD = 'CREDIT_CARD';

    public static function tentarDe(mixed $valor): ?self
    {
        return is_string($valor) ? self::tryFrom(strtoupper(trim($valor))) : null;
    }
}