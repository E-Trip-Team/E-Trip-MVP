<?php
/**
 * Teste isolado dos serviços da Etapa 2.2 (CLI).
 * Uso: php backend/testes/testar_servicos.php
 * Nunca imprime chaves.
 */
require dirname(__DIR__, 2) . '/bootstrap.php';

function resumo(string $rotulo, array $resposta): void {
    $fonte = (string) ($resposta['fonte'] ?? '?');
    $aviso = isset($resposta['aviso']) && $resposta['aviso'] !== ''
        ? ' | aviso: ' . $resposta['aviso']
        : '';
    echo $rotulo . ': fonte=' . $fonte . $aviso . "\n";

    if (isset($resposta['resultados'])) {
        $resultados = $resposta['resultados'];
        echo '  sugestões=' . count($resultados)
            . ($resultados ? ' | 1a=' . mb_substr((string) $resultados[0]['nome'], 0, 50)
                . ' | lat/lon=' . $resultados[0]['lat'] . ',' . $resultados[0]['lon'] : '')
            . "\n";
    }
    if (isset($resposta['geometria'])) {
        echo '  km=' . $resposta['distancia_km']
            . ' | min=' . $resposta['duracao_min']
            . ' | vértices Leaflet=' . count($resposta['geometria'])
            . ($resposta['geometria'] ? ' | 1o=' . json_encode($resposta['geometria'][0]) : '')
            . "\n";
    }
    if (isset($resposta['postos'])) {
        $postos = $resposta['postos'];
        echo '  postos=' . count($postos)
            . ($postos ? ' | 1o=' . mb_substr($postos[0]['nome'], 0, 35)
                . ' | a ' . $postos[0]['distancia_km'] . ' km'
                . ' | ' . etripPotenciaTexto($postos[0]['potencia_max_kw'] ?? 0)
                . ' | ' . $postos[0]['status'] : '')
            . "\n";
    }
}

$autocomplete = etripGeocodingAutocomplete('Vitoria');
resumo('Autocomplete "Vitoria"', $autocomplete);
resumo('Autocomplete "Vitoria" (2a chamada)', etripGeocodingAutocomplete('Vitoria'));

$busca = etripGeocodingSearch('Vitoria, ES', -20.3155, -40.3128);
resumo('Search "Vitoria, ES"', $busca);

resumo('Reverse (-20.3155, -40.3128)', etripGeocodingReverse(-20.3155, -40.3128));

$rota = etripRotaCalcular(-20.3155, -40.3128, -20.3297, -40.2925);
resumo('Rota Vitoria -> Vila Velha', $rota);
resumo('Rota Vitoria -> Vila Velha (2a chamada)', etripRotaCalcular(-20.3155, -40.3128, -20.3297, -40.2925));

$postos = etripPostosListar(-20.3155, -40.3128, 10, 5);
resumo('Postos em 10 km', $postos);
resumo('Postos em 10 km (2a chamada)', etripPostosListar(-20.3155, -40.3128, 10, 5));

echo 'Validação: ' . etripGeocodingValidarTexto('ab') . "\n";
echo 'Conversão ORS->Leaflet: ' . json_encode(etripDeOrs([-40.3128, -20.3155])) . "\n";
