-- ETRIP - dump SQL portátil
-- Gerado em: 2026-12-21 17:21:12 -03
-- Banco: etrip
-- MySQL: 8.0.46
-- Tipo: ESTRUTURA + SEED DE CATÁLOGO (sem usuarios, sem histórico, sem cache, sem limites de requisição)
--
-- Importação: crie o banco com utf8mb4 e importe este arquivo.
-- Este arquivo NÃO contém host, usuário ou senha.

SET NAMES utf8mb4;
SET time_zone = "+00:00";
SET foreign_key_checks = 0;
SET sql_mode = "NO_AUTO_VALUE_ON_ZERO";
SET UNIQUE_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `etrip` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `etrip`;

DROP VIEW IF EXISTS `simulacoes`;
DROP TABLE IF EXISTS `cache_api`;
DROP TABLE IF EXISTS `carros`;
DROP TABLE IF EXISTS `configuracoes`;
DROP TABLE IF EXISTS `historico_simulacoes`;
DROP TABLE IF EXISTS `limite_requisicoes`;
DROP TABLE IF EXISTS `marcas`;
DROP TABLE IF EXISTS `postos_recarga`;
DROP TABLE IF EXISTS `usuarios`;

-- --------------------------------------------------------
-- Estrutura: cache_api
-- --------------------------------------------------------
CREATE TABLE `cache_api` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tipo` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'geocoding|reverse|rota|postos',
  `chave_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'sha256 do tipo + parametros normalizados',
  `resposta` json NOT NULL,
  `criado_em` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expira_em` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cache_api_chave_hash` (`chave_hash`),
  KEY `idx_cache_api_expira_em` (`expira_em`),
  KEY `idx_cache_api_tipo` (`tipo`)
) ENGINE=InnoDB AUTO_INCREMENT=1641 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dados de cache_api: OMITIDOS nesta versão.

