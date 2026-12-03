<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\ItemCalculado;
use App\Domain\ResumoPedido;
use App\Domain\ValidationException;
use App\Repository\ProdutoRepository;

final class PedidoService
{
    public const MAX_ITENS = 20;
    public const MAX_QUANTIDADE_POR_ITEM = 99;

    public function __construct(private readonly ProdutoRepository $produtos)
    {
    }

    /**
     * Calcula subtotais e total usando SEMPRE os preços do banco.
     * Qualquer preço enviado pelo cliente é ignorado.
     *
     * @param array<string,mixed> $entrada corpo JSON: {"itens":[{"produto_id":1,"quantidade":2}]}
     */
    public function calcular(array $entrada): ResumoPedido
    {
        $linhas = $this->validarEstrutura($entrada);

        $mapa  = $this->produtos->buscarPorIds(array_keys($linhas));
        $erros = [];
        $itens = [];

        foreach ($linhas as $produtoId => $linha) {
            $indice     = $linha['indice'];
            $quantidade = $linha['quantidade'];
            $produto    = $mapa[$produtoId] ?? null;

            if ($produto === null || !$produto->ativo) {
                $erros["itens.$indice.produto_id"] = 'Produto não encontrado ou indisponível.';
                continue;
            }

            if ($produto->estoque === 0) {
                $erros["itens.$indice.quantidade"] = 'Produto sem estoque.';
                continue;
            }

            if ($produto->estoque < $quantidade) {
                $erros["itens.$indice.quantidade"] = 'Estoque insuficiente. Disponível: ' . $produto->estoque . '.';
                continue;
            }

            $itens[] = new ItemCalculado($produto, $quantidade);
        }

        if ($erros !== []) {
            throw new ValidationException($erros);
        }

        return new ResumoPedido($itens);
    }

    /**
     * Fase 1: valida o formato e agrupa itens repetidos.
     *
     * @param array<string,mixed> $entrada
     * @return array<int,array{indice:int, quantidade:int}> indexado por produto_id
     */
    private function validarEstrutura(array $entrada): array
    {
        $itens = $entrada['itens'] ?? null;

        if (!is_array($itens) || $itens === [] || !array_is_list($itens)) {
            throw new ValidationException(['itens' => 'Envie "itens" como uma lista com ao menos um item.']);
        }

        if (count($itens) > self::MAX_ITENS) {
            throw new ValidationException(['itens' => 'Máximo de ' . self::MAX_ITENS . ' itens por pedido.']);
        }

        $erros  = [];
        $linhas = [];

        foreach ($itens as $i => $item) {
            if (!is_array($item)) {
                $erros["itens.$i"] = 'Cada item deve ser um objeto com produto_id e quantidade.';
                continue;
            }

            $id         = $item['produto_id'] ?? null;
            $quantidade = $item['quantidade'] ?? null;
            $valido     = true;

            if (!is_int($id) || $id < 1) {
                $erros["itens.$i.produto_id"] = 'Informe um produto_id inteiro positivo.';
                $valido = false;
            }

            if (!is_int($quantidade) || $quantidade < 1 || $quantidade > self::MAX_QUANTIDADE_POR_ITEM) {
                $erros["itens.$i.quantidade"] = 'A quantidade deve ser um inteiro entre 1 e '
                    . self::MAX_QUANTIDADE_POR_ITEM . '.';
                $valido = false;
            }

            if (!$valido) {
                continue;
            }

            // Mesmo produto repetido: soma as quantidades em um único item.
            if (isset($linhas[$id])) {
                $linhas[$id]['quantidade'] += $quantidade;

                if ($linhas[$id]['quantidade'] > self::MAX_QUANTIDADE_POR_ITEM) {
                    $erros['itens.' . $linhas[$id]['indice'] . '.quantidade'] =
                        'A quantidade total do produto excede ' . self::MAX_QUANTIDADE_POR_ITEM . '.';
                }
            } else {
                $linhas[$id] = ['indice' => $i, 'quantidade' => $quantidade];
            }
        }

        if ($erros !== []) {
            throw new ValidationException($erros);
        }

        return $linhas;
    }
}