import { api } from '../api.js';
import { carrinho } from '../carrinho.js';
import { el } from '../dom.js';
import { icone } from '../icones.js';

const ROTULOS = {
  teclado: 'Teclados',
  switch: 'Switches',
  kit: 'Kits',
  keycap: 'Keycaps',
  acessorio: 'Acessórios',
};

const ORDENS = {
  relevancia: 'Relevância',
  menor: 'Menor preço',
  maior: 'Maior preço',
  nome: 'Nome (A–Z)',
};

// Os filtros são aplicados aqui, mas os preços exibidos vêm sempre do servidor.
// Uma cópia curta evita buscar a lista a cada clique em um filtro.
const TTL_CACHE_MS = 10000;
let cache = { quando: 0, dados: null };

async function carregarProdutos() {
  if (cache.dados !== null && Date.now() - cache.quando < TTL_CACHE_MS) return cache.dados;

  const dados = await api.produtos();
  cache = { quando: Date.now(), dados };

  return dados;
}

const normalizar = (texto) =>
  String(texto ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

/** "1299,90", "1299.9" ou "50" → centavos (inteiro), sem passar por float. null se inválido. */
function paraCentavos(texto) {
  const m = /^(\d{1,6})(?:[.,](\d{1,2}))?$/.exec(String(texto ?? '').trim());

  if (!m) return null;

  return Number(m[1]) * 100 + Number((m[2] ?? '').padEnd(2, '0') || 0);
}

function filtrar(produtos, f) {
  const termo = normalizar(f.busca);

  return produtos.filter((p) => {
    if (f.categoria && p.categoria !== f.categoria) return false;
    if (f.estoque && !p.em_estoque) return false;
    if (f.minC !== null && p.preco.centavos < f.minC) return false;
    if (f.maxC !== null && p.preco.centavos > f.maxC) return false;
    if (termo && !normalizar(`${p.nome} ${p.sku} ${p.descricao ?? ''}`).includes(termo)) return false;

    return true;
  });
}

function ordenar(lista, ordem) {
  const copia = [...lista];

  if (ordem === 'menor') copia.sort((a, b) => a.preco.centavos - b.preco.centavos);
  else if (ordem === 'maior') copia.sort((a, b) => b.preco.centavos - a.preco.centavos);
  else if (ordem === 'nome') copia.sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));

  return copia;
}

