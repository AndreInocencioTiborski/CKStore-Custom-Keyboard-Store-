<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use Throwable;

final class Transacao
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Executa $operacao dentro de uma transação.
     * Sucesso → COMMIT. Qualquer exceção → ROLLBACK e a exceção é relançada.
     */
    public function executar(callable $operacao): mixed
    {
        $this->pdo->beginTransaction();

        try {
            $resultado = $operacao();
            $this->pdo->commit();

            return $resultado;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }
}