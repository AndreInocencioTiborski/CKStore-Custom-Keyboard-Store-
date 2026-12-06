<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Money;
use App\Domain\Produto;
use PDO;

final class ProdutoRepository
{
    private const COLUNAS = 'id, sku, nome, descricao, categoria, preco_centavos, estoque, ativo';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<Produto> */
    public function listarAtivos(?string $categoria = null): array
    {
        $sql    = 'SELECT ' . self::COLUNAS . ' FROM produtos WHERE ativo = 1';
        $params = [];

        if ($categoria !== null) {
            $sql .= ' AND categoria = :categoria';
            $params['categoria'] = $categoria;
        }

        $sql .= ' ORDER BY categoria, nome';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map(fn (array $linha): Produto => $this->hidratar($linha), $stmt->fetchAll());
    }

    public function buscarPorId(int $id): ?Produto
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUNAS . ' FROM produtos WHERE id = :id');
        $stmt->execute(['id' => $id]);

        $linha = $stmt->fetch();

        return $linha === false ? null : $this->hidratar($linha);
    }
        
        /**
     * @param list<int> $ids
     * @param bool $bloquear true = SELECT ... FOR UPDATE (só use dentro de uma transação)
     * @return array<int,Produto> indexado pelo id do produto
     */
    public function buscarPorIds(array $ids, bool $bloquear = false): array
    {
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        // ORDER BY id: travar sempre na mesma ordem evita deadlock entre pedidos concorrentes.
        $sql = 'SELECT ' . self::COLUNAS . ' FROM produtos WHERE id IN (' . $placeholders . ') ORDER BY id';

        if ($bloquear) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_values($ids));

        $mapa = [];
        foreach ($stmt->fetchAll() as $linha) {
            $produto = $this->hidratar($linha);
            $mapa[$produto->id] = $produto;
        }

        return $mapa;
    }

        /** Baixa o estoque de forma atômica. Retorna false se não havia estoque suficiente. */
    public function baixarEstoque(int $id, int $quantidade): bool
    {
        // Atenção: com prepares nativos, cada placeholder nomeado só pode aparecer UMA vez.
        $stmt = $this->pdo->prepare(
            'UPDATE produtos SET estoque = estoque - :qtd WHERE id = :id AND estoque >= :qtd_minima'
        );
        $stmt->execute(['qtd' => $quantidade, 'id' => $id, 'qtd_minima' => $quantidade]);

        return $stmt->rowCount() === 1;
    }

        public function devolverEstoque(int $id, int $quantidade): void
    {
        $stmt = $this->pdo->prepare('UPDATE produtos SET estoque = estoque + :qtd WHERE id = :id');
        $stmt->execute(['qtd' => $quantidade, 'id' => $id]);
    }

    /** @param array<string,mixed> $linha */
    private function hidratar(array $linha): Produto
    {
        return new Produto(
            (int) $linha['id'],
            (string) $linha['sku'],
            (string) $linha['nome'],
            $linha['descricao'] !== null ? (string) $linha['descricao'] : null,
            (string) $linha['categoria'],
            Money::deCentavos((int) $linha['preco_centavos']),
            (int) $linha['estoque'],
            (bool) $linha['ativo'],
        );
    }
}