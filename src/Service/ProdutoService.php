<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\NotFoundException;
use App\Domain\Produto;
use App\Domain\ValidationException;
use App\Repository\ProdutoRepository;

final class ProdutoService
{
    public function __construct(private readonly ProdutoRepository $produtos)
    {
    }

    /** @return list<Produto> */
    public function listar(?string $categoria = null): array
    {
        if ($categoria !== null && !in_array($categoria, Produto::CATEGORIAS, true)) {
            throw new ValidationException([
                'categoria' => 'Categoria inválida. Use: ' . implode(', ', Produto::CATEGORIAS) . '.',
            ]);
        }

        return $this->produtos->listarAtivos($categoria);
    }

    public function obter(int $id): Produto
    {
        $produto = $this->produtos->buscarPorId($id);

        // Produto inativo é tratado como inexistente para o cliente.
        if ($produto === null || !$produto->ativo) {
            throw new NotFoundException('Produto não encontrado.');
        }

        return $produto;
    }
}