export async function visaoCatalogo(ctx) {
  const produtos = await carregarProdutos();
  const p = ctx.params;

  const categoriaUrl = p.get('categoria') ?? '';
  const ordemUrl = p.get('ordem') ?? '';

  const estado = {
    categoria: Object.hasOwn(ROTULOS, categoriaUrl) ? categoriaUrl : null,
    busca: (p.get('busca') ?? '').trim().slice(0, 60),
    min: (p.get('min') ?? '').slice(0, 9),
    max: (p.get('max') ?? '').slice(0, 9),
    estoque: p.get('estoque') === '1',
    ordem: Object.hasOwn(ORDENS, ordemUrl) ? ordemUrl : 'relevancia',
  };

  const filtrosAtuais = () => ({
    busca: estado.busca,
    minC: paraCentavos(estado.min),
    maxC: paraCentavos(estado.max),
    estoque: estado.estoque,
  });

  // ---------- Barra lateral ----------
  const listaCategorias = el('ul', { class: 'lista-categorias' });

  const inputMin = el('input', {
    type: 'text', inputmode: 'decimal', placeholder: 'Mín.', maxlength: 9, autocomplete: 'off',
    'aria-label': 'Preço mínimo, em reais', value: estado.min,
  });
  const inputMax = el('input', {
    type: 'text', inputmode: 'decimal', placeholder: 'Máx.', maxlength: 9, autocomplete: 'off',
    'aria-label': 'Preço máximo, em reais', value: estado.max,
  });

  const formPreco = el('form', { class: 'faixa-preco', onsubmit: (e) => { e.preventDefault(); aplicarPreco(); } },
    inputMin,
    el('span', { 'aria-hidden': 'true' }, '–'),
    inputMax,
    el('button', { type: 'submit', class: 'btn btn-pequeno' }, 'OK'));

  const checkEstoque = el('input', {
    type: 'checkbox',
    checked: estado.estoque,
    onchange: () => { estado.estoque = checkEstoque.checked; atualizar(); },
  });

  const sidebar = el('aside', { class: 'filtros-lateral', id: 'filtros-lateral', 'aria-label': 'Filtros' },
    el('div', { class: 'filtros-cabecalho' },
      el('h2', {}, 'Filtros'),
      el('button', { type: 'button', class: 'btn-link', onclick: () => limpar() }, 'Limpar')),
    el('section', { class: 'filtro-bloco' }, el('h3', {}, 'Categorias'), listaCategorias),
    el('section', { class: 'filtro-bloco' }, el('h3', {}, 'Preço (R$)'), formPreco),
    el('section', { class: 'filtro-bloco' },
      el('h3', {}, 'Disponibilidade'),
      el('label', { class: 'check' }, checkEstoque, 'Somente em estoque')));

  // ---------- Área de resultados ----------
  const titulo = el('h1', {});
  const contagem = el('p', { class: 'contagem' });
  const grade = el('div', { class: 'produtos-grade' });

  const selectOrdem = el('select', {
    'aria-label': 'Ordenar por',
    onchange: () => { estado.ordem = selectOrdem.value; atualizar(); },
  }, Object.entries(ORDENS).map(([valor, rotulo]) =>
    el('option', { value: valor, selected: valor === estado.ordem }, rotulo)));

  const botaoFiltros = el('button', {
    type: 'button',
    class: 'btn btn-filtros',
    'aria-expanded': 'false',
    'aria-controls': 'filtros-lateral',
    onclick: () => {
      const aberto = sidebar.classList.toggle('aberto');
      botaoFiltros.setAttribute('aria-expanded', String(aberto));
    },
  }, icone('filtro', 18), 'Filtros');

  const resultados = el('section', { class: 'resultados' },
    el('div', { class: 'resultados-topo' },
      el('div', {}, titulo, contagem),
      el('div', { class: 'ordenar' },
        botaoFiltros,
        el('label', { for: 'ordem-produtos' }, 'Ordenar por:'),
        selectOrdem)),
    grade);

  selectOrdem.id = 'ordem-produtos';

  // ---------- Comportamento ----------
  function aplicarPreco() {
    estado.min = inputMin.value.trim();
    estado.max = inputMax.value.trim();

    for (const input of [inputMin, inputMax]) {
      const invalido = input.value.trim() !== '' && paraCentavos(input.value) === null;
      input.classList.toggle('invalido', invalido);
      input.setAttribute('aria-invalid', String(invalido));
    }

    atualizar();
  }

  function limpar() {
    estado.categoria = null;
    estado.min = '';
    estado.max = '';
    estado.estoque = false;

    for (const input of [inputMin, inputMax]) {
      input.value = '';
      input.classList.remove('invalido');
      input.removeAttribute('aria-invalid');
    }

    checkEstoque.checked = false;
    atualizar();
  }

  function itemCategoria(valor, rotulo, quantidade) {
    return el('li', {},
      el('button', {
        type: 'button',
        class: 'cat-btn',
        'aria-pressed': String(estado.categoria === valor),
        onclick: () => { estado.categoria = valor; atualizar(); },
      },
      icone(valor ?? 'kit', 18),
      el('span', { class: 'rotulo-cat' }, rotulo),
      el('span', { class: 'qtd-cat' }, String(quantidade))));
  }

  function sincronizarUrl() {
    const q = new URLSearchParams();

    if (estado.categoria) q.set('categoria', estado.categoria);
    if (estado.busca) q.set('busca', estado.busca);
    if (estado.min) q.set('min', estado.min);
    if (estado.max) q.set('max', estado.max);
    if (estado.estoque) q.set('estoque', '1');
    if (estado.ordem !== 'relevancia') q.set('ordem', estado.ordem);

    const texto = q.toString();

    // replaceState não dispara "hashchange": a tela não recarrega, mas o endereço fica compartilhável.
    history.replaceState(null, '', '#/' + (texto ? '?' + texto : ''));
    ctx.cabecalho();
  }

  function atualizar() {
    const base = filtrosAtuais();
    const semCategoria = filtrar(produtos, { ...base, categoria: null });
    const lista = ordenar(filtrar(produtos, { ...base, categoria: estado.categoria }), estado.ordem);

    const porCategoria = {};
    for (const produto of semCategoria) {
      porCategoria[produto.categoria] = (porCategoria[produto.categoria] ?? 0) + 1;
    }

    const tinhaFoco = listaCategorias.contains(document.activeElement);

    listaCategorias.replaceChildren(
      itemCategoria(null, 'Todas', semCategoria.length),
      ...Object.entries(ROTULOS).map(([valor, rotulo]) => itemCategoria(valor, rotulo, porCategoria[valor] ?? 0)));

    if (tinhaFoco) listaCategorias.querySelector('[aria-pressed="true"]')?.focus();

    titulo.textContent = estado.busca
      ? `Resultados para “${estado.busca}”`
      : (estado.categoria ? ROTULOS[estado.categoria] : 'Todos os produtos');

    contagem.textContent = `${lista.length} ${lista.length === 1 ? 'produto' : 'produtos'}`;

    grade.replaceChildren(...(lista.length === 0
      ? [el('div', { class: 'vazio-filtro' },
        el('p', {}, 'Nenhum produto encontrado com esses filtros.'),
        el('button', { type: 'button', class: 'btn', onclick: () => limpar() }, 'Limpar filtros'))]
      : lista.map(cartaoProduto)));

    sincronizarUrl();
  }

  atualizar();

  return el('div', { class: 'catalogo' }, sidebar, resultados);
}

