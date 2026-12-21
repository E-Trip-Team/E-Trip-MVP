<?php
/**
 * Teste isolado das 3 situações com dados controlados (sem rede).
 * Uso: php backend/testes/testar_viagem.php
 */
require dirname(__DIR__, 2) . '/bootstrap.php';

$carro = [
    'bateria_kwh' => 60,
    'consumo_kwh_km' => 0.2,
    'conector' => 'CCS2',
    'potencia_max_kw' => 0,
];

$origem = ['nome' => 'Vitória', 'lat' => -20.3155, 'lon' => -40.3128];
$destino = ['nome' => 'Vila Velha', 'lat' => -20.3297, 'lon' => -40.2925];

$geometria = [];
for ($i = 0; $i <= 40; $i++) {
    $geometria[] = [-20.3155, -40.3128 + ($i * 0.12)];
}

function rotaDeTeste(float $km, int $min, array $geometria): array
{
    return [
        'fonte' => 'api', 'aviso' => null, 'erro' => false,
        'distancia_km' => $km, 'duracao_min' => $min, 'geometria' => $geometria,
    ];
}

function postoDeTeste(int $id, float $lat, float $lon, float $potencia, string $status, string $tipo): array
{
    return etripPostoNormalizado(
        $id, 'Carregador ' . $id, 'Rua teste, ' . $id, 'Vitória', 'ES',
        $lat, $lon, -20.3155, -40.3128, $status, null,
        [['tipo' => $tipo, 'potencia_kw' => $potencia]]
    );
}

$postos = [
    postoDeTeste(1, -20.3155, -38.7, 150.0, 'operacional', 'CCS (Type 2)'),
    postoDeTeste(2, -20.3155, -40.3, 22.0, 'operacional', 'CHAdeMO'),
    postoDeTeste(3, -20.3155, -35.4, 80.0, 'operacional', 'CCS (Type 2)'),
];

$casos = [
    'Aguenta tranquilo' => [100, 90, 20, $postos],
    // 230 km chega a 13%: abaixo da reserva pedida, mas acima do piso de 10%.
    'Chega abaixo da reserva' => [230, 90, 20, $postos],
    'Precisa parar' => [430, 90, 20, $postos],
    'Potência não informada' => [230, 90, 20, [postoDeTeste(4, -20.3155, -40.33, 0.0, 'operacional', 'CCS (Type 2)')]],
    'Rota indisponível' => [0, 90, 20, $postos],
];

foreach ($casos as $rotulo => [$km, $saida, $chegada, $postosCaso]) {
    $entrada = [
        'carro' => $carro,
        'origem' => $origem,
        'destino' => $destino,
        'percentual_saida' => $saida,
        'percentual_chegada' => $chegada,
        'rota' => $km > 0 ? rotaDeTeste($km, (int) ($km / 0.6), $geometria) : etripRotaErro(),
        'postos' => $postosCaso,
    ];
    $r = etripViagemCalcular($entrada);
    echo $rotulo . ': ' . ($r['erro'] ? 'ERRO' : $r['situacao'])
        . ' | ' . $r['titulo']
        . ' | km=' . ($r['distancia_km'] ?? '-')
        . ' | posto=' . ($r['posto']['nome'] ?? 'nenhum')
        . ' | recarga=' . ($r['tempo_recarga_min'] === null ? 'indisponível' : $r['tempo_recarga_min'] . ' min')
        . ' | fonte=' . $r['fonte']
        . "\n";
    if ($r['aviso']) {
        echo '  aviso: ' . $r['aviso'] . "\n";
    }
}

echo 'Conector CCS2 aceita: ' . json_encode(etripConectoresAceitos('CCS2')) . "\n";
echo 'Potência 0: ' . etripPotenciaTexto(0) . ' | Potência 150: ' . etripPotenciaTexto(150) . "\n";

/** Etapa 2.7: 0 = informação ausente, nunca uma ficha técnica inventada. */
function etripAfirmar(bool $condicao, string $descricao): void
{
    echo ($condicao ? 'OK   ' : 'FALHA') . ' ' . $descricao . "\n";
    if (!$condicao) {
        $GLOBALS['etripFalhas'] = ($GLOBALS['etripFalhas'] ?? 0) + 1;
    }
}

$semPotencia = etripViagemCalcular([
    'carro' => $carro,
    'origem' => $origem,
    'destino' => $destino,
    'percentual_saida' => 90,
    'percentual_chegada' => 20,
    'rota' => rotaDeTeste(230, 420, $geometria),
    'postos' => [postoDeTeste(4, -20.3155, -40.33, 0.0, 'operacional', 'CCS (Type 2)')],
]);

etripAfirmar(etripPotenciaTexto(0) === 'Potência não informada', 'potência 0 vira “Potência não informada”');
etripAfirmar(strpos(etripPotenciaTexto(0), '0 kW') === false, 'nenhum “0 kW” é exibido');
etripAfirmar(strpos(etripPotenciaTexto(150), '150 kW') !== false, 'potência conhecida mantém a unidade');
etripAfirmar($semPotencia['tempo_recarga_min'] === null, 'posto sem potência não recebe tempo de recarga inventado');
etripAfirmar(
    strpos((string) $semPotencia['aviso'], 'não informada') !== false,
    'aviso legível explica a ausência da potência'
);
etripAfirmar(
    $semPotencia['erro'] === false && $semPotencia['situacao'] === 'chega_sem_reserva',
    'carro sem potência informada ainda calcula as 3 situações'
);

if (($GLOBALS['etripFalhas'] ?? 0) > 0) {
    fwrite(STDERR, "Falhas: " . $GLOBALS['etripFalhas'] . "\n");
    exit(1);
}
echo 'Todas as verificações de potência passaram.' . "\n";
