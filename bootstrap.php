<?php

declare(strict_types=1);

use App\Config\Config;

// 1) Log configurado ANTES de qualquer coisa que possa falhar
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/storage/logs/php-error.log');

// 2) Autoload do Composer
$autoload = __DIR__ . '/vendor/autoload.php';

if (!is_file($autoload)) {
    http_response_code(500);
    exit("Dependências não instaladas (vendor/autoload.php não existe). Rode: composer install\n");
}

require $autoload;

// 3) Carrega e valida o .env
try {
    Config::load(__DIR__);
} catch (RuntimeException $e) {
    // As mensagens da Config citam só nomes de variáveis, nunca valores/segredos.
    error_log('[bootstrap] ' . $e->getMessage());
    http_response_code(500);
    exit('Erro de configuração: ' . $e->getMessage() . "\n");
}

// 4) Ajustes finais
date_default_timezone_set('America/Sao_Paulo');
ini_set('display_errors', Config::isDebug() ? '1' : '0');