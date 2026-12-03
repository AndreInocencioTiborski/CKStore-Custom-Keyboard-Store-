USE ckstore;
SET NAMES utf8mb4;

INSERT INTO produtos (sku, nome, descricao, categoria, preco_centavos, estoque, ativo) VALUES
-- Teclados
('TEC-CK65-ALU',  'CK65 Alumínio - Teclado Custom 65% Hot-Swap', 'Teclado custom 65% com case em alumínio, hot-swap 5 pinos, PCB com RGB. Vendido sem switches e sem keycaps.', 'teclado', 89990, 15, 1),
('TEC-CK75-GSK',  'CK75 Gasket - Teclado Custom 75% Hot-Swap', 'Teclado 75% com gasket mount, placa de poliestireno e espumas de som. Vendido sem switches.', 'teclado', 74990, 12, 1),
('TEC-CK60-ACR',  'CK60 Acrílico - Teclado 60% Hot-Swap RGB', 'Teclado 60% com case em acrílico translúcido e iluminação RGB. Ótimo para começar no hobby.', 'teclado', 34990, 25, 1),
('TEC-CKTKL-PRO', 'CKTKL Pro - Teclado TKL Sem Fio', 'Teclado TKL gasket mount com Bluetooth 5.1, 2.4 GHz e USB-C, bateria de 4000 mAh.', 'teclado', 119990, 8, 1),
('TEC-CK80-OLD',  'CK80 Clássico - Teclado 80% (descontinuado)', 'Modelo descontinuado, mantido apenas para testes de validação (produto inativo).', 'teclado', 49990, 3, 0),

-- Switches (packs de 35 unidades)
('SW-LIN-RCRM',   'Switch Linear Red Cream - Pack 35 un', 'Linear, 45 gf, base e topo de POM. Suave e silencioso.', 'switch', 6990, 100, 1),
('SW-LIN-SILK',   'Switch Linear Silk Pro Lubrificado - Pack 35 un', 'Linear, 62 gf, lubrificado de fábrica, molas de duplo estágio.', 'switch', 11990, 60, 1),
('SW-LIN-SPDS',   'Switch Linear Speed Silver - Pack 35 un', 'Linear, 45 gf, curso reduzido (1,2 mm). Indicado para jogos.', 'switch', 9990, 40, 1),
('SW-TAC-BRWN',   'Switch Tátil Brown Pro - Pack 35 un', 'Tátil, 55 gf, feedback leve no meio do curso. Bom para digitação.', 'switch', 8990, 80, 1),
('SW-TAC-PNDA',   'Switch Tátil Panda - Pack 35 un', 'Tátil, 67 gf, bump pronunciado e topo em polímero transparente.', 'switch', 14990, 30, 1),
('SW-CLK-BLJD',   'Switch Clicky Blue Jade - Pack 35 un', 'Clicky, 60 gf, estalo audível característico.', 'switch', 7490, 50, 1),

-- Kits
('KIT-65-COMP',   'Kit Completo 65% (case + 70 switches lineares + keycaps PBT)', 'Tudo para montar um 65%: teclado barebone, 70 switches lineares e keycaps PBT.', 'kit', 129990, 6, 1),
('KIT-LUBE',      'Kit de Lubrificação de Switches', 'Lubrificante para switches, pincel, abridor de switch e bancada de apoio.', 'kit', 8990, 35, 1),

-- Keycaps
('KEY-PBT-DYE',   'Keycaps PBT Dye-Sub Perfil Cherry - 126 teclas', 'Keycaps em PBT com impressão dye-sub, perfil Cherry, layout ANSI/ISO.', 'keycap', 24990, 20, 1),
('KEY-DBL-BLK',   'Keycaps PBT Double-Shot Black - 130 teclas', 'Keycaps double-shot, legenda que não apaga. Atualmente sem estoque.', 'keycap', 19990, 0, 1),

-- Acessórios
('ACC-PULLER',    'Removedor de Keycaps e Switches', 'Removedor de keycaps em aço e extrator de switches hot-swap.', 'acessorio', 2990, 200, 1),
('ACC-CABO-USBC', 'Cabo USB-C Espiralado 1,8 m', 'Cabo espiralado com conectores em metal e detachable aviator.', 'acessorio', 7990, 45, 1),
('ACC-DESKMAT',   'Deskmat 90x40 cm', 'Deskmat em tecido com base antiderrapante, borda costurada.', 'acessorio', 6990, 22, 1);