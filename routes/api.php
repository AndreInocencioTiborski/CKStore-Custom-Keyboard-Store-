<?php

declare(strict_types=1);

use App\Config\Config;
use App\Controller\PagamentoController;
use App\Controller\PedidoController;
use App\Controller\ProdutoController;
use App\Controller\WebhookController;
use App\Database\Connection;
use App\Database\Transacao;
use App\Database\TravaNomeada;
use App\Gateway\AsaasClient;
use App\Gateway\AsaasGateway;
use App\Http\Request;
use App\Http\Response;
use App\Repository\EventoPagamentoRepository;
use App\Repository\PagamentoRepository;
use App\Repository\PedidoRepository;
use App\Repository\ProdutoRepository;
use App\Service\ConciliacaoService;
use App\Service\PagamentoService;
use App\Service\PedidoService;
use App\Service\ProdutoService;
use App\Service\WebhookService;
use App\Service\SincronizacaoService;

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
    $pdo        = Connection::get();
    $pedidos    = new PedidoRepository($pdo);
    $pagamentos = new PagamentoRepository($pdo);
    $gateway    = new AsaasGateway(AsaasClient::fromConfig());

    return new PagamentoController(
        new PagamentoService(
            $pedidos,
            $pagamentos,
            $gateway,
            new TravaNomeada($pdo),
            new SincronizacaoService(
                $pagamentos,
                $gateway,
                new EventoPagamentoRepository($pdo),
                new ConciliacaoService($pedidos, $pagamentos, new ProdutoRepository($pdo), new Transacao($pdo))
            )
        )
    );
};

$webhookController = static fn (): WebhookController => new WebhookController(
    static function (): WebhookService {
        $pdo = Connection::get();

        return new WebhookService(
            new EventoPagamentoRepository($pdo),
            new ConciliacaoService(
                new PedidoRepository($pdo),
                new PagamentoRepository($pdo),
                new ProdutoRepository($pdo),
                new Transacao($pdo)
            )
        );
    },
    (string) Config::get('ASAAS_WEBHOOK_TOKEN', '')
);

// --- Rotas ---
$router->get('/', static fn (Request $req, array $params): Response => Response::redirect('/loja.html'));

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

$router->post('/api/webhooks/asaas', static fn (Request $req, array $params): Response
    => $webhookController()->asaas($req, $params));