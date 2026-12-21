<?php
/**
 * Bateria de testes do MOTOR DE MULTIPARADAS SEGURO.
 * Uso: php backend/testes/testar_motor_seguro.php
 *
 * Cobre: paridade (5 cenários), curta/média/longa, sem postos, bateria 15% e
 * desejo 5%, corredor/status/compatibilidade, fallback OCM, auditor com 8%,
 * 200 viagens aleatórias, conversão lat/lon e contagem de chamadas OCM/ORS.
 */

require_once dirname(__DIR__, 2) . '/bootstrap.php';
require_once __DIR__ . '/fixtures/calculo_antigo.php';

$falhas = 0;
function tmLinha(string $texto): void { echo $texto . PHP_EOL; }
function tmOk(bool $condicao, string $descricao): void {
    global $falhas;
    tmLinha(($condicao ? 'OK    ' : 'FALHA ') . $descricao);
    if (!$condicao) { $falhas++; }
}
function tmTitulo(string $texto): void { tmLinha(''); tmLinha('=== ' . $texto . ' ==='); }

/** Geometria linear [lat,lon] de 0..km, comUm ponto a cada 10 km. */
function tmGeometria(float $km, float $lat = -20.3155, float $lon = -40.3128): array
{
    $pontos = [];
    $passos = max(2, (int) round($km / 10));
    for ($i = 0; $i <= $passos; $i++) {
        $pontos[] = [$lat, $lon + ($km / $passos) * ($i / 104.6)];
    }
    return $pontos;
}

function tmPosto(int $id, float $lat, float $lon, float $potencia = 150.0, string $status = 'operacional'): array
{
    return [
        'id' => $id,
        'nome' => 'Posto ' . $id,
        'endereco' => 'Rodovia, km ' . $id,
        'cidade' => 'Cidade ' . $id,
        'uf' => 'ES',
        'lat' => $lat,
        'lon' => $lon,
        'desvio_km' => 0.0,
        'potencia_max_kw' => $potencia,
        'status' => $status,
        'atualizado_em' => gmdate('c'),
        'conectores' => [['tipo' => 'CCS (Type 2)', 'potencia_kw' => $potencia]],
    ];
}

/** Postos exatamente sobre a geometria, em marcos quilométricos. */
function tmPostosNosKms(array $geometria, array $kms): array
{
    $postos = [];
    foreach ($kms as $i => $km) {
        $ponto = etripPontoNaRota($geometria, (float) $km);
        $postos[] = tmPosto($i + 1, $ponto[0], $ponto[1]);
    }
    return $postos;
}

function tmEntrada(array $geometria, float $km, float $bateria, array $postos, float $desejada = 20.0): array
{
    $contagem = ['ocm' => 0, 'ors' => 0];
    return [
        'geometria' => $geometria,
        'distancia_km' => $km,
        'duracao_min' => max(1, (int) round($km / 0.75)),
        'carro' => [
            'bateria_kwh' => 60.0,
            'consumo_kwh_km' => 0.20,
            'conector' => 'CCS2',
            'potencia_max_kw' => 150.0,
        ],
        'bateria_inicial_percentual' => $bateria,
        'bateria_desejada_percentual' => $desejada,
        'origem_lat' => $geometria[0][0],
        'origem_lon' => $geometria[0][1],
        'destino_lat' => $geometria[count($geometria) - 1][0],
        'destino_lon' => $geometria[count($geometria) - 1][1],
        'buscar_postos' => function (float $lat, float $lon, float $raio) use ($postos, &$contagem): array {
            $contagem['ocm']++;
            $proximos = [];
            foreach ($postos as $posto) {
                if (etripDistanciaKm($lat, $lon, $posto['lat'], $posto['lon']) <= $raio) {
                    $proximos[] = $posto;
                }
            }
            return ['fonte' => 'api', 'aviso' => null, 'postos' => $proximos];
        },
        'buscar_cidades' => function (float $lat, float $lon): string { return 'Cidade'; },
        'rota_com_paradas' => function (array $pontos) use ($km, &$contagem): array {
            $contagem['ors']++;
            return [
                'fonte' => 'api',
                'distancia_km' => $km,
                'duracao_min' => max(1, (int) round($km / 0.75)),
                'geometria' => [],
            ];
        },
        '_contagem' => &$contagem,
    ];
}

