/** Cria um elemento. Filhos de texto entram como texto puro (sem interpretar HTML). */
export function el(tag, props = {}, ...filhos) {
  const no = document.createElement(tag);

  for (const [chave, valor] of Object.entries(props)) {
    if (valor === null || valor === undefined || valor === false) continue;

    if (chave === 'class') no.className = valor;
    else if (chave.startsWith('on') && typeof valor === 'function') no.addEventListener(chave.slice(2), valor);
    else if (valor === true) no.setAttribute(chave, '');
    else no.setAttribute(chave, String(valor));
  }

  for (const filho of filhos.flat()) {
    if (filho === null || filho === undefined || filho === false) continue;
    no.append(filho);
  }

  return no;
}

export function montar(raiz, ...filhos) {
  raiz.replaceChildren(...filhos.flat().filter((f) => f !== null && f !== undefined && f !== false));
}