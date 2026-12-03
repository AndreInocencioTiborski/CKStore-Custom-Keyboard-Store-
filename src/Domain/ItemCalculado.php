<?php

declare(strict_types=1);

namespace App\Domain;

final class ItemCalculado
{
    public function __construct(
        public readonly Produto $produto,
        public readonly int $quantidade,
    ) {
    }

    public function subtotal(): Money
    {
        return $this->produto->preco->multiplicar($this->quantidade);
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'produto_id'     => $this->produto->id,
            'sku'            => $this->produto->sku,
            'nome'           => $this->produto->nome,
            'preco_unitario' => $this->produto->preco->toArray(),
            'quantidade'     => $this->quantidade,
            'subtotal'       => $this->subtotal()->toArray(),
        ];
    }
}