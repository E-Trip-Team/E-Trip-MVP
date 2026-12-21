<?php
/**
 * RotaGeometriaServico — medição sobre a geometria já normalizada em [lat, lon].
 * Toda distância aqui usa o haversine único de CoordenadaServico.php.
 */

require_once __DIR__ . '/CoordenadaServico.php';

/** Distância total da geometria em km (soma dos segmentos consecutivos). */
function etripGeometriaDistKm(array $geometria): float
{
    $total = 0.0;
    $anterior = $geometria[0] ?? null;
    foreach ($geometria as $ponto) {
        $atual = [(float) ($ponto[0] ?? 0), (float) ($ponto[1] ?? 0)];
        if ($anterior !== null) {
            $total += etripDistanciaKm($anterior[0], $anterior[1], $atual[0], $atual[1]);
        }
        $anterior = $atual;
    }
    return $total;
}

/**
 * Distância percorrida até o ponto da rota mais próximo do posto e desvio
 * (distância do posto até o traçado). Usa geometria [lat,lon].
 */
function etripProgressoNaRota(array $geometria, float $lat, float $lon): array
{
    $percorrido = 0.0;
    $menor = PHP_FLOAT_MAX;
    $progresso = 0.0;
    $anterior = $geometria[0] ?? null;

    foreach ($geometria as $ponto) {
        $pLat = (float) ($ponto[0] ?? 0);
        $pLon = (float) ($ponto[1] ?? 0);
        if ($anterior !== null) {
            $percorrido += etripDistanciaKm(
                (float) ($anterior[0] ?? 0), (float) ($anterior[1] ?? 0), $pLat, $pLon
            );
            $distancia = etripDistanciaKm($pLat, $pLon, $lat, $lon);
            if ($distancia < $menor) {
                $menor = $distancia;
                $progresso = $percorrido;
            }
        }
        $anterior = [$pLat, $pLon];
    }

    return [
        'progresso_km' => round($progresso, 2),
        'distancia_rota_km' => $menor === PHP_FLOAT_MAX ? 0.0 : round($menor, 2),
    ];
}

/** Ponto interpolado da geometria a uma distância aproximada da origem. */
function etripPontoNaRota(array $geometria, float $distanciaKm): array
{
    if (!$geometria) {
        return [];
    }
    $percorrido = 0.0;
    $anterior = $geometria[0];
    foreach ($geometria as $ponto) {
        $pLat = (float) ($ponto[0] ?? 0);
        $pLon = (float) ($ponto[1] ?? 0);
        $trecho = etripDistanciaKm(
            (float) ($anterior[0] ?? 0), (float) ($anterior[1] ?? 0), $pLat, $pLon
        );
        if ($percorrido + $trecho >= $distanciaKm && $trecho > 0) {
            $fracao = max(0.0, min(1.0, ($distanciaKm - $percorrido) / $trecho));
            return [
                (float) ($anterior[0] ?? 0) + ($pLat - (float) ($anterior[0] ?? 0)) * $fracao,
                (float) ($anterior[1] ?? 0) + ($pLon - (float) ($anterior[1] ?? 0)) * $fracao,
            ];
        }
        $percorrido += $trecho;
        $anterior = [$pLat, $pLon];
    }
    $ultimo = (array) end($geometria);
    return [(float) ($ultimo[0] ?? 0), (float) ($ultimo[1] ?? 0)];
}
