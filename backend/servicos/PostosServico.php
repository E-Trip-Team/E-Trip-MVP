<?php
/**
 * PostosServico — Open Charge Map /v3/poi, modo compacto, chave no cabeçalho.
 * Ordem: cache (6h) -> API (4s) -> fallback local (postos_recarga).
 * Postos sem coordenadas são ignorados.
 */

const ETRIP_OCM_BASE = 'https://api.openchargemap.io/v3';
const ETRIP_CACHE_POSTOS_SEGUNDOS = 21600; // 6 horas
const ETRIP_CACHE_REFERENCIA_SEGUNDOS = 604800; // 7 dias

/** Formato único de posto usado por API, cache e fallback. */
function etripPostoNormalizado(
    int $id,
    string $nome,
    string $endereco,
    string $cidade,
    string $uf,
    float $lat,
    float $lon,
    float $latRef,
    float $lonRef,
    string $status,
    ?string $atualizado,
    array $conectores
): array {
    $potencias = array_column($conectores, 'potencia_kw');
    return [
        'id' => $id,
        'nome' => $nome !== '' ? $nome : 'Carregador ' . $id,
        'endereco' => $endereco,
        'cidade' => $cidade,
        'uf' => $uf,
        'lat' => $lat,
        'lon' => $lon,
        'distancia_km' => round(etripDistanciaKm($latRef, $lonRef, $lat, $lon), 1),
        'status' => $status,
        'atualizado_em' => $atualizado,
        'conectores' => array_values($conectores),
        'potencia_max_kw' => $potencias ? round((float) max($potencias), 1) : 0.0,
    ];
}

/** Referência da OCM para traduzir os IDs do modo compacto. */
function etripPostosReferencia(): array {
    $parametros = ['tipo' => 'ocm_referencia'];
    $emCache = etripCacheLer('referencia', $parametros);
    if ($emCache !== null) {
        return $emCache;
    }

    $statusPadrao = [
        0 => ['titulo' => 'Desconhecido', 'operacional' => false],
        10 => ['titulo' => 'Disponível', 'operacional' => true],
        20 => ['titulo' => 'Em uso', 'operacional' => true],
        30 => ['titulo' => 'Indisponível temporariamente', 'operacional' => false],
        50 => ['titulo' => 'Operacional', 'operacional' => true],
        75 => ['titulo' => 'Parcialmente operacional', 'operacional' => true],
        100 => ['titulo' => 'Fora de serviço', 'operacional' => false],
        150 => ['titulo' => 'Planejado', 'operacional' => false],
        200 => ['titulo' => 'Desativado', 'operacional' => false],
        210 => ['titulo' => 'Removido', 'operacional' => false],
    ];
    $conectoresPadrao = [
        0 => 'Desconhecido', 1 => 'Type 1 (J1772)', 2 => 'CHAdeMO',
        25 => 'Type 2', 27 => 'NACS / Tesla', 32 => 'CCS (Type 1)', 33 => 'CCS (Type 2)',
        1036 => 'Type 2 (cabo)',
    ];

    $chave = etripChaveApi('OCM_KEY');
    if ($chave !== null) {
        $resposta = etripHttpGetJson(
            ETRIP_OCM_BASE . '/referencedata?client=ETRIP-SGX',
            ['X-API-Key: ' . $chave, 'Accept: application/json']
        );
        if ($resposta !== null) {
            $status = [];
            foreach ((array) ($resposta['StatusTypes'] ?? []) as $item) {
                $status[(int) ($item['ID'] ?? -1)] = [
                    'titulo' => (string) ($item['Title'] ?? 'Desconhecido'),
                    'operacional' => !empty($item['IsOperational']),
                ];
            }
            $conectores = [];
            foreach ((array) ($resposta['ConnectionTypes'] ?? []) as $item) {
                $conectores[(int) ($item['ID'] ?? -1)] = (string) ($item['Title'] ?? 'Desconhecido');
            }
            if ($status && $conectores) {
                $referencia = ['status' => $status, 'conectores' => $conectores];
                etripCacheGuardar('referencia', $parametros, $referencia, ETRIP_CACHE_REFERENCIA_SEGUNDOS);
                return $referencia;
            }
        }
    }
    return ['status' => $statusPadrao, 'conectores' => $conectoresPadrao];
}

