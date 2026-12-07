<?php

declare(strict_types=1);

namespace App\Gateway;

use App\Domain\CobrancaGerada;
use App\Domain\FormaPagamento;
use App\Domain\InstrucoesPagamento;
use App\Domain\Money;
use App\Domain\Pagador;
use App\Gateway\Instrucoes\BoletoInstrucoes;
use App\Gateway\Instrucoes\CartaoInstrucoes;
use App\Gateway\Instrucoes\InstrucoesStrategy;
use App\Gateway\Instrucoes\PixInstrucoes;
use DateTimeImmutable;

final class AsaasGateway implements PaymentGateway
{
    public function __construct(private readonly AsaasClient $client)
    {
    }

    public function obterOuCriarCliente(Pagador $pagador): string
    {
        // O Asaas permite clientes duplicados: consultamos antes de criar.
        $busca     = $this->client->get('/customers', ['cpfCnpj' => $pagador->cpfCnpj, 'limit' => 1]);
        $existente = $busca['data'][0]['id'] ?? null;

        if (is_string($existente) && $existente !== '') {
            return $existente;
        }

        $corpo = [
            'name'                 => $pagador->nome,
            'cpfCnpj'              => $pagador->cpfCnpj,
            'email'                => $pagador->email,
            'notificationDisabled' => true, // quem notifica o comprador é a nossa loja
        ];

        if ($pagador->telefone !== null) {
            // 11 dígitos = celular; 10 dígitos = fixo
            $corpo[strlen($pagador->telefone) === 11 ? 'mobilePhone' : 'phone'] = $pagador->telefone;
        }

        $resposta = $this->client->post('/customers', $corpo);
        $id       = $resposta['id'] ?? null;

        if (!is_string($id) || $id === '') {
            throw new AsaasException('Resposta inesperada ao criar o cliente no provedor de pagamento.', null, [], true);
        }

        return $id;
    }

    public function criarCobranca(
        string $clienteId,
        FormaPagamento $forma,
        Money $valor,
        DateTimeImmutable $vencimento,
        string $referenciaExterna,
        string $descricao,
    ): CobrancaGerada {
        $resposta = $this->client->post('/payments', [
            'customer'          => $clienteId,
            'billingType'       => $forma->value,
            'value'             => $valor->emReais(),
            'dueDate'           => $vencimento->format('Y-m-d'),
            'description'       => mb_substr($descricao, 0, 200),
            'externalReference' => $referenciaExterna,
        ]);

        $id = $resposta['id'] ?? null;

        if (!is_string($id) || $id === '') {
            throw new AsaasException('Resposta inesperada ao criar a cobrança.', null, [], true);
        }

        // Confere, em centavos, se o valor registrado pelo Asaas é o que enviamos.
        $valorConfirmado = Money::deReais($resposta['value'] ?? 0);

        if ($valorConfirmado->centavos() !== $valor->centavos()) {
            error_log(sprintf('[asaas] valor divergente na cobrança %s: enviado=%d confirmado=%d', $id, $valor->centavos(), $valorConfirmado->centavos()));

            throw new AsaasException('O valor da cobrança confirmado pelo provedor diverge do esperado.', null, [], true);
        }

        return new CobrancaGerada(
            $id,
            $forma,
            (string) ($resposta['status'] ?? 'PENDING'),
            $valor,
            is_string($resposta['dueDate'] ?? null) ? $resposta['dueDate'] : $vencimento->format('Y-m-d'),
            is_string($resposta['invoiceUrl'] ?? null) ? $resposta['invoiceUrl'] : null,
            is_string($resposta['bankSlipUrl'] ?? null) ? $resposta['bankSlipUrl'] : null,
        );
    }

    public function obterInstrucoes(string $paymentId, FormaPagamento $forma): InstrucoesPagamento
    {
        return $this->estrategia($forma)->obter($this->client, $paymentId);
    }

        public function consultarStatus(string $paymentId): string
    {
        $resposta = $this->client->get('/payments/' . rawurlencode($paymentId));

        if (($resposta['deleted'] ?? false) === true) {
            return 'DELETED';
        }

        $status = $resposta['status'] ?? null;

        if (!is_string($status) || !preg_match('/^[A-Z_]{1,40}$/', $status)) {
            throw new AsaasException('Resposta inesperada ao consultar a cobrança.');
        }

        return $status;
    }

    private function estrategia(FormaPagamento $forma): InstrucoesStrategy
    {
        return match ($forma) {
            FormaPagamento::PIX         => new PixInstrucoes(),
            FormaPagamento::BOLETO      => new BoletoInstrucoes(),
            FormaPagamento::CREDIT_CARD => new CartaoInstrucoes(),
        };
    }
}