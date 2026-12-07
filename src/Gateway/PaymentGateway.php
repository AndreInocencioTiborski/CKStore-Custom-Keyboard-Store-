<?php

declare(strict_types=1);

namespace App\Gateway;

use App\Domain\CobrancaGerada;
use App\Domain\FormaPagamento;
use App\Domain\InstrucoesPagamento;
use App\Domain\Money;
use App\Domain\Pagador;
use DateTimeImmutable;

interface PaymentGateway
{
    /** Reaproveita o cliente existente (por CPF/CNPJ) ou cria um novo. Retorna o ID do cliente no provedor. */
    public function obterOuCriarCliente(Pagador $pagador): string;

    public function criarCobranca(
        string $clienteId,
        FormaPagamento $forma,
        Money $valor,
        DateTimeImmutable $vencimento,
        string $referenciaExterna,
        string $descricao,
    ): CobrancaGerada;

    public function obterInstrucoes(string $paymentId, FormaPagamento $forma): InstrucoesPagamento;

        /** Status atual da cobrança no provedor (ex.: PENDING, RECEIVED). Cobrança removida retorna DELETED. */
    public function consultarStatus(string $paymentId): string;
}