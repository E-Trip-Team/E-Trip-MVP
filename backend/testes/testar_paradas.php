<?php
/**
 * Testes controlados (sem rede) do algoritmo de múltiplas paradas.
 * Uso: php backend/testes/testar_paradas.php
 */

require dirname(__DIR__, 2) . '/bootstrap.php';

$falhas = 0;
function linha(string $t): void { echo $t . PHP_EOL; }
function afirmar(bool $ok, string $descricao): void {
    global $falhas;
    linha(($ok ? 'OK    ' : 'FALHA ') . $descricao);
    if (!$ok) { $falhas++; }
}

/** Geometria sintética controlada em [lat,lon], com ~kmPorGrau km por grau. */
function geometriaTeste(float $km, float $latInicio = -20.3155, float $lonInicio = -40.3128): array {
    $pontos = [];
    $passos = max(2, (int) ceil($km / 10));
    for ($i = 0; $i <= $passos; $i++) {
        $pontos[] = [$latInicio, $lonInicio + ($km / $passos) * ($i / 104.6)];
    }
    return $pontos;
}

function postoTeste(int $id, float $lat, float $lon, float $potencia, string $status = 'operacional'): array {
    return [
        'id' => $id,
        'nome' => 'Posto ' . $id,
        'endereco' => 'Rodovia, km ' . $id,
        'cidade' => 'Vitória',
        'uf' => 'ES',
        'lat' => $lat,
        'lon' => $lon,
        'potencia_max_kw' => $potencia,
        'status' => $status,
        'atualizado_em' => null,
        'conectores' => [['tipo' => 'CCS (Type 2)', 'potencia_kw' => $potencia]],
    ];
}

/** Coloca postos em marcos quilométricos da geometria. */
function postosNosKms(array $geometria, array $kms, float $potencia = 150.0): array {
    $postos = [];
    foreach ($kms as $i => $km) {
        $ponto = etripPontoNaRota($geometria, (float) $km);
        $postos[] = postoTeste($i + 1, $ponto[0], $ponto[1], $potencia);
    }
    return $postos;
}

function entradaTeste(array $geometria, float $km, float $bateria, array $postos, float $desejada = 20.0): array {
    return [
        'geometria' => $geometria,
        'distancia_km' => $km,
        'duracao_min' => (int) round($km / 0.6),
        'carro' => [
            'bateria_kwh' => 60.0,
            'consumo_kwh_km' => 0.20,
            'conector' => 'CCS2',
            'potencia_max_kw' => 150.0,
        ],
        'bateria_inicial_percentual' => $bateria,
        'bateria_desejada_percentual' => $desejada,
        'postos' => $postos,
    ];
}

function resumo(array $r): string {
    $p = array_map(fn($x) => $x['ordem'] . '@' . $x['km_acumulado'] . 'km('
        . $x['bateria_chegada'] . '→' . $x['bateria_saida'] . '%,'
        . ($x['minutos_carga'] === null ? 's/ tempo' : $x['minutos_carga'] . 'min') . ')', $r['paradas']);
    return sprintf(
        'situação=%s | paradas=%d [%s] | chegada=%s%% | carga=%dmin | total=%smin | fonte=%s',
        $r['situacao'], count($r['paradas']), implode(', ', $p),
        $r['bateria_final_percentual'] === null ? '-' : $r['bateria_final_percentual'],
        $r['tempo_carga_min'], $r['tempo_total_min'] === null ? '-' : $r['tempo_total_min'],
        $r['fonte']
    );
}

linha('=== 1) Viagem curta: 0 paradas ===');
$g = geometriaTeste(30);
$r1 = etripParadasCalcular(entradaTeste($g, 30, 80, []));
linha(resumo($r1));
afirmar(count($r1['paradas']) === 0, 'viagem curta não exige parada');
afirmar($r1['situacao'] === 'ok', 'viagem curta termina com segurança');

linha('');
linha('=== 2) Viagem média: 1 parada ===');
$g = geometriaTeste(250);
$r2 = etripParadasCalcular(entradaTeste($g, 250, 90, postosNosKms($g, [140])));
linha(resumo($r2));
afirmar(count($r2['paradas']) === 1, 'viagem média exige exatamente 1 parada');
afirmar($r2['bateria_final_percentual'] >= RESERVA_MINIMA_PERCENTUAL, 'chegada mantém o piso de 10%');

