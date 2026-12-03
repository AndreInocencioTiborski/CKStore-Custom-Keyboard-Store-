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
}