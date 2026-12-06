import { api, ApiError } from '../api.js';
import { carrinho } from '../carrinho.js';
import { el } from '../dom.js';
import { formaSelecionada, seletorDeForma } from './formas.js';

function voltarAoCarrinho() {
  location.replace('#/carrinho');
  return el('p', { class: 'carregando' }, 'Redirecionando…');
}

function campo(rotulo, nome, atributos) {
  const erro = el('span', { class: 'erro-campo', id: `erro-${nome}`, role: 'alert' });
  const input = el('input', { id: `campo-${nome}`, name: nome, 'aria-describedby': `erro-${nome}`, ...atributos });

  return { input, erro, raiz: el('div', { class: 'campo' }, el('label', { for: `campo-${nome}` }, rotulo), input, erro) };
}

export async function visaoCheckout() {
  const itens = carrinho.itens();

  if (itens.length === 0) return voltarAoCarrinho();

  // O total exibido vem do servidor. Se o carrinho estiver inválido, volta para corrigir.
  let resumo;
  try {
    resumo = await api.calcular(itens);
  } catch (e) {
    if (e instanceof ApiError && e.status === 422) return voltarAoCarrinho();
    throw e;
  }

  const campos = {
    nome: campo('Nome completo', 'nome', { type: 'text', autocomplete: 'name', required: true, maxlength: 120 }),
    email: campo('E-mail', 'email', { type: 'email', autocomplete: 'email', required: true, maxlength: 150 }),
    cpf_cnpj: campo('CPF ou CNPJ', 'cpf_cnpj', {
      type: 'text', inputmode: 'numeric', autocomplete: 'off', required: true, maxlength: 18,
      placeholder: '000.000.000-00',
    }),
    telefone: campo('Telefone com DDD (opcional)', 'telefone', {
      type: 'tel', autocomplete: 'tel', maxlength: 15, placeholder: '(41) 99999-0000',
    }),
  };

  const aviso = el('div', { class: 'erro', role: 'alert' });
  const botao = el('button', { type: 'submit', class: 'btn' }, 'Confirmar e pagar');
  let enviando = false;

  function limparErros() {
    aviso.replaceChildren();
    Object.values(campos).forEach((c) => { c.erro.textContent = ''; });
  }

  function mostrarErros(detalhes) {
    let problemaNoCarrinho = false;
    const gerais = [];

    for (const [chave, mensagem] of Object.entries(detalhes)) {
      const nome = chave.startsWith('cliente.') ? chave.slice('cliente.'.length) : null;

      if (nome !== null && Object.hasOwn(campos, nome)) campos[nome].erro.textContent = mensagem;
      else if (chave.startsWith('itens')) problemaNoCarrinho = true;
      else gerais.push(mensagem);
    }

    if (problemaNoCarrinho) {
      aviso.append('Há itens indisponíveis ou sem estoque suficiente. ', el('a', { href: '#/carrinho' }, 'Revise o carrinho.'));
    }

    gerais.forEach((m) => aviso.append(el('p', {}, m)));
  }

  function mostrarFalha(e) {
    if (e instanceof ApiError && e.status === 422) {
      mostrarErros(e.detalhes);
      return;
    }

    aviso.append(e instanceof ApiError ? e.message : 'Não foi possível concluir o pedido. Tente novamente.');
  }

  async function enviar(evento) {
    evento.preventDefault();

    if (enviando) return;
    enviando = true;

    limparErros();
    botao.disabled = true;
    botao.textContent = 'Processando…';

    const forma = formaSelecionada(evento.currentTarget);
    const cliente = {
      nome: campos.nome.input.value.trim(),
      email: campos.email.input.value.trim(),
      cpf_cnpj: campos.cpf_cnpj.input.value.trim(),
    };
    const telefone = campos.telefone.input.value.trim();
    if (telefone !== '') cliente.telefone = telefone;

    // 1) Cria o pedido (reserva o estoque). Se falhar, nada foi criado.
    let pedido;
    try {
      pedido = await api.criarPedido(cliente, itens);
    } catch (e) {
      mostrarFalha(e);
      enviando = false;
      botao.disabled = false;
      botao.textContent = 'Confirmar e pagar';
      return;
    }

    // O pedido existe: o carrinho já cumpriu seu papel.
    carrinho.limpar();

    // 2) Gera a cobrança. Se falhar, a tela do pedido oferece tentar de novo.
    let sufixo = '';
    try {
      await api.criarPagamento(pedido.codigo, forma);
    } catch {
      sufixo = '?aviso=cobranca';
    }

    location.hash = `#/pedido/${pedido.codigo}${sufixo}`;
  }

  const formulario = el('form', { class: 'form', onsubmit: enviar },
    el('h2', {}, 'Seus dados'),
    campos.nome.raiz, campos.email.raiz, campos.cpf_cnpj.raiz, campos.telefone.raiz,
    seletorDeForma(),
    aviso,
    botao);

  const resumoLateral = el('aside', { class: 'resumo' },
    el('h2', {}, 'Resumo do pedido'),
    el('ul', { class: 'lista-resumo' },
      resumo.itens.map((i) => el('li', {},
        el('span', {}, `${i.quantidade} × ${i.nome}`),
        el('strong', {}, i.subtotal.formatado)))),
    el('p', { class: 'total' }, 'Total: ', el('strong', {}, resumo.total.formatado)),
    el('p', { class: 'nota' }, 'O valor é calculado pelo servidor e conferido de novo ao confirmar.'),
    el('a', { href: '#/carrinho' }, 'Voltar ao carrinho'));

  return el('section', {},
    el('h1', {}, 'Finalizar compra'),
    el('div', { class: 'layout-carrinho' }, formulario, resumoLateral));
}