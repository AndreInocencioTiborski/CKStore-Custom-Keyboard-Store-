<?php

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use App\Config\Config;

header('Content-Type: application/json; charset=utf-8');

if (Config::get('APP_ENV') !== 'local') {
    http_response_code(404);
    echo json_encode(['erro' => 'Não encontrado']);
    exit;
}

$ch = curl_init(Config::get('ASAAS_BASE_URL') . '/customers?limit=1');

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT        => Config::getInt('ASAAS_TIMEOUT', 15),
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'Accept: application/json',
        'User-Agent: ' . Config::get('ASAAS_USER_AGENT', 'LojaTeclados/1.0 (PHP; sandbox)'),
        'access_token: ' . Config::get('ASAAS_API_KEY'),
    ],
]);

$body = curl_exec($ch);

if ($body === false) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'erro_curl' => curl_error($ch)], JSON_UNESCAPED_UNICODE);
    exit;
}

$status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
$json   = json_decode($body, true);

echo json_encode([
    'ok'           => $status === 200,
    'http_status'  => $status,
    // Se der certo, mostra só metadados; se der erro, mostra os erros devolvidos pelo Asaas.
    'totalCount'   => $json['totalCount'] ?? null,
    'erros_asaas'  => $json['errors'] ?? null,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);