/** ------------------------------------------------------------------ 1 */
tmTitulo('1) Paridade: 5 cenários congelados do Resultado.php');
$cenarios = [
    [30, 0.15, 90, 20, 71],
    [30, 0.15, 60, 30, 65],
    [30, 0.15, 60, 20, 308],
    [60, 0.20, 80, 15, 29],
    [45, 0.18, 45, 20, 89],
];
$divergencias = 0;
foreach ($cenarios as $i => $args) {
    $antigo = calcularViagem(...$args);
    $novo = CalculoServico::calcular(...$args);
    foreach (['situacao', 'bateria_disponivel_kwh', 'bateria_reserva_kwh',
        'bateria_utilizavel_kwh', 'energia_necessaria_kwh', 'energia_faltante_kwh',
        'distancia_maxima_km'] as $campo) {
        if ($antigo[$campo] !== $novo[$campo]) { $divergencias++; }
    }
    if (bateriaChegadaAntiga($antigo, (float) $args[0]) !== $novo['bateria_chegada']) {
        $divergencias++;
    }
}
tmOk($divergencias === 0, '5 cenários idênticos à lógica antiga (' . $divergencias . ' divergências)');

/** ------------------------------------------------------------------ 2 */
tmTitulo('2) Curta 0 paradas / média 1 / longa várias');
$gCurta = tmGeometria(30);
$rCurta = etripParadasCalcular(tmEntrada($gCurta, 30, 80, []));
tmOk($rCurta['situacao'] === 'ok' && count($rCurta['paradas']) === 0, 'curta: 0 paradas');

$gMedia = tmGeometria(250);
$rMedia = etripParadasCalcular(tmEntrada($gMedia, 250, 90, tmPostosNosKms($gMedia, [140])));
tmOk(count($rMedia['paradas']) === 1, 'média: exatamente 1 parada');

$gLonga = tmGeometria(600);
$rLonga = etripParadasCalcular(tmEntrada($gLonga, 600, 80, tmPostosNosKms($gLonga, [150, 300, 450])));
tmOk(count($rLonga['paradas']) >= 2, 'longa: várias paradas (' . count($rLonga['paradas']) . ')');
tmOk($rLonga['bateria_final_percentual'] >= RESERVA_MINIMA_PERCENTUAL, 'longa: chegada final >= 10%');

/** ------------------------------------------------------------------ 3 */
tmTitulo('3) Sem postos: inviável com segurança');
$gSem = tmGeometria(500);
$rSem = etripParadasCalcular(tmEntrada($gSem, 500, 30, []));
tmOk($rSem['situacao'] === 'inviavel_com_seguranca', 'sem postos: situação inviável');
tmOk(count($rSem['paradas']) === 0, 'sem postos: nenhuma parada inventada');
tmOk($rSem['trecho_problematico_km'] !== null, 'sem postos: trecho problemático informado');

/** ------------------------------------------------------------------ 4 */
tmTitulo('4) Bateria 15% e desejo 5% (usa 10% com aviso)');
$gBaixa = tmGeometria(200);
$rBaixa = etripParadasCalcular(tmEntrada($gBaixa, 200, 15, tmPostosNosKms($gBaixa, [80]), 5));
tmOk($rBaixa['situacao'] === 'inviavel_com_seguranca', '15% na saída bloqueia a viagem');
tmOk($rBaixa['reserva_percentual_efetiva'] === 10.0, 'desejo 5% usa 10%');
$textoAvisos = implode(' ', $rBaixa['avisos']);
tmOk(strpos($textoAvisos, 'mínimo de 10%') !== false, 'aviso explica o piso de 10%');
tmOk(
    strpos($textoAvisos, 'Carregue antes de sair') !== false
    || strpos($textoAvisos, 'Recarregue antes de viajar') !== false,
    'aviso orienta recarregar antes de seguir'
);

