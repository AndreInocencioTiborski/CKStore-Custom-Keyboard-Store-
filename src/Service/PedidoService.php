<?php

declare(strict_types=1);

namespace App\Service;

use App\Database\Transacao;
use App\Domain\ItemCalculado;
use App\Domain\NotFoundException;
use App\Domain\Pedido;
use App\Domain\Produto;
use App\Domain\ResumoPedido;
use App\Domain\ValidationException;
use App\Repository\PedidoRepository;
use App\Repository\ProdutoRepository;
use App\Support\Documento;

final class PedidoService
{
    public const MAX_ITENS = 20;
    public const MAX_QUANTIDADE_POR_ITEM = 99;

    public function __construct(
        private readonly ProdutoRepository $produtos,
        private readonly PedidoRepository $pedidos,
        private readonly Transacao $transacao,
    ) {
    }

    /**
     * Calcula subtotais e total usando SEMPRE os preços do banco (RF02).
     *
     * @param array<string,mixed> $entrada {"itens":[{"produto_id":1,"quantidade":2}]}
     */
    public function calcular(array $entrada): ResumoPedido
    {
        $linhas = $this->validarEstrutura($entrada);
        $mapa   = $this->produtos->buscarPorIds(array_keys($linhas));

        return $this->montarResumo($linhas, $mapa);
    }

    /**
     * Cria o pedido (RF03): valida, trava estoque, grava pedido + itens e baixa o estoque, tudo em uma transação.
     *
     * @param array<string,mixed> $entrada {"cliente":{...}, "itens":[...]}
     */
    public function criar(array $entrada): Pedido
    {
        $erros = [];

        try {
            $cliente = $this->validarCliente($entrada['cliente'] ?? null);
        } catch (ValidationException $e) {
            $erros += $e->errors;
        }

        try {
            $linhas = $this->validarEstrutura($entrada);
        } catch (ValidationException $e) {
            $erros += $e->errors;
        }

        if ($erros !== []) {
            throw new ValidationException($erros);
        }

        $codigo = bin2hex(random_bytes(16)); // 32 caracteres hexadecimais

        $this->transacao->executar(function () use ($linhas, $cliente, $codigo): void {
            // Trava as linhas dos produtos: nenhum outro pedido altera o estoque até o COMMIT.
            $mapa   = $this->produtos->buscarPorIds(array_keys($linhas), true);
            $resumo = $this->montarResumo($linhas, $mapa);

            $pedidoId = $this->pedidos->inserir($codigo, $cliente, $resumo->total());

            foreach ($resumo->itens as $item) {
                $this->pedidos->inserirItem($pedidoId, $item);

                if (!$this->produtos->baixarEstoque($item->produto->id, $item->quantidade)) {
                    throw new ValidationException([
                        'itens' => 'Estoque insuficiente para "' . $item->produto->nome . '".',
                    ]);
                }
            }
        });

        return $this->obterPorCodigo($codigo);
    }

    public function obterPorCodigo(string $codigo): Pedido
    {
        $pedido = $this->pedidos->buscarPorCodigo($codigo);

        if ($pedido === null) {
            throw new NotFoundException('Pedido não encontrado.');
        }

        return $pedido;
    }

    /**
     * Regras de negócio sobre produtos: existe, está ativo, tem estoque.
     *
     * @param array<int,array{indice:int, quantidade:int}> $linhas
     * @param array<int,Produto> $mapa
     */
    private function montarResumo(array $linhas, array $mapa): ResumoPedido
    {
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
     * Valida o formato dos dados do cliente.
     *
     * @return array{nome:string, email:string, cpf_cnpj:string, telefone:?string}
     */
    private function validarCliente(mixed $cliente): array
    {
        if (!is_array($cliente) || array_is_list($cliente)) {
            throw new ValidationException([
                'cliente' => 'Envie "cliente" como um objeto com nome, email e cpf_cnpj.',
            ]);
        }

        $erros = [];

        // Nome
        $nome = $cliente['nome'] ?? null;
        if (!is_string($nome) || mb_strlen(trim($nome)) < 3 || mb_strlen(trim($nome)) > 120) {
            $erros['cliente.nome'] = 'Informe o nome (de 3 a 120 caracteres).';
        } else {
            $nome = trim($nome);
        }

        // E-mail
        $email = $cliente['email'] ?? null;
        if (!is_string($email) || strlen($email) > 150 || filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false) {
            $erros['cliente.email'] = 'Informe um e-mail válido.';
        } else {
            $email = trim($email);
        }

        // CPF/CNPJ (string, porque número perderia zeros à esquerda)
        $documento = $cliente['cpf_cnpj'] ?? null;
        if (!is_string($documento) || strlen($documento) > 30) {
            $erros['cliente.cpf_cnpj'] = 'Informe o CPF ou CNPJ como texto.';
        } else {
            $documento = Documento::somenteDigitos($documento);

            if (!Documento::cpfOuCnpjValido($documento)) {
                $erros['cliente.cpf_cnpj'] = 'CPF ou CNPJ inválido.';
            }
        }

        // Telefone (opcional)
        $telefone = $cliente['telefone'] ?? null;
        if ($telefone === null || $telefone === '') {
            $telefone = null;
        } elseif (!is_string($telefone) || !in_array(strlen(Documento::somenteDigitos($telefone)), [10, 11], true)) {
            $erros['cliente.telefone'] = 'Telefone inválido. Use DDD + número (10 ou 11 dígitos).';
        } else {
            $telefone = Documento::somenteDigitos($telefone);
        }

        if ($erros !== []) {
            throw new ValidationException($erros);
        }

        return ['nome' => $nome, 'email' => $email, 'cpf_cnpj' => $documento, 'telefone' => $telefone];
    }

    /**
     * Fase 1 dos itens: valida o formato e agrupa itens repetidos.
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