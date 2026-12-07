import { api, ApiError } from '../api.js';
import { el } from '../dom.js';
import { formaSelecionada, seletorDeForma } from './formas.js';

const STATUS = {
  PENDENTE: ['Aguardando pagamento', 'pendente'],
  PAGO: ['Pago', 'pago'],
  CANCELADO: ['Cancelado', 'cancelado'],
  EXPIRADO: ['Expirado', 'cancelado'],
  ESTORNADO: ['Estornado', 'cancelado'],
};

const BASE64 = /^[A-Za-z0-9+/=]+$/;
const INTERVALO_STATUS_MS = 15000;

/** Só aceita links https. Qualquer outra coisa (javascript:, data:, http:) é descartada. */
function urlSegura(valor) {
  try {
    const url = new URL(String(valor));

    return url.protocol === 'https:' ? url.href : null;
  } catch {
    return null;
  }
}

function formatarData(texto) {
  const data = new Date(String(texto).replace(' ', 'T'));

  return Number.isNaN(data.getTime()) ? String(texto) : data.toLocaleString('pt-BR');
}

function copiarComFallback(texto) {
  const area = el('textarea', { readonly: true, style: 'position:fixed;opacity:0' }, texto);
  document.body.append(area);
  area.select();

  let ok = false;
  try {
    ok = document.execCommand('copy');
  } catch {
    ok = false;
  }

  area.remove();

  return ok;
}

async function copiar(texto, botao) {
  let ok = false;

  try {
    await navigator.clipboard.writeText(texto);
    ok = true;
  } catch {
    ok = copiarComFallback(texto);
  }

  const original = botao.textContent;
  botao.textContent = ok ? 'Copiado ✓' : 'Selecione e copie manualmente';
  setTimeout(() => { botao.textContent = original; }, 1800);
}

function blocoCodigo(rotulo, texto) {
  const botao = el('button', { type: 'button', class: 'btn', onclick: () => copiar(texto, botao) }, 'Copiar');

  return el('div', { class: 'bloco-codigo' },
    el('label', {}, rotulo),
    el('textarea', { class: 'codigo', readonly: true, rows: 4, onfocus: (e) => e.target.select() }, texto),
    botao);
}

function botaoAtualizar(ctx, rotulo = 'Atualizar') {
  return el('button', { type: 'button', class: 'btn', onclick: () => ctx.recarregar() }, rotulo);
}

function linkExterno(href, rotulo, comoBotao = false) {
  const seguro = urlSegura(href);

  return seguro && el('a', {
    class: comoBotao ? 'btn' : null,
    href: seguro,
    target: '_blank',
    rel: 'noopener noreferrer',
  }, rotulo);
}

function blocoPix(pagamento, ctx) {
  const pix = pagamento.pix ?? {};
  const qrValido = typeof pix.qrcode_base64 === 'string' && BASE64.test(pix.qrcode_base64);

  if (!qrValido && !pix.copia_e_cola) {
    return [
      el('h2', {}, 'Pague com Pix'),
      el('p', {}, 'Ainda estamos obtendo o QR Code no provedor de pagamento. Tente atualizar em instantes.'),
      botaoAtualizar(ctx),
    ];
  }

  return [
    el('h2', {}, 'Pague com Pix'),
    el('p', {}, 'Abra o app do seu banco, escolha pagar com Pix e leia o QR Code ou use o código "copia e cola".'),
    qrValido && el('img', {
      class: 'qr',
      src: 'data:image/png;base64,' + pix.qrcode_base64,
      alt: 'QR Code para pagamento via Pix',
      width: 220,
      height: 220,
    }),
    pix.copia_e_cola && blocoCodigo('Pix copia e cola', pix.copia_e_cola),
    pix.expira_em && el('p', { class: 'nota' }, 'Válido até ' + formatarData(pix.expira_em)),
  ];
}

function blocoBoleto(pagamento, ctx) {
  const boleto = pagamento.boleto ?? {};

  return [
    el('h2', {}, 'Pague com boleto'),
    pagamento.vencimento && el('p', {}, 'Vencimento: ' + formatarData(pagamento.vencimento)),
    boleto.linha_digitavel
      ? blocoCodigo('Linha digitável', boleto.linha_digitavel)
      : el('p', {}, 'Ainda estamos obtendo a linha digitável. Tente atualizar em instantes.'),
    linkExterno(boleto.url, 'Abrir boleto (PDF)', true),
    !boleto.linha_digitavel && botaoAtualizar(ctx),
  ];
}

function blocoCartao(pagamento) {
  return [
    el('h2', {}, 'Pague com cartão de crédito'),
    el('p', {}, 'Você será levado à página segura do Asaas para informar os dados do cartão. Esta loja não recebe nem armazena o número do cartão.'),
    linkExterno(pagamento.fatura_url, 'Pagar com cartão', true),
  ];
}

