<?php
/**
 * GoogleMapsLinks.php — links oficiais do Google Maps URLs (sem chave/API/SDK).
 *
 * Documentação (confirmada): https://developers.google.com/maps/documentation/urls/get-started
 * - Formato directions: https://www.google.com/maps/dir/?api=1&origin=...&destination=...&waypoints=...&travelmode=driving
 * - Formato search:     https://www.google.com/maps/search/?api=1&query=...
 * - Waypoints separados por "|" (codificado como %7C). Cada waypoint é "lat,lon".
 * - Limite de waypoints (doc): até 3 em navegadores mobile e até 9 nos demais.
 *   Como o ETRIP é mobile-first, usamos o limite conservador (3).
 * - Limite total da URL: 2.048 caracteres (doc). Usamos margem segura de 1.800.
 * - Sem origin no "navegar até aqui": o Google usa a localização atual do usuário.
 *
 * Segurança/privacidade: só aceita coordenadas numéricas validadas (lat/lon dentro
 * dos limites reais). Nunca usa texto livre. Não faz acesso a rede nem a banco.
 */

/** Limite de waypoints por link (doc: 3 mobile / 9 demais). Conservador por ser mobile-first. */
const LIMITE_WAYPOINTS_GOOGLE = 3;

/** Limite seguro de tamanho da URL (doc: 2048). Margem para codificação. */
const LIMITE_URL_GOOGLE = 1800;

/** Casas decimais das coordenadas no link (5 casas ≈ 1,1 m). */
const CASAS_DECIMAIS_GOOGLE = 5;

function etripGoogleCoordValida($lat, $lon): bool
{
    if (!is_numeric($lat) || !is_numeric($lon)) {
        return false;
    }
    $lat = (float) $lat;
    $lon = (float) $lon;
    if (!is_finite($lat) || !is_finite($lon)) {
        return false;
    }
    return $lat >= -90.0 && $lat <= 90.0 && $lon >= -180.0 && $lon <= 180.0;
}

/** Formata "lat,lon" com ponto decimal e casas fixas. Só chamar com coords válidas. */
function etripGoogleCoord($lat, $lon, int $casas = CASAS_DECIMAIS_GOOGLE): string
{
    $casas = max(1, min(6, $casas));
    return number_format((float) $lat, $casas, '.', '') . ',' . number_format((float) $lon, $casas, '.', '');
}

/** Normaliza um ponto {lat,lon} ou [lat,lon]. Retorna ['lat'=>,'lon'=>] ou null. */
function etripGoogleNormalizarPonto($ponto): ?array
{
    if (is_array($ponto)) {
        $lat = $ponto['lat'] ?? ($ponto[0] ?? null);
        $lon = $ponto['lon'] ?? ($ponto[1] ?? null);
    } else {
        return null;
    }
    if (!etripGoogleCoordValida($lat, $lon)) {
        return null;
    }
    return ['lat' => (float) $lat, 'lon' => (float) $lon];
}

function etripGoogleMapsLinkBusca($lat, $lon): ?string
{
    if (!etripGoogleCoordValida($lat, $lon)) {
        return null;
    }
    $query = http_build_query([
        'api' => '1',
        'query' => etripGoogleCoord($lat, $lon),
    ], '', '&', PHP_QUERY_RFC3986);
    $url = 'https://www.google.com/maps/search/?' . $query;
    return strlen($url) <= LIMITE_URL_GOOGLE ? $url : null;
}

function etripGoogleMapsLinkNavegar($lat, $lon): ?string
{
    if (!etripGoogleCoordValida($lat, $lon)) {
        return null;
    }
    $query = http_build_query([
        'api' => '1',
        'destination' => etripGoogleCoord($lat, $lon),
        'travelmode' => 'driving',
    ], '', '&', PHP_QUERY_RFC3986);
    $url = 'https://www.google.com/maps/dir/?' . $query;
    return strlen($url) <= LIMITE_URL_GOOGLE ? $url : null;
}

/**
 * Monta um link de directions para um trecho (origem, waypoints, destino).
 * $waypoints: lista de ['lat'=>,'lon'=>] já validados.
 */
function etripGoogleMapsLinkTrecho(array $origem, array $destino, array $waypoints = [], int $casas = CASAS_DECIMAIS_GOOGLE): ?string
{
    $params = [
        'api' => '1',
        'origin' => etripGoogleCoord($origem['lat'], $origem['lon'], $casas),
        'destination' => etripGoogleCoord($destino['lat'], $destino['lon'], $casas),
        'travelmode' => 'driving',
    ];
    if (!empty($waypoints)) {
        $params['waypoints'] = implode('|', array_map(function ($p) use ($casas) {
            return etripGoogleCoord($p['lat'], $p['lon'], $casas);
        }, $waypoints));
    }
    $url = 'https://www.google.com/maps/dir/?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    if (strlen($url) <= LIMITE_URL_GOOGLE) {
        return $url;
    }
    // Tenta reduzir precisão (mínimo 4 casas ≈ 11 m, ainda seguro para navegação).
    if ($casas > 4) {
        return etripGoogleMapsLinkTrecho($origem, $destino, $waypoints, $casas - 1);
    }
    return null;
}

