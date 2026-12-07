import { ApiError } from './api.js';
import { carrinho } from './carrinho.js';
import { el, montar } from './dom.js';
import { visaoCarrinho } from './views/carrinho.js';
import { visaoCatalogo } from './views/catalogo.js';
import { visaoCheckout } from './views/checkout.js';
import { visaoPedido } from './views/pedido.js';

const raiz = document.getElementById('app');
const badge = document.getElementById('badge-carrinho');
const linkCarrinho = document.getElementById('link-carrinho');
const formBusca = document.getElementById('form-busca');
const campoBusca = document.getElementById('campo-busca');
const departamentos = document.querySelectorAll('.departamentos a');

// O padrão é comparado com o caminho do hash (ex.: "#/carrinho" -> "/carrinho").
// Grupos entre parênteses viram ctx.args.
const rotas = [
  { padrao: /^\/$/, visao: visaoCatalogo },
  { padrao: /^\/carrinho$/, visao: visaoCarrinho },
  { padrao: /^\/checkout$/, visao: visaoCheckout },
  { padrao: /^\/pedido\/([a-f0-9]{32})$/, visao: visaoPedido },
];

let navegacao = 0; // descarta respostas de navegações antigas
const limpezas = []; // funções registradas pelas telas (ex.: parar cronômetros)

function hashAtual() {
  const [caminhoBruto, consulta = ''] = (location.hash.slice(1) || '/').split('?');

  return { caminho: caminhoBruto || '/', params: new URLSearchParams(consulta) };
}

/** Mantém o cabeçalho em sintonia com o endereço: categoria em destaque e texto da busca. */
function atualizarCabecalho() {
  const { caminho, params } = hashAtual();
  const naVitrine = caminho === '/';
  const categoria = naVitrine ? (params.get('categoria') ?? '') : null;

  departamentos.forEach((link) => {
    const ativo = categoria !== null && link.dataset.categoria === categoria;

    link.classList.toggle('ativo', ativo);

    if (ativo) link.setAttribute('aria-current', 'page');
    else link.removeAttribute('aria-current');
  });

  // Não sobrescreve o que a pessoa está digitando.
  if (document.activeElement !== campoBusca) {
    campoBusca.value = naVitrine ? (params.get('busca') ?? '') : '';
  }
}

async function renderizar(mostrarCarregando = true) {
  const id = ++navegacao;

  limpezas.splice(0).forEach((fn) => fn());

  const { caminho, params } = hashAtual();

  let rota = null;
  let args = [];

  for (const candidata of rotas) {
    const encontrado = candidata.padrao.exec(caminho);

    if (encontrado) {
      rota = candidata;
      args = encontrado.slice(1);
      break;
    }
  }

  atualizarCabecalho();

  if (!rota) {
    montar(raiz, el('section', { class: 'vazio' },
      el('h1', {}, 'Página não encontrada'),
      el('a', { class: 'btn', href: '#/' }, 'Voltar à vitrine')));
    return;
  }

  if (mostrarCarregando) montar(raiz, el('p', { class: 'carregando' }, 'Carregando…'));

  try {
    const conteudo = await rota.visao({
      params,
      caminho,
      args,
      recarregar: () => renderizar(false), // redesenha sem piscar "Carregando…"
      cabecalho: atualizarCabecalho,
      aoSair: (fn) => {
        // Se esta navegação já foi substituída, limpa na hora (evita cronômetro órfão).
        if (id === navegacao) limpezas.push(fn);
        else fn();
      },
    });

    if (id === navegacao) montar(raiz, conteudo);
  } catch (e) {
    if (id === navegacao) montar(raiz, telaErro(e));
  }
}

function telaErro(e) {
  if (!(e instanceof ApiError)) console.error(e);

  return el('section', { class: 'vazio' },
    el('h1', {}, 'Ops…'),
    el('p', { class: 'erro' }, e instanceof ApiError ? e.message : 'Não foi possível carregar esta página.'),
    el('button', { type: 'button', class: 'btn', onclick: () => renderizar(true) }, 'Tentar novamente'),
    el('p', {}, el('a', { href: '#/' }, 'Voltar à vitrine')));
}

function atualizarBadge() {
  const total = carrinho.totalUnidades();

  badge.textContent = String(total);
  badge.hidden = total === 0;

  linkCarrinho.setAttribute(
    'aria-label',
    total === 0 ? 'Carrinho' : `Carrinho, ${total} ${total === 1 ? 'item' : 'itens'}`
  );
}

formBusca.addEventListener('submit', (evento) => {
  evento.preventDefault();

  const termo = campoBusca.value.trim().slice(0, 60);
  const destino = termo ? '#/?busca=' + encodeURIComponent(termo) : '#/';

  if (location.hash === destino) renderizar(true);
  else location.hash = destino;
});

carrinho.aoMudar(atualizarBadge);
atualizarBadge();

window.addEventListener('hashchange', () => {
  renderizar(true);
  window.scrollTo(0, 0);
});

renderizar(true);
