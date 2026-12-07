-- ============================================================
-- CKStore - Schema do banco (MySQL/MariaDB)
-- Valores monetários SEMPRE em centavos (INT), nunca FLOAT.
-- ATENÇÃO: este script APAGA e recria as tabelas (uso em desenvolvimento).
-- ============================================================

CREATE DATABASE IF NOT EXISTS ckstore
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE ckstore;
SET NAMES utf8mb4;

-- Ordem inversa das dependências (FKs)
DROP TABLE IF EXISTS eventos_pagamento;
DROP TABLE IF EXISTS pagamentos;
DROP TABLE IF EXISTS itens_pedido;
DROP TABLE IF EXISTS pedidos;
DROP TABLE IF EXISTS produtos;

-- ------------------------------------------------------------
-- Catálogo
-- ------------------------------------------------------------
CREATE TABLE produtos (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    sku             VARCHAR(40)  NOT NULL,
    nome            VARCHAR(150) NOT NULL,
    descricao       TEXT NULL,
    categoria       ENUM('teclado','switch','kit','keycap','acessorio') NOT NULL,
    preco_centavos  INT UNSIGNED NOT NULL,
    estoque         INT UNSIGNED NOT NULL DEFAULT 0,
    ativo           TINYINT(1)   NOT NULL DEFAULT 1,
    criado_em       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_produtos_sku (sku),
    KEY idx_produtos_categoria_ativo (categoria, ativo),
    CONSTRAINT chk_produtos_preco CHECK (preco_centavos > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Pedidos
-- ------------------------------------------------------------
CREATE TABLE pedidos (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    codigo_publico      CHAR(32)     NOT NULL,           -- usado nas URLs (gerado no PHP)
    cliente_nome        VARCHAR(120) NOT NULL,
    cliente_email       VARCHAR(150) NOT NULL,
    cliente_cpf_cnpj    VARCHAR(14)  NOT NULL,           -- somente dígitos
    cliente_telefone    VARCHAR(15)  NULL,
    asaas_customer_id   VARCHAR(50)  NULL,
    status              ENUM('PENDENTE','PAGO','CANCELADO','EXPIRADO','ESTORNADO')
                        NOT NULL DEFAULT 'PENDENTE',
    total_centavos      INT UNSIGNED NOT NULL,
    criado_em           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_pedidos_codigo (codigo_publico),
    KEY idx_pedidos_status (status),
    CONSTRAINT chk_pedidos_total CHECK (total_centavos > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Itens do pedido (guarda "foto" do nome e do preço na hora da compra)
-- ------------------------------------------------------------
CREATE TABLE itens_pedido (
    id                       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pedido_id                INT UNSIGNED NOT NULL,
    produto_id               INT UNSIGNED NOT NULL,
    nome_produto             VARCHAR(150) NOT NULL,
    preco_unitario_centavos  INT UNSIGNED NOT NULL,
    quantidade               INT UNSIGNED NOT NULL,
    subtotal_centavos        INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_itens_pedido_produto (pedido_id, produto_id),
    KEY idx_itens_produto (produto_id),
    CONSTRAINT fk_itens_pedido  FOREIGN KEY (pedido_id)  REFERENCES pedidos (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_itens_produto FOREIGN KEY (produto_id) REFERENCES produtos (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_itens_quantidade CHECK (quantidade > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Pagamentos (cobranças geradas no Asaas)
-- ------------------------------------------------------------
CREATE TABLE pagamentos (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pedido_id           INT UNSIGNED NOT NULL,
    asaas_payment_id    VARCHAR(50)  NOT NULL,
    forma_pagamento     ENUM('PIX','BOLETO','CREDIT_CARD') NOT NULL,
    status              VARCHAR(40)  NOT NULL DEFAULT 'PENDING',  -- status do Asaas, como veio
    valor_centavos      INT UNSIGNED NOT NULL,
    vencimento          DATE NULL,
    fatura_url          VARCHAR(500) NULL,        -- página de pagamento hospedada pelo Asaas
    boleto_url          VARCHAR(500) NULL,
        boleto_linha_digitavel VARCHAR(60) NULL,  -- linha digitável do boleto
    pix_payload         TEXT NULL,                -- "copia e cola"
    pix_qrcode_base64   MEDIUMTEXT NULL,
    pix_expira_em       DATETIME NULL,
    cartao_bandeira     VARCHAR(20) NULL,         -- apenas bandeira e 4 últimos dígitos
    cartao_ultimos4     CHAR(4) NULL,             -- NUNCA número completo nem CVV
    pago_em             DATETIME NULL,
        ultima_consulta_em  DATETIME NULL,        -- controle de frequência das consultas ao Asaas
    criado_em           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_pagamentos_asaas (asaas_payment_id),
    KEY idx_pagamentos_pedido (pedido_id),
    CONSTRAINT fk_pagamentos_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_pagamentos_valor CHECK (valor_centavos > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Eventos de pagamento (histórico + idempotência)
-- ------------------------------------------------------------
CREATE TABLE eventos_pagamento (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pagamento_id        INT UNSIGNED NULL,            -- NULL se o evento chegar de cobrança desconhecida
    asaas_payment_id    VARCHAR(50)  NULL,
    tipo_evento         VARCHAR(60)  NOT NULL,        -- ex.: PAYMENT_RECEIVED
    chave_idempotencia  VARCHAR(191) NOT NULL,
    origem              ENUM('WEBHOOK','CONSULTA_API') NOT NULL DEFAULT 'WEBHOOK',
    payload_json        JSON NULL,
    status_processamento ENUM('RECEBIDO','PROCESSADO','IGNORADO','ERRO') NOT NULL DEFAULT 'RECEBIDO',
    erro                VARCHAR(255) NULL,
    recebido_em         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processado_em       DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_eventos_idempotencia (chave_idempotencia),
    KEY idx_eventos_pagamento (pagamento_id),
    KEY idx_eventos_asaas_payment (asaas_payment_id),
    CONSTRAINT fk_eventos_pagamento FOREIGN KEY (pagamento_id) REFERENCES pagamentos (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;