function cartaoProduto(p) {
  const pouco = p.em_estoque && p.estoque <= 5;
  const nomeIcone = Object.hasOwn(ROTULOS, p.categoria) ? p.categoria : 'kit';

  const textoEstoque = !p.em_estoque
    ? 'Sem estoque'
    : pouco ? `Últimas ${p.estoque} unidades` : `${p.estoque} em estoque`;

  const rotuloBotao = el('span', {}, p.em_estoque ? 'Comprar' : 'Indisponível');

  return el('article', { class: 'produto' },
    el('div', { class: 'produto-img', 'aria-hidden': 'true' },
      icone(nomeIcone, 56),
      !p.em_estoque && el('span', { class: 'selo esgotado' }, 'Esgotado'),
      pouco && el('span', { class: 'selo' }, 'Últimas unidades')),
    el('span', { class: 'etiqueta' }, ROTULOS[p.categoria] ?? p.categoria),
    el('h3', { class: 'produto-nome' }, p.nome),
    el('p', { class: 'produto-desc' }, p.descricao ?? ''),
    el('p', { class: 'produto-preco' }, p.preco.formatado),
    el('p', { class: 'produto-pagto' }, 'no Pix, boleto ou cartão'),
    el('p', { class: 'estoque ' + (!p.em_estoque ? 'sem' : pouco ? 'pouco' : 'ok') }, textoEstoque),
    el('button', {
      type: 'button',
      class: 'btn btn-compra',
      disabled: !p.em_estoque,
      onclick: () => {
        carrinho.adicionar(p.id);
        rotuloBotao.textContent = 'Adicionado ✓';
        setTimeout(() => { rotuloBotao.textContent = 'Comprar'; }, 1200);
      },
    }, icone('carrinho', 18), rotuloBotao));
}
