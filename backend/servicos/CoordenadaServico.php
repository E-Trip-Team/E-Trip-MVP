<?php
/**
 * CoordenadaServico — ÚNICO lugar de conversão entre os formatos de coordenada.
 *
 * Regra documentada:
 *   - ORS (Directions e Pelias Geocoding) usa [longitude, latitude].
 *   - Leaflet (navegador) usa [latitude, longitude].
 *   - O banco guarda latitude e longitude em colunas separadas.
 *
 * Toda conversão passa por aqui. Nenhum serviço deve trocar a ordem diretamente.
 */

/** Raio da Terra e limites do motor: único lugar → ParadasConfig.php. */
require_once __DIR__ . '/ParadasConfig.php';

/** Lat/lon separados -> par ORS [lon, lat]. */
function etripParaOrs(float $lat, float $lon): array {
    return [$lon, $lat];
}

/** Par ORS [lon, lat] -> ['lat' => ..., 'lon' => ...]. */
function etripDeOrs(array $ponto): array {
    if (count($ponto) < 2 || !is_numeric($ponto[0]) || !is_numeric($ponto[1])) {
        return ['lat' => null, 'lon' => null];
    }
    return ['lat' => (float) $ponto[1], 'lon' => (float) $ponto[0]];
}

/** Linha ORS [[lon,lat], ...] -> [[lat,lon], ...] para Leaflet. */
function etripDeOrsLinha(array $coordenadas): array {
    $convertidas = [];
    foreach ($coordenadas as $ponto) {
        $convertido = etripDeOrs((array) $ponto);
        if ($convertido['lat'] !== null && $convertido['lon'] !== null) {
            $convertidas[] = [$convertido['lat'], $convertido['lon']];
        }
    }
    return $convertidas;
}

/** Distância em linha reta (haversine) em km entre dois pontos lat/lon. */
function etripDistanciaKm(float $lat1, float $lon1, float $lat2, float $lon2): float {
    $raio = RAIO_TERRA_KM;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) ** 2
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
    return $raio * 2 * atan2(sqrt($a), sqrt(1 - $a));
}
