<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\CobrancaGerada;
use App\Domain\FormaPagamento;
use App\Domain\InstrucoesPagamento;
use App\Domain\Money;
use App\Domain\Pagamento;
use PDO;

final class PagamentoRepository
{
    private const COLUNAS = 'id, pedido_id, asaas_payment_id, forma_pagamento, status, valor_centavos,
        vencimento, fatura_url, boleto_url, boleto_linha_digitavel, pix_payload, pix_qrcode_base64, pix_expira_em';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function inserir(int $pedidoId, CobrancaGerada $cobranca): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO pagamentos
                (pedido_id, asaas_payment_id, forma_pagamento, status, valor_centavos, vencimento, fatura_url, boleto_url)
             VALUES
                (:pedido, :asaas, :forma, :status, :valor, :vencimento, :fatura, :boleto)'
        );

        $stmt->execute([
            'pedido'     => $pedidoId,
            'asaas'      => $cobranca->id,
            'forma'      => $cobranca->forma->value,
            'status'     => $cobranca->status,
            'valor'      => $cobranca->valor->centavos(),
            'vencimento' => $cobranca->vencimento,
            'fatura'     => $cobranca->faturaUrl,
            'boleto'     => $cobranca->boletoUrl,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function atualizarInstrucoes(int $id, InstrucoesPagamento $instrucoes): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE pagamentos
                SET pix_payload = :payload,
                    pix_qrcode_base64 = :qrcode,
                    pix_expira_em = :expira,
                    boleto_linha_digitavel = :linha
              WHERE id = :id'
        );

        $stmt->execute([
            'payload' => $instrucoes->pixPayload,
            'qrcode'  => $instrucoes->pixQrCodeBase64,
            'expira'  => self::dataHora($instrucoes->pixExpiraEm),
            'linha'   => $instrucoes->linhaDigitavel,
            'id'      => $id,
        ]);
    }

    public function buscarPorId(int $id): ?Pagamento
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUNAS . ' FROM pagamentos WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $this->primeiro($stmt->fetch());
    }

    /** Cobrança em andamento (aguardando ou já confirmada, ainda não recebida) do pedido, se houver. */
    public function buscarPendenteDoPedido(int $pedidoId): ?Pagamento
    {
        $stmt = $this->pdo->prepare(
            "SELECT " . self::COLUNAS . " FROM pagamentos
              WHERE pedido_id = :pedido AND status IN ('PENDING', 'CONFIRMED')
              ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute(['pedido' => $pedidoId]);

        return $this->primeiro($stmt->fetch());
    }

    public function buscarUltimoDoPedido(int $pedidoId): ?Pagamento
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUNAS . ' FROM pagamentos WHERE pedido_id = :pedido ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute(['pedido' => $pedidoId]);

        return $this->primeiro($stmt->fetch());
    }

    /** @param array<string,mixed>|false $linha */
    private function primeiro(array|false $linha): ?Pagamento
    {
        return $linha === false ? null : $this->hidratar($linha);
    }

    /** @param array<string,mixed> $l */
    private function hidratar(array $l): Pagamento
    {
        return new Pagamento(
            (int) $l['id'],
            (int) $l['pedido_id'],
            (string) $l['asaas_payment_id'],
            FormaPagamento::from((string) $l['forma_pagamento']),
            (string) $l['status'],
            Money::deCentavos((int) $l['valor_centavos']),
            self::texto($l['vencimento']),
            self::texto($l['fatura_url']),
            self::texto($l['boleto_url']),
            new InstrucoesPagamento(
                pixPayload: self::texto($l['pix_payload']),
                pixQrCodeBase64: self::texto($l['pix_qrcode_base64']),
                pixExpiraEm: self::texto($l['pix_expira_em']),
                linhaDigitavel: self::texto($l['boleto_linha_digitavel']),
            ),
        );
    }

    private static function texto(mixed $valor): ?string
    {
        return $valor === null ? null : (string) $valor;
    }

    /** Normaliza a data/hora do provedor para o formato do DATETIME; data inválida vira NULL. */
    private static function dataHora(?string $valor): ?string
    {
        if ($valor === null || trim($valor) === '') {
            return null;
        }

        try {
            return (new \DateTimeImmutable($valor))->format('Y-m-d H:i:s');
        } catch (\Exception) {
            return null;
        }
    }

        public function buscarPorAsaasId(string $asaasPaymentId, bool $bloquear = false): ?Pagamento
    {
        $sql = 'SELECT ' . self::COLUNAS . ' FROM pagamentos WHERE asaas_payment_id = :id'
            . ($bloquear ? ' FOR UPDATE' : '');

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $asaasPaymentId]);

        return $this->primeiro($stmt->fetch());
    }

    public function atualizarStatus(int $id, string $status, bool $pago): void
    {
        $sql = 'UPDATE pagamentos SET status = :status'
            . ($pago ? ', pago_em = COALESCE(pago_em, NOW())' : '')
            . ' WHERE id = :id';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['status' => $status, 'id' => $id]);
    }

        /**
     * Tenta "reservar" o direito de consultar o provedor. Retorna true para UMA só requisição
     * por intervalo; as demais recebem false e usam o último estado conhecido.
     */
    public function reservarConsulta(int $id, int $intervaloSegundos): bool
    {
        $sql = sprintf(
            'UPDATE pagamentos SET ultima_consulta_em = NOW()
              WHERE id = :id AND (ultima_consulta_em IS NULL OR ultima_consulta_em < (NOW() - INTERVAL %d SECOND))',
            $intervaloSegundos // inteiro tipado: sem risco de injeção
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);

        return $stmt->rowCount() === 1;
    }
}