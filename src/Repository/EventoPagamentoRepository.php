<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;
use PDOException;

final class EventoPagamentoRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Registra o evento. A chave UNIQUE (chave_idempotencia) impede duplicar o mesmo evento.
     *
     * @param array<string,mixed> $payloadFiltrado
     * @return array{id:int, novo:bool, status:string}
     */
    public function registrar(
        string $chave,
        string $tipo,
        ?string $asaasPaymentId,
        array $payloadFiltrado,
        string $origem = 'WEBHOOK',
    ): array {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO eventos_pagamento
                    (asaas_payment_id, tipo_evento, chave_idempotencia, origem, payload_json, status_processamento)
                 VALUES
                    (:pagamento, :tipo, :chave, :origem, :payload, :status)'
            );

            $stmt->execute([
                'pagamento' => $asaasPaymentId,
                'tipo'      => $tipo,
                'chave'     => $chave,
                'origem'    => $origem,
                'payload'   => json_encode($payloadFiltrado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'status'    => 'RECEBIDO',
            ]);

            return ['id' => (int) $this->pdo->lastInsertId(), 'novo' => true, 'status' => 'RECEBIDO'];
        } catch (PDOException $e) {
            // 1062 = chave duplicada: este evento já foi recebido antes.
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw $e;
            }

            $stmt = $this->pdo->prepare(
                'SELECT id, status_processamento FROM eventos_pagamento WHERE chave_idempotencia = :chave'
            );
            $stmt->execute(['chave' => $chave]);
            $existente = $stmt->fetch();

            if ($existente === false) {
                throw $e;
            }

            return [
                'id'     => (int) $existente['id'],
                'novo'   => false,
                'status' => (string) $existente['status_processamento'],
            ];
        }
    }

    /** O campo "erro" guarda também observações de eventos ignorados (é um texto curto de detalhe). */
    public function marcar(int $id, string $estado, ?string $detalhe, ?int $pagamentoId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE eventos_pagamento
                SET status_processamento = :estado,
                    erro = :detalhe,
                    pagamento_id = COALESCE(:pagamento, pagamento_id),
                    processado_em = NOW()
              WHERE id = :id'
        );

        $stmt->execute([
            'estado'    => $estado,
            'detalhe'   => $detalhe === null ? null : mb_substr($detalhe, 0, 255),
            'pagamento' => $pagamentoId,
            'id'        => $id,
        ]);
    }
}