# CKStore: loja de teclados mecânicos com pagamentos via Asaas

Loja fictícia de **teclados mecânicos e switches** em **PHP + MySQL**, com API REST própria e integração ao **Asaas (ambiente Sandbox)** para cobranças por **Pix, boleto e cartão de crédito**.

> Projeto de estudo. Roda **somente contra o Sandbox** do Asaas: nenhuma cobrança é real. A classe `Config` recusa iniciar com `APP_ENV=local` apontando para a URL de produção.

---

## Sumário

1. [Funcionalidades e requisitos atendidos](#1-funcionalidades-e-requisitos-atendidos)
2. [Tecnologias](#2-tecnologias)
3. [Arquitetura e padrões de projeto](#3-arquitetura-e-padrões-de-projeto)
4. [Estrutura de pastas](#4-estrutura-de-pastas)
5. [Como rodar localmente](#5-como-rodar-localmente)
6. [Configuração (.env)](#6-configuração-env)
7. [Banco de dados](#7-banco-de-dados)
8. [API REST](#8-api-rest)
9. [Fluxo de pagamento e status](#9-fluxo-de-pagamento-e-status)
10. [Segurança](#10-segurança)
11. [Testes realizados](#11-testes-realizados)
12. [Limitações conhecidas](#12-limitações-conhecidas)
13. [Referências](#13-referências)

---

## 1. Funcionalidades e requisitos atendidos

| Requisito | O que foi feito | Onde |
|---|---|---|
| **RF01** Listar produtos | Vitrine com filtro por categoria; só produtos ativos | `ProdutoController`, `ProdutoService`, `ProdutoRepository`, `views/catalogo.js` |
| **RF02** Quantidades, subtotal e total | Cálculo **sempre no backend**, com preços do banco; o front envia só `produto_id` e `quantidade` | `PedidoService::calcular`, `ItemCalculado`, `ResumoPedido` |
| **RF03** Criar pedido | Transação com trava de estoque (`SELECT ... FOR UPDATE`) | `PedidoService::criar`, `Transacao` |
| **RF04** Gerar cobrança no Asaas | Pix, boleto e cartão (link seguro do Asaas) | `PagamentoService`, `AsaasGateway`, `AsaasClient` |
| **RF05** Exibir instruções e resultado | QR Code Pix + copia e cola, linha digitável + PDF do boleto, link do cartão | `views/pedido.js` |
| **RF06** Status confiável | Webhook **e** consulta direta ao Asaas (não depende só do navegador) | `WebhookService`, `SincronizacaoService`, `ConciliacaoService` |
| **RF07** Idempotência e reentregas | `id` do evento como chave `UNIQUE`; transições condicionais; status nunca regride | `EventoPagamentoRepository`, `ConciliacaoService`, `PoliticaDeStatus` |

---

## 2. Tecnologias

- **PHP 8.1+** (extensões `pdo_mysql`, `curl`, `mbstring`, `json`)
- **MySQL / MariaDB** (desenvolvido com MariaDB 10.4 do XAMPP)
- **Composer** com autoload PSR-4 e [`vlucas/phpdotenv`](https://github.com/vlucas/phpdotenv)
- **Front-end:** HTML + JavaScript puro (módulos ES), sem framework nem build
- **Asaas Sandbox:** API v3

---

## 3. Arquitetura e padrões de projeto

```
Navegador / Postman
      │ HTTP
      ▼
public/index.php ─► Router ─► Controller        interface: só lida com HTTP
                                  │
                                  ▼
                               Service          regra de negócio
                               │      │
                               ▼      ▼
                       Repository   PaymentGateway (interface)
                       (PDO/MySQL)        │
                                          ▼
                                    AsaasGateway ─► AsaasClient (cURL) ─► API do Asaas
```

Cada camada só conhece a de baixo: o Controller nunca toca em PDO ou cURL, e o Service não sabe o que é `$_POST`.

| Padrão | Onde | Motivo |
|---|---|---|
| Front Controller + Router | `public/index.php`, `Router` | Ponto único de entrada e tratamento central de erros |
| Repository | `*Repository` | Isola o SQL da regra de negócio |
| Service Layer | `*Service` | Concentra regras (cálculo, validação, fluxo de pagamento) |
| **Adapter / Gateway** | `PaymentGateway` → `AsaasGateway` | Trocar de provedor exige apenas um novo adaptador |
| **Strategy** | `PixInstrucoes`, `BoletoInstrucoes`, `CartaoInstrucoes` | Cada forma de pagamento obtém suas instruções de um jeito |
| **Value Object** | `Money` | Dinheiro em centavos inteiros; nunca `float` internamente |
| Injeção de dependência | `routes/api.php` | Montagem manual e preguiçosa; classes fáceis de testar |
| Política de domínio | `PoliticaDeStatus` | Regras de status do Asaas → pedido em um único arquivo |

---

## 4. Estrutura de pastas

```
CKStore/
├── .env.example            modelo de configuração (versionado, sem segredos)
├── .env                    configuração real (NÃO versionado)
├── .gitignore
├── bootstrap.php           autoload, carga do .env e tratamento de erros
├── composer.json
├── README.md
├── database/
│   ├── 01_schema.sql       tabelas (apaga e recria: uso em desenvolvimento)
│   └── 02_seed.sql         18 produtos de exemplo
├── public/                 ÚNICA pasta exposta ao navegador
│   ├── index.php           front controller da API
│   ├── loja.html           página da loja
│   └── assets/
│       ├── style.css, api.js, dom.js, carrinho.js, app.js
│       └── views/          catalogo.js, carrinho.js, checkout.js, pedido.js, formas.js
├── routes/
│   └── api.php             rotas e montagem das dependências
├── src/
│   ├── Config/             Config (.env e validações)
│   ├── Controller/         Produto, Pedido, Pagamento, Webhook
│   ├── Database/           Connection, Transacao, TravaNomeada, BancoIndisponivelException
│   ├── Domain/             Money, Produto, Pedido, Pagamento, FormaPagamento, PoliticaDeStatus, exceções...
│   ├── Gateway/            PaymentGateway, AsaasGateway, AsaasClient, AsaasException
│   │   └── Instrucoes/     Strategy: Pix, Boleto, Cartão
│   ├── Http/               Request, Response, Router, HttpException
│   ├── Repository/         Produto, Pedido, Pagamento, EventoPagamento
│   ├── Service/            Produto, Pedido, Pagamento, Conciliacao, Sincronizacao, Webhook
│   └── Support/            Documento (validação de CPF/CNPJ)
└── storage/logs/           logs da aplicação (ignorados pelo Git)
```

---

## 5. Como rodar localmente

### Pré-requisitos

- PHP 8.1+ com `pdo_mysql`, `curl` e `mbstring` (confira com `php -m`)
- MySQL/MariaDB em execução (por exemplo, o do XAMPP)
- [Composer](https://getcomposer.org)
- Uma conta **Sandbox** no Asaas e a respectiva chave de API (`$aact_hmlg_...`)

### Passo a passo

**1. Instalar as dependências**

```bash
composer install
```

**2. Criar o `.env`**

```bash
cp .env.example .env
```

Edite o `.env` (veja a [seção 6](#6-configuração-env)). A `ASAAS_API_KEY` vai **entre aspas simples**, porque começa com `$`.

**3. Criar o banco e carregar os dados**

```bash
mysql -u root --default-character-set=utf8mb4 -e "source database/01_schema.sql"
mysql -u root --default-character-set=utf8mb4 -e "source database/02_seed.sql"
```

No PowerShell, use o caminho completo do cliente, por exemplo `C:\xampp\mysql\bin\mysql`, e `/` nas barras do `source`.

**4. Subir o servidor**

```bash
php -S localhost:8000 -t public public/index.php
```

**5. Abrir** `http://localhost:8000/` (redireciona para a loja) e conferir a API em `http://localhost:8000/api/health`.

### Dicas para Windows/XAMPP

- **`composer install` falha com "zip extension missing":** no `php.ini`, troque `;extension=zip` por `extension=zip` e abra um novo terminal.
- **Erro de SSL do cURL ("certificate problem"):** baixe o `cacert.pem` e aponte `curl.cainfo` no `php.ini`. Nunca desative a verificação SSL.
- **Antes de desligar ou suspender o PC, pare o MySQL pelo botão Stop do painel do XAMPP.** Um desligamento forçado já corrompeu o InnoDB durante o desenvolvimento.
- Com o servidor embutido do PHP, depois de editar o `.env` não precisa reiniciar (ele é lido a cada requisição). No navegador, use Ctrl+F5 ou "Disable cache" nas ferramentas de desenvolvedor após mudar arquivos JS.

---

## 6. Configuração (.env)

| Variável | Obrigatória | Descrição |
|---|---|---|
| `APP_ENV` | sim | `local` trava a aplicação no Sandbox do Asaas |
| `APP_DEBUG` | não | `true` mostra a mensagem do erro interno na resposta (nunca em produção) |
| `APP_URL` | não | URL base da aplicação |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` | sim | Conexão com o MySQL |
| `DB_PASS` | sim (pode ser vazia) | Senha do MySQL |
| `ASAAS_BASE_URL` | sim | `https://api-sandbox.asaas.com/v3` |
| `ASAAS_API_KEY` | sim | Chave do Sandbox, entre aspas simples. **Fica apenas no backend.** |
| `ASAAS_USER_AGENT` | não | Header `User-Agent` enviado ao Asaas (obrigatório para contas novas) |
| `ASAAS_TIMEOUT` | não | Timeout total, em segundos, das chamadas ao Asaas (padrão 15) |
| `ASAAS_WEBHOOK_TOKEN` | para webhook | De 32 a 255 caracteres, sem espaços, **diferente da API Key**. O webhook só aceita requisições se o token for forte. |

Gerar um token de webhook seguro:

```bash
php -r "echo bin2hex(random_bytes(24));"
```

O `.env` **nunca** é versionado (está no `.gitignore`).

---

## 7. Banco de dados

```
produtos 1──N itens_pedido N──1 pedidos 1──N pagamentos 1──N eventos_pagamento
```

| Tabela | Conteúdo |
|---|---|
| `produtos` | Catálogo. Preço em **centavos** (`preco_centavos`), estoque e flag `ativo` |
| `pedidos` | Dados do comprador, `total_centavos`, `status` e `codigo_publico` (32 caracteres aleatórios, usado nas URLs) |
| `itens_pedido` | Itens com **nome e preço do momento da compra** |
| `pagamentos` | Cobrança do Asaas: forma, status, links, Pix (copia e cola, QR Code), linha digitável |
| `eventos_pagamento` | Histórico de webhooks e consultas; `chave_idempotencia` é `UNIQUE` |

Status do pedido: `PENDENTE`, `PAGO`, `CANCELADO`, `EXPIRADO`, `ESTORNADO`.

Decisões: valores monetários **nunca em float**; chaves estrangeiras com `RESTRICT` (nada financeiro some em cascata); `pagamentos.status` guarda o status do Asaas como veio (`VARCHAR`), porque o provedor pode criar status novos; do cartão, **nada** é armazenado.

---

## 8. API REST

### Convenções

- Corpo e respostas em **JSON UTF-8**. Sucesso: `{"dados": ...}`. Erro: `{"erro": {"mensagem": "...", "detalhes": {...}}}`.
- Valores monetários como `{"centavos": 89990, "formatado": "R$ 899,90"}`.
- Pedidos são identificados por `codigo` (32 caracteres hexadecimais), nunca por id sequencial.
- Corpo de requisição limitado a **64 KB** (413 se exceder).

| Código | Quando |
|---|---|
| 200 / 201 | Sucesso / recurso criado (com header `Location`) |
| 400 | Corpo vazio ou JSON inválido |
| 401 | Token do webhook ausente ou inválido |
| 404 | Rota ou recurso inexistente |
| 405 | Método não permitido (com `metodos_permitidos`) |
| 409 | Conflito de estado (ex.: pedido não está pendente; outra forma de pagamento já ativa) |
| 413 | Corpo grande demais |
| 422 | Dados inválidos (`detalhes` indica campo e motivo) |
| 502 | Falha do provedor de pagamento |
| 503 | Banco de dados fora do ar, ou webhook sem token forte configurado |

### Resumo dos endpoints

| Método e rota | Descrição |
|---|---|
| `GET /api/health` | Verificação de saúde |
| `GET /api/produtos` | Lista produtos ativos (`?categoria=`) |
| `GET /api/produtos/{id}` | Detalha um produto |
| `POST /api/pedidos/calcular` | Calcula subtotais e total (sem criar nada) |
| `POST /api/pedidos` | Cria o pedido e reserva o estoque |
| `GET /api/pedidos/{codigo}` | Consulta o pedido |
| `POST /api/pedidos/{codigo}/pagamento` | Gera a cobrança no Asaas |
| `GET /api/pedidos/{codigo}/pagamento` | Consulta o pagamento (confere o Asaas, no máximo 1 vez a cada 15 s) |
| `POST /api/webhooks/asaas` | Recebe eventos do Asaas (header `asaas-access-token`) |

### `GET /api/produtos`

Parâmetro opcional `categoria`: `teclado`, `switch`, `kit`, `keycap` ou `acessorio`. Categoria inválida retorna **422**.

```json
{
  "total": 17,
  "dados": [
    {
      "id": 1, "sku": "TEC-CK65-ALU",
      "nome": "CK65 Alumínio - Teclado Custom 65% Hot-Swap",
      "descricao": "...", "categoria": "teclado",
      "preco": {"centavos": 89990, "formatado": "R$ 899,90"},
      "estoque": 15, "em_estoque": true
    }
  ]
}
```

### `GET /api/produtos/{id}`

200 com o produto; **404** se não existir ou estiver inativo; **422** se o id não for um inteiro positivo.

### `POST /api/pedidos/calcular`

```json
{"itens": [{"produto_id": 1, "quantidade": 2}, {"produto_id": 6, "quantidade": 3}]}
```

Regras: `produto_id` e `quantidade` precisam ser **inteiros** (1 a 99); no máximo 20 itens; itens repetidos têm as quantidades somadas; produto inativo ou inexistente e estoque insuficiente retornam 422. **Qualquer preço enviado pelo cliente é ignorado.**

```json
{"dados": {
  "itens": [{"produto_id": 1, "sku": "TEC-CK65-ALU", "nome": "...",
             "preco_unitario": {"centavos": 89990, "formatado": "R$ 899,90"},
             "quantidade": 2, "subtotal": {"centavos": 179980, "formatado": "R$ 1.799,80"}}],
  "quantidade_total": 5,
  "total": {"centavos": 200950, "formatado": "R$ 2.009,50"}
}}
```

### `POST /api/pedidos`

```json
{
  "cliente": {"nome": "Joao da Silva", "email": "joao@exemplo.com",
              "cpf_cnpj": "529.982.247-25", "telefone": "(41) 99999-0000"},
  "itens": [{"produto_id": 16, "quantidade": 1}]
}
```

`telefone` é opcional. O CPF/CNPJ é validado pelos dígitos verificadores. A criação roda em **transação**: trava os produtos, revalida o estoque, grava pedido e itens e baixa o estoque. Qualquer falha desfaz tudo.

**201** com `Location: /api/pedidos/{codigo}`. A resposta **não inclui CPF nem e-mail**.

```json
{"dados": {
  "codigo": "3a7b6c07d83538364be239a313607f3f",
  "status": "PENDENTE",
  "cliente": {"nome": "Joao da Silva"},
  "itens": [{"produto_id": 16, "nome": "Removedor de Keycaps e Switches",
             "preco_unitario": {"centavos": 2990, "formatado": "R$ 29,90"},
             "quantidade": 1, "subtotal": {"centavos": 2990, "formatado": "R$ 29,90"}}],
  "total": {"centavos": 2990, "formatado": "R$ 29,90"},
  "criado_em": "2026-12-06 13:18:57"
}}
```

### `GET /api/pedidos/{codigo}`

200 com o pedido; **404** se o código não existir ou tiver formato inválido (a mesma resposta nos dois casos, para não dar pistas).

### `POST /api/pedidos/{codigo}/pagamento`

```json
{"forma_pagamento": "PIX"}
```

Formas: `PIX`, `BOLETO`, `CREDIT_CARD`.

| Resultado | Quando |
|---|---|
| **201** | Cobrança criada |
| **200** | Já existia cobrança em andamento **da mesma forma**: devolve a mesma, sem criar outra (idempotente) |
| **409** | Pedido não está `PENDENTE`, ou há cobrança em andamento de outra forma |
| **422** | Forma inválida, ou o Asaas recusou os dados do comprador |
| **502** | Provedor indisponível. O pedido continua pendente e a chamada pode ser repetida. |

Resposta para Pix (os campos `boleto` e `cartao` substituem `pix` nas outras formas):

```json
{"dados": {
  "forma_pagamento": "PIX", "status": "PENDING",
  "valor": {"centavos": 2990, "formatado": "R$ 29,90"},
  "vencimento": "2026-12-07",
  "fatura_url": "https://...",
  "pix": {"copia_e_cola": "000201...", "qrcode_base64": "iVBOR...", "expira_em": "2026-12-07 23:59:59"}
}}
```

- **Boleto:** `"boleto": {"url": "...", "linha_digitavel": "..."}`
- **Cartão:** `"cartao": {"instrucao": "..."}`. O pagamento é feito na página segura do Asaas (`fatura_url`); **esta API nunca recebe dados de cartão**.

### `GET /api/pedidos/{codigo}/pagamento`

Retorna o pagamento mais recente (mesmo formato acima). Antes de responder, confere o status no Asaas (no máximo uma vez a cada 15 s por pagamento) e atualiza o pedido se houve mudança. **404** se o pedido ainda não tem cobrança.

### `POST /api/webhooks/asaas`

Header obrigatório: `asaas-access-token: <ASAAS_WEBHOOK_TOKEN>`. Corpo no formato do Asaas:

```json
{"id": "evt_...", "event": "PAYMENT_RECEIVED", "dateCreated": "2026-12-06 14:00:00",
 "payment": {"id": "pay_...", "status": "RECEIVED", "externalReference": "<codigo do pedido>"}}
```

| Resposta | Significado |
|---|---|
| 200 `{"recebido": true, "duplicado": false, "estado": "PROCESSADO"}` | Evento aceito. `estado`: `PROCESSADO`, `IGNORADO` ou `ERRO` (anomalia de negócio registrada para revisão manual) |
| 200 `"duplicado": true` | Reentrega de evento já tratado: nada é reprocessado |
| 401 | Token ausente ou inválido |
| 422 | `id` ou `event` inválidos |
| 503 | `ASAAS_WEBHOOK_TOKEN` ausente ou fraco (webhook desativado) |
| 500 / 503 | Falha nossa e temporária: o Asaas reenvia |

---

## 9. Fluxo de pagamento e status

```
Comprador            CKStore (API)                         Asaas
   │ finalizar compra     │                                   │
   │─────────────────────►│ POST /api/pedidos (transação)     │
   │                      │ POST /api/pedidos/{c}/pagamento   │
   │                      │──── busca/cria cliente ──────────►│
   │                      │──── cria cobrança ───────────────►│
   │                      │──── QR Code / linha digitável ───►│
   │◄─────────────────────│ instruções de pagamento           │
   │ paga (Pix/boleto/cartão)                                 │
   │                      │◄──── webhook (evento) ────────────│
   │                      │ ou consulta direta (a cada ≤15 s) │
   │◄─────────────────────│ pedido PAGO                       │
```

O webhook acelera, e a **consulta direta** é a rede de segurança. Ambos usam o mesmo `ConciliacaoService`, então as mesmas regras e a mesma idempotência valem para os dois caminhos.

### Regras de status (`PoliticaDeStatus`)

| Status do Asaas | Efeito no pedido |
|---|---|
| `RECEIVED` | `PENDENTE` → **PAGO** |
| `CONFIRMED` | **Cartão:** → PAGO. **Pix/boleto:** aguarda o `RECEIVED`. |
| `OVERDUE` | `PENDENTE` → **EXPIRADO**, estoque devolvido |
| `DELETED` | `PENDENTE` → **CANCELADO**, estoque devolvido |
| `REFUNDED` | `PAGO` → **ESTORNADO** (sem devolver estoque) |
| `PENDING` e demais | Só registrados no histórico |

Garantias: o status **nunca regride** (um evento antigo reentregue não desfaz um pagamento); o estoque é devolvido **uma única vez**; casos anômalos (pagamento recebido para pedido já expirado, estorno de pedido nunca pago, `externalReference` divergente) não alteram o pedido e ficam registrados como `ERRO` em `eventos_pagamento`.

### Simular um pagamento no Sandbox

Para cobranças Pix e boleto, o Sandbox permite confirmar o pagamento pela API (apenas Sandbox):

```powershell
$key   = (Select-String -Path .env -Pattern '^ASAAS_API_KEY=(.+)$').Matches[0].Groups[1].Value.Trim("'", '"')
$payId = (C:\xampp\mysql\bin\mysql -u root -N -B -e "USE ckstore; SELECT asaas_payment_id FROM pagamentos ORDER BY id DESC LIMIT 1;").Trim()
curl.exe -s -X POST -H "Content-Type: application/json" -H "User-Agent: CKStore-Teste" -H "access_token: $key" -d '{}' "https://api-sandbox.asaas.com/v3/sandbox/payment/$payId/confirm"
```

Com a tela do pedido aberta, em até ~30 s ela muda para **Pago** sem nenhum webhook.

### Webhook real (opcional)

O Asaas só entrega webhooks em URL pública. Para `localhost`, é preciso um túnel (ngrok, cloudflared...). No painel do Sandbox, em *Integrações > Webhooks*, cadastre `https://<seu-tunel>/api/webhooks/asaas`, o mesmo token do `.env` e os eventos de cobrança. Sem túnel, use a consulta direta ou simule eventos com `curl` (ver seção 11).

---

## 10. Segurança

| Medida | Como |
|---|---|
| **API Key só no backend** | Lida do `.env`; vive apenas em `AsaasClient` (com `__debugInfo` que a oculta); nunca chega ao front, aos logs ou ao Git |
| **Segredos fora do Git e fora do webroot** | `.env` ignorado; o servidor expõe apenas `public/` |
| **Trava sandbox/produção** | `Config` recusa chave de um ambiente com URL de outro e `APP_ENV=local` com URL de produção |
| **Preços nunca vêm do front** | O servidor recalcula tudo com os preços do banco (RF02) |
| **Dinheiro sem float** | Centavos inteiros; o valor devolvido pelo Asaas é conferido em centavos |
| **Cartão** | Nunca recebido, trafegado ou armazenado: pagamento na página segura do Asaas |
| **SQL Injection** | Apenas prepared statements com parâmetros |
| **XSS** | Front sem `innerHTML` (texto sempre como texto); URLs externas só `https:`; CSP restritiva em `loja.html` |
| **Validação de entrada** | Tipos estritos, limites (1–99 por item, 20 itens), CPF/CNPJ pelos dígitos verificadores, e-mail, formas de pagamento e status em listas fechadas, corpo limitado a 64 KB |
| **Webhook autenticado** | Token em `hash_equals`; desativado se o token for fraco ou o de exemplo |
| **Idempotência e concorrência** | Chave `UNIQUE` por evento; `UPDATE` condicional; trava de linha e trava nomeada por pedido na criação de cobrança |
| **Falhas do provedor** | Timeouts (5 s para conectar, 15 s no total), erros viram 502/422, `POST` nunca é repetido automaticamente (evita cobrança duplicada), "desfecho incerto" tratado com mensagem própria |
| **Banco indisponível** | Responde 503 com `Retry-After`, sem expor detalhes |
| **Logs sem dados sensíveis** | Só método, caminho, status HTTP, duração e códigos de erro; nunca chave, CPF, e-mail, corpo ou headers |
| **Respostas** | `Cache-Control: no-store`, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`; resposta pública do pedido sem CPF/e-mail; código do pedido aleatório (não enumerável) |

---

## 11. Testes realizados

Testes manuais (PowerShell + `curl.exe` e navegador) executados ao longo do desenvolvimento:

| Área | O que foi verificado |
|---|---|
| Configuração | `.env` carregado sem expor a chave; `.env`/`vendor` fora do Git; trava sandbox/produção |
| Banco | 5 tabelas e 18 produtos; preços corretos em centavos; acentos em UTF-8 |
| API de produtos | Listagem, filtro, 422 (categoria inválida), 404 (inexistente ou inativo) |
| Cálculo (RF02) | Total correto; **preço enviado pelo cliente ignorado**; itens repetidos somados; estoque insuficiente ou zerado; produto inativo; tipos inválidos |
| Pedido (RF03) | Criação com estoque baixado; falha em um item **não grava nada**; validações de CPF, e-mail, nome e telefone; resposta sem dados pessoais; códigos inválidos → 404 |
| Cobrança (RF04/05) | Pix, boleto e cartão no Sandbox; repetir a chamada devolve a mesma cobrança (200); outra forma → 409; pedido cancelado → 409; chave de API inválida → 502 sem vazar a chave, e recuperação depois de restaurá-la |
| Front | Vitrine, carrinho (carrinho adulterado no `localStorage` não altera preço), checkout, tela do pedido, QR Code, botão copiar, erros por campo; o `POST /api/pedidos` enviado pelo navegador **não contém preço** |
| Webhook (RF07), simulado | 401 sem token ou com token errado; evento inválido → 422; fluxo `CREATED` → `CONFIRMED` → `RECEIVED`; **reentrega do mesmo `id` → duplicado**; evento antigo não regride o status; `OVERDUE` devolve o estoque **uma só vez**; pagamento tardio em pedido expirado → `ERRO` para revisão; cobrança desconhecida ignorada; `externalReference` divergente → `ERRO` |
| Consulta direta (RF06) | Pagamento confirmado no Sandbox por API; pedido passou a **PAGO** sem webhook |
| Resiliência | MySQL parado → 503 com `Retry-After`; rota de teste removida → 404; CSP sem violações no console |

Cobrança Pix, simulação de pagamento e conferência de status foram feitas contra o **Sandbox real** do Asaas.

---

## 12. Limitações conhecidas

- **Sem autenticação de usuários nem painel administrativo.** Quem tem o código do pedido acessa o pedido.
- **Sem fila assíncrona** para eventos: o processamento é síncrono, mas só envolve SQL local e é rápido.
- **Pagamento tardio em pedido já expirado** (boleto vencido e pago depois) não reabre o pedido: fica registrado como `ERRO` para conciliação manual.
- **Estoque reservado enquanto o pedido está pendente**, e só devolvido quando a cobrança vence (Pix e cartão: 1 dia; boleto: 3 dias) ou é removida. Não há cancelamento manual pelo comprador.
- **Trocar a forma de pagamento** de um pedido com cobrança em andamento retorna 409 (não há cancelamento de cobrança no Asaas).
- **Dados do cliente no Asaas** não são atualizados quando o CPF já existe lá; o cliente é apenas reaproveitado.
- **Cartão por redirecionamento:** não há parcelamento nem tokenização.
- **CNPJ alfanumérico** (novo formato) não é aceito; apenas o numérico.
- **Servidor embutido do PHP** atende uma requisição por vez: a proteção contra concorrência existe no código, mas não foi demonstrada com carga real.
- **Webhook real em `localhost`** exige túnel público; sem ele, vale a consulta direta.
- **Sem limitação de taxa** própria nas rotas públicas (só a consulta ao Asaas é limitada).
- **Sandbox:** o Pix gerado sem chave Pix cadastrada na conta só pode ser pago até 23:59 do mesmo dia; a latência das chamadas é de 1 a 2 segundos.

---

## 13. Referências

Documentação oficial do Asaas:

- Visão geral: https://docs.asaas.com/docs/visao-geral
- Autenticação: https://docs.asaas.com/docs/authentication-2
- Cobranças via Pix: https://docs.asaas.com/docs/cobrancas-via-pix
- Cobranças via boleto: https://docs.asaas.com/docs/cobrancas-via-boleto
- Cobranças via cartão de crédito: https://docs.asaas.com/docs/cobrancas-via-cartao-de-credito
- Webhooks (introdução): https://docs.asaas.com/docs/about-webhooks
- Receber eventos no endpoint: https://docs.asaas.com/docs/receive-asaas-events-at-your-webhook-endpoint
- Perguntas frequentes de webhooks: https://docs.asaas.com/docs/webhooks-faq
- Eventos de cobrança: https://docs.asaas.com/docs/webhook-para-cobrancas
- Criar webhook pela API: https://docs.asaas.com/docs/criar-novo-webhook-pela-api
- Sandbox (confirmar pagamento): https://docs.asaas.com/reference/confirmar-pagamento
