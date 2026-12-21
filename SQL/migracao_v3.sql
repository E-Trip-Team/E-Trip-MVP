-- ============================================================
-- migracao_v3.sql — ETRIP Etapa 2.1 (branch nova-fase)
--
-- Aplicar SOMENTE apos backup recente do banco etrip.
-- Preserva 100% dos dados atuais: nao ha DROP, TRUNCATE,
-- RENAME de tabela nem atualizacao destrutiva.
-- ============================================================

USE etrip;

-- ------------------------------------------------------------
-- 1) Historico de simulacoes
--    - origem/destino ampliados para aceitar enderecos do Brasil inteiro.
--    - duracao_min e fonte passam a existir (Etapa 2).
--    - os nomes antigos origem/destino são mantidos para não quebrar
--      Resultado.php e historico.php; a view abaixo expoe o contrato
--      novo com os nomes origem_nome / destino_nome.
-- ------------------------------------------------------------
ALTER TABLE historico_simulacoes
    MODIFY COLUMN origem VARCHAR(180) NOT NULL,
    MODIFY COLUMN destino VARCHAR(180) NOT NULL,
    ADD COLUMN duracao_min INT UNSIGNED NULL DEFAULT NULL AFTER distancia_km,
    ADD COLUMN fonte ENUM('api', 'cache', 'local') NOT NULL DEFAULT 'local' AFTER duracao_min,
    ADD INDEX idx_historico_usuario_data (usuario_id, data_hora),
    ADD INDEX idx_historico_fonte (fonte);

CREATE OR REPLACE VIEW simulacoes AS
SELECT
    id,
    usuario_id,
    carro_id,
    carro,
    imagem,
    origem AS origem_nome,
    origem_lat,
    origem_lon,
    destino AS destino_nome,
    destino_lat,
    destino_lon,
    distancia_km,
    duracao_min,
    fonte,
    situacao,
    percentual_saida,
    percentual_chegada,
    data_hora
FROM historico_simulacoes;

-- ------------------------------------------------------------
-- 2) Cache das APIs (ORS / OCM)
--    - chave_hash = sha256(tipo + parametros normalizados).
--    - resposta JSON fica no banco; nenhuma chave de API e salva aqui.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cache_api (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tipo VARCHAR(32) NOT NULL COMMENT 'geocoding|reverse|rota|postos',
    chave_hash CHAR(64) NOT NULL COMMENT 'sha256 do tipo + parametros normalizados',
    resposta JSON NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expira_em DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cache_api_chave_hash (chave_hash),
    KEY idx_cache_api_expira_em (expira_em),
    KEY idx_cache_api_tipo (tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3) Controle de requisicoes por minuto
--    - identificador = sha256(sessao + IP); IP nunca fica em claro.
--    - janela_inicio é sempre o minuto alinhado (segundos = 00).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS limite_requisicoes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    identificador CHAR(64) NOT NULL COMMENT 'sha256 de sessao + IP, sem dados em claro',
    endpoint VARCHAR(64) NOT NULL,
    janela_inicio DATETIME NOT NULL,
    contagem INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_limite_janela (identificador, endpoint, janela_inicio),
    KEY idx_limite_expira (janela_inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
