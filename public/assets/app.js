import { ApiError } from './api.js';
import { carrinho } from './carrinho.js';
import { el, montar } from './dom.js';
import { visaoCarrinho } from './views/carrinho.js';
import { visaoCatalogo } from './views/catalogo.js';

const raiz = document.getElementById('app');
const badge = document.getElementById('badge-carrinho');

// Rotas: o padrão é comparado com o caminho do hash (ex.: "#/carrinho" -> "/carrinho").
// A 3F-2 acrescentará aqui o checkout e a tela do pedido.
const rotas = [
  { padrao: /^\/$/, visao: visaoCatalogo },
  { padrao: /^\/carrinho$/, visao: visaoCarrinho },
];

let navegacao = 0; // descarta respostas de navegações antigas

async function renderizar(mostrarCarregando = true) {
  const id = ++navegacao;
  const [caminhoBruto, consulta = ''] = (location.hash.slice(1) || '/').split('?');
  const caminho = caminhoBruto || '/';
  const rota = rotas.find((r) => r.padrao.test(caminho));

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
      recarregar: () => renderizar(false), // redesenha sem piscar "Carregando…"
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
    el('button', { type: 'button', class: 'btn', onclick: () => renderizar(true) }, 'Tentar novamente'));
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