<?php

declare(strict_types=1);

namespace App\Domain;

final class Produto
{
    public const CATEGORIAS = ['teclado', 'switch', 'kit', 'keycap', 'acessorio'];

    public function __construct(
        public readonly int $id,
        public readonly string $sku,
        public readonly string $nome,
        public readonly ?string $descricao,
        public readonly string $categoria,
        public readonly Money $preco,
        public readonly int $estoque,
        public readonly bool $ativo,
    ) {
    }

    /** @return array<string,mixed> representação pública (JSON da API) */
    public function toArray(): array
    {
        return [
            'id'         => $this->id,
            'sku'        => $this->sku,
            'nome'       => $this->nome,
            'descricao'  => $this->descricao,
            'categoria'  => $this->categoria,
            'preco'      => [
                'centavos'  => $this->preco->centavos(),
                'formatado' => $this->preco->formatar(),
            ],
            'estoque'    => $this->estoque,
            'em_estoque' => $this->estoque > 0,
        ];
    }
}