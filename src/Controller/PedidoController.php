<?php

declare(strict_types=1);

namespace App\Controller;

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
}