/** Normaliza um POI compacto da OCM. Retorna null quando não há coordenadas. */
function etripPostoNormalizarOcm(array $poi, float $latRef, float $lonRef, array $referencia): ?array {
    $endereco = (array) ($poi['AddressInfo'] ?? []);
    if (!isset($endereco['Latitude'], $endereco['Longitude'])) {
        return null;
    }
    $lat = (float) $endereco['Latitude'];
    $lon = (float) $endereco['Longitude'];
    if (abs($lat) < 0.0001 && abs($lon) < 0.0001) {
        return null;
    }

    $linhas = array_filter([
        (string) ($endereco['AddressLine1'] ?? ''),
        (string) ($endereco['AddressLine2'] ?? ''),
        (string) ($endereco['Postcode'] ?? ''),
    ], fn($linha) => trim($linha) !== '');

    $statusId = (int) ($poi['StatusTypeID'] ?? 0);
    $infoStatus = $referencia['status'][$statusId] ?? ['titulo' => 'Desconhecido', 'operacional' => false];
    if ($infoStatus['operacional']) {
        $status = 'operacional';
    } elseif (in_array($statusId, [0, 150], true)) {
        $status = 'desconhecido';
    } else {
        $status = 'fora_de_servico';
    }

    $conectores = [];
    foreach ((array) ($poi['Connections'] ?? []) as $conexao) {
        $tipoId = (int) ($conexao['ConnectionTypeID'] ?? 0);
        $conectores[] = [
            'tipo' => (string) ($referencia['conectores'][$tipoId] ?? 'Desconhecido'),
            'potencia_kw' => isset($conexao['PowerKW']) ? (float) $conexao['PowerKW'] : 0.0,
        ];
    }

    $atualizado = $poi['DateLastStatusUpdate'] ?? $poi['DateLastVerified'] ?? $poi['DateLastConfirmed'] ?? null;

    return etripPostoNormalizado(
        (int) ($poi['ID'] ?? 0),
        (string) ($endereco['Title'] ?? ''),
        implode(', ', $linhas),
        (string) ($endereco['Town'] ?? ''),
        (string) ($endereco['StateOrProvince'] ?? ''),
        $lat,
        $lon,
        $latRef,
        $lonRef,
        $status,
        $atualizado === null ? null : (string) $atualizado,
        $conectores
    );
}

/** Lista postos do mais perto ao mais longe do ponto informado. */
function etripPostosListar(float $lat, float $lon, float $raioKm = 25.0, int $max = 50): array {
    if (
        !etripRotaPontoValido($lat, $lon) ||
        $raioKm < 1 || $raioKm > 100 ||
        $max < 1 || $max > 100
    ) {
        return ['fonte' => 'local', 'aviso' => 'Parâmetros de busca inválidos.', 'postos' => []];
    }

    $parametros = ['lat' => $lat, 'lon' => $lon, 'raio' => $raioKm, 'max' => $max];

    $emCache = etripCacheLer('postos', $parametros);
    if ($emCache !== null) {
        return ['fonte' => 'cache', 'aviso' => null, 'postos' => (array) ($emCache['postos'] ?? [])];
    }

    $chave = etripChaveApi('OCM_KEY');
    if ($chave !== null) {
        $query = http_build_query([
            'output' => 'json',
            'latitude' => $lat,
            'longitude' => $lon,
            'distance' => $raioKm,
            'distanceunit' => 'km',
            'countrycode' => 'BR',
            'maxresults' => $max,
            'compact' => 'true',
            'verbose' => 'false',
            'client' => 'ETRIP-SGX',
        ]);
        $resposta = etripHttpGetJson(
            ETRIP_OCM_BASE . '/poi/?' . $query,
            ['X-API-Key: ' . $chave, 'Accept: application/json']
        );

        if (is_array($resposta)) {
            $referencia = etripPostosReferencia();
            $postos = [];
            foreach ($resposta as $poi) {
                $posto = etripPostoNormalizarOcm((array) $poi, $lat, $lon, $referencia);
                if ($posto !== null) {
                    $postos[] = $posto;
                }
            }
            usort($postos, fn($a, $b) => $a['distancia_km'] <=> $b['distancia_km']);
            $postos = array_slice($postos, 0, $max);
            etripCacheGuardar('postos', $parametros, ['postos' => $postos], ETRIP_CACHE_POSTOS_SEGUNDOS);
            return ['fonte' => 'api', 'aviso' => null, 'postos' => $postos];
        }
    }

    $postos = etripPostosFallback($lat, $lon, $raioKm);
    return [
        'fonte' => 'local',
        'aviso' => $postos
            ? 'Serviço de carregadores indisponível; lista local aproximada (centro da cidade).'
            : 'Não foi possível buscar carregadores agora. Tente novamente.',
        'postos' => array_slice($postos, 0, $max),
    ];
}
