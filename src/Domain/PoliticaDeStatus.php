<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Regras de tradução entre os status do Asaas e os status do nosso pedido.
 * É o único lugar a ajustar se a regra de negócio mudar.
 */
final class PoliticaDeStatus
{
    /** Status do Asaas que tratamos, em ordem de "avanço". Eles nunca regridem. */
    private const RANK = [
        'PENDING'   => 0,
        'OVERDUE'   => 1,
        'CONFIRMED' => 2,
        'RECEIVED'  => 3,
        'REFUNDED'  => 5,
        'DELETED'   => 5, // pseudo-status: vem do evento PAYMENT_DELETED
    ];

    public static function reconhece(string $status): bool
    {
        return array_key_exists($status, self::RANK);
    }

    public static function rank(string $status): int
    {
        return self::RANK[$status] ?? 0;
    }

    /** O evento PAYMENT_DELETED vira o pseudo-status DELETED; nos demais vale o status do payload. */
    public static function statusEfetivo(string $evento, ?string $statusDoPayload): ?string
    {
        return $evento === 'PAYMENT_DELETED' ? 'DELETED' : $statusDoPayload;
    }

    /** Status do pedido que o status do Asaas determina; null = não muda o pedido. */
    public static function statusDoPedido(FormaPagamento $forma, string $status): ?string
    {
        return match (true) {
            $status === 'RECEIVED'                                       => 'PAGO',
            $status === 'CONFIRMED' && $forma === FormaPagamento::CREDIT_CARD => 'PAGO',
            $status === 'REFUNDED'                                       => 'ESTORNADO',
            $status === 'OVERDUE'                                        => 'EXPIRADO',
            $status === 'DELETED'                                        => 'CANCELADO',
            default                                                      => null,
        };
    }
}