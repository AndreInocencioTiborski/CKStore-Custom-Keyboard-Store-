<?php

declare(strict_types=1);

namespace App\Domain;

final class Pagamento
{
    public function __construct(
        public readonly int $id,
        public readonly int $pedidoId,
        public readonly string $asaasPaymentId,
        public readonly FormaPagamento $forma,
        public readonly string $status,
        public readonly Money $valor,
        public readonly ?string $vencimento,
        public readonly ?string $faturaUrl,
        public readonly ?string $boletoUrl,
        public readonly InstrucoesPagamento $instrucoes,
    ) {
    }

    /** As instruções específicas da forma já foram obtidas? */
    public function instrucoesCompletas(): bool
    {
        return match ($this->forma) {
            FormaPagamento::PIX         => $this->instrucoes->pixPayload !== null,
            FormaPagamento::BOLETO      => $this->instrucoes->linhaDigitavel !== null,
            FormaPagamento::CREDIT_CARD => true,
        };
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        $dados = [
            'forma_pagamento' => $this->forma->value,
            'status'          => $this->status,
            'valor'           => $this->valor->toArray(),
            'vencimento'      => $this->vencimento,
            'fatura_url'      => $this->faturaUrl,
        ];

        return $dados + match ($this->forma) {
            FormaPagamento::PIX => ['pix' => [
                'copia_e_cola'  => $this->instrucoes->pixPayload,
                'qrcode_base64' => $this->instrucoes->pixQrCodeBase64,
                'expira_em'     => $this->instrucoes->pixExpiraEm,
            ]],
            FormaPagamento::BOLETO => ['boleto' => [
                'url'             => $this->boletoUrl,
                'linha_digitavel' => $this->instrucoes->linhaDigitavel,
            ]],
            FormaPagamento::CREDIT_CARD => ['cartao' => [
                'instrucao' => 'Finalize o pagamento na página segura indicada em fatura_url. '
                    . 'Os dados do cartão não passam por esta loja.',
            ]],
        };
    }
}