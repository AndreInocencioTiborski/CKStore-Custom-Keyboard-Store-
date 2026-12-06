<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\ItemCalculado;
use App\Domain\Money;
use App\Domain\Pedido;
use PDO;

final class PedidoRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array{nome:string, email:string, cpf_cnpj:string, telefone:?string} $cliente
     * @return int id do pedido criado
     */
    public function inserir(string $codigo, array $cliente, Money $total): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO pedidos
                (codigo_publico, cliente_nome, cliente_email, cliente_cpf_cnpj, cliente_telefone, status, total_centavos)
             VALUES
                (:codigo, :nome, :email, :documento, :telefone, 'PENDENTE', :total)"
        );

        $stmt->execute([
            'codigo'    => $codigo,
            'nome'      => $cliente['nome'],
            'email'     => $cliente['email'],
            'documento' => $cliente['cpf_cnpj'],
            'telefone'  => $cliente['telefone'],
            'total'     => $total->centavos(),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /** Grava o item com "foto" do nome e do preço no momento da compra. */
    public function inserirItem(int $pedidoId, ItemCalculado $item): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO itens_pedido
                (pedido_id, produto_id, nome_produto, preco_unitario_centavos, quantidade, subtotal_centavos)
             VALUES
                (:pedido, :produto, :nome, :preco, :quantidade, :subtotal)'
        );

        $stmt->execute([
            'pedido'     => $pedidoId,
            'produto'    => $item->produto->id,
            'nome'       => $item->produto->nome,
            'preco'      => $item->produto->preco->centavos(),
            'quantidade' => $item->quantidade,
            'subtotal'   => $item->subtotal()->centavos(),
        ]);
    }

    public function buscarPorCodigo(string $codigo): ?Pedido
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, codigo_publico, cliente_nome, status, total_centavos, criado_em
               FROM pedidos
              WHERE codigo_publico = :codigo'
        );
        $stmt->execute(['codigo' => $codigo]);

        $pedido = $stmt->fetch();

        if ($pedido === false) {
            return null;
        }

        $stmtItens = $this->pdo->prepare(
            'SELECT produto_id, nome_produto, preco_unitario_centavos, quantidade, subtotal_centavos
               FROM itens_pedido
              WHERE pedido_id = :id
              ORDER BY id'
        );
        $stmtItens->execute(['id' => $pedido['id']]);

        $itens = array_map(static fn (array $i): array => [
            'produto_id'     => (int) $i['produto_id'],
            'nome'           => (string) $i['nome_produto'],
            'preco_unitario' => Money::deCentavos((int) $i['preco_unitario_centavos']),
            'quantidade'     => (int) $i['quantidade'],
            'subtotal'       => Money::deCentavos((int) $i['subtotal_centavos']),
        ], $stmtItens->fetchAll());

        return new Pedido(
            (int) $pedido['id'],
            (string) $pedido['codigo_publico'],
            (string) $pedido['cliente_nome'],
            (string) $pedido['status'],
            Money::deCentavos((int) $pedido['total_centavos']),
            (string) $pedido['criado_em'],
            $itens,
        );
    }

        public function buscarCobravelPorCodigo(string $codigo): ?\App\Domain\PedidoCobravel
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, codigo_publico, status, total_centavos, cliente_nome, cliente_email,
                    cliente_cpf_cnpj, cliente_telefone, asaas_customer_id
               FROM pedidos
              WHERE codigo_publico = :codigo'
        );
        $stmt->execute(['codigo' => $codigo]);

        $linha = $stmt->fetch();

        if ($linha === false) {
            return null;
        }

        return new \App\Domain\PedidoCobravel(
            (int) $linha['id'],
            (string) $linha['codigo_publico'],
            (string) $linha['status'],
            Money::deCentavos((int) $linha['total_centavos']),
            new \App\Domain\Pagador(
                (string) $linha['cliente_nome'],
                (string) $linha['cliente_email'],
                (string) $linha['cliente_cpf_cnpj'],
                $linha['cliente_telefone'] !== null ? (string) $linha['cliente_telefone'] : null,
            ),
            $linha['asaas_customer_id'] !== null ? (string) $linha['asaas_customer_id'] : null,
        );
    }

    public function salvarClienteAsaas(int $pedidoId, string $customerId): void
    {
        $stmt = $this->pdo->prepare('UPDATE pedidos SET asaas_customer_id = :cliente WHERE id = :id');
        $stmt->execute(['cliente' => $customerId, 'id' => $pedidoId]);
    }

        /**
     * Trava a linha do pedido até o fim da transação (use dentro de Transacao).
     *
     * @return array{id:int, codigo:string, status:string}|null
     */
    public function buscarParaAtualizar(int $pedidoId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, codigo_publico, status FROM pedidos WHERE id = :id FOR UPDATE'
        );
        $stmt->execute(['id' => $pedidoId]);

        $linha = $stmt->fetch();

        return $linha === false ? null : [
            'id'     => (int) $linha['id'],
            'codigo' => (string) $linha['codigo_publico'],
            'status' => (string) $linha['status'],
        ];
    }

    /** Muda o status SOMENTE se ainda estiver em $de. Retorna true se esta chamada fez a mudança. */
    public function alterarStatus(int $pedidoId, string $de, string $para): bool
    {
        $stmt = $this->pdo->prepare('UPDATE pedidos SET status = :para WHERE id = :id AND status = :de');
        $stmt->execute(['para' => $para, 'id' => $pedidoId, 'de' => $de]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Itens do pedido, ordenados por produto (ordem estável evita deadlock ao devolver estoque).
     *
     * @return list<array{produto_id:int, quantidade:int}>
     */
    public function itensDoPedido(int $pedidoId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT produto_id, quantidade FROM itens_pedido WHERE pedido_id = :id ORDER BY produto_id'
        );
        $stmt->execute(['id' => $pedidoId]);

        return array_map(static fn (array $l): array => [
            'produto_id' => (int) $l['produto_id'],
            'quantidade' => (int) $l['quantidade'],
        ], $stmt->fetchAll());
    }
}