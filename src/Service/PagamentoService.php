<?php

declare(strict_types=1);

namespace App\Service;

use App\Database\TravaNomeada;
use App\Domain\ConflitoException;
use App\Domain\FormaPagamento;
use App\Domain\NotFoundException;
use App\Domain\Pagamento;
use App\Domain\PagamentoIndisponivelException;
use App\Domain\PedidoCobravel;
use App\Domain\ValidationException;
use App\Gateway\AsaasException;
use App\Gateway\PaymentGateway;
use App\Repository\PagamentoRepository;
use App\Repository\PedidoRepository;
use DateTimeImmutable;
use RuntimeException;
use Throwable;

final class PagamentoService
{
    /** Dias entre a criação da cobrança e o vencimento. */
    private const DIAS_VENCIMENTO = ['PIX' => 1, 'BOLETO' => 3, 'CREDIT_CARD' => 1];

    public function __construct(
        private readonly PedidoRepository $pedidos,
        private readonly PagamentoRepository $pagamentos,
        private readonly PaymentGateway $gateway,
        private readonly TravaNomeada $trava,
        private readonly SincronizacaoService $sincronizacao,
    ) {
    }

    /**
     * Cria a cobrança do pedido (ou devolve a já existente, se for a mesma forma de pagamento).
     *
     * @return array{pagamento: Pagamento, criado: bool}
     */
    public function iniciar(string $codigoPedido, mixed $formaInformada): array
    {
        $forma = FormaPagamento::tentarDe($formaInformada);

        if ($forma === null) {
            throw new ValidationException([
                'forma_pagamento' => 'Informe a forma de pagamento: PIX, BOLETO ou CREDIT_CARD.',
            ]);
        }

        // Verificação rápida, antes de disputar a trava.
        $this->exigirPendente($this->localizarPedido($codigoPedido));

        try {
            return $this->trava->executar(
                'pagto:' . $codigoPedido,
                10,
                fn (): array => $this->iniciarComTrava($codigoPedido, $forma)
            );
        } catch (AsaasException $e) {
            throw $this->traduzir($e);
        }
    }

    /** Pagamento mais recente do pedido (usado pela tela de resultado). */
    public function obterAtual(string $codigoPedido): Pagamento
    {
        $pedido    = $this->localizarPedido($codigoPedido);
        $pagamento = $this->pagamentos->buscarUltimoDoPedido($pedido->id)
            ?? throw new NotFoundException('Este pedido ainda não possui pagamento.');

        // Rede de segurança: confere no Asaas sem depender do webhook (no máximo 1 vez a cada 15 s).
        $this->sincronizacao->sincronizar($pagamento);
        $pagamento = $this->pagamentos->buscarPorId($pagamento->id) ?? $pagamento;

        return $this->completarInstrucoes($pagamento);
    }

    /** @return array{pagamento: Pagamento, criado: bool} */
    private function iniciarComTrava(string $codigo, FormaPagamento $forma): array
    {
        // Relê dentro da trava: o status pode ter mudado enquanto esperávamos.
        $pedido = $this->localizarPedido($codigo);
        $this->exigirPendente($pedido);

        $existente = $this->pagamentos->buscarPendenteDoPedido($pedido->id);

        if ($existente !== null) {
            if ($existente->forma !== $forma) {
                throw new ConflitoException(sprintf(
                    'Este pedido já possui uma cobrança pendente via %s.',
                    $existente->forma->value
                ));
            }

            return ['pagamento' => $this->completarInstrucoes($existente), 'criado' => false];
        }

        $clienteId = $pedido->asaasCustomerId;

        if ($clienteId === null) {
            $clienteId = $this->gateway->obterOuCriarCliente($pedido->pagador);
            $this->pedidos->salvarClienteAsaas($pedido->id, $clienteId);
        }

        $vencimento = (new DateTimeImmutable('today'))
            ->modify('+' . self::DIAS_VENCIMENTO[$forma->value] . ' days');

        $cobranca = $this->gateway->criarCobranca(
            $clienteId,
            $forma,
            $pedido->total,
            $vencimento,
            $pedido->codigo, // externalReference: permite achar o pedido a partir do webhook
            'CKStore - Pedido ' . strtoupper(substr($pedido->codigo, 0, 8))
        );

        try {
            $pagamentoId = $this->pagamentos->inserir($pedido->id, $cobranca);
        } catch (Throwable $e) {
            // A cobrança JÁ existe no Asaas. Registra o id para conciliação manual.
            error_log(sprintf('[pagamento] cobrança %s criada no provedor, mas não gravada localmente.', $cobranca->id));

            throw $e;
        }

        $pagamento = $this->pagamentos->buscarPorId($pagamentoId)
            ?? throw new RuntimeException('Pagamento recém-criado não encontrado.');

        return ['pagamento' => $this->completarInstrucoes($pagamento), 'criado' => true];
    }

    /**
     * Busca QR Code / linha digitável quando ainda não temos. Se o provedor falhar,
     * a cobrança continua válida e uma próxima consulta tenta de novo.
     */
    private function completarInstrucoes(Pagamento $pagamento): Pagamento
    {
        if ($pagamento->status !== 'PENDING' || $pagamento->instrucoesCompletas()) {
            return $pagamento;
        }

        try {
            $instrucoes = $this->gateway->obterInstrucoes($pagamento->asaasPaymentId, $pagamento->forma);
            $this->pagamentos->atualizarInstrucoes($pagamento->id, $instrucoes);
        } catch (AsaasException $e) {
            error_log(sprintf(
                '[pagamento] instruções indisponíveis para o pagamento #%d (HTTP %s)',
                $pagamento->id,
                $e->httpStatus ?? 'sem resposta'
            ));

            return $pagamento;
        }

        return $this->pagamentos->buscarPorId($pagamento->id) ?? $pagamento;
    }

    private function localizarPedido(string $codigo): PedidoCobravel
    {
        return $this->pedidos->buscarCobravelPorCodigo($codigo)
            ?? throw new NotFoundException('Pedido não encontrado.');
    }

    private function exigirPendente(PedidoCobravel $pedido): void
    {
        if ($pedido->status !== 'PENDENTE') {
            throw new ConflitoException(sprintf(
                'Este pedido não está aguardando pagamento (status: %s).',
                $pedido->status
            ));
        }
    }

    /** Converte falhas do provedor em exceções de domínio, sem expor detalhes internos. */
    private function traduzir(AsaasException $e): Throwable
    {
        if ($e->ehErroDeValidacao()) {
            return new ValidationException([
                'pagamento' => 'O provedor de pagamento recusou os dados do pedido. '
                    . 'Confira CPF/CNPJ, e-mail e telefone.',
            ]);
        }

        return new PagamentoIndisponivelException(
            $e->desfechoIncerto
                ? 'Não conseguimos confirmar a criação da cobrança. Aguarde alguns instantes e '
                    . 'consulte o pedido antes de tentar novamente.'
                : 'Não foi possível gerar a cobrança agora. Tente novamente em instantes.'
        );
    }
}