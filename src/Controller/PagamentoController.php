<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\NotFoundException;
use App\Http\Request;
use App\Http\Response;
use App\Service\PagamentoService;

final class PagamentoController
{
    public function __construct(private readonly PagamentoService $service)
    {
    }

    /** @param array<string,string> $params */
    public function criar(Request $request, array $params): Response
    {
        $codigo = $this->codigo($params);
        $corpo  = $request->json();

        $resultado = $this->service->iniciar($codigo, $corpo['forma_pagamento'] ?? null);

        return Response::json(
            ['dados' => $resultado['pagamento']->toArray()],
            $resultado['criado'] ? 201 : 200,
            $resultado['criado'] ? ['Location' => '/api/pedidos/' . $codigo . '/pagamento'] : []
        );
    }

    /** @param array<string,string> $params */
    public function mostrar(Request $request, array $params): Response
    {
        return Response::json(['dados' => $this->service->obterAtual($this->codigo($params))->toArray()]);
    }

    /** @param array<string,string> $params */
    private function codigo(array $params): string
    {
        $codigo = $params['codigo'] ?? '';

        if (!preg_match('/^[a-f0-9]{32}$/', $codigo)) {
            throw new NotFoundException('Pedido não encontrado.');
        }

        return $codigo;
    }
}