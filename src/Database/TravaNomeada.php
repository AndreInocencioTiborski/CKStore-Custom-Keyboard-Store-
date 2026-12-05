<?php

declare(strict_types=1);

namespace App\Database;

use App\Domain\ConflitoException;
use PDO;

final class TravaNomeada
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Executa $operacao com exclusão mútua pelo nome informado (GET_LOCK do MySQL/MariaDB).
     * Se outra requisição segurar a trava por mais de $esperaSegundos, desiste com 409.
     */
    public function executar(string $nome, int $esperaSegundos, callable $operacao): mixed
    {
        $stmt = $this->pdo->prepare('SELECT GET_LOCK(:nome, :espera)');
        $stmt->execute(['nome' => $nome, 'espera' => $esperaSegundos]);

        if ((int) $stmt->fetchColumn() !== 1) {
            throw new ConflitoException(
                'Já existe uma operação de pagamento em andamento para este pedido. Tente novamente em instantes.'
            );
        }

        try {
            return $operacao();
        } finally {
            $this->pdo->prepare('SELECT RELEASE_LOCK(:nome)')->execute(['nome' => $nome]);
        }
    }
}