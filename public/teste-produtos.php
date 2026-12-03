<?php

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use App\Config\Config;
use App\Database\Connection;

header('Content-Type: application/json; charset=utf-8');

if (Config::get('APP_ENV') !== 'local') {
    http_response_code(404);
    echo json_encode(['erro' => 'Não encontrado']);
    exit;
}

// Centavos (int) -> "R$ 1.234,56" sem passar por float
function brl(int $centavos): string
{
    return 'R$ ' . number_format(intdiv($centavos, 100), 0, ',', '.')
        . ',' . str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
}

try {
    $pdo = Connection::get();

    $tabelas = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

    $porCategoria = $pdo->query(
        'SELECT categoria, COUNT(*) AS total FROM produtos GROUP BY categoria ORDER BY categoria'
    )->fetchAll();

    $produtos = array_map(static function (array $p): array {
        $p['preco'] = brl((int) $p['preco_centavos']);
        return $p;
    }, $pdo->query(
        'SELECT sku, nome, categoria, preco_centavos, estoque, ativo FROM produtos ORDER BY id'
    )->fetchAll());

    echo json_encode([
        'tabelas'       => $tabelas,
        'por_categoria' => $porCategoria,
        'produtos'      => $produtos,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['erro' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}