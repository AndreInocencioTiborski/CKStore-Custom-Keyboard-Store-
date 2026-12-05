<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** O provedor de pagamento falhou ou não respondeu (HTTP 502). */
final class PagamentoIndisponivelException extends RuntimeException
{
}