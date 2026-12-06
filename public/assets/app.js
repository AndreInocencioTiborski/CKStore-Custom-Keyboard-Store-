import { ApiError } from './api.js';
import { carrinho } from './carrinho.js';
import { el, montar } from './dom.js';
import { visaoCarrinho } from './views/carrinho.js';
import { visaoCatalogo } from './views/catalogo.js';
import { visaoCheckout } from './views/checkout.js';
import { visaoPedido } from './views/pedido.js';

const raiz = document.getElementById('app');
const badge = document.getElementById('badge-carrinho');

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

async function renderizar(mostrarCarregando = true) {
  const id = ++navegacao;

  limpezas.splice(0).forEach((fn) => fn());

  const [caminhoBruto, consulta = ''] = (location.hash.slice(1) || '/').split('?');
  const caminho = caminhoBruto || '/';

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

  if (!rota) {
    montar(raiz, el('section', { class: 'vazio' },
      el('h1', {}, 'Página não encontrada'),
      el('a', { class: 'btn', href: '#/' }, 'Voltar à vitrine')));
    return;
  }

  if (mostrarCarregando) montar(raiz, el('p', { class: 'carregando' }, 'Carregando…'));

  try {
    const conteudo = await rota.visao({
      params: new URLSearchParams(consulta),
      caminho,
      args,
      recarregar: () => renderizar(false), // redesenha sem piscar "Carregando…"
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
}

carrinho.aoMudar(atualizarBadge);
atualizarBadge();

window.addEventListener('hashchange', () => {
  renderizar(true);
  window.scrollTo(0, 0);
});

renderizar(true);