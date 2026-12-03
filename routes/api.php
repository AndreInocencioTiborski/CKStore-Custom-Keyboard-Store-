<?php

declare(strict_types=1);

use App\Config\Config;
use App\Controller\PedidoController;
use App\Controller\ProdutoController;
use App\Database\Connection;
use App\Http\Request;
use App\Http\Response;
use App\Repository\ProdutoRepository;
use App\Service\PedidoService;
use App\Service\ProdutoService;

/** @var \App\Http\Router $router (vem do public/index.php) */

// --- Montagem das dependências (só instancia quando a rota é chamada) ---
$produtoController = static fn (): ProdutoController => new ProdutoController(
    new ProdutoService(
        new ProdutoRepository(Connection::get())
    )
);

$pedidoController = static fn (): PedidoController => new PedidoController(
    new PedidoService(
        new ProdutoRepository(Connection::get())
    )
);

// --- Rotas ---
$router->get('/api/health', static fn (Request $req, array $params): Response => Response::json([
    'status'   => 'ok',
    'ambiente' => Config::get('APP_ENV'),
    'hora'     => date('c'),
]));

$router->get('/api/produtos', static fn (Request $req, array $params): Response
    => $produtoController()->listar($req, $params));

$router->get('/api/produtos/{id}', static fn (Request $req, array $params): Response
    => $produtoController()->mostrar($req, $params));

$router->post('/api/pedidos/calcular', static fn (Request $req, array $params): Response
    => $pedidoController()->calcular($req, $params));