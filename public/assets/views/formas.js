import { el } from '../dom.js';

export const FORMAS = [
  { valor: 'PIX', titulo: 'Pix', texto: 'QR Code e código "copia e cola".' },
  { valor: 'BOLETO', titulo: 'Boleto', texto: 'Vence em 3 dias. A confirmação depende da compensação bancária.' },
  {
    valor: 'CREDIT_CARD',
    titulo: 'Cartão de crédito',
    texto: 'Você informa os dados na página segura do Asaas. Esta loja nunca vê o número do cartão.',
  },
];

export function seletorDeForma() {
  return el('fieldset', { class: 'formas' },
    el('legend', {}, 'Forma de pagamento'),
    FORMAS.map((f, i) => el('label', { class: 'forma' },
      el('input', { type: 'radio', name: 'forma', value: f.valor, checked: i === 0 }),
      el('span', {}, el('strong', {}, f.titulo), el('small', {}, f.texto)))));
}

export function formaSelecionada(form) {
  return new FormData(form).get('forma');
}