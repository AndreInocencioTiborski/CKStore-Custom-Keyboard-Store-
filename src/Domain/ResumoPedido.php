<?php

declare(strict_types=1);

namespace App\Domain;

final class ResumoPedido
{
    /** @param list<ItemCalculado> $itens */
    public function __construct(public readonly array $itens)
    {
    }

    public function total(): Money
    {
        $total = Money::zero();

        foreach ($this->itens as $item) {
            $total = $total->somar($item->subtotal());
        }

        return $total;
    }

    public function quantidadeTotal(): int
    {
        return array_sum(array_map(static fn (ItemCalculado $i): int => $i->quantidade, $this->itens));
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'itens'            => array_map(static fn (ItemCalculado $i): array => $i->toArray(), $this->itens),
            'quantidade_total' => $this->quantidadeTotal(),
            'total'            => $this->total()->toArray(),
        ];
    }
}