-- --------------------------------------------------------
-- Estrutura: carros
-- --------------------------------------------------------
CREATE TABLE `carros` (
  `id` int NOT NULL AUTO_INCREMENT,
  `marca_id` int DEFAULT NULL,
  `marca` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `modelo` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `versao` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `conector` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `potencia_max_kw` decimal(6,2) NOT NULL DEFAULT '0.00',
  `carroceria` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `bateria_kwh` decimal(6,2) NOT NULL,
  `consumo_kwh_km` decimal(6,3) NOT NULL,
  `autonomia_km` int NOT NULL,
  `caminho_imagem` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_carros_marca` (`marca_id`),
  CONSTRAINT `fk_carros_marcas` FOREIGN KEY (`marca_id`) REFERENCES `marcas` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=39 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dados: carros (33 linhas)
INSERT INTO `carros` (`id`, `marca_id`, `marca`, `modelo`, `versao`, `conector`, `potencia_max_kw`, `carroceria`, `bateria_kwh`, `consumo_kwh_km`, `autonomia_km`, `caminho_imagem`) VALUES
(1, 1, 'BYD', 'Dolphin Mini', 'GS', 'CCS2', 40.00, 'Hatch', 38.00, 0.136, 280, 'assets/img/carrosimg/byd-dolphin-mini.png'),
(2, 1, 'BYD', 'Dolphin Mini', 'GL', 'CCS2', 30.00, 'Hatch', 30.08, 0.096, 224, 'assets/img/carrosimg/byd-dolphin-mini.png'),
(3, 1, 'BYD', 'Dolphin', 'GS', 'CCS2', 60.00, 'Hatch', 44.90, 0.154, 291, 'assets/img/carrosimg/byd-dolphin.png'),
(4, 2, 'Geely', 'EX2', 'Pro', 'CCS2', 0.00, 'SUV', 39.40, 0.136, 289, 'assets/img/carrosimg/geely-ex2.png'),
(5, 2, 'Geely', 'EX2', 'Max', 'CCS2', 0.00, 'SUV', 39.40, 0.136, 289, 'assets/img/carrosimg/geely-ex2.png'),
(6, 3, 'Chevrolet', 'Spark EUV', 'Activ', 'CCS2', 0.00, 'SUV', 42.00, 0.163, 258, 'assets/img/carrosimg/chevrolet-spark-euv.png'),
(7, 1, 'BYD', 'Yuan Pro', 'Padrão', 'CCS2', 65.00, 'SUV', 45.10, 0.135, 250, 'assets/img/carrosimg/byd-yuan-pro.png'),
(8, 4, 'GAC', 'Aion UT', 'Premium', 'CCS2', 0.00, 'Hatch', 44.12, 0.174, 253, 'assets/img/carrosimg/gac-aion-ut.png'),
(9, 4, 'GAC', 'Aion UT', 'Elite', 'CCS2', 0.00, 'Hatch', 60.00, 0.194, 310, 'assets/img/carrosimg/gac-aion-ut.png'),
(10, 2, 'Geely', 'EX5', 'Max', 'CCS2', 0.00, 'SUV', 60.22, 0.147, 349, 'assets/img/carrosimg/geely-ex5.png'),
(11, 1, 'BYD', 'Dolphin', 'SE', 'CCS2', 80.00, 'Hatch', 45.12, 0.110, 272, 'assets/img/carrosimg/byd-dolphin-se.png'),
(12, 5, 'MG', 'MG4', 'Comfort', 'CCS2', 0.00, 'Hatch', 64.00, 0.139, 364, 'assets/img/carrosimg/mg4-comfort.png'),
(13, 5, 'MG', 'MG4', 'Luxury', 'CCS2', 0.00, 'Hatch', 64.00, 0.139, 364, 'assets/img/carrosimg/mg4-luxury.png'),
(14, 5, 'MG', 'MG4', 'XPower', 'CCS2', 0.00, 'Hatch', 64.00, 0.172, 279, 'assets/img/carrosimg/mg4-xpower.png'),
(15, 3, 'Chevrolet', 'Captiva EV', 'Premier', 'CCS2', 0.00, 'SUV', 60.00, 0.172, 304, 'assets/img/carrosimg/chevrolet-captiva-ev.png'),
(16, 6, 'GWM', 'Ora 03', 'Bev58', 'CCS2', 0.00, 'Hatch', 58.00, 0.180, 315, 'assets/img/carrosimg/gwm-ora03-bev58.png'),
(17, 7, 'Volvo', 'EX30', 'Plus', 'CCS2', 0.00, 'SUV', 69.00, 0.170, 338, 'assets/img/carrosimg/volvo-ex30-plus.png'),
(18, 7, 'Volvo', 'EX30', 'Ultra', 'CCS2', 0.00, 'SUV', 65.00, 0.139, 316, 'assets/img/carrosimg/volvo-ex30-ultra.png'),
(20, 8, 'Leapmotor', 'C10', 'Bev', 'CCS2', 0.00, 'SUV', 69.90, 0.160, 338, 'assets/img/carrosimg/leapmotor-c10-bev.png'),
(21, 8, 'Leapmotor', 'B10', 'EV', 'CCS2', 0.00, 'SUV', 56.20, 0.152, 288, 'assets/img/carrosimg/leapmotor-b10-bev.png'),
(22, 6, 'GWM', 'Ora 5', 'Bev58', 'CCS2', 0.00, 'SUV', 58.30, 0.136, 349, 'assets/img/carrosimg/gwm-ora5-ev.png'),
(24, 9, 'Omoda', 'E5', 'Elite', 'CCS2', 0.00, 'SUV', 50.60, 0.181, 278, 'assets/img/carrosimg/omoda-e5.png'),
(27, 18, 'Zeekr', 'X', 'Flagship', 'CCS2', 150.00, 'SUV', 66.00, 0.164, 304, 'assets/img/carrosimg/zeekr-x-flagship.png'),
(28, 18, 'Zeekr', 'X', 'Premium', 'CCS2', 150.00, 'SUV', 66.00, 0.200, 332, 'assets/img/carrosimg/zeekr-x-premium.png'),
(29, 18, 'Zeekr', '7X', 'Premium', 'CCS2', 390.00, 'SUV', 100.00, 0.204, 489, 'assets/img/carrosimg/zeekr-7x.png'),
(30, 18, 'Zeekr', '7X', 'Flagship', 'CCS2', 390.00, 'SUV', 100.00, 0.238, 422, 'assets/img/carrosimg/zeekr-7x.png'),
(31, 19, 'Baic', 'Arcfox T1', 'Pro e Max', 'CCS2', 89.00, 'Hatch', 42.30, 0.149, 282, 'assets/img/carrosimg/baic-arcfoxt1.png'),
(32, 6, 'GWM', 'Ora 5', 'Bev45', 'CCS2', 94.00, 'SUV', 45.30, 0.155, 292, 'assets/img/carrosimg/gwm-ora-5-bev45.png'),
(33, 20, 'Volkswagen', 'ID.4', 'Pro', 'CCS2', 184.00, 'SUV', 84.00, 0.215, 388, 'assets/img/carrosimg/vw-id4-pro.png'),
(34, 1, 'BYD', 'Seal', 'AWD', 'CCS2', 150.00, 'Sedan', 82.52, 0.172, 372, 'assets/img/carrosimg/byd-seal-awd.png'),
(36, 5, 'MG', 'MG4 Urban', 'Comfort', 'CCS2', 82.00, 'Hatch', 42.80, 0.143, 299, 'assets/img/carrosimg/carro-51ec5c2c070e3933.webp'),
(37, 5, 'MG', 'MG4 Urban', 'Luxury', 'CCS2', 82.00, '', 43.00, 0.143, 299, 'assets/img/carrosimg/carro-4c46abc3613df6b2.webp'),
(38, 5, 'MG', 'MG4 Urban', 'Luxury Long Range', 'CCS2', 82.00, 'Hatch', 53.90, 0.152, 358, 'assets/img/carrosimg/carro-b4f6da91496bdda8.webp');

-- --------------------------------------------------------
-- Estrutura: configuracoes
-- --------------------------------------------------------
CREATE TABLE `configuracoes` (
  `chave` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `valor` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`chave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dados: configuracoes (1 linhas)
INSERT INTO `configuracoes` (`chave`, `valor`) VALUES
('modo_teste', '0');

-- --------------------------------------------------------
-- Estrutura: historico_simulacoes
-- --------------------------------------------------------
CREATE TABLE `historico_simulacoes` (
  `id` int NOT NULL AUTO_INCREMENT,
  `usuario_id` int NOT NULL,
  `carro` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `imagem` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT '',
  `origem` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `origem_lat` decimal(10,7) DEFAULT NULL,
  `origem_lon` decimal(10,7) DEFAULT NULL,
  `destino` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `destino_lat` decimal(10,7) DEFAULT NULL,
  `destino_lon` decimal(10,7) DEFAULT NULL,
  `distancia_km` decimal(6,1) NOT NULL,
  `duracao_min` int unsigned DEFAULT NULL,
  `fonte` enum('api','cache','local') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'local',
  `situacao` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `data_hora` datetime DEFAULT CURRENT_TIMESTAMP,
  `carro_id` int NOT NULL,
  `percentual_saida` decimal(5,2) NOT NULL,
  `percentual_chegada` decimal(5,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_usuario` (`usuario_id`),
  KEY `idx_historico_usuario_data` (`usuario_id`,`data_hora`),
  KEY `idx_historico_fonte` (`fonte`),
  CONSTRAINT `historico_simulacoes_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=198 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dados de historico_simulacoes: OMITIDOS nesta versão.

-- --------------------------------------------------------
-- Estrutura: limite_requisicoes
-- --------------------------------------------------------
CREATE TABLE `limite_requisicoes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `identificador` char(64) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'sha256 de sessao + IP, sem dados em claro',
  `endpoint` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `janela_inicio` datetime NOT NULL,
  `contagem` int unsigned NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_limite_janela` (`identificador`,`endpoint`,`janela_inicio`),
  KEY `idx_limite_expira` (`janela_inicio`)
) ENGINE=InnoDB AUTO_INCREMENT=1424 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dados de limite_requisicoes: OMITIDOS nesta versão.

-- --------------------------------------------------------
-- Estrutura: marcas
-- --------------------------------------------------------
CREATE TABLE `marcas` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nome` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `logo_caminho` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_marcas_nome` (`nome`)
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dados: marcas (12 linhas)
INSERT INTO `marcas` (`id`, `nome`, `logo_caminho`) VALUES
(1, 'BYD', 'assets/img/marcas/marca-cebaaafa3da6c3b1.png'),
(2, 'Geely', 'assets/img/marcas/marca-aa9b147498831024.jpg'),
(3, 'Chevrolet', 'assets/img/marcas/marca-9f16b7da65555c17.jpg'),
(4, 'GAC', 'assets/img/marcas/marca-3a0a83fe7b38b14e.png'),
(5, 'MG', 'assets/img/marcas/marca-48782950634348d1.png'),
(6, 'GWM', 'assets/img/marcas/marca-29269e2bd6579bac.png'),
(7, 'Volvo', 'assets/img/marcas/marca-ded5f8dab7c129d4.png'),
(8, 'Leapmotor', 'assets/img/marcas/marca-fa89f3c5dfd5f0fd.png'),
(9, 'Omoda', 'assets/img/marcas/marca-6697dab7900edccf.png'),
(18, 'Zeekr', 'assets/img/marcas/marca-fc780adc910ba824.png'),
(19, 'Baic', 'assets/img/marcas/marca-8e2c7f003fb053cd.png'),
(20, 'Volkswagen', 'assets/img/marcas/marca-92b6796e848d746a.jpg');

-- --------------------------------------------------------
-- Estrutura: postos_recarga
-- --------------------------------------------------------
CREATE TABLE `postos_recarga` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nome` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `cidade` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `endereco` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tipo_conector` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `potencia_kw` decimal(6,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cidade` (`cidade`)
) ENGINE=InnoDB AUTO_INCREMENT=43 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dados: postos_recarga (42 linhas)
INSERT INTO `postos_recarga` (`id`, `nome`, `cidade`, `endereco`, `tipo_conector`, `potencia_kw`) VALUES
(1, 'Posto Jisa (BR)', 'Pinheiros', 'Av. Setembrino Pelissari, 40 - Bairro Pinheirinho, Pinheiros - ES, 29980-000, Brazil', 'CCS2', 60.00),
(2, 'Sau2 | BR-101', 'São Mateus', 'Sau2 - BR-101 - Conceição da Barra, ES, 29960-000', 'Type 2', 7.00),
(3, 'Ponto De Apoio Rodonaldo', 'São Mateus', 'Ponto De Apoio Rodonaldo - BR-101, 57 - São Mateus, ES, Brasil', 'Type 2', 7.00),
(4, 'EDP - São Mateus', 'São Mateus', 'R. Manoel Andrade, 14 - Centro, São Mateus - ES, 29936-714, Brazil', 'Type 2', 7.00),
(5, 'Shopping Patiomix Linhares', 'Linhares', 'Shopping Patiomix Linhares - Linhares, ES, 29960-000', 'Type 2', 6.00),
(6, 'Eletroposto Ouro Negro', 'Linhares', 'Av. Prefeito Samuel Batista Cruz, 2319 - Colina, Linhares - ES, 29900-440, Brazil', 'CCS2', 60.00),
(7, 'Posto Petrobrás', 'Linhares', 'Av. Prefeito Samuel Batista Cruz, 1276 - Araçá, Linhares - ES, 29901-420, Brazil', 'CCS2', 60.00),
(8, 'SAU06 - Eco 101 KM210', 'Ibiraçu', 'BR-101, 2108 - Ibiraçu, ES, 29670-000, Brazil', 'Type 2', 7.00),
(9, 'SAU07 - Eco 101', 'Serra', 'Rod. Governador Mário Covas, 7 - Calogi, Serra - ES, Brasil', 'Type 2', 6.00),
(10, 'THE GARDEN ALPHAVILLE', 'Serra', 'Av. Mara Regina Paludo, 114 - Alphaville Jacuhy, Carapina, Serra (ES)', 'CCS2', 60.00),
(11, 'Zletric - Vitória Apart Hospital', 'Serra', 'R. Elias Thomas, 88 - Boa Vista I, Serra - ES, 29161-026, Brasil', 'CCS2', 60.00),
(12, 'Estação de recarga ChargeOn - Assai Vitória Aeroporto', 'Vitória', 'Av. Fernando Ferrari, 3740 - Goiabeiras, Vitória - ES, 29075-685, Brasil', 'CCS2', 59.00),
(13, 'EcoDot. - Fucape Business School', 'Vitória', 'Av. Fernando Ferrari, 1358 - Boa Vista, Vitória - ES, 29075-505', 'Type 2', 6.00),
(14, 'Posto Champagnat Praia Do Canto', 'Vitória', 'Av Nossa Sra da Penha, 508 - Praia do Canto, Vitória - ES, 29055-131, Brazil', 'Type 2', 6.00),
(15, 'Shopping Vitória - Acesso B', 'Vitória', 'Av. Américo Buaiz, 200 - Enseada do Suá, Vitória - ES, 29050-420, Brazil', 'CCS2', 120.00),
(16, 'Eletroposto Champagnat - HB Energi', 'Vila Velha', 'Avenida Hugo Musso, 500 - Praia da Costa - Vila Velha', 'CCS2', 80.00),
(17, 'Shopping Praia Da Costa', 'Vila Velha', 'Shopping Praia Da Costa R. Inácio Higino, 956-1038 - Vila Velha, ES, 29107, Brasil', 'Type 2', 6.00),
(18, 'Shopping Vila Velha', 'Vila Velha', 'Av. Luciano das Neves, 2418 - Divino Espírito Santo, Vila Velha - ES, 29100-200, Brasil', 'Type 2', 22.00),
(19, 'Posto Ipiranga', 'Vila Velha', 'Av. Santa Leopoldina, 1418 - Coqueiral de Itaparica, Vila Velha - ES, 29102-385, Brasil', 'CCS2', 60.00),
(20, 'Boulevard Shopping Vila Velha', 'Vila Velha', 'Boulevard Shopping Vila Velha - Rod. do Sol, 5000 - Itaparica, Vila Velha - ES, 29103-900', 'CCS2', 80.00),
(21, 'Boulevard Shopping Vila Velha', 'Vila Velha', 'Boulevard Shopping Vila Velha - Rod. do Sol, 5000 - Itaparica, Vila Velha - ES, 29103-900', 'Type 2', 22.00),
(22, 'Posto Jisa (BR)', 'Pinheiros', 'Av. Setembrino Pelissari, 40 - Bairro Pinheirinho, Pinheiros - ES, 29980-000, Brazil', 'CCS2', 60.00),
(23, 'Sau2 | BR-101', 'São Mateus', 'Sau2 - BR-101 - Conceição da Barra, ES, 29960-000', 'Type 2', 7.00),
(24, 'Ponto De Apoio Rodonaldo', 'São Mateus', 'Ponto De Apoio Rodonaldo - BR-101, 57 - São Mateus, ES, Brasil', 'Type 2', 7.00),
(25, 'EDP - São Mateus', 'São Mateus', 'R. Manoel Andrade, 14 - Centro, São Mateus - ES, 29936-714, Brazil', 'Type 2', 7.00),
(26, 'Shopping Patiomix Linhares', 'Linhares', 'Shopping Patiomix Linhares - Linhares, ES, 29960-000', 'Type 2', 6.00),
(27, 'Eletroposto Ouro Negro', 'Linhares', 'Av. Prefeito Samuel Batista Cruz, 2319 - Colina, Linhares - ES, 29900-440, Brazil', 'CCS2', 60.00),
(28, 'Posto Petrobrás', 'Linhares', 'Av. Prefeito Samuel Batista Cruz, 1276 - Araçá, Linhares - ES, 29901-420, Brazil', 'CCS2', 60.00),
(29, 'SAU06 - Eco 101 KM210', 'Ibiraçu', 'BR-101, 2108 - Ibiraçu, ES, 29670-000, Brazil', 'Type 2', 7.00),
(30, 'SAU07 - Eco 101', 'Serra', 'Rod. Governador Mário Covas, 7 - Calogi, Serra - ES, Brasil', 'Type 2', 6.00),
(31, 'THE GARDEN ALPHAVILLE', 'Serra', 'Av. Mara Regina Paludo, 114 - Alphaville Jacuhy, Carapina, Serra (ES)', 'CCS2', 60.00),
(32, 'Zletric - Vitória Apart Hospital', 'Serra', 'R. Elias Thomas, 88 - Boa Vista I, Serra - ES, 29161-026, Brasil', 'CCS2', 60.00),
(33, 'Estação de recarga ChargeOn - Assai Vitória Aeroporto', 'Vitória', 'Av. Fernando Ferrari, 3740 - Goiabeiras, Vitória - ES, 29075-685, Brasil', 'CCS2', 59.00),
(34, 'EcoDot. - Fucape Business School', 'Vitória', 'Av. Fernando Ferrari, 1358 - Boa Vista, Vitória - ES, 29075-505', 'Type 2', 6.00),
(35, 'Posto Champagnat Praia Do Canto', 'Vitória', 'Av Nossa Sra da Penha, 508 - Praia do Canto, Vitória - ES, 29055-131, Brazil', 'Type 2', 6.00),
(36, 'Shopping Vitória - Acesso B', 'Vitória', 'Av. Américo Buaiz, 200 - Enseada do Suá, Vitória - ES, 29050-420, Brazil', 'CCS2', 120.00),
(37, 'Eletroposto Champagnat - HB Energi', 'Vila Velha', 'Avenida Hugo Musso, 500 - Praia da Costa - Vila Velha', 'CCS2', 80.00),
(38, 'Shopping Praia Da Costa', 'Vila Velha', 'Shopping Praia Da Costa R. Inácio Higino, 956-1038 - Vila Velha, ES, 29107, Brasil', 'Type 2', 6.00),
(39, 'Shopping Vila Velha', 'Vila Velha', 'Av. Luciano das Neves, 2418 - Divino Espírito Santo, Vila Velha - ES, 29100-200, Brasil', 'Type 2', 22.00),
(40, 'Posto Ipiranga', 'Vila Velha', 'Av. Santa Leopoldina, 1418 - Coqueiral de Itaparica, Vila Velha - ES, 29102-385, Brasil', 'CCS2', 60.00),
(41, 'Boulevard Shopping Vila Velha', 'Vila Velha', 'Boulevard Shopping Vila Velha - Rod. do Sol, 5000 - Itaparica, Vila Velha - ES, 29103-900', 'CCS2', 80.00),
(42, 'Boulevard Shopping Vila Velha', 'Vila Velha', 'Boulevard Shopping Vila Velha - Rod. do Sol, 5000 - Itaparica, Vila Velha - ES, 29103-900', 'Type 2', 22.00);

-- --------------------------------------------------------
-- Estrutura: usuarios
-- --------------------------------------------------------
CREATE TABLE `usuarios` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nome` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `senha_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `criado_em` datetime DEFAULT CURRENT_TIMESTAMP,
  `tema` enum('auto','claro','escuro') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'auto',
  `plano` enum('free','plus') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'free',
  `plus_ate` date DEFAULT NULL,
  `carro_id` int DEFAULT NULL,
  `is_admin` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dados de usuarios: OMITIDOS nesta versão.

-- --------------------------------------------------------
-- View: simulacoes
-- --------------------------------------------------------
DROP VIEW IF EXISTS `simulacoes`;
CREATE ALGORITHM=UNDEFINED SQL SECURITY INVOKER VIEW `simulacoes` AS select `historico_simulacoes`.`id` AS `id`,`historico_simulacoes`.`usuario_id` AS `usuario_id`,`historico_simulacoes`.`carro_id` AS `carro_id`,`historico_simulacoes`.`carro` AS `carro`,`historico_simulacoes`.`imagem` AS `imagem`,`historico_simulacoes`.`origem` AS `origem_nome`,`historico_simulacoes`.`origem_lat` AS `origem_lat`,`historico_simulacoes`.`origem_lon` AS `origem_lon`,`historico_simulacoes`.`destino` AS `destino_nome`,`historico_simulacoes`.`destino_lat` AS `destino_lat`,`historico_simulacoes`.`destino_lon` AS `destino_lon`,`historico_simulacoes`.`distancia_km` AS `distancia_km`,`historico_simulacoes`.`duracao_min` AS `duracao_min`,`historico_simulacoes`.`fonte` AS `fonte`,`historico_simulacoes`.`situacao` AS `situacao`,`historico_simulacoes`.`percentual_saida` AS `percentual_saida`,`historico_simulacoes`.`percentual_chegada` AS `percentual_chegada`,`historico_simulacoes`.`data_hora` AS `data_hora` from `historico_simulacoes`;

SET foreign_key_checks = 1;
SET UNIQUE_CHECKS = 1;

-- Fim do dump.