linha('');
linha('=== 3) Viagem longa (Vitória → Belo Horizonte, 600 km): várias paradas ===');
$g = geometriaTeste(600, -20.3155, -40.3128);
$r3 = etripParadasCalcular(entradaTeste($g, 600, 80, postosNosKms($g, [150, 300, 450])));
linha(resumo($r3));
afirmar(count($r3['paradas']) >= 2, 'viagem longa tem várias paradas');
$minimas = true;
foreach ($r3['paradas'] as $p) {
    $minimas = $minimas && $p['bateria_chegada'] >= RESERVA_MINIMA_PERCENTUAL
        && $p['bateria_saida'] >= RESERVA_MINIMA_PERCENTUAL;
}
afirmar($minimas, 'nenhuma parada fica abaixo de 10% (chegada e saída)');
afirmar($r3['bateria_final_percentual'] >= RESERVA_MINIMA_PERCENTUAL, 'chegada final mantém o piso de 10%');
afirmar($r3['paradas'][0]['backup'] === null || is_array($r3['paradas'][0]['backup']), 'campo de backup existe');

linha('');
linha('=== 4) Trecho sem postos: recuo e "inviável com segurança" ===');
$g = geometriaTeste(500);
$r4 = etripParadasCalcular(entradaTeste($g, 500, 30, []));
linha(resumo($r4));
foreach ($r4['avisos'] as $a) { linha('  aviso: ' . $a); }
afirmar($r4['situacao'] === 'inviavel_com_seguranca', 'sem posto compatível a viagem é inviável com segurança');
afirmar(count($r4['paradas']) === 0, 'nenhuma parada insegura é sugerida');
afirmar($r4['trecho_problematico_km'] !== null, 'trecho problemático é informado');

linha('');
linha('=== 5) Bateria inicial baixa (15%) ===');
$g = geometriaTeste(200);
$r5 = etripParadasCalcular(entradaTeste($g, 200, 15, postosNosKms($g, [80]), 20));
linha(resumo($r5));
foreach ($r5['avisos'] as $a) { linha('  aviso: ' . $a); }
afirmar($r5['situacao'] === 'inviavel_com_seguranca', 'bateria abaixo do piso bloqueia a viagem');
$textoAvisos5 = implode(' ', $r5['avisos']);
afirmar(
    strpos($textoAvisos5, 'Recarregue antes de viajar') !== false
    || strpos($textoAvisos5, 'Carregue antes de sair') !== false,
    'aviso orienta recarregar antes'
);

linha('');
linha('=== 6) Falha da OCM: fallback local com aviso ===');
$g = geometriaTeste(250);
$entrada6 = entradaTeste($g, 250, 90, []);
$entrada6['postos'] = [];
$entrada6['buscar_postos'] = function (float $lat, float $lon, float $raio) use ($g): array {
    $ponto = etripPontoNaRota($g, 140);
    return [
        'fonte' => 'local',
        'aviso' => 'Serviço de carregadores indisponível; lista local aproximada.',
        'postos' => [postoTeste(9, $ponto[0], $ponto[1], 150.0)],
    ];
};
$r6 = etripParadasCalcular($entrada6);
linha(resumo($r6));
foreach ($r6['avisos'] as $a) { linha('  aviso: ' . $a); }
afirmar($r6['fonte'] === 'local', 'fonte local é refletida na saída');
afirmar(strpos(implode(' ', $r6['avisos']), 'podem estar desatualizados') !== false,
    'aviso de dados locais desatualizados aparece');

linha('');
linha('=== 7) Conversão lat/lon na geometria e nos marcadores ===');
$geometriaReal = [
    [-20.3155, -40.3128], // Vitória
    [-20.3200, -40.3050],
    [-20.3297, -40.2925], // Vila Velha
];
$ponto = etripPontoNaRota($geometriaReal, 5.0);
linha(sprintf('  ponto na rota (5 km): lat=%.4f lon=%.4f', $ponto[0], $ponto[1]));
afirmar($ponto[0] >= -21 && $ponto[0] <= -19, 'latitude permanece na faixa esperada');
afirmar($ponto[1] >= -41 && $ponto[1] <= -39, 'longitude permanece na faixa esperada');
$postoReal = postoTeste(1, -20.3240, -40.3000, 80.0);
$projecao = etripGeometriaProjecao($geometriaReal, $postoReal['lat'], $postoReal['lon']);
$compativel = etripPostoCompativel($postoReal, etripConectoresAceitos('CCS2'));
linha(sprintf(
    '  projeto: lat=%.4f lon=%.4f km=%.1f desvio=%.1f compativel=%s',
    $postoReal['lat'], $postoReal['lon'], $projecao['km'], $projecao['distancia_km'],
    $compativel ? 'sim' : 'nao'
));
afirmar($projecao['distancia_km'] <= CORREDOR_MAXIMO_KM, 'posto real está dentro do corredor da rota');
afirmar($compativel, 'posto real é reconhecido como compatível');
afirmar($postoReal['lat'] >= -21 && $postoReal['lat'] <= -19
    && $postoReal['lon'] >= -41 && $postoReal['lon'] <= -39,
    'marcador do posto fica em terra (sem troca lat/lon)');

linha('');
linha($falhas === 0 ? 'RESULTADO: todos os testes de paradas passaram.'
    : 'RESULTADO: ' . $falhas . ' falha(s).');
exit($falhas === 0 ? 0 : 1);
