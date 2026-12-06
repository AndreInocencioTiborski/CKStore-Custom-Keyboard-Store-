<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\PoliticaDeStatus;
use App\Domain\ValidationException;
use App\Repository\EventoPagamentoRepository;
use Throwable;

final class WebhookService
{
    public function __construct(
        private readonly EventoPagamentoRepository $eventos,
        private readonly ConciliacaoService $conciliacao,
    ) {
    }

    /**
     * @param array<string,mixed> $corpo JSON recebido do Asaas
     * @return array{duplicado:bool, estado:string}
     */
    public function receber(array $corpo): array
    {
        $idEvento = $corpo['id'] ?? null;
        $evento   = $corpo['event'] ?? null;

        if (
            !is_string($idEvento) || !preg_match('/^[\x21-\x7E]{1,150}$/', $idEvento)
            || !is_string($evento) || !preg_match('/^[A-Z_]{1,60}$/', $evento)
        ) {
            throw new ValidationException(['evento' => 'Informe "id" e "event" válidos.']);
        }

        $pagamento      = is_array($corpo['payment'] ?? null) ? $corpo['payment'] : [];
        $asaasPaymentId = $this->idSeguro($pagamento['id'] ?? null);

        // 1) Persiste ANTES de processar. A chave UNIQUE barra duplicatas.
        $registro = $this->eventos->registrar($idEvento, $evento, $asaasPaymentId, $this->filtrar($corpo, $pagamento));

        // Reentrega de um evento já tratado: confirma (200) sem reprocessar.
        if (!$registro['novo'] && in_array($registro['status'], ['PROCESSADO', 'IGNORADO'], true)) {
            return ['duplicado' => true, 'estado' => $registro['status']];
        }

        // 2) Processa. Se o evento ficou RECEBIDO/ERRO por falha anterior, esta é a nova tentativa.
        try {
            $resultado = $this->processar($evento, $asaasPaymentId, $pagamento);

            $this->eventos->marcar($registro['id'], $resultado['estado'], $resultado['detalhe'], $resultado['pagamento_id']);

            return ['duplicado' => false, 'estado' => $resultado['estado']];
        } catch (Throwable $e) {
            try {
                $this->eventos->marcar($registro['id'], 'ERRO', 'Falha ao processar; aguardando reentrega.', null);
            } catch (Throwable) {
                // banco indisponível: o evento continua RECEBIDO e será reprocessado na reentrega
            }

            error_log(sprintf('[webhook] falha ao processar %s: %s', $evento, $e::class));

            throw $e; // vira 500: o Asaas reenvia
        }
    }

    /**
     * @param array<string,mixed> $pagamento
     * @return array{estado:string, detalhe:?string, pagamento_id:?int}
     */
    private function processar(string $evento, ?string $asaasPaymentId, array $pagamento): array
    {
        if ($asaasPaymentId === null) {
            return ['estado' => 'IGNORADO', 'detalhe' => 'Evento sem cobrança associada.', 'pagamento_id' => null];
        }

        $status = PoliticaDeStatus::statusEfetivo(
            $evento,
            is_string($pagamento['status'] ?? null) ? $pagamento['status'] : null
        );

        if ($status === null) {
            return ['estado' => 'IGNORADO', 'detalhe' => 'Evento sem status tratado.', 'pagamento_id' => null];
        }

        $referencia = is_string($pagamento['externalReference'] ?? null) ? $pagamento['externalReference'] : null;

        return $this->conciliacao->aplicar($asaasPaymentId, $status, $referencia);
    }

    private function idSeguro(mixed $valor): ?string
    {
        return is_string($valor) && preg_match('/^[A-Za-z0-9_\-]{1,50}$/', $valor) ? $valor : null;
    }

    /**
     * Guarda só o que usamos. Nada de dados do cliente ou do cartão vai para o histórico.
     *
     * @param array<string,mixed> $corpo
     * @param array<string,mixed> $pagamento
     * @return array<string,mixed>
     */
    private function filtrar(array $corpo, array $pagamento): array
    {
        $permitidos = ['id', 'status', 'billingType', 'value', 'externalReference', 'dueDate', 'paymentDate', 'confirmedDate', 'deleted'];
        $limpo = [];

        foreach ($permitidos as $campo) {
            $valor = $pagamento[$campo] ?? null;

            if (is_string($valor)) {
                $limpo[$campo] = mb_substr($valor, 0, 100);
            } elseif (is_int($valor) || is_float($valor) || is_bool($valor)) {
                $limpo[$campo] = $valor;
            }
        }

        return [
            'id'          => $corpo['id'],
            'event'       => $corpo['event'],
            'dateCreated' => is_string($corpo['dateCreated'] ?? null) ? mb_substr($corpo['dateCreated'], 0, 30) : null,
            'payment'     => $limpo,
        ];
    }
}