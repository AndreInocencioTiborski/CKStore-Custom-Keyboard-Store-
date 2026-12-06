export class ApiError extends Error {
  constructor(status, mensagem, detalhes = {}) {
    super(mensagem);
    this.status = status;
    this.detalhes = detalhes;
  }
}

async function requisitar(metodo, caminho, corpo) {
  const opcoes = {
    method: metodo,
    headers: { Accept: 'application/json' },
    signal: AbortSignal.timeout(30000), // criar cobrança no Sandbox pode levar alguns segundos
  };

  if (corpo !== undefined) {
    opcoes.headers['Content-Type'] = 'application/json';
    opcoes.body = JSON.stringify(corpo);
  }

  let resposta;
  try {
    resposta = await fetch(caminho, opcoes);
  } catch (e) {
    throw new ApiError(
      0,
      e?.name === 'TimeoutError'
        ? 'O servidor demorou demais para responder. Tente novamente.'
        : 'Não foi possível conectar ao servidor. Verifique sua conexão.'
    );
  }

  let json = null;
  try {
    json = await resposta.json();
  } catch {
    // corpo que não é JSON: tratado abaixo
  }

  if (!resposta.ok) {
    const erro = json?.erro ?? {};
    throw new ApiError(resposta.status, erro.mensagem ?? 'Erro inesperado.', erro.detalhes ?? {});
  }

  return json?.dados ?? json;
}

const pedidoUrl = (codigo) => `/api/pedidos/${encodeURIComponent(codigo)}`;

export const api = {
  produtos: (categoria) =>
    requisitar('GET', '/api/produtos' + (categoria ? '?categoria=' + encodeURIComponent(categoria) : '')),
  calcular: (itens) => requisitar('POST', '/api/pedidos/calcular', { itens }),

  criarPedido: (cliente, itens) => requisitar('POST', '/api/pedidos', { cliente, itens }),
  pedido: (codigo) => requisitar('GET', pedidoUrl(codigo)),
  pagamento: (codigo) => requisitar('GET', pedidoUrl(codigo) + '/pagamento'),
  criarPagamento: (codigo, forma) =>
    requisitar('POST', pedidoUrl(codigo) + '/pagamento', { forma_pagamento: forma }),
};