/** ------------------------------------------------------------------ 5 */
tmTitulo('5) Corredor, status e compatibilidade eliminatórios');
$gFiltro = tmGeometria(200);
$pontoFiltro = etripPontoNaRota($gFiltro, 100);
$amostraFiltro = etripPontoNaRota($gFiltro, 80); // amostra OCM a cada 40 km
$latFora = $amostraFiltro[0] + 15 / 111.0; // ~15 km da linha (latitude)
$postosFiltro = [
    tmPosto(1, $latFora, $amostraFiltro[1]),
    tmPosto(2, $pontoFiltro[0], $pontoFiltro[1], 150.0, 'fora_de_servico'),
    tmPosto(3, $pontoFiltro[0], $pontoFiltro[1]),
];
$postosFiltro[3 - 1]['conectores'] = [['tipo' => 'CHAdeMO', 'potencia_kw' => 50]];
$contextoFiltro = [
    'avisos' => [],
    'aceitos' => etripConectoresAceitos('CCS2'),
    'carro' => ['potencia_max_kw' => 150.0],
    'distancia_km' => 200.0,
    'consultas_ocm' => 0,
    'postos_consultados' => [],
    'fontes' => [],
    'tem_local' => false,
];
$preparadaFiltro = etripGeometriaPreparar($gFiltro);
$entradaFiltro = tmEntrada($gFiltro, 200, 90, $postosFiltro);
$aceitosFiltro = $postosFiltro;
$cbFiltro = $entradaFiltro['buscar_postos'];
$contextoFiltro['avisos'] = [];
$filtrados = etripMotorColetar(
    ['buscar_postos' => $cbFiltro, 'max_consultas_postos' => 20],
    $preparadaFiltro,
    $contextoFiltro
);
$motivos = array_column($contextoFiltro['postos_consultados'], 'motivo_descarte');
tmOk(in_array('fora do corredor da rota', $motivos, true), 'posto a 15 km da rota é descartado');
tmOk(in_array('fora de serviço', $motivos, true), 'posto fora de serviço é descartado');
tmOk(in_array('conector incompatível', $motivos, true), 'conector incompatível é descartado');
tmOk(count($filtrados) === 0, 'nenhum dos postos inválidos entra no grafo');

/** ------------------------------------------------------------------ 6 */
tmTitulo('6) Fallback local: aviso e classificação no máximo "com atenção"');
$gLocal = tmGeometria(250);
$entradaLocal = tmEntrada($gLocal, 250, 90, tmPostosNosKms($gLocal, [140]));
$entradaLocal['buscar_postos'] = function (float $lat, float $lon, float $raio) use ($gLocal): array {
    $ponto = etripPontoNaRota($gLocal, 140);
    return [
        'fonte' => 'local',
        'aviso' => 'Serviço de carregadores indisponível; lista local aproximada.',
        'postos' => [tmPosto(9, $ponto[0], $ponto[1])],
    ];
};
$rLocal = etripParadasCalcular($entradaLocal);
tmOk($rLocal['fonte'] === 'local', 'fonte local refletida na resposta');
tmOk($rLocal['classificacao_seguranca'] !== 'seguro', 'fallback local nunca é classificado como seguro');
tmOk(
    strpos(implode(' ', $rLocal['avisos']), 'Serviço de carregadores indisponível') !== false,
    'aviso do fallback é legível'
);

