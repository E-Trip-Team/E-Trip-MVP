<?php
/**
 * GeometriaRotasServico — base geométrica do motor de multiparadas seguro.
 *
 * Entrada e saída SEMPRE em [lat, lon]. A conversão da geometria da ORS
 * ([lon, lat] -> [lat, lon]) acontece apenas em CoordenadaServico.php,
 * através de etripDeOrsLinha(). Aqui nenhuma coordenada é trocada de ordem.
 *
 * Toda distância usa o haversine único de CoordenadaServico.php. Os limites
 * (adensamento, tolerância, intervalo de busca, raio da Terra) vêm de
 * ParadasConfig.php — nenhum número mágico neste arquivo.
 */

require_once __DIR__ . '/ParadasConfig.php';
require_once __DIR__ . '/CoordenadaServico.php';

/**
 * Normaliza, adensifica e mede a rota.
 *
 * Pontos repetidos ou inválidos são descartados. Segmentos mais longos que
 * ADENSAMENTO_MAXIMO_KM são interpolados linearmente em lat/lon (aproximação
 * adequada em trechos curtos) para que a projeção de postos não caia entre
 * dois vértices distantes. O km acumulado de cada ponto é calculado com o
 * haversine único.
 *
 * @return array {pontos: [[lat,lon], ...], km: [0.0, ...], distancia_km: float}
 */
function etripGeometriaPreparar(array $geometria, float $passoMaxKm = ADENSAMENTO_MAXIMO_KM): array
{
    $vazia = ['pontos' => [], 'km' => [], 'distancia_km' => 0.0];
    $passo = $passoMaxKm > 0 ? $passoMaxKm : ADENSAMENTO_MAXIMO_KM;

    $originais = [];
    foreach ($geometria as $ponto) {
        $ponto = (array) $ponto;
        if (!is_numeric($ponto[0] ?? null) || !is_numeric($ponto[1] ?? null)) {
            continue;
        }
        $lat = (float) $ponto[0];
        $lon = (float) $ponto[1];
        if (abs($lat) > 90 || abs($lon) > 180) {
            continue;
        }
        if ($originais) {
            $ultimo = $originais[count($originais) - 1];
            if (etripDistanciaKm($ultimo[0], $ultimo[1], $lat, $lon) <= TOLERANCIA_KM) {
                continue;
            }
        }
        $originais[] = [$lat, $lon];
    }
    if (count($originais) < 2) {
        if (!$originais) {
            return $vazia;
        }
        return ['pontos' => $originais, 'km' => [0.0], 'distancia_km' => 0.0];
    }

    $pontos = [$originais[0]];
    for ($i = 1, $total = count($originais); $i < $total; $i++) {
        $a = $originais[$i - 1];
        $b = $originais[$i];
        $distancia = etripDistanciaKm($a[0], $a[1], $b[0], $b[1]);
        $partes = $distancia > $passo ? (int) ceil($distancia / $passo) : 1;
        $partes = max(1, min($partes, MAX_PONTOS_DENSIFICADOS));
        for ($j = 1; $j <= $partes; $j++) {
            $fracao = $j / $partes;
            $pontos[] = [
                $a[0] + ($b[0] - $a[0]) * $fracao,
                $a[1] + ($b[1] - $a[1]) * $fracao,
            ];
        }
    }

    $km = [0.0];
    for ($i = 1, $total = count($pontos); $i < $total; $i++) {
        $km[] = $km[$i - 1] + etripDistanciaKm(
            $pontos[$i - 1][0], $pontos[$i - 1][1], $pontos[$i][0], $pontos[$i][1]
        );
    }

    return [
        'pontos' => $pontos,
        'km' => $km,
        'distancia_km' => $km[count($km) - 1],
    ];
}

/** Aceita geometria crua [lat,lon] ou estrutura já preparada. */
function etripGeometriaPreparada(array $entrada): array
{
    if (isset($entrada['pontos']) && isset($entrada['km']) && is_array($entrada['pontos'])) {
        return $entrada;
    }
    return etripGeometriaPreparar($entrada);
}

/**
 * Distância até a linha da rota e posição projetada (km desde a origem).
 *
 * A projeção usa um plano local equiretangular em km: x = lon·cos(lat)·grauKm,
 * y = lat·grauKm, com o cosseno tomado na latitude média do segmento. O ponto
 * projetado é clampado ao segmento, então antes da origem/devolto ao destino a
 * posição fica em 0/km total e a distância continua crescendo.
 *
 * @return array {km, distancia_km, lat_projetado, lon_projetado}
 */
