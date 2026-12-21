<?php
/**
 * GeocodingServico — ORS/Pelias (api.heigit.org), restrito ao Brasil.
 * Ordem: cache (7 dias) -> API (4s) -> fallback local.
 * Nenhuma chave sai do servidor.
 */

const ETRIP_ORS_GEO_BASE = 'https://api.heigit.org/pelias/v1';
const ETRIP_CACHE_GEO_SEGUNDOS = 604800; // 7 dias

/** Converte features Pelias [lon,lat] para o formato interno, usando a conversão centralizada. */
function etripGeocodingConverter(array $features, int $limite): array {
    $resultados = [];
    foreach ($features as $feature) {
        if (count($resultados) >= $limite) {
            break;
        }
        $coordenadas = $feature['geometry']['coordinates'] ?? null;
        if (!is_array($coordenadas)) {
            continue;
        }
        $ponto = etripDeOrs($coordenadas);
        if ($ponto['lat'] === null || $ponto['lon'] === null) {
            continue;
        }
        $propriedades = (array) ($feature['properties'] ?? []);
        $resultados[] = [
            'nome'  => (string) ($propriedades['label'] ?? $propriedades['name'] ?? 'Local'),
            'cidade' => (string) ($propriedades['city'] ?? $propriedades['locality'] ?? ''),
            'uf'    => (string) ($propriedades['state'] ?? ''),
            'lat'   => $ponto['lat'],
            'lon'   => $ponto['lon'],
        ];
    }
    return $resultados;
}

function etripGeocodingValidarTexto(string $texto): ?string {
    $tamanho = mb_strlen(trim($texto), 'UTF-8');
    if ($tamanho < 3) {
        return 'Digite ao menos 3 caracteres.';
    }
    if ($tamanho > 120) {
        return 'Digite no máximo 120 caracteres.';
    }
    return null;
}

/** Autocomplete: até 5 sugestões; ponto de referência opcional prioriza resultados próximos. */
function etripGeocodingAutocomplete(string $texto, ?float $latRef = null, ?float $lonRef = null): array {
    return etripGeocodingTexto('autocomplete', $texto, $latRef, $lonRef);
}

/** Busca textual: guarda nome e coordenadas (não só o texto digitado). */
function etripGeocodingSearch(string $texto, ?float $latRef = null, ?float $lonRef = null): array {
    return etripGeocodingTexto('search', $texto, $latRef, $lonRef);
}

function etripGeocodingTexto(string $modo, string $texto, ?float $latRef, ?float $lonRef): array {
    $texto = trim($texto);
    $erroValidacao = etripGeocodingValidarTexto($texto);
    if ($erroValidacao !== null) {
        return ['fonte' => 'local', 'aviso' => $erroValidacao, 'resultados' => []];
    }

    $parametros = [
        'modo' => $modo,
        'texto' => mb_strtolower($texto, 'UTF-8'),
        'lat' => $latRef,
        'lon' => $lonRef,
    ];

    $emCache = etripCacheLer('geocoding', $parametros);
    if ($emCache !== null) {
        return ['fonte' => 'cache', 'aviso' => null, 'resultados' => $emCache['resultados'] ?? []];
    }

    $chave = etripChaveApi('ORS_KEY');
    if ($chave !== null) {
        $query = [
            'text' => $texto,
            'boundary.country' => 'BR',
            'size' => 5,
        ];
        if ($latRef !== null && $lonRef !== null) {
            // Pelias usa focus.point.lat/lon (não a ordem dos arrays [lon,lat]).
            $query['focus.point.lat'] = $latRef;
            $query['focus.point.lon'] = $lonRef;
        }
        $url = ETRIP_ORS_GEO_BASE . '/' . $modo . '?' . http_build_query($query);
        $resposta = etripHttpGetJson($url, [
            'Authorization: Bearer ' . $chave,
            'Accept: application/json',
        ]);
        if ($resposta !== null) {
            $resultados = etripGeocodingConverter((array) ($resposta['features'] ?? []), 5);
            if ($resultados) {
                etripCacheGuardar('geocoding', $parametros, ['resultados' => $resultados], ETRIP_CACHE_GEO_SEGUNDOS);
                return ['fonte' => 'api', 'aviso' => null, 'resultados' => $resultados];
            }
        }
    }

    $cidade = etripCidadeLocalPorTexto($texto);
    $resultados = [];
    if ($cidade) {
        $resultados[] = [
            'nome' => $cidade['nome'] . ', ES',
            'cidade' => $cidade['nome'],
            'uf' => 'ES',
            'lat' => (float) $cidade['lat'],
            'lon' => (float) $cidade['lon'],
        ];
    }
    return [
        'fonte' => 'local',
        'aviso' => $cidade
            ? 'Serviço de endereços indisponível; usando referência local.'
            : 'Não foi possível encontrar esse local agora. Tente novamente.',
        'resultados' => $resultados,
    ];
}

/** Reverse: usado em "Minha localização" (coordenadas -> nome legível). */
function etripGeocodingReverse(float $lat, float $lon): array {
    $parametros = ['modo' => 'reverse', 'lat' => $lat, 'lon' => $lon];

    $emCache = etripCacheLer('geocoding', $parametros);
    if ($emCache !== null) {
        return ['fonte' => 'cache', 'aviso' => null, 'resultados' => $emCache['resultados'] ?? []];
    }

    $chave = etripChaveApi('ORS_KEY');
    if ($chave !== null) {
        $query = [
            'point.lon' => $lon,
            'point.lat' => $lat,
            'boundary.country' => 'BR',
            'size' => 1,
        ];
        $resposta = etripHttpGetJson(
            ETRIP_ORS_GEO_BASE . '/reverse?' . http_build_query($query),
            ['Authorization: Bearer ' . $chave, 'Accept: application/json']
        );
        if ($resposta !== null) {
            $resultados = etripGeocodingConverter((array) ($resposta['features'] ?? []), 1);
            if ($resultados) {
                etripCacheGuardar('geocoding', $parametros, ['resultados' => $resultados], ETRIP_CACHE_GEO_SEGUNDOS);
                return ['fonte' => 'api', 'aviso' => null, 'resultados' => $resultados];
            }
        }
    }

    $nomeCidade = etripCidadeLocalPorCoordenada($lat, $lon);
    $resultados = [];
    if ($nomeCidade !== null) {
        $resultados[] = ['nome' => $nomeCidade . ', ES', 'cidade' => $nomeCidade, 'uf' => 'ES', 'lat' => $lat, 'lon' => $lon];
    }
    return [
        'fonte' => 'local',
        'aviso' => $nomeCidade !== null
            ? 'Localização aproximada pela cidade mais próxima.'
            : 'Não foi possível identificar esse ponto agora.',
        'resultados' => $resultados,
    ];
}
