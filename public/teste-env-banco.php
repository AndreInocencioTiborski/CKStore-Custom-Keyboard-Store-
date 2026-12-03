<?php

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use App\Config\Config;
use App\Database\Connection;

header('Content-Type: application/json; charset=utf-8');

// Script de diagnóstico temporário: só existe em ambiente local.
if (Config::get('APP_ENV') !== 'local') {
    http_response_code(404);
    echo json_encode(['erro' => 'Não encontrado']);
    exit;
}

$resultado = [
    'env' => [
        'app_env'        => Config::get('APP_ENV'),
        'debug'          => Config::isDebug(),
        'db_host'        => Config::get('DB_HOST'),
        'db_name'        => Config::get('DB_NAME'),
        'asaas_base_url' => Config::get('ASAAS_BASE_URL'),
        'asaas_api_key'  => 'carregada (' . strlen((string) Config::get('ASAAS_API_KEY')) . ' caracteres)',
    ],
];

try {
    $versao = Connection::get()->query('SELECT VERSION()')->fetchColumn();
    $resultado['banco'] = ['ok' => true, 'versao' => $versao];
} catch (Throwable $e) {
    http_response_code(500);
    $resultado['banco'] = ['ok' => false, 'erro' => $e->getMessage()];
}

echo json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);