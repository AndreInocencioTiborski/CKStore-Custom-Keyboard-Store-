<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** Estado atual do recurso não permite a operação (HTTP 409). */
final class ConflitoException extends RuntimeException
{
}