function etripGeometriaProjecao(array $geometriaOuPreparada, float $lat, float $lon): array
{
    $preparada = etripGeometriaPreparada($geometriaOuPreparada);
    $pontos = $preparada['pontos'] ?? [];
    $km = $preparada['km'] ?? [];
    if (!$pontos) {
        return ['km' => 0.0, 'distancia_km' => 0.0, 'lat_projetado' => null, 'lon_projetado' => null];
    }
    $primeiro = $pontos[0];
    if (count($pontos) < 2) {
        return [
            'km' => 0.0,
            'distancia_km' => round(etripDistanciaKm($lat, $lon, $primeiro[0], $primeiro[1]), 3),
            'lat_projetado' => $primeiro[0],
            'lon_projetado' => $primeiro[1],
        ];
    }

    $grauKm = deg2rad(1) * RAIO_TERRA_KM;
    $melhorDistancia = PHP_FLOAT_MAX;
    $melhorKm = 0.0;
    $melhorLat = $primeiro[0];
    $melhorLon = $primeiro[1];

    for ($i = 0, $ultimo = count($pontos) - 1; $i < $ultimo; $i++) {
        $a = $pontos[$i];
        $b = $pontos[$i + 1];
        $segmentoKm = (float) ($km[$i + 1] ?? 0) - (float) ($km[$i] ?? 0);
        if ($segmentoKm <= TOLERANCIA_KM) {
            continue;
        }

        $latReferencia = ($a[0] + $b[0] + $lat) / 3;
        $escalaX = cos(deg2rad($latReferencia)) * $grauKm;
        $ax = $a[1] * $escalaX;
        $ay = $a[0] * $grauKm;
        $bx = $b[1] * $escalaX;
        $by = $b[0] * $grauKm;
        $px = $lon * $escalaX;
        $py = $lat * $grauKm;

        $dx = $bx - $ax;
        $dy = $by - $ay;
        $comprimento2 = $dx * $dx + $dy * $dy;
        if ($comprimento2 <= 0) {
            continue;
        }
        $t = (($px - $ax) * $dx + ($py - $ay) * $dy) / $comprimento2;
        $t = max(0.0, min(1.0, $t));

        $projLat = $a[0] + ($b[0] - $a[0]) * $t;
        $projLon = $a[1] + ($b[1] - $a[1]) * $t;
        $distancia = etripDistanciaKm($lat, $lon, $projLat, $projLon);
        if ($distancia < $melhorDistancia) {
            $melhorDistancia = $distancia;
            $melhorKm = (float) ($km[$i] ?? 0) + $segmentoKm * $t;
            $melhorLat = $projLat;
            $melhorLon = $projLon;
        }
    }

    return [
        'km' => round($melhorKm, 3),
        'distancia_km' => round($melhorDistancia, 3),
        'lat_projetado' => $melhorLat,
        'lon_projetado' => $melhorLon,
    ];
}

/** Ponto [lat, lon] a uma distância informada desde a origem (km). */
function etripGeometriaPontoEmKm(array $geometriaOuPreparada, float $kmDesejado): array
{
    $preparada = etripGeometriaPreparada($geometriaOuPreparada);
    $pontos = $preparada['pontos'] ?? [];
    $km = $preparada['km'] ?? [];
    if (!$pontos) {
        return [];
    }
    if (count($pontos) === 1) {
        return $pontos[0];
    }

    $total = (float) ($preparada['distancia_km'] ?? $km[count($km) - 1]);
    $alvo = max(0.0, min($total, $kmDesejado));
    for ($i = 0, $ultimo = count($pontos) - 1; $i < $ultimo; $i++) {
        $inicio = (float) $km[$i];
        $fim = (float) $km[$i + 1];
        if ($alvo <= $fim || $i === $ultimo - 1) {
            $segmento = $fim - $inicio;
            $fracao = $segmento > 0 ? max(0.0, min(1.0, ($alvo - $inicio) / $segmento)) : 0.0;
            return [
                $pontos[$i][0] + ($pontos[$i + 1][0] - $pontos[$i][0]) * $fracao,
                $pontos[$i][1] + ($pontos[$i + 1][1] - $pontos[$i][1]) * $fracao,
            ];
        }
    }
    return $pontos[count($pontos) - 1];
}

/**
 * Pontos espaçados ao longo de TODA a rota para consultar a OCM.
 * Origem e destino sempre presentes; o último ponto é o destino exato.
 */
function etripGeometriaPontosBusca(array $geometriaOuPreparada, float $intervaloKm = INTERVALO_BUSCA_KM): array
{
    $preparada = etripGeometriaPreparada($geometriaOuPreparada);
    $pontos = $preparada['pontos'] ?? [];
    if (!$pontos) {
        return [];
    }
    if (count($pontos) === 1) {
        return $pontos;
    }

    $total = (float) ($preparada['distancia_km'] ?? 0);
    $passo = $intervaloKm > 0 ? $intervaloKm : INTERVALO_BUSCA_KM;
    $amostras = [$pontos[0]];
    for ($posicao = $passo; $posicao < $total - TOLERANCIA_KM; $posicao += $passo) {
        $amostras[] = etripGeometriaPontoEmKm($preparada, $posicao);
    }
    $destino = $pontos[count($pontos) - 1];
    $ultima = $amostras[count($amostras) - 1];
    if (etripDistanciaKm($ultima[0], $ultima[1], $destino[0], $destino[1]) > TOLERANCIA_KM) {
        $amostras[] = $destino;
    }
    return $amostras;
}
