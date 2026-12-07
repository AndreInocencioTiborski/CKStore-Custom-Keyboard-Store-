// Ícones em SVG criados com a API do DOM (sem innerHTML), compatíveis com a CSP da loja.
const NS = 'http://www.w3.org/2000/svg';

const FORMAS = {
  carrinho: [
    ['path', { d: 'M3 4h2l2.4 10.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 1.9-1.4L21 8H6' }],
    ['circle', { cx: 9.5, cy: 20, r: 1.4 }],
    ['circle', { cx: 17.5, cy: 20, r: 1.4 }],
  ],
  filtro: [['path', { d: 'M4 5h16l-6 7.5V19l-4-2v-4.5z' }]],
  teclado: [
    ['rect', { x: 2, y: 6, width: 20, height: 12, rx: 2 }],
    ['path', { d: 'M6 10h.01M10 10h.01M14 10h.01M18 10h.01M7 14h10' }],
  ],
  switch: [
    ['rect', { x: 5, y: 5, width: 14, height: 14, rx: 2 }],
    ['path', { d: 'M12 9v6M9 12h6' }],
  ],
  kit: [
    ['path', { d: 'M21 8l-9-5-9 5v8l9 5 9-5z' }],
    ['path', { d: 'M3 8l9 5 9-5M12 13v8' }],
  ],
  keycap: [
    ['rect', { x: 4, y: 4, width: 16, height: 16, rx: 3 }],
    ['rect', { x: 8, y: 8, width: 8, height: 8, rx: 1.5 }],
  ],
  acessorio: [
    ['path', { d: 'M9 3v5M15 3v5M7 8h10v3a5 5 0 0 1-10 0zM12 16v5' }],
  ],
};

export function icone(nome, tamanho = 20) {
  const svg = document.createElementNS(NS, 'svg');

  const atributos = {
    viewBox: '0 0 24 24',
    width: tamanho,
    height: tamanho,
    fill: 'none',
    stroke: 'currentColor',
    'stroke-width': 2,
    'stroke-linecap': 'round',
    'stroke-linejoin': 'round',
    'aria-hidden': 'true',
    focusable: 'false',
  };

  for (const [chave, valor] of Object.entries(atributos)) {
    svg.setAttribute(chave, String(valor));
  }

  for (const [tag, props] of FORMAS[nome] ?? []) {
    const no = document.createElementNS(NS, tag);

    for (const [chave, valor] of Object.entries(props)) {
      no.setAttribute(chave, String(valor));
    }

    svg.append(no);
  }

  return svg;
}
