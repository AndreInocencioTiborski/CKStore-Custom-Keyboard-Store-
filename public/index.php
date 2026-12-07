<?php

declare(strict_types=1);

use App\Config\Config;
use App\Database\BancoIndisponivelException;
use App\Domain\ConflitoException;
use App\Domain\NotFoundException;
use App\Domain\PagamentoIndisponivelException;
use App\Domain\ValidationException;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;

// Servidor embutido do PHP: se a URL aponta para um arquivo real em public/, entrega o arquivo.
if (PHP_SAPI === 'cli-server') {
    $caminho = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

    if ($caminho !== '/' && $caminho !== '/index.php' && is_file(__DIR__ . $caminho)) {
        return false;
    }
}

require __DIR__ . '/../bootstrap.php';

// A API responde só JSON: erros/avisos do PHP vão para o log, nunca para o corpo da resposta.
ini_set('display_errors', '0');

$request = Request::fromGlobals();
$router  = new Router();

require __DIR__ . '/../routes/api.php';

try {
    $response = $router->dispatch($request);
} catch (HttpException $e) {
    $erro = ['mensagem' => $e->getMessage()];
    if ($e->details !== []) {
        $erro['detalhes'] = $e->details;
    }
    $response = Response::json(['erro' => $erro], $e->status);
} catch (ValidationException $e) {
    $response = Response::json(
        ['erro' => ['mensagem' => $e->getMessage(), 'detalhes' => $e->errors]],
        422
    );
} catch (NotFoundException $e) {
    $response = Response::json(['erro' => ['mensagem' => $e->getMessage()]], 404);
} catch (ConflitoException $e) {
    $response = Response::json(['erro' => ['mensagem' => $e->getMessage()]], 409);
} catch (PagamentoIndisponivelException $e) {
    $response = Response::json(['erro' => ['mensagem' => $e->getMessage()]], 502);
} catch (BancoIndisponivelException $e) {
    $response = Response::json(
        ['erro' => ['mensagem' => 'Estamos com instabilidade no momento. Tente novamente em instantes.']],
        503,
        ['Retry-After' => '30']
    );
} catch (Throwable $e) {
    // Detalhes técnicos só no log; o cliente recebe uma mensagem genérica.
    error_log(sprintf('[api] %s: %s em %s:%d', $e::class, $e->getMessage(), $e->getFile(), $e->getLine()));

    $erro = ['mensagem' => 'Erro interno no servidor.'];
    if (Config::isDebug()) {
        $erro['debug'] = $e->getMessage();
    }
    $response = Response::json(['erro' => $erro], 500);
}

$response->send();