function formularioCobranca(codigo, ctx) {
  const erro = el('p', { class: 'erro', role: 'alert' });
  const botao = el('button', { type: 'submit', class: 'btn' }, 'Gerar cobrança');

  const formulario = el('form', {
    class: 'form',
    onsubmit: async (evento) => {
      evento.preventDefault();

      if (botao.disabled) return;

      const forma = formaSelecionada(evento.currentTarget);
      botao.disabled = true;
      botao.textContent = 'Gerando cobrança…';
      erro.textContent = '';

      try {
        await api.criarPagamento(codigo, forma);
        ctx.recarregar();
      } catch (e) {
        // 409: já existe cobrança (ou o status mudou). Recarregar mostra o estado real.
        if (e instanceof ApiError && e.status === 409) {
          ctx.recarregar();
          return;
        }

        erro.textContent = e instanceof ApiError ? e.message : 'Não foi possível gerar a cobrança.';
        botao.disabled = false;
        botao.textContent = 'Gerar cobrança';
      }
    },
  }, seletorDeForma(), erro, botao);

  return formulario;
}

function secaoPagamento(pedido, pagamento, ctx) {
  const caixa = (...filhos) => el('section', { class: 'caixa' }, ...filhos);

  if (pedido.status === 'PAGO') {
    return caixa(
      el('h2', {}, 'Pagamento confirmado ✓'),
      el('p', {}, 'Obrigado pela compra! Recebemos o seu pagamento.'),
      el('a', { class: 'btn', href: '#/' }, 'Continuar comprando'));
  }

  if (pedido.status !== 'PENDENTE') {
    return caixa(
      el('h2', {}, 'Este pedido não está mais aguardando pagamento'),
      el('a', { class: 'btn', href: '#/' }, 'Voltar à vitrine'));
  }

    // Pagamento confirmado, mas ainda aguardando compensação (ex.: Pix/boleto em CONFIRMED).
  if (pagamento !== null && pagamento.status === 'CONFIRMED') {
    return caixa(
      el('h2', {}, 'Pagamento confirmado'),
      el('p', {}, 'Recebemos a confirmação do seu pagamento e estamos aguardando a compensação. Esta página será atualizada automaticamente.'));
  }

  // Pedido pendente sem cobrança ativa: oferece (re)tentar.
  if (pagamento === null || pagamento.status !== 'PENDING') {
    return caixa(
      el('h2', {}, 'Escolha como pagar'),
      ctx.params.get('aviso') === 'cobranca' && el('p', { class: 'erro' },
        'Seu pedido foi criado, mas não conseguimos gerar a cobrança agora. Escolha a forma de pagamento para tentar de novo.'),
      formularioCobranca(pedido.codigo, ctx));
  }

  const blocos = {
    PIX: () => blocoPix(pagamento, ctx),
    BOLETO: () => blocoBoleto(pagamento, ctx),
    CREDIT_CARD: () => blocoCartao(pagamento),
  };

  const montarBloco = blocos[pagamento.forma_pagamento] ?? (() => []);

  return caixa(
    ...montarBloco(),
    el('p', { class: 'nota' }, 'Valor da cobrança: ', el('strong', {}, pagamento.valor.formatado)),
    pagamento.forma_pagamento !== 'CREDIT_CARD' && linkExterno(pagamento.fatura_url, 'Abrir a página de pagamento do Asaas'));
}

function resumoPedido(pedido, ctx) {
  return el('aside', { class: 'resumo' },
    el('h2', {}, 'Resumo'),
    el('ul', { class: 'lista-resumo' },
      pedido.itens.map((i) => el('li', {},
        el('span', {}, `${i.quantidade} × ${i.nome}`),
        el('strong', {}, i.subtotal.formatado)))),
    el('p', { class: 'total' }, 'Total: ', el('strong', {}, pedido.total.formatado)),
    el('button', { type: 'button', class: 'btn-link', onclick: () => ctx.recarregar() }, 'Atualizar status'),
    el('p', { class: 'nota' }, 'Esta página verifica o status automaticamente.'));
}

export async function visaoPedido(ctx) {
  const [codigo] = ctx.args;

  // Primeiro o pagamento: essa chamada confere o Asaas e atualiza o pedido, que lemos em seguida.
  const pagamento = await api.pagamento(codigo).catch((e) => {
    if (e instanceof ApiError && e.status === 404) return null; // pedido ainda sem cobrança
    throw e;
  });
  const pedido = await api.pedido(codigo);

  // Enquanto aguarda pagamento, confere o status de tempos em tempos.
  if (pedido.status === 'PENDENTE') {
    const timer = setInterval(async () => {
      try {
        await api.pagamento(codigo).catch(() => null); // dispara a conferência no Asaas (limitada no servidor)
        const atual = await api.pedido(codigo);

        if (atual.status !== 'PENDENTE') ctx.recarregar();
      } catch {
        // falha momentânea: tenta de novo no próximo ciclo
      }
    }, INTERVALO_STATUS_MS);

    ctx.aoSair(() => clearInterval(timer));
  }

  const [rotulo, classe] = STATUS[pedido.status] ?? [pedido.status, 'pendente'];

  return el('section', {},
    el('div', { class: 'cabecalho-pedido' },
      el('h1', {}, 'Pedido #' + pedido.codigo.slice(0, 8).toUpperCase()),
      el('span', { class: 'status ' + classe }, rotulo)),
    el('div', { class: 'layout-carrinho' },
      secaoPagamento(pedido, pagamento, ctx),
      resumoPedido(pedido, ctx)),
    el('p', { class: 'nota' }, 'Guarde o endereço desta página: ele é a forma de acompanhar este pedido.'));
}