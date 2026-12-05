<?php

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use App\Config\Config;
use App\Domain\FormaPagamento;
use App\Domain\Money;
use App\Domain\Pagador;
use App\Gateway\AsaasClient;
use App\Gateway\AsaasException;
use App\Gateway\AsaasGateway;

header('Content-Type: application/json; charset=utf-8');

if (Config::get('APP_ENV') !== 'local') {
    http_response_code(404);
    echo json_encode(['erro' => 'Não encontrado']);
    exit;
}

$forma = FormaPagamento::tentarDe($_GET['forma'] ?? 'PIX') ?? FormaPagamento::PIX;

try {
    $gateway = new AsaasGateway(AsaasClient::fromConfig());

    $pagador   = new Pagador('Cliente Teste CKStore', 'cliente.teste@example.com', '52998224725', '41999990000');
    $clienteId = $gateway->obterOuCriarCliente($pagador);

    $dias       = $forma === FormaPagamento::BOLETO ? 3 : 1;
    $vencimento = (new DateTimeImmutable('today'))->modify("+{$dias} days");

    $cobranca = $gateway->criarCobranca(
        $clienteId,
        $forma,
        Money::deCentavos(1990),
        $vencimento,
        'TESTE-' . date('YmdHis'),
        'Teste de integracao CKStore'
    );

    $instrucoes = $gateway->obterInstrucoes($cobranca->id, $forma);

    $resumo = static fn (?string $v): ?string => $v === null ? null : '(' . strlen($v) . ' caracteres)';

    echo json_encode([
        'ok'         => true,
        'cliente_id' => $clienteId,
        'cobranca'   => [
            'id'         => $cobranca->id,
            'forma'      => $cobranca->forma->value,
            'status'     => $cobranca->status,
            'valor'      => $cobranca->valor->formatar(),
            'vencimento' => $cobranca->vencimento,
            'fatura_url' => $cobranca->faturaUrl,
            'boleto_url' => $cobranca->boletoUrl,
        ],
        'instrucoes' => [
            'pix_payload'       => $instrucoes->pixPayload,
            'pix_qrcode_base64' => $resumo($instrucoes->pixQrCodeBase64),
            'pix_expira_em'     => $instrucoes->pixExpiraEm,
            'linha_digitavel'   => $instrucoes->linhaDigitavel,
            'codigo_barras'     => $instrucoes->codigoBarras,
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (AsaasException $e) {
    http_response_code(502);
    echo json_encode([
        'ok'               => false,
        'mensagem'         => $e->getMessage(),
        'http_status'      => $e->httpStatus,
        'erros_asaas'      => $e->erros,
        'desfecho_incerto' => $e->desfechoIncerto,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}