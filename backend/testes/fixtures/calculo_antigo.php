<?php
/**
 * Cópia CONGELADA das funções de cálculo do Resultado.php original.
 * Serve apenas como referência nos testes de paridade — não é carregada
 * por nenhuma página nem pela API. Não alterar.
 */

function calcularBateriaDisponivel($capacidadeBateriaKwh, $percentualSaida) {
    return $capacidadeBateriaKwh * ($percentualSaida / 100);
}

function calcularBateriaReserva($capacidadeBateriaKwh, $percentualChegadaDesejado) {
    return $capacidadeBateriaKwh * ($percentualChegadaDesejado / 100);
}

function calcularEnergiaNecessaria($distanciaKm, $consumoMedioKwhKm) {
    return $distanciaKm * $consumoMedioKwhKm;
}

function calcularCustoEstimado($energiaNecessariaKwh, $tarifaReaisKwh) {
    return round($energiaNecessariaKwh * $tarifaReaisKwh, 2);
}

function calcularTempoRecargaMinutos($energiaFaltanteKwh, $potenciaCarregadorKw) {
    if ($potenciaCarregadorKw <= 0) {
        return 0;
    }
    return round(($energiaFaltanteKwh / $potenciaCarregadorKw) * 60, 0);
}

function calcularViagem($capacidadeBateriaKwh, $consumoMedioKwhKm, $percentualSaida, $percentualChegadaDesejado, $distanciaKm) {
    if ($percentualSaida < 0 || $percentualSaida > 100) {
        throw new Exception('Percentual de saída inválido. Deve estar entre 0 e 100.');
    }
    if ($percentualChegadaDesejado < 0 || $percentualChegadaDesejado > 100) {
        throw new Exception('Percentual de chegada inválido. Deve estar entre 0 e 100.');
    }
    if ($percentualSaida <= $percentualChegadaDesejado) {
        throw new Exception('O percentual de bateria ao sair deve ser maior que o percentual desejado na chegada.');
    }
    if ($distanciaKm <= 0) {
        throw new Exception('Distância inválida.');
    }

    $bateriaDisponivelKwh = calcularBateriaDisponivel($capacidadeBateriaKwh, $percentualSaida);
    $bateriaReservaKwh    = calcularBateriaReserva($capacidadeBateriaKwh, $percentualChegadaDesejado);
    $bateriaUtilizavelKwh = $bateriaDisponivelKwh - $bateriaReservaKwh;
    $energiaNecessariaKwh = calcularEnergiaNecessaria($distanciaKm, $consumoMedioKwhKm);

    $distanciaMaximaKm = $consumoMedioKwhKm > 0 ? $bateriaDisponivelKwh / $consumoMedioKwhKm : 0;

    if ($energiaNecessariaKwh <= $bateriaUtilizavelKwh) {
        $situacao = 'ok';
    } elseif ($distanciaKm <= $distanciaMaximaKm) {
        $situacao = 'chega_sem_reserva';
    } else {
        $situacao = 'precisa_parar';
    }

    $energiaFaltanteKwh = $situacao === 'ok'
        ? 0
        : round($energiaNecessariaKwh - $bateriaUtilizavelKwh, 2);

    return [
        'situacao'                  => $situacao,
        'bateria_disponivel_kwh'    => round($bateriaDisponivelKwh, 2),
        'bateria_reserva_kwh'       => round($bateriaReservaKwh, 2),
        'bateria_utilizavel_kwh'    => round($bateriaUtilizavelKwh, 2),
        'energia_necessaria_kwh'    => round($energiaNecessariaKwh, 2),
        'energia_faltante_kwh'      => $energiaFaltanteKwh,
        'distancia_maxima_km'       => round($distanciaMaximaKm, 1),
    ];
}

/** Bateria na chegada derivada dos campos que o cálculo antigo devolvia. */
function bateriaChegadaAntiga(array $resultado, float $capacidade): int
{
    $restante = $resultado['bateria_disponivel_kwh'] - $resultado['energia_necessaria_kwh'];
    return max(0, min(100, (int) round(($restante / $capacidade) * 100)));
}
