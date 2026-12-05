<?php

declare(strict_types=1);

namespace App\Domain;

use InvalidArgumentException;

/**
 * Valor monetário em centavos (inteiro). Imutável: toda operação devolve um novo objeto.
 */
final class Money
{
    private function __construct(private readonly int $centavos)
    {
    }

    public static function deCentavos(int $centavos): self
    {
        if ($centavos < 0) {
            throw new InvalidArgumentException('Valor monetário não pode ser negativo.');
        }

        return new self($centavos);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public function centavos(): int
    {
        return $this->centavos;
    }

    public function somar(self $outro): self
    {
        return new self($this->centavos + $outro->centavos);
    }

    public function multiplicar(int $fator): self
    {
        if ($fator < 0) {
            throw new InvalidArgumentException('O fator de multiplicação não pode ser negativo.');
        }

        return new self($this->centavos * $fator);
    }

    /** Ex.: "R$ 1.199,90" */
    public function formatar(): string
    {
        return 'R$ ' . number_format(intdiv($this->centavos, 100), 0, ',', '.')
            . ',' . str_pad((string) ($this->centavos % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Ex.: "1199.90" (string, sem float). É o formato usado pela API do Asaas. */
    public function paraDecimal(): string
    {
        return intdiv($this->centavos, 100)
            . '.' . str_pad((string) ($this->centavos % 100), 2, '0', STR_PAD_LEFT);
    }

        /** @return array{centavos:int, formatado:string} */
    public function toArray(): array
    {
        return [
            'centavos'  => $this->centavos,
            'formatado' => $this->formatar(),
        ];
    }

        /** Converte reais devolvidos pela API (ex.: 899.9) para centavos, arredondando. */
    public static function deReais(int|float|string $reais): self
    {
        return self::deCentavos((int) round(((float) $reais) * 100));
    }

    /**
     * Número em reais (ex.: 899.9) apenas para montar o JSON enviado ao Asaas.
     * É o único ponto em que o valor vira float; internamente tudo segue em centavos.
     */
    public function emReais(): float
    {
        return round($this->centavos / 100, 2);
    }
}