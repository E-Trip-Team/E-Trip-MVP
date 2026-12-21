<?php
/**
 * bootstrap.php — único ponto de entrada de dependências do ETRIP.
 * Define a raiz do projeto e carrega helpers, modelos e serviços usados
 * pelas páginas em public/. Nenhuma credencial fica aqui.
 */

define('ETRIP_RAIZ', __DIR__);

/** Versão automática dos assets: muda quando o arquivo é alterado no deploy. */
function etripVersaoAsset(string $caminho): string
{
    $arquivo = ETRIP_RAIZ . '/assets/' . ltrim($caminho, '/');
    $versao = @filemtime($arquivo);
    return $versao === false ? '1' : (string) $versao;
}

require_once ETRIP_RAIZ . '/src/auth.php';
require_once ETRIP_RAIZ . '/src/Infra/Query.php';
require_once ETRIP_RAIZ . '/src/Infra/Csrf.php';

// Modelos legados: ainda usados pelo Resultado.php e por algumas telas.
require_once ETRIP_RAIZ . '/App/data/CarroModel.php';
require_once ETRIP_RAIZ . '/App/data/CidadeModel.php';
require_once ETRIP_RAIZ . '/App/data/PostoModel.php';
require_once ETRIP_RAIZ . '/App/data/ConfigModel.php';

// Modelos e serviços da interface mobile-first.
require_once ETRIP_RAIZ . '/src/Modelos/CarroModel.php';
require_once ETRIP_RAIZ . '/src/Modelos/HistoricoModel.php';
require_once ETRIP_RAIZ . '/backend/servicos/ParadasConfig.php';
require_once ETRIP_RAIZ . '/src/Servicos/CalculoServico.php';
require_once ETRIP_RAIZ . '/src/Servicos/CidadeServico.php';

// Etapa 2: integrações com APIs externas (cache -> API -> fallback local).
require_once ETRIP_RAIZ . '/backend/servicos/ApiRespostaServico.php';
require_once ETRIP_RAIZ . '/backend/servicos/LimiteServico.php';
require_once ETRIP_RAIZ . '/backend/servicos/HttpServico.php';
require_once ETRIP_RAIZ . '/backend/servicos/CacheServico.php';
require_once ETRIP_RAIZ . '/backend/servicos/CoordenadaServico.php';
require_once ETRIP_RAIZ . '/backend/servicos/FallbackLocalServico.php';
require_once ETRIP_RAIZ . '/backend/servicos/CompatibilidadeServico.php';
require_once ETRIP_RAIZ . '/backend/servicos/RotaGeometriaServico.php';
require_once ETRIP_RAIZ . '/backend/servicos/GeometriaRotasServico.php';
require_once ETRIP_RAIZ . '/backend/servicos/RespostaServico.php';
require_once ETRIP_RAIZ . '/backend/servicos/GeocodingServico.php';
require_once ETRIP_RAIZ . '/backend/servicos/RotaServico.php';
require_once ETRIP_RAIZ . '/backend/servicos/PostosServico.php';
require_once ETRIP_RAIZ . '/backend/servicos/ParadasServico.php';
require_once ETRIP_RAIZ . '/backend/servicos/ViagemServico.php';
require_once ETRIP_RAIZ . '/backend/servicos/TilesServico.php';

// Helpers de visualização (funções apenas; HTML fica nos partials).
require_once ETRIP_RAIZ . '/src/Views/icones.php';
require_once ETRIP_RAIZ . '/src/Views/logo_mini.php';
require_once ETRIP_RAIZ . '/src/Views/admin_comum.php';
