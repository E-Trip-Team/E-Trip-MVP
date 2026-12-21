-- ============================================================
-- migracao_v4.sql — ETRIP (branch nova-fase)
-- Carros personalizados da seção "Meu carro não está na lista".
--
-- NÃO EXECUTADO automaticamente. Aplicar apenas após backup recente.
-- Não altera a tabela carros: marcas oficiais e a contagem "N modelos"
-- continuam isoladas; nenhuma coluna nova é exigida em carros.
-- ============================================================

USE etrip;

CREATE TABLE IF NOT EXISTS carros_personalizados (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id INT NOT NULL,
    personalizado TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'marca de carro informado pelo usuário',
    marca VARCHAR(60) NOT NULL,
    modelo VARCHAR(80) NOT NULL,
    versao VARCHAR(80) NOT NULL DEFAULT '',
    bateria_kwh DECIMAL(6,2) NOT NULL,
    autonomia_km INT UNSIGNED NOT NULL,
    consumo_kwh_km DECIMAL(6,4) NOT NULL COMMENT 'bateria_kwh / autonomia_km',
    conector VARCHAR(20) NOT NULL COMMENT 'CCS2|Type 2|CHAdeMO|GB/T',
    potencia_max_kw DECIMAL(6,2) NOT NULL,
    caminho_imagem VARCHAR(255) NOT NULL DEFAULT '/assets/img/carros/nonecar.png',
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_carros_personalizados_usuario (usuario_id, id),
    CONSTRAINT chk_personalizado_personalizado CHECK (personalizado = 1),
    CONSTRAINT chk_personalizado_bateria CHECK (bateria_kwh BETWEEN 10 AND 250),
    CONSTRAINT chk_personalizado_autonomia CHECK (autonomia_km BETWEEN 50 AND 1000),
    CONSTRAINT chk_personalizado_potencia CHECK (potencia_max_kw BETWEEN 3 AND 400),
    CONSTRAINT fk_carros_personalizados_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
