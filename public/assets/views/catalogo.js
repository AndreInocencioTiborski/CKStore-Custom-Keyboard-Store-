import { api } from '../api.js';
import { carrinho } from '../carrinho.js';
import { el } from '../dom.js';

const ROTULOS = {
  teclado: 'Teclados',
  switch: 'Switches',
  kit: 'Kits',
  keycap: 'Keycaps',
  acessorio: 'Acessórios',
};

export async function visaoCatalogo(ctx) {
  const pedida = ctx.params.get('categoria');
  const categoria = pedida && Object.hasOwn(ROTULOS, pedida) ? pedida : null;

  const produtos = await api.produtos(categoria);

  const filtros = el('nav', { class: 'filtros', 'aria-label': 'Categorias' },
    el('a', { class: 'chip' + (categoria === null ? ' ativo' : ''), href: '#/' }, 'Todos'),
    Object.entries(ROTULOS).map(([valor, rotulo]) =>
      el('a', {
        class: 'chip' + (categoria === valor ? ' ativo' : ''),
        href: '#/?categoria=' + valor,
      }, rotulo)));

  const grade = produtos.length === 0
    ? el('p', { class: 'suave' }, 'Nenhum produto nesta categoria.')
    : el('div', { class: 'grade' }, produtos.map(cartaoProduto));

  return el('section', {}, el('h1', {}, categoria ? ROTULOS[categoria] : 'Teclados mecânicos e switches'), filtros, grade);
}

function cartaoProduto(p) {
  const pouco = p.em_estoque && p.estoque <= 5;

  const textoEstoque = !p.em_estoque
    ? 'Sem estoque'
    : pouco ? `Últimas ${p.estoque} unidades` : `${p.estoque} em estoque`;

  return el('article', { class: 'cartao' },
    el('span', { class: 'etiqueta' }, ROTULOS[p.categoria] ?? p.categoria),
    el('h3', {}, p.nome),
    el('p', { class: 'descricao' }, p.descricao ?? ''),
    el('p', { class: 'preco' }, p.preco.formatado),
    el('p', { class: 'estoque ' + (!p.em_estoque ? 'sem' : pouco ? 'pouco' : 'ok') }, textoEstoque),
    el('button', {
      type: 'button',
      class: 'btn',
      disabled: !p.em_estoque,
      onclick: (evento) => {
        const botao = evento.currentTarget;
        carrinho.adicionar(p.id);
        botao.textContent = 'Adicionado ✓';
        setTimeout(() => { botao.textContent = 'Adicionar ao carrinho'; }, 1200);
      },
    }, 'Adicionar ao carrinho'));
}