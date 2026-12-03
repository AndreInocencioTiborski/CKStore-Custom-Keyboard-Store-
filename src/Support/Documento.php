<?php

declare(strict_types=1);

namespace App\Support;

final class Documento
{
    public static function somenteDigitos(string $valor): string
    {
        return preg_replace('/\D/', '', $valor) ?? '';
    }

    public static function cpfValido(string $cpf): bool
    {
        if (!preg_match('/^\d{11}$/', $cpf) || preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }

        for ($t = 9; $t < 11; $t++) {
            $soma = 0;
            for ($i = 0; $i < $t; $i++) {
                $soma += (int) $cpf[$i] * (($t + 1) - $i);
            }
            $digito = ((10 * $soma) % 11) % 10;

            if ((int) $cpf[$t] !== $digito) {
                return false;
            }
        }

        return true;
    }

    /** Aceita apenas CNPJ numérico (o novo formato alfanumérico não é tratado aqui). */
    public static function cnpjValido(string $cnpj): bool
    {
        if (!preg_match('/^\d{14}$/', $cnpj) || preg_match('/^(\d)\1{13}$/', $cnpj)) {
            return false;
        }

        $calcular = static function (string $base, array $pesos): int {
            $soma = 0;
            foreach ($pesos as $i => $peso) {
                $soma += (int) $base[$i] * $peso;
            }
            $resto = $soma % 11;

            return $resto < 2 ? 0 : 11 - $resto;
        };

        $base = substr($cnpj, 0, 12);
        $dv1  = $calcular($base, [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
        $dv2  = $calcular($base . $dv1, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);

        return (int) $cnpj[12] === $dv1 && (int) $cnpj[13] === $dv2;
    }

    public static function cpfOuCnpjValido(string $digitos): bool
    {
        return match (strlen($digitos)) {
            11      => self::cpfValido($digitos),
            14      => self::cnpjValido($digitos),
            default => false,
        };
    }
}