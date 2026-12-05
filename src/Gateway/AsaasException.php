<?php

declare(strict_types=1);

namespace App\Gateway;

use RuntimeException;

final class AsaasException extends RuntimeException
{
    /**
     * @param list<array{code:string, description:string}> $erros erros devolvidos pelo Asaas
     * @param bool $desfechoIncerto true = a cobrança PODE ter sido criada mesmo com a falha (ex.: timeout)
     */
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly array $erros = [],
        public readonly bool $desfechoIncerto = false,
    ) {
        parent::__construct($message);
    }

    public function ehErroDeValidacao(): bool
    {
        return $this->httpStatus === 400;
    }
}