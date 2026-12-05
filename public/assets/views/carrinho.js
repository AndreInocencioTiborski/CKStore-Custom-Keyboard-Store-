import { api, ApiError } from '../api.js';
import { carrinho } from '../carrinho.js';
import { el } from '../dom.js';

const MAX_QTD = 99;

export async function visaoCarrinho(ctx) {
  const itens = carrinho.itens();

  if (itens.length === 0) {
    return el('section', { class: 'vazio' },
      el('h1', {}, 'Seu carrinho está vazio'),
      el('p', { class: 'suave' }, 'Escolha teclados, switches e acessórios na vitrine.'),
      el('a', { class: 'btn', href: '#/' }, 'Ver produtos'));
  }

  const produtos = new Map((await api.produtos()).map((p) => [p.id, p]));

  let calculo = null;
  const erros = new Map(); // produto_id -> mensagem
  let erroGeral = null;

  try {
    calculo = await api.calcular(itens);
  } catch (e) {
    if (!(e instanceof ApiError) || e.status !== 422) throw e;

    // Chaves do tipo "itens.0.quantidade": o número é a posição do item na lista enviada.
    for (const [chave, mensagem] of Object.entries(e.detalhes)) {
      const m = /^itens\.(\d+)(\.|$)/.exec(chave);
      const item = m ? itens[Number(m[1])] : undefined;

      if (item) erros.set(item.produto_id, mensagem);
      else erroGeral = mensagem;
    }
  }

  const subtotais = new Map((calculo?.itens ?? []).map((i) => [i.produto_id, i.subtotal.formatado]));

  const acoes = {
    definir: (id, quantidade) => { carrinho.definir(id, quantidade); ctx.recarregar(); },
    remover: (id) => { carrinho.remover(id); ctx.recarregar(); },
  };

  const lista = el('ul', { class: 'lista-itens' },
    itens.map((item) => linha(item, produtos.get(item.produto_id), subtotais.get(item.produto_id), erros.get(item.produto_id), acoes)));

  const resumo = el('aside', { class: 'resumo' },
    el('h2', {}, 'Resumo'),
    calculo && el('p', {}, `Itens: ${calculo.quantidade_total}`),
    el('p', { class: 'total' }, 'Total: ', el('strong', {}, calculo ? calculo.total.formatado : '—')),
    erroGeral && el('p', { class: 'erro' }, erroGeral),
    !calculo && el('p', { class: 'erro' }, 'Ajuste os itens indicados para continuar.'),
    el('a', {
      class: calculo ? 'btn' : 'btn desativado',
      href: calculo ? '#/checkout' : null,
      'aria-disabled': calculo ? null : 'true',
    }, 'Finalizar compra'),
    el('p', { class: 'nota' }, 'Preços, subtotais e total são calculados pelo servidor.'),
    el('button', { type: 'button', class: 'btn-link', onclick: () => { carrinho.limpar(); ctx.recarregar(); } }, 'Esvaziar carrinho'));

  return el('section', {},
    el('h1', {}, 'Carrinho'),
    el('div', { class: 'layout-carrinho' }, lista, resumo));
}

function linha(item, produto, subtotal, erro, acoes) {
  const nome = produto?.nome ?? 'Produto indisponível';

  return el('li', { class: 'linha-item' },
    el('div', { class: 'info' },
      el('strong', {}, nome),
      produto && el('span', { class: 'suave' }, produto.preco.formatado + ' cada'),
      erro && el('span', { class: 'erro' }, erro)),

    el('div', { class: 'qtd' },
      el('button', {
        type: 'button', class: 'btn-mini', 'aria-label': 'Diminuir quantidade',
        disabled: item.quantidade <= 1,
        onclick: () => acoes.definir(item.produto_id, item.quantidade - 1),
      }, '−'),
      el('input', {
        type: 'number', min: 1, max: MAX_QTD, value: item.quantidade,
        'aria-label': 'Quantidade de ' + nome,
        onchange: (evento) => {
          const n = Number.parseInt(evento.target.value, 10);
          acoes.definir(item.produto_id, Number.isInteger(n) ? n : item.quantidade);
        },
      }),
      el('button', {
        type: 'button', class: 'btn-mini', 'aria-label': 'Aumentar quantidade',
        disabled: item.quantidade >= MAX_QTD,
        onclick: () => acoes.definir(item.produto_id, item.quantidade + 1),
      }, '+')),

    el('div', { class: 'subtotal' }, subtotal ?? '—'),
    el('button', { type: 'button', class: 'btn-link', onclick: () => acoes.remover(item.produto_id) }, 'Remover'));
}