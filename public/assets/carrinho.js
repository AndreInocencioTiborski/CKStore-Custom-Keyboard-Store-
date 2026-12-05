const CHAVE = 'ckstore.carrinho.v1';
const MAX_QTD = 99;
const ouvintes = new Set();

function carregar() {
  try {
    const bruto = JSON.parse(localStorage.getItem(CHAVE) ?? '[]');

    if (!Array.isArray(bruto)) return [];

    // Descarta qualquer coisa fora do formato esperado e ignora campos extras (como "preco").
    return bruto
      .filter((i) => Number.isInteger(i?.produto_id) && Number.isInteger(i?.quantidade)
        && i.produto_id > 0 && i.quantidade > 0 && i.quantidade <= MAX_QTD)
      .map((i) => ({ produto_id: i.produto_id, quantidade: i.quantidade }));
  } catch {
    return [];
  }
}

let itens = carregar();

function salvar() {
  try {
    localStorage.setItem(CHAVE, JSON.stringify(itens));
  } catch {
    // armazenamento indisponível: o carrinho segue em memória nesta sessão
  }
  ouvintes.forEach((fn) => fn());
}

export const carrinho = {
  itens: () => itens.map((i) => ({ ...i })),
  totalUnidades: () => itens.reduce((soma, i) => soma + i.quantidade, 0),

  adicionar(produtoId, quantidade = 1) {
    const existente = itens.find((i) => i.produto_id === produtoId);

    if (existente) existente.quantidade = Math.min(MAX_QTD, existente.quantidade + quantidade);
    else itens.push({ produto_id: produtoId, quantidade: Math.min(MAX_QTD, quantidade) });

    salvar();
  },

  definir(produtoId, quantidade) {
    const q = Math.max(1, Math.min(MAX_QTD, Math.trunc(quantidade)));
    const existente = itens.find((i) => i.produto_id === produtoId);

    if (existente) existente.quantidade = q;
    else itens.push({ produto_id: produtoId, quantidade: q });

    salvar();
  },

  remover(produtoId) {
    itens = itens.filter((i) => i.produto_id !== produtoId);
    salvar();
  },

  limpar() {
    itens = [];
    salvar();
  },

  aoMudar(fn) {
    ouvintes.add(fn);
  },
};