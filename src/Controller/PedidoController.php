<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\NotFoundException;
use App\Http\Request;
use App\Http\Response;
use App\Service\PedidoService;

final class PedidoController
{
    public function __construct(private readonly PedidoService $service)
    {
    }

    /** @param array<string,string> $params */
    public function calcular(Request $request, array $params): Response
    {
        $resumo = $this->service->calcular($request->json());

        return Response::json(['dados' => $resumo->toArray()]);
    }

    /** @param array<string,string> $params */
    public function criar(Request $request, array $params): Response
    {
        $pedido = $this->service->criar($request->json());

        return Response::json(
            ['dados' => $pedido->toArray()],
            201,
            ['Location' => '/api/pedidos/' . $pedido->codigo]
        );
    }

    /** @param array<string,string> $params */
    public function mostrar(Request $request, array $params): Response
    {
        $codigo = $params['codigo'] ?? '';

        // Formato inválido responde igual a "não existe": não dá pistas a quem tenta adivinhar códigos.
        if (!preg_match('/^[a-f0-9]{32}$/', $codigo)) {
            throw new NotFoundException('Pedido não encontrado.');
        }

        return Response::json(['dados' => $this->service->obterPorCodigo($codigo)->toArray()]);
    }
}