<?php

declare(strict_types=1);

namespace App\Service;

use App\Database\Transacao;
use App\Domain\PoliticaDeStatus;
use App\Repository\PagamentoRepository;
use App\Repository\PedidoRepository;
use App\Repository\ProdutoRepository;
use RuntimeException;

final class ConciliacaoService
{
    public function __construct(
        private readonly PedidoRepository $pedidos,
        private readonly PagamentoRepository $pagamentos,
        private readonly ProdutoRepository $produtos,
        private readonly Transacao $transacao,
    ) {
    }

    /**
     * Aplica um status do Asaas a um pagamento. Seguro para repetir: reaplicar o mesmo status não muda nada.
     *
     * @return array{estado:string, detalhe:?string, pagamento_id:?int} estado: PROCESSADO | IGNORADO | ERRO
     */
    public function aplicar(string $asaasPaymentId, string $status, ?string $referenciaExterna = null): array
    {
        if (!PoliticaDeStatus::reconhece($status)) {
            return $this->resultado('IGNORADO', 'Status não tratado.', null);
        }

        return $this->transacao->executar(
            fn (): array => $this->aplicarNaTransacao($asaasPaymentId, $status, $referenciaExterna)
        );
    }

    /** @return array{estado:string, detalhe:?string, pagamento_id:?int} */
    private function aplicarNaTransacao(string $asaasPaymentId, string $status, ?string $referenciaExterna): array
    {
        // Ordem fixa das travas: pagamento -> pedido -> produtos.
        $pagamento = $this->pagamentos->buscarPorAsaasId($asaasPaymentId, true);

        if ($pagamento === null) {
            return $this->resultado('IGNORADO', 'Cobrança desconhecida.', null);
        }

        $pedido = $this->pedidos->buscarParaAtualizar($pagamento->pedidoId);

        if ($pedido === null) {
            throw new RuntimeException('Pedido do pagamento não encontrado.');
        }

        if ($referenciaExterna !== null && !hash_equals($pedido['codigo'], $referenciaExterna)) {
            error_log(sprintf('[conciliacao] externalReference diverge no pagamento #%d', $pagamento->id));

            return $this->resultado('ERRO', 'externalReference não confere com o pedido.', $pagamento->id);
        }

        $rankNovo  = PoliticaDeStatus::rank($status);
        $rankAtual = PoliticaDeStatus::rank($pagamento->status);

        // Evento atrasado ou reentregue: o pagamento já está num estágio mais avançado.
        if ($rankNovo < $rankAtual) {
            return $this->resultado('IGNORADO', 'Evento fora de ordem: o status já está mais avançado.', $pagamento->id);
        }

        $novoStatusPedido = PoliticaDeStatus::statusDoPedido($pagamento->forma, $status);
        $mudou = false;

        if ($rankNovo > $rankAtual) {
            $this->pagamentos->atualizarStatus($pagamento->id, $status, $novoStatusPedido === 'PAGO');
            $mudou = true;
        }

        $atual = $pedido['status'];

        switch ($novoStatusPedido) {
            case 'PAGO':
                if ($atual === 'PENDENTE') {
                    $mudou = $this->pedidos->alterarStatus($pedido['id'], 'PENDENTE', 'PAGO') || $mudou;
                } elseif ($atual === 'CANCELADO' || $atual === 'EXPIRADO') {
                    error_log(sprintf('[conciliacao] pagamento #%d recebido para pedido %s', $pagamento->id, $atual));

                    return $this->resultado(
                        'ERRO',
                        "Pagamento recebido para pedido {$atual}: requer conciliação manual.",
                        $pagamento->id
                    );
                }
                break;

            case 'ESTORNADO':
                if ($atual === 'PAGO') {
                    $mudou = $this->pedidos->alterarStatus($pedido['id'], 'PAGO', 'ESTORNADO') || $mudou;
                } elseif ($atual === 'PENDENTE') {
                    return $this->resultado(
                        'ERRO',
                        'Estorno recebido para pedido ainda pendente: requer conciliação manual.',
                        $pagamento->id
                    );
                }
                break;

            case 'EXPIRADO':
            case 'CANCELADO':
                // Só o PRIMEIRO evento que consegue a mudança devolve o estoque (exatamente uma vez).
                if ($atual === 'PENDENTE' && $this->pedidos->alterarStatus($pedido['id'], 'PENDENTE', $novoStatusPedido)) {
                    $this->devolverEstoque($pedido['id']);
                    $mudou = true;
                }
                break;
        }

        return $this->resultado($mudou ? 'PROCESSADO' : 'IGNORADO', null, $pagamento->id);
    }

    private function devolverEstoque(int $pedidoId): void
    {
        foreach ($this->pedidos->itensDoPedido($pedidoId) as $item) {
            $this->produtos->devolverEstoque($item['produto_id'], $item['quantidade']);
        }
    }

    /** @return array{estado:string, detalhe:?string, pagamento_id:?int} */
    private function resultado(string $estado, ?string $detalhe, ?int $pagamentoId): array
    {
        return ['estado' => $estado, 'detalhe' => $detalhe, 'pagamento_id' => $pagamentoId];
    }
}