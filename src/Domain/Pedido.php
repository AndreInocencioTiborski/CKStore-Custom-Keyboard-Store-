<?php

declare(strict_types=1);

namespace App\Domain;

final class Pedido
{
    /**
     * @param list<array{produto_id:int, nome:string, preco_unitario:Money, quantidade:int, subtotal:Money}> $itens
     */
    public function __construct(
        public readonly int $id,
        public readonly string $codigo,
        public readonly string $clienteNome,
        public readonly string $status,
        public readonly Money $total,
        public readonly string $criadoEm,
        public readonly array $itens,
    ) {
    }

    /** @return array<string,mixed> representação pública (sem CPF nem e-mail) */
    public function toArray(): array
    {
        return [
            'codigo'    => $this->codigo,
            'status'    => $this->status,
            'cliente'   => ['nome' => $this->clienteNome],
            'itens'     => array_map(static fn (array $i): array => [
                'produto_id'     => $i['produto_id'],
                'nome'           => $i['nome'],
                'preco_unitario' => $i['preco_unitario']->toArray(),
                'quantidade'     => $i['quantidade'],
                'subtotal'       => $i['subtotal']->toArray(),
            ], $this->itens),
            'total'     => $this->total->toArray(),
            'criado_em' => $this->criadoEm,
        ];
    }
}