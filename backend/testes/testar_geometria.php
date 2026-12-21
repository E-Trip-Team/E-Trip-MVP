<?php
/**
 * Testes do PASSO 1 do motor de multiparadas: constantes únicas + geometria.
 * Sem rede, sem banco, sem chaves. Uso: php backend/testes/testar_geometria.php
 */

require_once dirname(__DIR__) . '/servicos/ParadasConfig.php';
require_once dirname(__DIR__) . '/servicos/CoordenadaServico.php';
require_once dirname(__DIR__) . '/servicos/GeometriaRotasServico.php';

$falhas = 0;
function linha(string $texto): void { echo $texto . PHP_EOL; }
function afirmar(bool $ok, string $descricao): void {
    global $falhas;
    linha(($ok ? 'OK    ' : 'FALHA ') . $descricao);
    if (!$ok) { $falhas++; }
}
function perto(float $obtido, float $esperado, float $tolerancia): bool {
    return abs($obtido - $esperado) <= $tolerancia;
}

/** Reta sintética em [lat,lon] ( longitude ≈ 104,6 km/grau nesta latitude ). */
function linhaTeste(float $km, float $lat = -20.3155, float $lon = -40.3128): array
{
    $pontos = [];
    for ($i = 0; $i <= 2; $i++) {
        $pontos[] = [$lat, $lon + ($km * $i / 2) / 104.6];
    }
    return $pontos;
}

linha('=== 1) Constantes: único arquivo de configuração do motor ===');
$esperadas = [
    'RESERVA_MINIMA_PERCENTUAL' => 10.0,
    'CONFORTO_CHEGADA_POSTO_PERCENTUAL' => 15.0,
    'FATOR_SEGURANCA_CONSUMO' => 1.15,
    'TETO_CARGA_PERCENTUAL' => 80.0,
    'CORREDOR_PADRAO_KM' => 3.0,
    'CORREDOR_MAXIMO_KM' => 8.0,
    'POTENCIA_MIN_VIAGEM_KW' => 50.0,
    'CARGA_MINIMA_VALE_PARADA_PERCENTUAL' => 10.0,
    'CARGA_MINIMA_VALE_PARADA_MINUTOS' => 10.0,
    'FATOR_POTENCIA_MEDIA' => 0.7,
    'PASSO_BATERIA_DP_PERCENTUAL' => 5.0,
    'MAX_PARADAS_ALERTA' => 15,
    'INTERVALO_BUSCA_KM' => 40.0,
    'RAIO_BUSCA_KM' => 20.0,
    'CACHE_REGIAO_SEGUNDOS' => 21600.0,
    'MAX_CONSULTAS_OCM_POR_CALCULO' => 20.0,
    'MAX_ITERACOES_REPLANEJAMENTO' => 2.0,
    'MAX_CHAMADAS_ROTA_EXTRA_POR_CALCULO' => 1.0,
];
foreach ($esperadas as $nome => $valor) {
    $ok = defined($nome) && perto((float) constant($nome), $valor, 1e-9);
    linha(sprintf('  %-36s = %-8s %s', $nome, defined($nome) ? (string) constant($nome) : '(ausente)', $ok ? 'OK' : 'DIVERGE'));
    if (!$ok) { $falhas++; }
}

linha('');
linha('=== 2) Conversão ORS [lon,lat] -> [lat,lon] em um único lugar ===');
$convertida = etripDeOrsLinha([[-40.3128, -20.3155], [-40.3050, -20.3200]]);
linha(sprintf('  latitude: [%.4f, %.4f]  longitude: [%.4f, %.4f]',
    $convertida[0][0], $convertida[1][0], $convertida[0][1], $convertida[1][1]));
afirmar(count($convertida) === 2, 'a geometria convertida mantém os 2 pontos');
afirmar(perto($convertida[0][0], -20.3155, 1e-6) && perto($convertida[0][1], -40.3128, 1e-6),
    'Vitória continua em [lat, lon], sem troca (não cai no oceano)');

linha('');
linha('=== 3) Adensamento + km acumulado ===');
$bruta = linhaTeste(20.0);
$preparada = etripGeometriaPreparar($bruta);
$maiorLaco = 0.0;
$monotonica = true;
for ($i = 1, $total = count($preparada['km']); $i < $total; $i++) {
    $laco = $preparada['km'][$i] - $preparada['km'][$i - 1];
    $maiorLaco = max($maiorLaco, $laco);
    $monotonica = $monotonica && $laco > 0;
}
linha(sprintf('  pontos=%d  km total=%.2f  maior trecho=%.3f km',
    count($preparada['pontos']), $preparada['distancia_km'], $maiorLaco));