/** ------------------------------------------------------------------ 7 */
tmTitulo('7) Auditor independente rejeita bateria injetada em 8%');
$planoAuditoria = etripMotorMontarPlano(
    [
        'caminho' => [0, 1, 2],
        'saidas' => [0 => 90.0, 1 => 70.0],
        'chegadas' => [0 => 90.0, 1 => 40.0, 2 => 20.0],
        'nos' => [
            ['tipo' => 'origem', 'km' => 0.0, 'desvio' => 0.0],
            [
                'tipo' => 'posto', 'km' => 100.0, 'desvio' => 0.0,
                'posto' => tmPosto(1, -20.3155, -40.3128),
            ],
            ['tipo' => 'destino', 'km' => 200.0, 'desvio' => 0.0],
        ],
        'candidatos' => [],
        'custo' => 0.0,
    ],
    [
        'capacidade' => 60.0, 'consumo' => 0.20, 'bateria_inicial' => 90.0,
        'reserva_final' => 20.0, 'aceitos' => etripConectoresAceitos('CCS2'),
        'distancia_km' => 200.0, 'duracao_min' => 267, 'tem_local' => false,
    ]
);
$planoInseguro = etripMotorInjetarBateriaInsegura($planoAuditoria);
$auditoria = etripMotorAuditar($planoInseguro, [
    'capacidade' => 60.0, 'consumo' => 0.20, 'bateria_inicial' => 90.0,
    'reserva_final' => 20.0, 'aceitos' => null,
]);
tmOk($auditoria['ok'] === false, 'auditor rejeita plano com 8%');

/** ------------------------------------------------------------------ 8 */
tmTitulo('8) 200 viagens aleatórias: piso, ordem e reserva');
mt_srand(20261220);
$geometriaLonga = tmGeometria(900);
$postosLongos = tmPostosNosKms($geometriaLonga, range(40, 880, 40));
$viagensInvalidas = 0;
for ($i = 0; $i < 200; $i++) {
    $km = mt_rand(30, 700);
    $porcentagem = $km / 900;
    $fim = max(2, (int) round(count($geometriaLonga) * $porcentagem));
    $geometria = array_slice($geometriaLonga, 0, $fim);
    $postos = array_values(array_filter(
        $postosLongos,
        fn($p) => etripDistanciaKm(
            $geometriaLonga[0][0], $geometriaLonga[0][1], $p['lat'], $p['lon']
        ) <= $km + 1
    ));
    $bateria = mt_rand(35, 95);
    $entrada = tmEntrada($geometria, $km, $bateria, $postos, 15.0);
    $r = etripParadasCalcular($entrada);

    $kmAnterior = -1.0;
    $valida = $r['classificacao_seguranca'] !== 'inviavel_com_seguranca';
    if ($r['bateria_final_percentual'] !== null && $r['bateria_final_percentual'] < RESERVA_MINIMA_PERCENTUAL) {
        $valida = false;
    }
    foreach ($r['paradas'] as $parada) {
        if ($parada['bateria_chegada'] < RESERVA_MINIMA_PERCENTUAL
            || $parada['bateria_saida'] < RESERVA_MINIMA_PERCENTUAL) {
            $valida = false;
        }
        if ($parada['km_acumulado'] <= $kmAnterior) { $valida = false; }
        $kmAnterior = $parada['km_acumulado'];
    }
    foreach ($r['trechos'] as $trecho) {
        if ($trecho['bateria_chegada'] < RESERVA_MINIMA_PERCENTUAL) { $valida = false; }
    }
    if (!$valida) { $viagensInvalidas++; }
}
tmOk($viagensInvalidas === 0, '200 viagens aleatórias aprovadas (' . $viagensInvalidas . ' inválidas)');

/** ------------------------------------------------------------------ 9 */
tmTitulo('9) Contagem de chamadas OCM e ORS');
$gCota = tmGeometria(600);
$entradaCota = tmEntrada($gCota, 600, 80, tmPostosNosKms($gCota, [150, 300, 450]));
$rCota = etripParadasCalcular($entradaCota);
$consultas = $entradaCota['_contagem'];
tmOk(
    $consultas['ocm'] <= MAX_CONSULTAS_OCM_POR_CALCULO,
    'OCM dentro da cota (' . $consultas['ocm'] . '/' . MAX_CONSULTAS_OCM_POR_CALCULO . ')'
);
tmOk($consultas['ors'] === 1, 'ORS extra chamada uma vez (' . $consultas['ors'] . ')');
tmOk((int) $rCota['consultas_ocm'] === $consultas['ocm'], 'contagem OCM devolvida na resposta');
tmOk((int) $rCota['consultas_ors'] === $consultas['ors'], 'contagem ORS devolvida na resposta');
tmOk((int) $rCota['iteracoes'] === 1, 'conferência resolvida na 1ª iteração');

