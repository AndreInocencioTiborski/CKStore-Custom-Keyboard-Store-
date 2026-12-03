<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Produto;
use App\Domain\ValidationException;
use App\Http\Request;
use App\Http\Response;
use App\Service\ProdutoService;

final class ProdutoController
{
    public function __construct(private readonly ProdutoService $service)
    {
    }

    /** @param array<string,string> $params */
    public function listar(Request $request, array $params): Response
    {
        $categoria = $request->query['categoria'] ?? null;

        if ($categoria !== null && !is_string($categoria)) {
            throw new ValidationException(['categoria' => 'Informe uma única categoria.']);
        }

        $categoria = ($categoria === null || trim($categoria) === '') ? null : trim($categoria);

        $produtos = $this->service->listar($categoria);

        return Response::json([
            'total' => count($produtos),
            'dados' => array_map(static fn (Produto $p): array => $p->toArray(), $produtos),
        ]);
    }

    /** @param array<string,string> $params */
    public function mostrar(Request $request, array $params): Response
    {
        $id = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($id === false) {
            throw new ValidationException(['id' => 'Identificador inválido.']);
        }

        return Response::json(['dados' => $this->service->obter($id)->toArray()]);
    }
}