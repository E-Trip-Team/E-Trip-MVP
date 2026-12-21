<?php
/**
 * Prova de paridade: CalculoServico x funções congeladas do Resultado.php original.
 * Compara situação, bateria na chegada, custo e TODOS os campos numéricos.
 * Também verifica o piso de 10% aplicado por cima, sem alterar calcular().
 */

require_once __DIR__ . '/fixtures/calculo_antigo.php';
require_once dirname(__DIR__, 2) . '/src/Servicos/CalculoServico.php';

$falhas = 0;

function linha(string $texto): void { echo $texto . PHP_EOL; }

function assertIgual($esperado, $obtido, string $campo, int &$falhas): void
{
    $ok = $esperado === $obtido;
    if (!$ok) {
        $falhas++;
    }
    linha(sprintf(
        '  %-28s antigo=%-18s novo=%-18s %s',
        $campo,
        var_export($esperado, true),
        var_export($obtido, true),
        $ok ? 'OK' : 'DIVERGE'
    ));
}

/**
 * Cinco viagens antigas: mesmos carros, mesmas distâncias da tabela fixa e
 * mesmos percentuais que eram enviados ao Resultado.php.
 */
$cenarios = [
    [
        'nome' => 'Pinheiros → São Mateus (71 km)',
        'carro' => ['bateria_kwh' => 30, 'consumo_kwh_km' => 0.15],
        'entrada' => [30, 0.15, 90, 20, 71],
    ],
    [
        'nome' => 'Linhares → Ibiraçu (65 km)',
        'carro' => ['bateria_kwh' => 30, 'consumo_kwh_km' => 0.15],
        'entrada' => [30, 0.15, 60, 30, 65],
    ],
    [
        'nome' => 'Pinheiros → Vila Velha (308 km)',
        'carro' => ['bateria_kwh' => 30, 'consumo_kwh_km' => 0.15],
        'entrada' => [30, 0.15, 60, 20, 308],
    ],
    [
        'nome' => 'Serra → Vitória (29 km)',
        'carro' => ['bateria_kwh' => 60, 'consumo_kwh_km' => 0.20],
        'entrada' => [60, 0.20, 80, 15, 29],
    ],
    [
        'nome' => 'Ibiraçu → Vila Velha (89 km)',
        'carro' => ['bateria_kwh' => 45, 'consumo_kwh_km' => 0.18],
        'entrada' => [45, 0.18, 45, 20, 89],
    ],
];

linha('=== PARIDADE: Resultado.php (congelado) x CalculoServico::calcular() ===');
foreach ($cenarios as $i => $cenario) {
    linha(sprintf('%d) %s', $i + 1, $cenario['nome']));
    $antigo = calcularViagem(...$cenario['entrada']);
    $novo = CalculoServico::calcular(...$cenario['entrada']);

    foreach (['situacao', 'bateria_disponivel_kwh', 'bateria_reserva_kwh',
        'bateria_utilizavel_kwh', 'energia_necessaria_kwh',
        'energia_faltante_kwh', 'distancia_maxima_km'] as $campo) {
        assertIgual($antigo[$campo], $novo[$campo], $campo, $falhas);
    }
    assertIgual(
        bateriaChegadaAntiga($antigo, (float) $cenario['carro']['bateria_kwh']),
        $novo['bateria_chegada'],
        'bateria_chegada (%)',
        $falhas
    );
    assertIgual(
        calcularCustoEstimado($antigo['energia_necessaria_kwh'], 0.75),
        $novo['custo_estimado'],
        'custo_estimado',
        $falhas
    );
}

linha('');
linha('=== PISO DE 10% (por cima, sem mudar calcular()) ===');
$ajuste = CalculoServico::calcularComReservaMinima(60, 0.20, 60, 5, 40);
assertIgual(10.0, $ajuste['reserva_percentual_efetiva'], 'desejada 5% → efetiva', $falhas);
assertIgual(true, $ajuste['reserva_ajustada'], 'reserva ajustada', $falhas);
assertIgual(true, !empty($ajuste['avisos']), 'aviso exibido', $falhas);
linha('  aviso: ' . ($ajuste['avisos'][0] ?? '(nenhum)'));
assertIgual(15.0, CalculoServico::calcularComReservaMinima(60, 0.20, 60, 15, 40)
    ['reserva_percentual_efetiva'], 'desejada 15% mantém 15%', $falhas);

foreach ($cenarios as $i => $cenario) {
    $seguro = CalculoServico::calcularComReservaMinima(...$cenario['entrada']);
    $ok = $seguro['bateria_chegada'] >= RESERVA_MINIMA_PERCENTUAL
        || $seguro['situacao'] === 'precisa_parar';
    if (!$ok) {
        $falhas++;
    }
    linha(sprintf(
        '  cenário %d: chegada=%d%% situação=%s %s',
        $i + 1, $seguro['bateria_chegada'], $seguro['situacao'], $ok ? 'OK' : 'ABAIXO DO PISO'
    ));
}

linha('');
linha($falhas === 0 ? 'RESULTADO: PARIDADE PROVADA (0 divergências).'
    : 'RESULTADO: ' . $falhas . ' divergência(s).');
exit($falhas === 0 ? 0 : 1);