$entradaReal = tmEntrada($gCota, 600, 80, tmPostosNosKms($gCota, [150, 300, 450]));
$contagemReal = &$entradaReal['_contagem'];
$entradaReal['rota_com_paradas'] = function (array $pontos) use (&$contagemReal): array {
    $contagemReal['ors']++;
    return [
        'fonte' => 'api',
        'distancia_km' => 690.0,
        'duracao_min' => 920,
        'geometria' => [],
    ];
};
$rReal = etripParadasCalcular($entradaReal);
tmOk((int) $rReal['iteracoes'] === 2, 'rota real maior replaneja na 2ª iteração');
tmOk(
    $rReal['bateria_final_percentual'] === null
    || $rReal['bateria_final_percentual'] >= RESERVA_MINIMA_PERCENTUAL,
    'replanejamento com rota real mantém a reserva'
);
tmOk((int) $rReal['consultas_ors'] === 1, 'replanejamento não faz outra chamada à ORS');

/** ------------------------------------------------------------------ 10 */
tmTitulo('10) Conversão [lon,lat] da ORS para [lat,lon] do Leaflet');
$parOrs = etripParaOrs(-20.3155, -40.3128);
tmOk($parOrs === [-40.3128, -20.3155], 'lat/lon vira [lon,lat] em um único lugar');
$linha = etripDeOrsLinha([[-40.3128, -20.3155], [-40.3000, -20.3200]]);
tmOk(
    count($linha) === 2 && $linha[0][0] === -20.3155 && $linha[0][1] === -40.3128,
    'linha da ORS volta em [lat,lon] sem trocar os eixos'
);

/** ------------------------------------------------------------------ 11 */
tmTitulo('11) Rota longa: cobertura até o fim e redução sem concentrar no início');
$gLongaReal = tmGeometria(1200);
$postosLonga = tmPostosNosKms($gLongaReal, range(80, 1120, 80));
$entradaLonga = tmEntrada($gLongaReal, 1200, 80, $postosLonga, 20.0);
$rLongaReal = etripParadasCalcular($entradaLonga);
tmOk($rLongaReal['situacao'] === 'com_paradas', '1200 km com postos a cada 80 km: plano encontrado');
tmOk(count($rLongaReal['paradas']) >= 5, '1200 km: várias paradas (' . count($rLongaReal['paradas']) . ')');
tmOk(!empty($rLongaReal['paradas']), '1200 km: plano não vazio');
$ultimaParadaLonga = end($rLongaReal['paradas']);
tmOk((float) $ultimaParadaLonga['km_acumulado'] > 800, 'redução não descarta os postos do fim da rota');
tmOk(
    (int) $entradaLonga['_contagem']['ocm'] > MAX_CONSULTAS_OCM_POR_CALCULO,
    'orçamento OCM se estende em rota longa (' . $entradaLonga['_contagem']['ocm'] . ' consultas)'
);
tmOk($rLongaReal['bateria_final_percentual'] >= 20, '1200 km: chegada final mantém a reserva desejada');

$candidatosLongos = [];
for ($km = 20; $km <= 1180; $km += 20) {
    $ponto = etripPontoNaRota($gLongaReal, (float) $km);
    $candidatosLongos[] = [
        'id' => $km, 'km_rota' => (float) $km, 'distancia_rota_km' => 0.5,
        'desvio_km' => 1.0, 'status' => 'operacional',
        'potencia_max_kw' => 150.0, 'potencia_efetiva_kw' => 105.0,
        'cidade' => 'Cidade', 'endereco' => 'Rodovia',
        'conectores' => [], 'lat' => $ponto[0], 'lon' => $ponto[1],
    ];
}
$reduzidosLongos = etripMotorReduzirCandidatos($candidatosLongos);
$kmsReduzidos = array_column($reduzidosLongos, 'km_rota');
tmOk(count($reduzidosLongos) <= MAX_CANDIDATOS_PLANO, 'redução respeita o teto de candidatos');
tmOk(max($kmsReduzidos) >= 1000, 'redução cobre o fim da viagem (último km ' . max($kmsReduzidos) . ')');

