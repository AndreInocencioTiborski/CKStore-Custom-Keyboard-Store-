<?php

declare(strict_types=1);

use App\Config\Config;
use App\Controller\PagamentoController;
use App\Controller\PedidoController;
use App\Controller\ProdutoController;
use App\Database\Connection;
use App\Database\Transacao;
use App\Database\TravaNomeada;
use App\Gateway\AsaasClient;
use App\Gateway\AsaasGateway;
use App\Http\Request;
use App\Http\Response;
use App\Repository\PagamentoRepository;
use App\Repository\PedidoRepository;
use App\Repository\ProdutoRepository;
use App\Service\PagamentoService;
use App\Service\PedidoService;
use App\Service\ProdutoService;

/** @var \App\Http\Router $router (vem do public/index.php) */

// --- Montagem das dependências (só instancia quando a rota é chamada) ---
$produtoController = static fn (): ProdutoController => new ProdutoController(
    new ProdutoService(
        new ProdutoRepository(Connection::get())
    )
);

$pedidoController = static function (): PedidoController {
    $pdo = Connection::get();

    return new PedidoController(
        new PedidoService(
            new ProdutoRepository($pdo),
            new PedidoRepository($pdo),
            new Transacao($pdo)
        )
    );
};

$pagamentoController = static function (): PagamentoController {
    $pdo = Connection::get();

    return new PagamentoController(
        new PagamentoService(
            new PedidoRepository($pdo),
            new PagamentoRepository($pdo),
            new AsaasGateway(AsaasClient::fromConfig()),
            new TravaNomeada($pdo)
        )
    );
};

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

$router->post('/api/pedidos', static fn (Request $req, array $params): Response
    => $pedidoController()->criar($req, $params));

$router->get('/api/pedidos/{codigo}', static fn (Request $req, array $params): Response
    => $pedidoController()->mostrar($req, $params));

$router->post('/api/pedidos/{codigo}/pagamento', static fn (Request $req, array $params): Response
    => $pagamentoController()->criar($req, $params));

$router->get('/api/pedidos/{codigo}/pagamento', static fn (Request $req, array $params): Response
    => $pagamentoController()->mostrar($req, $params));


// Página inicial: leva para a vitrine
$router->get('/', static fn (Request $req, array $params): Response => Response::redirect('/loja.html'));