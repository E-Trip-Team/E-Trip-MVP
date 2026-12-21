<?php
/**
 * ViagemServico — regras das 3 situações do Resultado.php agora alimentadas
 * por dados reais (ORS para distância/traçado e OCM para carregadores).
 *
 * Nunca inventa distância: se a rota falhar e não houver uma das 7 cidades
 * antigas, devolve erro legível e distância nula.
 * O Resultado.php antigo permanece intacto como alternativa legada.
 */

require_once __DIR__ . '/CompatibilidadeServico.php';
require_once __DIR__ . '/RotaGeometriaServico.php';
require_once __DIR__ . '/RespostaServico.php';

const ETRIP_RAIO_POSTO_DESTINO_KM = 15.0;
const ETRIP_RAIO_POSTO_ROTA_KM = 25.0;
const ETRIP_PROXIMIDADE_ROTA_KM = 6.0;

/**
 * Aplica as mesmas três situações do cálculo original com os dados reais.
 * $rota deve ser a resposta de etripRotaCalcular(); $postos, a lista normalizada.
 */
function etripViagemCalcular(array $entrada): array
{
    $carro = (array) ($entrada['carro'] ?? []);
    $origem = (array) ($entrada['origem'] ?? []);
    $destino = (array) ($entrada['destino'] ?? []);
    $saida = (float) ($entrada['percentual_saida'] ?? 80);
    $chegada = (float) ($entrada['percentual_chegada'] ?? 20);

    $base = [
        'erro' => false,
        'fonte' => 'api',
        'aviso' => null,
        'avisos' => [],
        'origem' => $origem,
        'destino' => $destino,
        'distancia_km' => null,
        'duracao_min' => null,
        'geometria' => [],
        'posto' => null,
        'cidade_parada' => null,
        'tempo_recarga_min' => null,
    ];

    $capacidade = (float) ($carro['bateria_kwh'] ?? 0);
    $consumo = (float) ($carro['consumo_kwh_km'] ?? 0);
    if ($capacidade <= 0 || $consumo <= 0) {
        return array_merge($base, [
            'erro' => true,
            'fonte' => 'local',
            'aviso' => 'Dados técnicos do carro incompletos. Escolha outro veículo.',
            'titulo' => 'Não foi possível calcular',
            'descricao' => 'Dados técnicos do carro incompletos. Escolha outro veículo.',
        ]);
    }
    if ($saida < 0 || $saida > 100 || $chegada < 0 || $chegada > 100 || $saida <= $chegada) {
        return array_merge($base, [
            'erro' => true,
            'fonte' => 'local',
            'aviso' => 'A bateria ao sair deve ser maior que a desejada na chegada (0 a 100%).',
            'titulo' => 'Não foi possível calcular',
            'descricao' => 'A bateria ao sair deve ser maior que a desejada na chegada (0 a 100%).',
        ]);
    }

    $rota = $entrada['rota'] ?? etripRotaCalcular(
        (float) ($origem['lat'] ?? 0), (float) ($origem['lon'] ?? 0),
        (float) ($destino['lat'] ?? 0), (float) ($destino['lon'] ?? 0)
    );
    if (!empty($rota['erro'])) {
        return array_merge($base, [
            'erro' => true,
            'fonte' => 'local',
            'aviso' => 'Não foi possível calcular a rota agora. Tente novamente.',
            'titulo' => 'Não foi possível calcular',
            'descricao' => 'Não foi possível calcular a rota agora. Tente novamente.',
        ]);
    }

    $distancia = (float) ($rota['distancia_km'] ?? 0);
    if ($distancia <= 0) {
        return array_merge($base, [
            'erro' => true,
            'fonte' => 'local',
            'aviso' => 'Não foi possível calcular a rota agora. Tente novamente.',
            'titulo' => 'Não foi possível calcular',
            'descricao' => 'Não foi possível calcular a rota agora. Tente novamente.',
        ]);
    }

    // NÚCLEO ÚNICO: as 3 situações, fórmulas e piso vêm de CalculoServico.
    // Aqui só mudamos a FONTE de distância/tempo (ORS) e a de postos (OCM).
    try {
        $calculo = CalculoServico::calcularComReservaMinima(
            $capacidade, $consumo, $saida, $chegada, $distancia
        );
    } catch (Exception $e) {
        return array_merge($base, [
            'erro' => true,
            'fonte' => 'local',
            'aviso' => 'Não foi possível calcular com esses dados. Revise a bateria informada.',
            'titulo' => 'Não foi possível calcular',
            'descricao' => 'Não foi possível calcular com esses dados. Revise a bateria informada.',
        ]);
    }

    $disponivel = $calculo['bateria_disponivel_kwh'];
    $reserva = $calculo['bateria_reserva_kwh'];
    $utilizavel = $calculo['bateria_utilizavel_kwh'];
    $necessaria = $calculo['energia_necessaria_kwh'];
    $alcanceReal = $calculo['distancia_maxima_km'];
    $situacao = $calculo['situacao'];
    $faltante = $calculo['energia_faltante_kwh'];

    $geometria = (array) ($rota['geometria'] ?? []);
    $aceitos = etripConectoresAceitos($carro['conector'] ?? '');
    $fontes = [(string) ($rota['fonte'] ?? 'api')];
    $avisos = (array) ($calculo['avisos'] ?? []);
    if (!empty($rota['aviso'])) {
        $avisos[] = (string) $rota['aviso'];
    }

    // Se o chamador já forneceu a lista (mesmo vazia), o motor de paradas
    // decidiu: não fazemos uma segunda varredura de carregadores.
    $postosFornecidos = array_key_exists('postos', $entrada);
    $postos = (array) ($entrada['postos'] ?? []);
    if (!$postosFornecidos && $situacao !== 'ok') {
        $alvo = $situacao === 'precisa_parar'
            ? etripPontoNaRota($geometria, min($alcanceReal * 0.9, $distancia))
            : [(float) ($destino['lat'] ?? 0), (float) ($destino['lon'] ?? 0)];
        if (count($alvo) !== 2 && $situacao === 'precisa_parar') {
            // Sem traçado (fallback local), busca a partir da origem.
            $alvo = [(float) ($origem['lat'] ?? 0), (float) ($origem['lon'] ?? 0)];
        }
        if (count($alvo) === 2) {
            $respostaPostos = etripPostosListar(
                (float) $alvo[0], (float) $alvo[1],
                $situacao === 'precisa_parar'
                    ? max(ETRIP_RAIO_POSTO_ROTA_KM, min(100.0, round($alcanceReal)))
                    : ETRIP_RAIO_POSTO_DESTINO_KM,
                100
            );
            $fontes[] = (string) ($respostaPostos['fonte'] ?? 'api');
            if (!empty($respostaPostos['aviso'])) {
                $avisos[] = (string) $respostaPostos['aviso'];
            }
            $postos = (array) ($respostaPostos['postos'] ?? []);
        }
    }

    $posto = null;
    $cidadeParada = null;
    $tempoRecarga = null;

    if ($situacao === 'chega_sem_reserva') {
        $melhorDistancia = PHP_FLOAT_MAX;
        foreach ($postos as $candidato) {
            if (!etripPostoCompativel((array) $candidato, $aceitos)) {
                continue;
            }
            $distanciaPosto = etripDistanciaKm(
                (float) ($destino['lat'] ?? 0), (float) ($destino['lon'] ?? 0),
                (float) ($candidato['lat'] ?? 0), (float) ($candidato['lon'] ?? 0)
            );
            if ($distanciaPosto <= ETRIP_RAIO_POSTO_DESTINO_KM && $distanciaPosto < $melhorDistancia) {
                $melhorDistancia = $distanciaPosto;
                $posto = (array) $candidato;
            }
        }
        $titulo = 'Você chega, mas abaixo da reserva';
        $descricao = 'O carro chega ao destino, porém com menos bateria do que você definiu.'
            . ($posto ? ' Há um carregador perto do destino.' : ' Considere recarregar ao chegar.');
        $tempoRecarga = $posto ? etripTempoRecarga($faltante, $posto, $avisos) : null;
    } elseif ($situacao === 'precisa_parar') {
        $melhorProgresso = -1.0;
        foreach ($postos as $candidato) {
            if (!etripPostoCompativel((array) $candidato, $aceitos)) {
                continue;
            }
            $progresso = $geometria
                ? etripProgressoNaRota(
                    $geometria,
                    (float) ($candidato['lat'] ?? 0), (float) ($candidato['lon'] ?? 0)
                )
                : [
                    'progresso_km' => etripDistanciaKm(
                        (float) ($origem['lat'] ?? 0), (float) ($origem['lon'] ?? 0),
                        (float) ($candidato['lat'] ?? 0), (float) ($candidato['lon'] ?? 0)
                    ),
                    'distancia_rota_km' => 0.0,
                ];
            if (
                $progresso['progresso_km'] <= $alcanceReal &&
                $progresso['distancia_rota_km'] <= ETRIP_PROXIMIDADE_ROTA_KM &&
                $progresso['progresso_km'] > $melhorProgresso
            ) {
                $melhorProgresso = $progresso['progresso_km'];
                $posto = (array) $candidato;
                $cidadeParada = (string) ($candidato['cidade'] ?? '');
            }
        }
        $titulo = 'Precisa parar para recarregar';
        if ($posto) {
            $descricao = 'Com a bateria atual o carro não chega ao destino. A melhor parada dentro do alcance é '
                . ($cidadeParada !== '' ? $cidadeParada . '. ' : 'o carregador encontrado no caminho. ')
                . 'Após recarregar, faça uma nova simulação para o trecho restante.';
            $tempoRecarga = etripTempoRecarga($faltante, $posto, $avisos);
        } else {
            $descricao = 'Não encontramos um carregador seguro dentro do alcance no caminho. Recarregue mais antes de sair.';
        }
    } else {
        $titulo = 'Aguenta tranquilo';
        $descricao = 'Você chega com a reserva de bateria que definiu, sem precisar parar.';
    }

    $fontes = array_merge($fontes, (array) ($entrada['fontes'] ?? []));
    $avisos = array_merge($avisos, (array) ($entrada['avisos_extras'] ?? []));
    $consolidado = etripFontesConsolidadas($fontes, $avisos);
    $chegadaReal = $calculo['bateria_chegada'];

    return array_merge($base, [
        'situacao' => $situacao,
        'titulo' => $titulo,
        'descricao' => $descricao,
        'distancia_km' => round($distancia, 1),
        'duracao_min' => (int) ($rota['duracao_min'] ?? 0),
        'geometria' => $geometria,
        'fonte' => $consolidado['fonte'],
        'aviso' => $consolidado['aviso'],
        'avisos' => array_values(array_unique(array_filter(
            $avisos,
            fn($a) => is_string($a) && $a !== ''
        ))),
        'bateria' => [
            'saida_percentual' => $saida,
            'chegada_desejada_percentual' => $chegada,
            'disponivel_kwh' => round($disponivel, 2),
            'reserva_kwh' => round($reserva, 2),
            'utilizavel_kwh' => round($utilizavel, 2),
            'chegada_percentual' => $chegadaReal,
        ],
        'energia_necessaria_kwh' => round($necessaria, 2),
        'energia_faltante_kwh' => $faltante,
        'custo_estimado' => $calculo['custo_estimado'],
        'posto' => $posto,
        'cidade_parada' => $cidadeParada,
        'tempo_recarga_min' => $tempoRecarga,
    ]);
}

/** Tempo de recarga em minutos. Potência ausente devolve null e aviso legível. */
function etripTempoRecarga(float $energiaFaltanteKwh, array $posto, array &$avisos): ?int
{
    $potencia = (float) ($posto['potencia_max_kw'] ?? 0);
    if ($potencia <= 0) {
        $avisos[] = 'Potência deste carregador não informada; tempo de recarga indisponível.';
        return null;
    }
    return max(1, (int) round(($energiaFaltanteKwh / $potencia) * 60));
}