afirmar(count($preparada['pontos']) >= 20, 'segmento de 20 km foi adensado');
afirmar($maiorLaco <= ADENSAMENTO_MAXIMO_KM + TOLERANCIA_KM, 'nenhum trecho passa do passo máximo');
afirmar(perto($preparada['distancia_km'], 20.0, 0.5), 'distância total preservada pelo haversine');
afirmar(perto($preparada['km'][0], 0.0, 1e-9) && $monotonica, 'km acumulado começa em 0 e cresce');

linha('');
linha('=== 4) Projeção: ponto exatamente sobre um vértice ===');
$g60 = etripGeometriaPreparar(linhaTeste(60.0));
$sobre40 = etripGeometriaPontoEmKm($g60, 40.0);
$proj = etripGeometriaProjecao($g60, $sobre40[0], $sobre40[1]);
linha(sprintf('  km=%.2f  distância à rota=%.3f km', $proj['km'], $proj['distancia_km']));
afirmar(perto($proj['km'], 40.0, 0.5), 'posição projetada bate com o marco de 40 km');
afirmar(perto($proj['distancia_km'], 0.0, 0.05), 'ponto sobre a rota tem desvio zero');

linha('');
linha('=== 5) Projeção: posto a ~5 km da linha ===');
$sobre30 = etripGeometriaPontoEmKm($g60, 30.0);
$proj = etripGeometriaProjecao($g60, $sobre30[0] + 0.045, $sobre30[1]);
linha(sprintf('  km=%.2f  distância à rota=%.2f km', $proj['km'], $proj['distancia_km']));
afirmar(perto($proj['distancia_km'], 5.0, 0.5), 'distância até a linha calculada corretamente');
afirmar(perto($proj['km'], 30.0, 1.0), 'km projetado permanece no meio da rota');

linha('');
linha('=== 6) Clamp antes da origem e depois do destino ===');
$antes = etripGeometriaProjecao($g60, $g60['pontos'][0][0], $g60['pontos'][0][1] - 0.1);
$depois = etripGeometriaProjecao($g60, $g60['pontos'][count($g60['pontos']) - 1][0], $g60['pontos'][count($g60['pontos']) - 1][1] + 0.1);
linha(sprintf('  antes: km=%.2f desvio=%.2f | depois: km=%.2f desvio=%.2f',
    $antes['km'], $antes['distancia_km'], $depois['km'], $depois['distancia_km']));
afirmar($antes['km'] <= TOLERANCIA_KM && $antes['distancia_km'] > 5.0, 'antes da origem: km=0 e desvio crescendo');
afirmar(perto($depois['km'], $g60['distancia_km'], 0.5) && $depois['distancia_km'] > 5.0,
    'depois do destino: km=total e desvio crescendo');

linha('');
linha('=== 7) Pontos de consulta à OCM ao longo de toda a rota ===');
$amostras = etripGeometriaPontosBusca(linhaTeste(55.0));
$posicoes = array_map(fn($p) => etripGeometriaProjecao(
    etripGeometriaPreparar(linhaTeste(55.0)), $p[0], $p[1]
)['km'], $amostras);
linha('  amostras (km): ' . implode(', ', array_map(fn($k) => number_format($k, 1, '.', ''), $posicoes)));
afirmar(count($amostras) === 3, 'rota de 55 km gera origem + 40 + destino');
afirmar(perto($posicoes[0], 0.0, 0.5) && perto($posicoes[count($posicoes) - 1], 55.0, 0.5),
    'origem e destino sempre consultados');
afirmar(max($posicoes) - min($posicoes) >= 54.0, 'varredura cobre toda a rota');

linha('');
linha('=== 8) Pontos inválidos/repetidos são descartados antes de medir ===');
$suja = [
    [null, null],
    [-20.3155, -40.3128],
    [-20.3155, -40.3128],
    [-20.3155, -40.3128 + 10 / 104.6],
    [91, 0],
];
$limpa = etripGeometriaPreparar($suja);
$valida = true;
foreach ($limpa['pontos'] as $ponto) {
    $valida = $valida && abs($ponto[0]) <= 90 && abs($ponto[1]) <= 180;
}
linha(sprintf('  pontos válidos=%d km=%.2f', count($limpa['pontos']), $limpa['distancia_km']));
afirmar($valida && count($limpa['pontos']) >= 2, 'coordenadas fora da faixa e nulas removidas');
afirmar(count($limpa['pontos']) <= 12, 'ponto repetido não duplica a geometria');

linha('');
linha($falhas === 0 ? 'RESULTADO: GEOMETRIA OK (0 falhas).' : 'RESULTADO: ' . $falhas . ' falha(s).');
exit($falhas === 0 ? 0 : 1);
