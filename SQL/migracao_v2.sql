-- ============================================================
-- migracao_v2.sql — ETRIP (Etapa A / nova-fase)
-- Aplicada uma unica vez, apos backup em /tmp/opencode/.
-- Preserva todos os dados existentes: 22 carros, 35 simulacoes,
-- 12 usuarios e os postos de recarga.
-- ============================================================

USE etrip;

-- ------------------------------------------------------------
-- 1) Tabela de marcas
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS marcas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(80) NOT NULL,
    logo_caminho VARCHAR(255) NOT NULL DEFAULT '',
    UNIQUE KEY uq_marcas_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO marcas (nome, logo_caminho)
SELECT DISTINCT TRIM(c.marca), ''
FROM carros c
WHERE c.marca IS NOT NULL AND TRIM(c.marca) <> ''
ON DUPLICATE KEY UPDATE nome = VALUES(nome);

-- ------------------------------------------------------------
-- 2) Carros: vinculo por ID e novos campos tecnicos
--    modelo/versao permanecem como estao (agrupador + versao).
-- ------------------------------------------------------------
ALTER TABLE carros
    ADD COLUMN marca_id INT NULL AFTER id,
    ADD COLUMN conector VARCHAR(30) NOT NULL DEFAULT '' AFTER versao,
    ADD COLUMN potencia_max_kw DECIMAL(6,2) NOT NULL DEFAULT 0.00 AFTER conector,
    ADD COLUMN carroceria VARCHAR(30) NOT NULL DEFAULT '' AFTER potencia_max_kw,
    ADD INDEX idx_carros_marca (marca_id);

UPDATE carros c
INNER JOIN marcas m ON m.nome = TRIM(c.marca)
SET c.marca_id = m.id
WHERE c.marca_id IS NULL;

ALTER TABLE carros
    ADD CONSTRAINT fk_carros_marcas
    FOREIGN KEY (marca_id) REFERENCES marcas(id) ON DELETE SET NULL;

-- CCS2 e o padrao dos carros brasileiros cadastrados. Valor revisavel no admin.
UPDATE carros SET conector = 'CCS2' WHERE conector = '';

-- Carroceria inferida pelo nome do modelo. Valor revisavel no admin.
UPDATE carros
SET carroceria = CASE
    WHEN LOWER(modelo) IN ('dolphin', 'dolphin mini', 'ora 03', 'aion ut', 'mg4') THEN 'Hatch'
    ELSE 'SUV'
END
WHERE carroceria = '';

-- potencia_max_kw permanece 0.00 = "a definir" (evita inventar ficha tecnica).

-- ------------------------------------------------------------
-- 3) Usuarios: tema, plano Plus e validade
-- ------------------------------------------------------------
ALTER TABLE usuarios
    ADD COLUMN tema ENUM('auto','claro','escuro') NOT NULL DEFAULT 'auto' AFTER criado_em,
    ADD COLUMN plano ENUM('free','plus') NOT NULL DEFAULT 'free' AFTER tema,
    ADD COLUMN plus_ate DATE NULL DEFAULT NULL AFTER plano,
    ADD COLUMN carro_id INT NULL AFTER plus_ate;

-- ------------------------------------------------------------
-- 4) Historico: coordenadas para uso futuro (colunas anulaveis)
-- ------------------------------------------------------------
ALTER TABLE historico_simulacoes
    ADD COLUMN origem_lat DECIMAL(10,7) NULL AFTER origem,
    ADD COLUMN origem_lon DECIMAL(10,7) NULL AFTER origem_lat,
    ADD COLUMN destino_lat DECIMAL(10,7) NULL AFTER destino,
    ADD COLUMN destino_lon DECIMAL(10,7) NULL AFTER destino_lat;

-- Coordenadas aproximadas das 7 cidades da BR-101/ES.
UPDATE historico_simulacoes h
INNER JOIN (
    SELECT 'Pinheiros' AS nome, -18.3869 AS lat, -40.5106 AS lon
    UNION ALL SELECT 'São Mateus', -18.7176, -39.8575
    UNION ALL SELECT 'Linhares', -19.3919, -40.0722
    UNION ALL SELECT 'Ibiraçu', -19.8339, -40.6078
    UNION ALL SELECT 'Serra', -20.1219, -40.3072
    UNION ALL SELECT 'Vitória', -20.3155, -40.3128
    UNION ALL SELECT 'Vila Velha', -20.3297, -40.2925
) c ON c.nome = h.origem
SET h.origem_lat = c.lat, h.origem_lon = c.lon
WHERE h.origem_lat IS NULL;

UPDATE historico_simulacoes h
INNER JOIN (
    SELECT 'Pinheiros' AS nome, -18.3869 AS lat, -40.5106 AS lon
    UNION ALL SELECT 'São Mateus', -18.7176, -39.8575
    UNION ALL SELECT 'Linhares', -19.3919, -40.0722
    UNION ALL SELECT 'Ibiraçu', -19.8339, -40.6078
    UNION ALL SELECT 'Serra', -20.1219, -40.3072
    UNION ALL SELECT 'Vitória', -20.3155, -40.3128
    UNION ALL SELECT 'Vila Velha', -20.3297, -40.2925
) c ON c.nome = h.destino
SET h.destino_lat = c.lat, h.destino_lon = c.lon
WHERE h.destino_lat IS NULL;