/**
 * Gera link(s) de viagem no Google Maps a partir de coordenadas validadas.
 *
 * @param array $origem  ['lat'=>,'lon'=>]
 * @param array $paradas lista de paradas; cada item pode ser ['lat','lon'] ou
 *                       conter 'posto' => ['lat','lon']. Posto reserva NÃO entra.
 * @param array $destino ['lat'=>,'lon'=>]
 * @return array{links: array<int,array{url:string,rotulo:string,parte:int,total:int}>, avisos: string[]}
 */
function etripGoogleMapsLinksViagem($origem, $paradas, $destino): array
{
    $resultado = ['links' => [], 'avisos' => []];
    $o = etripGoogleNormalizarPonto($origem);
    $d = etripGoogleNormalizarPonto($destino);
    if (!$o || !$d) {
        return $resultado;
    }

    // Coleta apenas paradas com coordenadas válidas, na ordem. Ignora reserva/backup.
    $pontos = [];
    foreach ((array) $paradas as $parada) {
        if (!is_array($parada)) {
            continue;
        }
        $candidato = null;
        if (isset($parada['posto']) && is_array($parada['posto'])) {
            $candidato = etripGoogleNormalizarPonto($parada['posto']);
        }
        if (!$candidato) {
            $candidato = etripGoogleNormalizarPonto($parada);
        }
        if ($candidato) {
            $pontos[] = $candidato;
        }
    }

    // Sem paradas: um link direto.
    if (empty($pontos)) {
        $url = etripGoogleMapsLinkTrecho($o, $d, []);
        if ($url) {
            $resultado['links'][] = ['url' => $url, 'rotulo' => 'Abrir no Google Maps', 'parte' => 1, 'total' => 1];
        }
        return $resultado;
    }

    // Divide em partes respeitando o limite de waypoints (doc: 3 mobile / 9 demais).
    // Cada parte: origin + até N waypoints + destination.
    // Parte intermediária termina em uma parada; a seguinte começa nela.
    $limite = max(1, (int) LIMITE_WAYPOINTS_GOOGLE);
    $partes = [];
    $indice = 0;
    $origemParte = $o;
    $totalPontos = count($pontos);

    while ($indice < $totalPontos) {
        $restantes = $totalPontos - $indice;
        if ($restantes <= $limite) {
            // Cabe tudo: fecha no destino real.
            $wps = array_slice($pontos, $indice, $restantes);
            $partes[] = ['origem' => $origemParte, 'waypoints' => $wps, 'destino' => $d];
            $indice = $totalPontos;
            $origemParte = $d;
            break;
        }

        // Não cabe: usa `limite` waypoints e encerra esta parte na próxima parada,
        // que será a origem da parte seguinte (continuidade garantida).
        $wps = array_slice($pontos, $indice, $limite);
        $destinoParte = $pontos[$indice + $limite];
        $partes[] = ['origem' => $origemParte, 'waypoints' => $wps, 'destino' => $destinoParte];
        $origemParte = $destinoParte;
        $indice += $limite + 1;
    }

    // Se sobrou origem sem fechar no destino real (caso de arredondamento defensivo).
    if ($indice >= $totalPontos && ($origemParte['lat'] !== $d['lat'] || $origemParte['lon'] !== $d['lon'])) {
        $partes[] = ['origem' => $origemParte, 'waypoints' => [], 'destino' => $d];
    }

    $totalPartes = count($partes);
    foreach ($partes as $i => $parte) {
        $url = etripGoogleMapsLinkTrecho($parte['origem'], $parte['destino'], $parte['waypoints']);
        if (!$url) {
            $url = etripGoogleMapsLinkTrecho($parte['origem'], $parte['destino'], []);
            if ($url) {
                $resultado['avisos'][] = 'Uma parte do link foi simplificada por limite de tamanho.';
            }
        }
        if (!$url) {
            continue;
        }
        $numero = $i + 1;
        $resultado['links'][] = [
            'url' => $url,
            'rotulo' => $totalPartes > 1 ? ('Parte ' . $numero . ' de ' . $totalPartes) : 'Abrir no Google Maps',
            'parte' => $numero,
            'total' => $totalPartes,
        ];
    }

    if ($totalPartes > 1) {
        $resultado['avisos'][] = 'A viagem foi dividida em ' . $totalPartes . ' partes por limite do Google Maps. Cada parte seguinte começa na última parada da anterior.';
    }

    return $resultado;
}

/* ---- Nomes da especificação (wrappers) ---- */

function linkViagem($origem, $paradas, $destino): array
{
    return etripGoogleMapsLinksViagem($origem, $paradas, $destino);
}

function linkVerNoGoogleMaps($lat, $lon): ?string
{
    return etripGoogleMapsLinkBusca($lat, $lon);
}

function linkNavegarAteGoogleMaps($lat, $lon): ?string
{
    return etripGoogleMapsLinkNavegar($lat, $lon);
}