/** ------------------------------------------------------------------ 12 */
tmTitulo('12) Bateria abaixo da desejada: plano obrigatório com partida curta');
$gPartida = tmGeometria(60);
$entradaPartida = tmEntrada($gPartida, 60, 15, tmPostosNosKms($gPartida, [8]), 20.0);
$rPartida = etripParadasCalcular($entradaPartida);
tmOk($rPartida['situacao'] === 'com_paradas', '15% na saída não é erro se houver posto próximo');
tmOk(count($rPartida['paradas']) === 1, 'partida baixa gera uma parada obrigatória');
tmOk($rPartida['bateria_final_percentual'] >= 20, 'partida baixa ainda chega com a reserva desejada');
foreach ($rPartida['paradas'] as $parada) {
    tmOk($parada['bateria_chegada'] >= RESERVA_MINIMA_PERCENTUAL, 'partida baixa: posto acima do piso de 10%');
}
$gAbaixoPiso = tmGeometria(60);
$rAbaixoPiso = etripParadasCalcular(tmEntrada($gAbaixoPiso, 60, 9, tmPostosNosKms($gAbaixoPiso, [8]), 20.0));
tmOk($rAbaixoPiso['situacao'] === 'inviavel_com_seguranca', 'abaixo de 10% continua bloqueado');

/** ------------------------------------------------------------------ 13 */
tmTitulo('13) Reserva desejada impossível: modo "com atenção" no piso de 10%');
$gAtencao = tmGeometria(300);
$entradaAtencao = tmEntrada($gAtencao, 300, 80, tmPostosNosKms($gAtencao, [150]), 30.0);
$rAtencao = etripParadasCalcular($entradaAtencao);
tmOk($rAtencao['situacao'] === 'com_paradas', 'plano com piso de 10% é encontrado');
tmOk((float) $rAtencao['reserva_percentual_efetiva'] === 30.0, 'reserva desejada continua informada');
tmOk((float) $rAtencao['reserva_percentual_plano'] === RESERVA_MINIMA_PERCENTUAL, 'reserva do plano é o piso de 10%');
tmOk($rAtencao['classificacao_seguranca'] === 'com_atencao', 'modo brando é classificado com atenção');
tmOk($rAtencao['bateria_final_percentual'] >= RESERVA_MINIMA_PERCENTUAL, 'modo brando nunca fica abaixo de 10%');
tmOk(
    strpos(implode(' ', $rAtencao['avisos']), 'reserva desejada') !== false,
    'modo brando avisa que a reserva desejada não foi atendida'
);

/** ------------------------------------------------------------------ 14 */
tmTitulo('14) Rota real 6% maior não derruba plano já auditado');
$gReal6 = tmGeometria(300);
$entradaReal6 = tmEntrada($gReal6, 300, 90, tmPostosNosKms($gReal6, [150]), 20.0);
$contagemReal6 = &$entradaReal6['_contagem'];
$entradaReal6['rota_com_paradas'] = function (array $pontos) use (&$contagemReal6): array {
    $contagemReal6['ors']++;
    return [
        'fonte' => 'api',
        'distancia_km' => 318.0,
        'duracao_min' => 424,
        'geometria' => [],
    ];
};
$rReal6 = etripParadasCalcular($entradaReal6);
tmOk($rReal6['situacao'] === 'com_paradas', 'plano auditado é mantido');
tmOk($rReal6['bateria_final_percentual'] !== null, 'bateria final não é zerada por divergência de 6%');
tmOk($rReal6['bateria_final_percentual'] >= RESERVA_MINIMA_PERCENTUAL, 'plano mantido acima do piso');
tmOk($rReal6['classificacao_seguranca'] === 'com_atencao', 'divergência vira classificação com atenção');
tmOk((int) $rReal6['iteracoes'] === 2, 'conferência ainda registra a 2ª iteração');

tmLinha('');
tmLinha($falhas === 0 ? 'RESULTADO: MOTOR SEGURO OK (0 falhas).' : 'RESULTADO: ' . $falhas . ' falha(s).');
exit($falhas === 0 ? 0 : 1);
