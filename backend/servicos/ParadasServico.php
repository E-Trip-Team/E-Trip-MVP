<?php
/**
 * ParadasServico — MOTOR DE MULTIPARADAS SEGURO (substitui a versão anterior).
 *
 * FUNÇÃO PURA: não lê POST, não escreve banco, não imprime nada. Toda conversão
 * km -> % de bateria vem de CalculoServico::calcular() (réplica exata da lógica
 * antiga do Resultado.php). FATOR_SEGURANCA_CONSUMO é aplicado POR CIMA do
 * resultado dessa função, sem alterá-la. Nenhuma fórmula de consumo é inventada
 * aqui. Todas as constantes vivem em ParadasConfig.php.
 *
 * Coordenadas de entrada e saída: [lat, lon]. A conversão da ORS ([lon, lat])
 * acontece apenas em CoordenadaServico.php.
 */

require_once __DIR__ . '/ParadasConfig.php';
require_once __DIR__ . '/GeometriaRotasServico.php';
require_once __DIR__ . '/CompatibilidadeServico.php';
require_once __DIR__ . '/PostosServico.php';
require_once __DIR__ . '/CacheServico.php';
require_once __DIR__ . '/GeocodingServico.php';
require_once __DIR__ . '/RotaServico.php';
require_once dirname(__DIR__, 2) . '/src/Servicos/CalculoServico.php';

/** Resposta padrão de falha legível — detalhes internos nunca vazam. */
function etripParadasErro(string $mensagem): array
{
    return [
        'erro' => true,
        'situacao' => 'inviavel_com_seguranca',
        'classificacao_seguranca' => 'inviavel_com_seguranca',
        'titulo' => 'Inviável com segurança',
        'descricao' => $mensagem,
        'distancia_km' => null,
        'duracao_min' => null,
        'tempo_carga_min' => 0,
        'tempo_total_min' => null,
        'geometria' => [],
        'paradas' => [],
        'trechos' => [],
        'postos_consultados' => [],
        'avisos' => [$mensagem],
        'fonte' => 'local',
        'bateria_final_percentual' => null,
        'trecho_problematico_km' => null,
        'reserva_percentual_efetiva' => null,
        'reserva_percentual_plano' => null,
        'posto_sugerido_origem' => null,
        'consultas_ocm' => 0,
        'consultas_ors' => 0,
        'iteracoes' => 0,
        'conferencia_rota_real' => 'nao_realizada',
    ];
}

/** Acrescenta um aviso sem repetir texto. */
function etripMotorAvisar(array &$avisos, string $texto): void
{
    if ($texto !== '' && !in_array($texto, $avisos, true)) {
        $avisos[] = $texto;
    }
}

/**
 * CONVERSÃO km -> bateria. Chama a função antiga e só depois multiplica o
 * resultado por FATOR_SEGURANCA_CONSUMO. Nada aqui modifica calcular().
 */
function etripMotorChegada(
    float $capacidade,
    float $consumo,
    float $bateriaSaida,
    float $distanciaKm,
    float $reservaDesejada
): ?array {
    if ($distanciaKm <= 0 || $bateriaSaida <= $reservaDesejada || $capacidade <= 0 || $consumo <= 0) {
        return null;
    }
    try {
        $bruta = CalculoServico::calcular(
            $capacidade, $consumo, $bateriaSaida, $reservaDesejada, $distanciaKm
        );
    } catch (Throwable $e) {
        return null;
    }
    $planejado = $bruta;
    $planejado['energia_necessaria_kwh'] = round(
        (float) $bruta['energia_necessaria_kwh'] * FATOR_SEGURANCA_CONSUMO, 4
    );
    return [
        'chegada' => CalculoServico::bateriaChegada($planejado, $capacidade),
        'chegada_sem_fator' => (int) $bruta['bateria_chegada'],
        'situacao' => (string) $bruta['situacao'],
        'energia_kwh' => (float) $planejado['energia_necessaria_kwh'],
    ];
}

/** Chave estável da região da OCM (coordenadas arredondadas). */
function etripMotorChaveRegiao(float $lat, float $lon): string
{
    return number_format($lat, ARREDONDAR_REGIAO_CASAS, '.', '')
        . ',' . number_format($lon, ARREDONDAR_REGIAO_CASAS, '.', '');
}

/**
 * (3) Coleta e filtro eliminatório de postos candidatos.
 * Consulta pontos espaçados em TODA a rota, agrupa por região, limita a cota,
 * remove duplicados e normaliza o que a OCM/devolve o fallback local.
 */
function etripMotorColetar(array $entrada, array $preparada, array &$contexto): array
{
    $amostras = etripGeometriaPontosBusca($preparada, INTERVALO_BUSCA_KM);
    $aceitos = $contexto['aceitos'];
    $buscar = $entrada['buscar_postos'] ?? null;
    // Rotas longas precisam de mais amostras: 20 pontos a cada 40 km cobrem
    // apenas ~800 km. Estende o orçamento até o fim do traçado, dentro de um
    // teto fixo, para não vender como inviável uma viagem que só não foi
    // verificada. Quem chamar pode passar um limite menor para testes.
    $amostrasNecessarias = (int) ceil((float) $contexto['distancia_km'] / INTERVALO_BUSCA_KM) + 1;
    $orcamento = max(
        MAX_CONSULTAS_OCM_POR_CALCULO,
        min(MAX_CONSULTAS_OCM_ROTA_LONGA, $amostrasNecessarias)
    );
    $maxConsultas = max(1, min($orcamento, (int) ($entrada['max_consultas_postos'] ?? $orcamento)));
    $memoria = [];
    $vistos = [];
    $candidatos = [];
    $todos = [];
    $consultas = 0;

    foreach ($amostras as $amostra) {
        $lat = (float) $amostra[0];
        $lon = (float) $amostra[1];
        $chave = etripMotorChaveRegiao($lat, $lon);
        if (array_key_exists($chave, $memoria)) {
            continue;
        }
        if ($consultas >= $maxConsultas) {
            etripMotorAvisar(
                $contexto['avisos'],
                'Atingimos o limite de consultas de carregadores neste cálculo; algumas regiões não foram verificadas.'
            );
            $memoria[$chave] = [];
            continue;
        }
        $consultas++;

        if (is_callable($buscar)) {
            $resposta = (array) $buscar($lat, $lon, RAIO_BUSCA_KM);
        } else {
            $parametros = ['regiao' => $chave, 'raio' => RAIO_BUSCA_KM];
            $emCache = etripCacheLer('postos_regiao_motor', $parametros);
            if ($emCache !== null) {
                $resposta = [
                    'fonte' => 'cache',
                    'aviso' => null,
                    'postos' => (array) ($emCache['postos'] ?? []),
                ];
            } else {
                $resposta = etripPostosListar($lat, $lon, RAIO_BUSCA_KM, 100);
                if (in_array((string) ($resposta['fonte'] ?? ''), ['api', 'cache'], true)) {
                    etripCacheGuardar(
                        'postos_regiao_motor', $parametros,
                        ['postos' => (array) ($resposta['postos'] ?? [])],
                        CACHE_REGIAO_SEGUNDOS
                    );
                }
            }
        }

        $fonte = (string) ($resposta['fonte'] ?? 'local');
        $contexto['fontes'][] = $fonte;
        if ($fonte === 'local') {
            $contexto['tem_local'] = true;
        }
        if (!empty($resposta['aviso'])) {
            etripMotorAvisar($contexto['avisos'], (string) $resposta['aviso']);
        }
        $postosRegiao = [];
        foreach ((array) ($resposta['postos'] ?? []) as $posto) {
            $posto = (array) $posto;
            if (!is_numeric($posto['lat'] ?? null) || !is_numeric($posto['lon'] ?? null)) {
                continue;
            }
            $postosRegiao[] = $posto;

            $pLat = (float) $posto['lat'];
            $pLon = (float) $posto['lon'];
            $id = (int) ($posto['id'] ?? 0);
            $chavePosto = $id . '|' . number_format($pLat, 5, '.', '') . '|' . number_format($pLon, 5, '.', '');
            if (isset($vistos[$chavePosto])) {
                continue;
            }
            $vistos[$chavePosto] = true;

            $projecao = etripGeometriaProjecao($preparada, $pLat, $pLon);
            $distanciaRota = (float) $projecao['distancia_km'];
            $status = (string) ($posto['status'] ?? 'desconhecido');
            $potencia = (float) ($posto['potencia_max_kw'] ?? 0);
            $atualizado = $posto['atualizado_em'] ?? null;
            $idadeDias = null;
            if (is_string($atualizado) && $atualizado !== '') {
                $tempo = strtotime($atualizado);
                if ($tempo !== false) {
                    $idadeDias = max(0, (int) floor((time() - $tempo) / 86400));
                }
            }

            $normalizado = [
                'id' => $id,
                'nome' => (string) ($posto['nome'] ?? 'Carregador ' . $id),
                'endereco' => (string) ($posto['endereco'] ?? ''),
                'cidade' => (string) ($posto['cidade'] ?? ''),
                'uf' => (string) ($posto['uf'] ?? ''),
                'lat' => $pLat,
                'lon' => $pLon,
                'status' => $status,
                'atualizado_em' => $atualizado,
                'conectores' => array_values((array) ($posto['conectores'] ?? [])),
                'potencia_max_kw' => $potencia,
                'potencia_efetiva_kw' => round(
                    etripPotenciaEfetiva($posto, $contexto['carro']) * FATOR_POTENCIA_MEDIA, 1
                ),
                'idade_dias' => $idadeDias,
                'km_rota' => (float) $projecao['km'],
                'distancia_rota_km' => $distanciaRota,
                'desvio_km' => round($distanciaRota * FATOR_DESVIO_IDA_E_VOLTA, 2),
                'fonte' => $fonte,
                'aceito' => false,
                'motivo_descarte' => null,
            ];

            $motivo = null;
            if (abs($pLat) > 90 || abs($pLon) > 180) {
                $motivo = 'coordenada inválida';
            } elseif ($status === 'fora_de_servico') {
                $motivo = 'fora de serviço';
            } elseif (!etripPostoCompativel($posto, $aceitos)) {
                $motivo = 'conector incompatível';
            } elseif ($distanciaRota > CORREDOR_MAXIMO_KM) {
                $motivo = 'fora do corredor da rota';
            } elseif ($normalizado['km_rota'] >= $contexto['distancia_km'] - TOLERANCIA_KM) {
                $motivo = 'depois do destino';
            }
            if ($motivo !== null) {
                $normalizado['motivo_descarte'] = $motivo;
            } else {
                $normalizado['aceito'] = true;
                $candidatos[] = $normalizado;
            }
            $todos[] = $normalizado;
        }
        $memoria[$chave] = $postosRegiao;
    }

    $contexto['postos_consultados'] = $todos;
    $contexto['consultas_ocm'] = $consultas;
    usort($candidatos, fn($a, $b) => $a['km_rota'] <=> $b['km_rota']);
    return $candidatos;
}

/** (3.5) Cidades atravessadas por reverse geocoding espaçado, com cache. */
function etripMotorCidadesNaRota(array $preparada, array $entrada, array &$contexto): array
{
    $amostras = etripGeometriaPontosBusca($preparada, INTERVALO_BUSCA_KM);
    $buscar = $entrada['buscar_cidades'] ?? null;
    $limite = min(MAX_CONSULTAS_CIDADE_POR_CALCULO, count($amostras));
    $cidades = [];
    for ($i = 0; $i < $limite; $i++) {
        $lat = (float) $amostras[$i][0];
        $lon = (float) $amostras[$i][1];
        if (is_callable($buscar)) {
            $nome = (string) $buscar($lat, $lon);
        } else {
            $resposta = etripGeocodingReverse($lat, $lon);
            $nome = (string) ($resposta['resultados'][0]['cidade'] ?? '');
            if ($nome === '' && !empty($resposta['aviso'])) {
                etripMotorAvisar($contexto['avisos'], (string) $resposta['aviso']);
            }
        }
        $normalizada = etripTextoNormalizado($nome);
        if ($normalizada !== '' && !in_array($normalizada, $cidades, true)) {
            $cidades[] = $normalizada;
        }
    }
    foreach ($contexto['postos_consultados'] as &$posto) {
        $posto['cidade_na_rota'] = in_array(
            etripTextoNormalizado((string) $posto['cidade']), $cidades, true
        );
    }
    unset($posto);
    return $cidades;
}

/** Ranqueia candidatos para limitar o tamanho do grafo sem perder cobertura. */
function etripMotorRank(array $posto): int
{
    $rank = etripStatusRank($posto) * 1000;
    $rank += (int) round((float) $posto['desvio_km']);
    $rank += (int) max(0, POTENCIA_MIN_VIAGEM_KW - (float) $posto['potencia_max_kw']);
    return $rank;
}

function etripMotorReduzirCandidatos(array $candidatos): array
{
    if (count($candidatos) <= MAX_CANDIDATOS_PLANO) {
        return $candidatos;
    }

    $faixas = [];
    foreach ($candidatos as $posto) {
        $faixa = (int) floor((float) $posto['km_rota'] / LARGURA_FAIXA_CANDIDATOS_KM);
        $faixas[$faixa][] = $posto;
    }
    ksort($faixas, SORT_NUMERIC);
    foreach ($faixas as &$grupo) {
        usort($grupo, fn($a, $b) => etripMotorRank($a) <=> etripMotorRank($b));
    }
    unset($grupo);

    // Importante: o corte por rank NÃO pode concentrar os candidatos no início
    // da rota. Em viagens longas isso deixava o último trecho sem cobertura e
    // transformava um plano possível em "inviável com segurança".
    $indices = array_keys($faixas);
    $totalFaixas = count($indices);
    $selecionadosPorFaixa = [];
    $slots = min($totalFaixas, MAX_CANDIDATOS_PLANO);
    for ($i = 0; $i < $slots; $i++) {
        $indice = $totalFaixas <= MAX_CANDIDATOS_PLANO
            ? $indices[$i]
            : $indices[(int) round($i * ($totalFaixas - 1) / (MAX_CANDIDATOS_PLANO - 1))];
        $selecionadosPorFaixa[$indice] = 1;
    }

    // Distribui as vagas restantes entre as faixas já escolhidas, de circular
    // para frente, mantendo cobertura ao longo de toda a viagem.
    $restante = MAX_CANDIDATOS_PLANO - array_sum($selecionadosPorFaixa);
    while ($restante > 0) {
        $adicionou = false;
        foreach (array_keys($selecionadosPorFaixa) as $indice) {
            $disponiveis = min(MAX_CANDIDATOS_POR_FAIXA, count($faixas[$indice]));
            if ($selecionadosPorFaixa[$indice] < $disponiveis) {
                $selecionadosPorFaixa[$indice]++;
                $restante--;
                $adicionou = true;
                if ($restante === 0) {
                    break;
                }
            }
        }
        if (!$adicionou) {
            break;
        }
    }

    $selecionados = [];
    foreach ($selecionadosPorFaixa as $indice => $quantidade) {
        $selecionados = array_merge($selecionados, array_slice($faixas[$indice], 0, $quantidade));
    }
    usort($selecionados, fn($a, $b) => $a['km_rota'] <=> $b['km_rota']);
    return $selecionados;
}

/** Minutos de direção proporcionalmente à rota original + tempo do desvio. */
function etripMotorMinutosDirecao(array $ctx, float $kmDe, float $kmAte, float $desvioDe, float $desvioAte): int
{
    $rotaKm = max(0.0, $kmAte - $kmDe);
    $proporcao = $ctx['distancia_km'] > 0 ? $rotaKm / $ctx['distancia_km'] : 0.0;
    $minutos = (float) $ctx['duracao_min'] * $proporcao;
    $minutos += ($desvioDe + $desvioAte) / VELOCIDADE_MEDIA_KMH * 60;
    return max(1, (int) round($minutos));
}

/** Penalidades e bônus do posto: minutos equivalentes (nunca afetam a reserva). */
function etripMotorCustoPosto(array $posto, int $chegada): float
{
    $custo = 0.0;
    if ($chegada < CONFORTO_CHEGADA_POSTO_PERCENTUAL) {
        $custo += (CONFORTO_CHEGADA_POSTO_PERCENTUAL - $chegada) * PENALIDADE_CHEGADA_DESCONFORTO_MIN;
    }
    if (($posto['status'] ?? 'desconhecido') === 'desconhecido') {
        $custo += PENALIDADE_STATUS_DESCONHECIDO_MIN;
    }
    if ((float) ($posto['potencia_efetiva_kw'] ?? 0) < POTENCIA_MIN_VIAGEM_KW) {
        $custo += PENALIDADE_POTENCIA_BAIXA_MIN;
    }
    if (trim((string) ($posto['cidade'] ?? '')) === '') {
        $custo += PENALIDADE_SEM_CIDADE_MIN;
    }
    if (trim((string) ($posto['endereco'] ?? '')) === '') {
        $custo += PENALIDADE_SEM_ENDERECO_MIN;
    }
    $idade = $posto['idade_dias'] ?? null;
    if ($idade !== null && (int) $idade > DADOS_DESATUALIZADOS_DIAS) {
        $custo += PENALIDADE_DADOS_DESATUALIZADOS_MIN;
    }
    if (!empty($posto['cidade_na_rota'])) {
        $custo -= BONUS_CIDADE_NA_ROTA_MIN;
    }
    if (count((array) ($posto['conectores'] ?? [])) > 1) {
        $custo -= BONUS_MULTIPLOS_CONECTORES_MIN;
    }
    return $custo;
}

/**
 * (4) Planejador: grafo ordenado por km com estado (nó, bateria ao sair).
 * Níveis em passos de 5%, teto de 80%, folga para o próximo trecho e custo
 * mínimo de tempo + penalidades. Nunca escolhe carga acima do necessário
 * porque carga extra custa tempo no próprio custo otimizado.
 */
function etripMotorPlanejar(array $candidatos, array $ctx)
{
    $nos = [['tipo' => 'origem', 'km' => 0.0, 'desvio' => 0.0]];
    foreach ($candidatos as $posto) {
        $nos[] = [
            'tipo' => 'posto',
            'km' => (float) $posto['km_rota'],
            'desvio' => (float) $posto['desvio_km'],
            'posto' => $posto,
        ];
    }
    $nos[] = ['tipo' => 'destino', 'km' => (float) $ctx['distancia_km'], 'desvio' => 0.0];
    $total = count($nos) - 1;

    $chaveInicial = number_format((float) $ctx['bateria_inicial'], 4, '.', '');
    $estados = [0 => [
        $chaveInicial => [
            'custo' => 0.0,
            'caminho' => [0],
            'saidas' => [0 => (float) $ctx['bateria_inicial']],
            'chegadas' => [0 => (float) $ctx['bateria_inicial']],
        ],
    ]];
    $planos = [];

    for ($i = 0; $i < $total; $i++) {
        if (empty($estados[$i])) {
            continue;
        }
        foreach ($estados[$i] as $estado) {
            $origemNo = $nos[$i];
            for ($j = $i + 1; $j <= $total; $j++) {
                $destinoNo = $nos[$j];
                $ehDestino = $destinoNo['tipo'] === 'destino';
                $distanciaTrecho = ($destinoNo['km'] - $origemNo['km'])
                    + $origemNo['desvio'] + $destinoNo['desvio'];
                if ($distanciaTrecho <= TOLERANCIA_KM) {
                    continue;
                }
                $reserva = $ehDestino ? (float) $ctx['reserva_final'] : RESERVA_MINIMA_PERCENTUAL;
                $info = etripMotorChegada(
                    (float) $ctx['capacidade'], (float) $ctx['consumo'],
                    (float) $estado['saidas'][$i], $distanciaTrecho, $reserva
                );
                if ($info === null || $info['chegada'] < RESERVA_MINIMA_PERCENTUAL) {
                    continue;
                }
                $minutosDirecao = etripMotorMinutosDirecao(
                    $ctx, $origemNo['km'], $destinoNo['km'], $origemNo['desvio'], $destinoNo['desvio']
                );

                if ($ehDestino) {
                    // O último trecho precisa fechar acima da reserva efetiva,
                    // não apenas acima do piso absoluto de 10%.
                    if ($info['chegada'] < (float) $ctx['reserva_final']) {
                        continue;
                    }
                    $planos[] = [
                        'custo' => (float) $estado['custo'] + $minutosDirecao,
                        'caminho' => array_merge($estado['caminho'], [$j]),
                        'saidas' => $estado['saidas'],
                        'chegadas' => $estado['chegadas'] + [$j => $info['chegada']],
                    ];
                    continue;
                }

                if (count($estado['caminho']) > MAX_PARADAS_ALERTA) {
                    continue;
                }
                $posto = $destinoNo['posto'];
                $potencia = (float) ($posto['potencia_efetiva_kw'] ?? 0);
                $custoPosto = etripMotorCustoPosto($posto, $info['chegada']);

                $nivel = max(
                    $info['chegada'] + PASSO_BATERIA_DP_PERCENTUAL,
                    RESERVA_MINIMA_PERCENTUAL + PASSO_BATERIA_DP_PERCENTUAL
                );
                $nivel = ceil($nivel / PASSO_BATERIA_DP_PERCENTUAL) * PASSO_BATERIA_DP_PERCENTUAL;
                while ($nivel <= TETO_CARGA_PERCENTUAL) {
                    $ganho = $nivel - $info['chegada'];
                    $energia = $ganho / 100 * (float) $ctx['capacidade'];
                    if ($potencia > 0) {
                        $minutosCarga = (int) CalculoServico::tempoRecarga($energia, $potencia);
                    } else {
                        $minutosCarga = (int) (PENALIDADE_POTENCIA_BAIXA_MIN * 4);
                    }
                    $custo = (float) $estado['custo'] + $minutosDirecao + $minutosCarga + $custoPosto;
                    if ($ganho < CARGA_MINIMA_VALE_PARADA_PERCENTUAL) {
                        $custo += PENALIDADE_PARADA_EXTRA_MIN;
                    }
                    if ($potencia <= 0) {
                        $custo += PENALIDADE_POTENCIA_BAIXA_MIN * 4;
                    }
                    $chave = number_format($nivel, 2, '.', '');
                    $anterior = $estados[$j][$chave] ?? null;
                    if ($anterior === null || $custo < $anterior['custo']) {
                        $estados[$j][$chave] = [
                            'custo' => $custo,
                            'caminho' => array_merge($estado['caminho'], [$j]),
                            'saidas' => $estado['saidas'] + [$j => (float) $nivel],
                            'chegadas' => $estado['chegadas'] + [$j => $info['chegada']],
                        ];
                    }
                    $nivel += PASSO_BATERIA_DP_PERCENTUAL;
                }
            }
        }
    }

    usort($planos, fn($a, $b) => $a['custo'] <=> $b['custo']);
    $unicos = [];
    $selecionados = [];
    foreach ($planos as $plano) {
        $assinatura = implode('-', $plano['caminho']) . '|'
            . implode('-', array_map(fn($v) => (int) round($v), array_values($plano['saidas'])));
        if (isset($unicos[$assinatura])) {
            continue;
        }
        $unicos[$assinatura] = true;
        if (count($unicos) >= MAX_PLANOS_CANDIDATOS) {
            break;
        }
        // O DP guarda os índices do grafo completo; aqui o caminho é compactado
        // em nós sequenciais. saidas/chegadas precisam seguir a mesma reindexação.
        $plano['nos'] = [];
        $mapa = [];
        foreach ($plano['caminho'] as $novaPos => $indice) {
            $mapa[$indice] = $novaPos;
            $plano['nos'][] = $nos[$indice];
        }
        $saidas = [];
        $chegadas = [];
        foreach ((array) $plano['saidas'] as $indice => $valor) {
            if (array_key_exists($indice, $mapa)) {
                $saidas[$mapa[$indice]] = $valor;
            }
        }
        foreach ((array) $plano['chegadas'] as $indice => $valor) {
            if (array_key_exists($indice, $mapa)) {
                $chegadas[$mapa[$indice]] = $valor;
            }
        }
        $plano['saidas'] = $saidas;
        $plano['chegadas'] = $chegadas;
        $plano['candidatos'] = $candidatos;
        $plano['custo'] = round((float) $plano['custo'], 2);
        $selecionados[] = $plano;
    }
    return $selecionados;
}

/** Constrói o plano completo (trechos, tempos e baterias) a partir do caminho DP. */
function etripMotorMontarPlano(array $plano, array $ctx): array
{
    $paradas = [];
    $trechos = [];
    $distanciaTotal = 0.0;
    $duracaoTotal = 0;
    $cargaTotal = 0;
    $nos = $plano['nos'];
    $candidatos = $plano['candidatos'];

    foreach ($nos as $pos => $no) {
        if ($pos === 0) {
            continue;
        }
        $anterior = $nos[$pos - 1];
        $distancia = ($no['km'] - $anterior['km']) + $anterior['desvio'] + $no['desvio'];
        $minutos = etripMotorMinutosDirecao(
            $ctx, $anterior['km'], $no['km'], $anterior['desvio'], $no['desvio']
        );
        $distanciaTotal += $distancia;
        $duracaoTotal += $minutos;
        $trechos[] = [
            'de' => $anterior['tipo'],
            'para' => $no['tipo'],
            'km_acumulado' => round((float) $no['km'], 1),
            'distancia_km' => round($distancia, 2),
            'minutos' => $minutos,
            'bateria_saida' => (float) $plano['saidas'][$pos - 1],
            'bateria_chegada' => (float) $plano['chegadas'][$pos],
        ];

        if ($no['tipo'] === 'posto') {
            // O caminho do DP pode pular nós: o posto completo viaja no próprio nó.
            $posto = $no['posto'];
            $chegada = (float) $plano['chegadas'][$pos];
            $saida = (float) $plano['saidas'][$pos];
            $energia = ($saida - $chegada) / 100 * (float) $ctx['capacidade'];
            $potencia = (float) ($posto['potencia_efetiva_kw'] ?? 0);
            $minutosCarga = $potencia > 0
                ? (int) CalculoServico::tempoRecarga($energia, $potencia)
                : null;
            $cargaTotal += $minutosCarga ?? (int) (PENALIDADE_POTENCIA_BAIXA_MIN * 4);
            $paradas[] = [
                'ordem' => count($paradas) + 1,
                'posto' => $posto,
                'km_acumulado' => round((float) $no['km'], 1),
                'bateria_chegada' => (int) round($chegada),
                'bateria_saida' => (int) round($saida),
                'minutos_carga' => $minutosCarga,
                'energia_carga_kwh' => round($energia, 2),
                'desvio_km' => (float) $posto['desvio_km'],
                'potencia_efetiva_kw' => $potencia,
                'reserva_percentual' => (float) $ctx['reserva_final'],
                'motivo' => etripMotorMotivo($posto, $chegada, $ctx),
                'backup' => null,
                'sem_backup_seguro' => true,
                '_indice' => $pos,
            ];
        }
    }

    return [
        'custo' => (float) $plano['custo'],
        'caminho' => $plano['caminho'],
        'nos' => $nos,
        'paradas' => $paradas,
        'trechos' => $trechos,
        '_saidas' => $plano['saidas'],
        '_chegadas' => $plano['chegadas'],
        '_candidatos' => $candidatos,
        'distancia_km' => round($distanciaTotal, 2),
        'duracao_min' => $duracaoTotal,
        'tempo_carga_min' => $cargaTotal,
        'tempo_total_min' => $duracaoTotal + $cargaTotal,
        'bateria_final' => (int) round((float) $plano['chegadas'][count($nos) - 1]),
    ];
}

/** Texto curto e legível do motivo da escolha. */
function etripMotorMotivo(array $posto, int $chegada, array $ctx): string
{
    $partes = [];
    if (!empty($posto['cidade_na_rota'])) {
        $partes[] = 'cidade no caminho';
    }
    if ((float) ($posto['potencia_max_kw'] ?? 0) >= POTENCIA_MIN_VIAGEM_KW) {
        $partes[] = 'carregador rápido';
    }
    if ($chegada >= CONFORTO_CHEGADA_POSTO_PERCENTUAL) {
        $partes[] = 'chegada confortável';
    }
    if (($posto['status'] ?? '') === 'desconhecido') {
        $partes[] = 'status não informado';
    }
    if (!$partes) {
        $partes[] = 'melhor opção segura no trecho';
    }
    return implode(' · ', $partes);
}

/**
 * (5) POSTO RESERVA (Plano B). Para cada parada, procura outro posto compatível
 * à frente (preferido) ou o anterior, alcançável com >= 10% de bateria.
 */
function etripMotorAplicarReservas(array &$plano, array $ctx): void
{
    $candidatos = $plano['_candidatos'];
    $nos = $plano['nos'];
    $saidas = $plano['_saidas'];
    $chegadas = $plano['_chegadas'];

    foreach ($plano['paradas'] as &$parada) {
        $pos = (int) $parada['_indice'];
        $postoAtual = $parada['posto'];
        $kmAtual = (float) $postoAtual['km_rota'];
        $ante = $nos[$pos - 1];
        $bateriaAnterior = (float) ($saidas[$pos - 1] ?? $ctx['bateria_inicial']);
        $melhor = null;

        foreach ($candidatos as $candidato) {
            if ((int) $candidato['id'] === (int) $postoAtual['id']
                && abs((float) $candidato['lat'] - (float) $postoAtual['lat']) < TOLERANCIA_KM) {
                continue;
            }
            $kmCandidato = (float) $candidato['km_rota'];
            $paraFrente = $kmCandidato > $kmAtual + TOLERANCIA_KM;
            if (!$paraFrente && $kmCandidato >= $kmAtual - TOLERANCIA_KM) {
                continue;
            }
            if ($paraFrente) {
                $partida = $bateriaAnterior;
                $distancia = ($kmCandidato - (float) $ante['km'])
                    + (float) $ante['desvio'] + (float) $candidato['desvio_km'];
                $origemKm = (float) $ante['km'];
            } else {
                $partida = (float) $parada['bateria_chegada'];
                $distancia = ($kmAtual - $kmCandidato)
                    + (float) $postoAtual['desvio_km'] + (float) $candidato['desvio_km'];
                $origemKm = $kmAtual;
            }
            if ($distancia <= 0) {
                continue;
            }
            $info = etripMotorChegada(
                (float) $ctx['capacidade'], (float) $ctx['consumo'],
                $partida, $distancia, RESERVA_MINIMA_PERCENTUAL
            );
            if ($info === null || $info['chegada'] < RESERVA_MINIMA_PERCENTUAL) {
                continue;
            }
            $candidatoReserva = [
                'id' => (int) $candidato['id'],
                'nome' => (string) $candidato['nome'],
                'endereco' => (string) $candidato['endereco'],
                'cidade' => (string) $candidato['cidade'],
                'uf' => (string) $candidato['uf'],
                'lat' => (float) $candidato['lat'],
                'lon' => (float) $candidato['lon'],
                'distancia_km' => round($distancia, 2),
                'bateria_chegada' => $info['chegada'],
                'posicao' => $paraFrente ? 'a_frente' : 'anterior',
            ];
            if ($melhor === null || $distancia < $melhor['distancia_km']) {
                $melhor = $candidatoReserva;
            }
        }
        $parada['backup'] = $melhor;
        $parada['sem_backup_seguro'] = $melhor === null;
    }
    unset($parada);
}

/** (5) Classificação do plano inteiro. */
function etripMotorClassificar(array $plano, array $ctx): string
{
    if (!$plano['paradas']) {
        return 'seguro';
    }
    foreach ($plano['paradas'] as $parada) {
        $posto = (array) ($parada['posto'] ?? []);
        if (!empty($parada['sem_backup_seguro'])) {
            return 'com_atencao';
        }
        if ((int) $parada['bateria_chegada'] < CONFORTO_CHEGADA_POSTO_PERCENTUAL) {
            return 'com_atencao';
        }
        if ((float) ($posto['potencia_max_kw'] ?? 0) < POTENCIA_MIN_VIAGEM_KW
            || (float) ($posto['potencia_efetiva_kw'] ?? 0) <= 0
            || $parada['minutos_carga'] === null) {
            return 'com_atencao';
        }
        if (($posto['status'] ?? 'desconhecido') !== 'operacional') {
            return 'com_atencao';
        }
        if (($posto['idade_dias'] ?? null) !== null
            && (int) $posto['idade_dias'] > DADOS_DESATUALIZADOS_DIAS) {
            return 'com_atencao';
        }
    }
    if (!empty($ctx['tem_local'])) {
        return 'com_atencao';
    }
    foreach ((array) ($ctx['fontes'] ?? []) as $fonte) {
        if ($fonte !== 'api') {
            return 'com_atencao';
        }
    }
    return 'seguro';
}

/**
 * (6) AUDITOR INDEPENDENTE: refaz o plano do zero e valida segurança, ordem,
 * corredor, compatibilidade, teto de carga e somas. Motivos sem dados sensíveis.
 */
function etripMotorAuditar(array $plano, array $ctx): array
{
    $chegadas = $plano['_chegadas'];
    $saidas = $plano['_saidas'];
    $nos = $plano['nos'];
    $falha = function (string $motivo) {
        etripRegistrarFalha('auditor_paradas', $motivo);
        return ['ok' => false, 'motivo' => $motivo];
    };

    $kmAnterior = -1.0;
    foreach ($nos as $pos => $no) {
        $bateria = (float) ($chegadas[$pos] ?? $ctx['bateria_inicial']);
        if ($bateria < RESERVA_MINIMA_PERCENTUAL) {
            return $falha('bateria abaixo do piso no nó ' . $pos);
        }
        if ($no['tipo'] === 'posto') {
            $posto = $no['posto'];
            if ($pos > 0 && (float) $no['km'] <= $kmAnterior) {
                return $falha('paradas fora de ordem');
            }
            if ((float) ($posto['distancia_rota_km'] ?? 0) > CORREDOR_MAXIMO_KM) {
                return $falha('posto fora do corredor');
            }
            if (($posto['status'] ?? 'desconhecido') === 'fora_de_servico') {
                return $falha('posto fora de serviço no plano');
            }
            if (!etripPostoCompativel($posto, $ctx['aceitos'])) {
                return $falha('posto incompatível no plano');
            }
            $saida = (float) ($saidas[$pos] ?? 0);
            if ($saida > TETO_CARGA_PERCENTUAL) {
                return $falha('carga acima do teto');
            }
            if ($saida < $bateria || $saida <= RESERVA_MINIMA_PERCENTUAL) {
                return $falha('bateria de saída inválida');
            }
            $kmAnterior = (float) $no['km'];
        }
    }

    foreach ($plano['trechos'] as $indice => $trecho) {
        $destinoNo = $nos[$indice + 1];
        $reserva = $destinoNo['tipo'] === 'destino'
            ? (float) $ctx['reserva_final'] : RESERVA_MINIMA_PERCENTUAL;
        $refeito = etripMotorChegada(
            (float) $ctx['capacidade'], (float) $ctx['consumo'],
            (float) $trecho['bateria_saida'], (float) $trecho['distancia_km'], $reserva
        );
        if ($refeito === null || $refeito['chegada'] < RESERVA_MINIMA_PERCENTUAL) {
            return $falha('trecho refeito viola o piso');
        }
        if (abs($refeito['chegada'] - (float) $trecho['bateria_chegada']) > 1) {
            return $falha('bateria refeita diverge do plano');
        }
    }

    $ultima = $nos[count($nos) - 1];
    if ((float) ($chegadas[count($nos) - 1] ?? 0) < (float) $ctx['reserva_final']) {
        return $falha('chegada final abaixo da reserva desejada');
    }
    $somaKm = array_sum(array_column($plano['trechos'], 'distancia_km'));
    $somaMin = array_sum(array_column($plano['trechos'], 'minutos'));
    if (abs($somaKm - (float) $plano['distancia_km']) > 1) {
        return $falha('soma de distâncias diverge');
    }
    if (abs($somaMin - (float) $plano['duracao_min']) > 2) {
        return $falha('soma de tempos diverge');
    }

    return ['ok' => true, 'motivo' => null];
}

/** Insere 8% de propósito no plano para provar que o auditor rejeita. */
function etripMotorInjetarBateriaInsegura(array $plano): array
{
    if ($plano['paradas']) {
        $plano['paradas'][0]['bateria_chegada'] = 8;
        $plano['_chegadas'][$plano['paradas'][0]['_indice']] = 8;
        foreach ($plano['trechos'] as &$trecho) {
            if ($trecho['para'] === 'posto') {
                $trecho['bateria_chegada'] = 8;
                break;
            }
        }
        unset($trecho);
    }
    return $plano;
}

/**
 * Refaz a bateria do plano com a distância real, mantendo a carga decidida em
 * cada parada. Serve para detectar violação do piso, da reserva final e avisos
 * de conforto antes de aceitar a conferência da rota.
 */
function etripMotorAvaliarDistanciaReal(array $plano, array $ctx, float $real): array
{
    $planejada = (float) ($plano['distancia_km'] ?? 0);
    if ($planejada <= 0 || $real <= 0) {
        return ['replanejar' => false, 'motivo' => ''];
    }
    $fator = $real / $planejada;
    $nos = (array) ($plano['nos'] ?? []);
    $chegadaFinal = (float) ($ctx['bateria_inicial'] ?? 0);

    foreach ((array) ($plano['trechos'] ?? []) as $indice => $trecho) {
        $destino = $nos[$indice + 1] ?? null;
        $tipo = (string) ($destino['tipo'] ?? '');
        $reserva = $tipo === 'destino'
            ? (float) $ctx['reserva_final'] : RESERVA_MINIMA_PERCENTUAL;
        $distancia = (float) ($trecho['distancia_km'] ?? 0) * $fator;
        $info = etripMotorChegada(
            (float) $ctx['capacidade'], (float) $ctx['consumo'],
            (float) ($trecho['bateria_saida'] ?? 0), $distancia, $reserva
        );
        if ($info === null || $info['chegada'] < RESERVA_MINIMA_PERCENTUAL) {
            return ['replanejar' => true, 'motivo' => 'piso'];
        }
        if ($tipo === 'posto' && $info['chegada'] < CONFORTO_CHEGADA_POSTO_PERCENTUAL) {
            return ['replanejar' => true, 'motivo' => 'conforto'];
        }
        $chegadaFinal = (float) $info['chegada'];
    }

    if ($chegadaFinal < (float) $ctx['reserva_final']) {
        return ['replanejar' => true, 'motivo' => 'reserva final'];
    }
    return ['replanejar' => false, 'motivo' => ''];
}

/**
 * (7) CONFERÊNCIA COM A ROTA REAL: uma chamada extra à ORS com as paradas como
 * pontos intermediários. Replaneia uma vez se a distância real violar o piso,
 * a reserva final, o conforto ou a conferência de somas.
 */
function etripMotorConferirRotaReal(array &$plano, array &$ctx, array $entrada, array &$avisos, array &$estat): void
{
    if (!$plano['paradas']) {
        $estat['conferencia_rota_real'] = 'nao_necessaria';
        return;
    }
    $pontos = [[(float) $ctx['origem_lat'], (float) $ctx['origem_lon']]];
    foreach ($plano['paradas'] as $parada) {
        $pontos[] = [(float) $parada['posto']['lat'], (float) $parada['posto']['lon']];
    }
    $pontos[] = [(float) $ctx['destino_lat'], (float) $ctx['destino_lon']];

    $funcao = $entrada['rota_com_paradas'] ?? null;
    $resposta = is_callable($funcao) ? (array) $funcao($pontos) : etripRotaComParadas($pontos);
    $estat['consultas_ors']++;
    if (!$resposta || (float) ($resposta['distancia_km'] ?? 0) <= 0) {
        $estat['conferencia_rota_real'] = 'indisponivel';
        etripMotorAvisar($avisos, 'Não foi possível conferir a distância real com as paradas; valores permanecem estimados.');
        return;
    }

    $real = (float) $resposta['distancia_km'];
    $planejada = (float) $plano['distancia_km'];
    $plano['geometria'] = (array) ($resposta['geometria'] ?? $ctx['geometria']);
    $plano['fonte_rota_real'] = (string) ($resposta['fonte'] ?? 'api');
    $estat['conferencia_rota_real'] = 'conferida';
    $estat['distancia_real_km'] = $real;

    $avaliacao = etripMotorAvaliarDistanciaReal($plano, $ctx, $real);
    // Pequenas divergências não justificam descarte: apenas o que pode
    // quebrar o piso/reserva ou um aumento real relevante pede revisão.
    $deveReplanejar = $real > $planejada * 1.05 || $avaliacao['replanejar'];

    if (!$deveReplanejar) {
        $plano['distancia_km'] = $real;
        // A duração exibida é a soma dos trechos já calibrados; manter essa
        // soma evita divergência entre o plano e a auditoria independente.
        $plano['duracao_min'] = max(1, (int) array_sum(array_column($plano['trechos'], 'minutos')));
        $plano['tempo_total_min'] = $plano['duracao_min'] + $plano['tempo_carga_min'];
        return;
    }

    if ($avaliacao['motivo'] === 'conforto') {
        etripMotorAvisar($avisos, 'A distância real reduziu o conforto das paradas; o plano foi revisado.');
    }

    // Replanejamento com a distância real (no máximo 2 iterações, 1 chamada extra).
    $fator = $real / max(1.0, $planejada);
    $ctxReal = $ctx;
    $ctxReal['distancia_km'] = $real;
    foreach ($ctxReal['candidatos'] as &$candidato) {
        $candidato['km_rota'] = min($real, (float) $candidato['km_rota'] * $fator);
        $candidato['desvio_km'] = round((float) $candidato['desvio_km'] * $fator, 2);
    }
    unset($candidato);
    $planos = etripMotorPlanosValidos($ctxReal, $avisos, $estat, true);
    $estat['iteracoes'] = 2;
    if ($planos) {
        $novo = $planos[0];
        etripMotorAplicarReservas($novo, $ctxReal);
        $novo['geometria'] = $plano['geometria'];
        $novo['fonte_rota_real'] = $plano['fonte_rota_real'];
        $plano = $novo;
        // A auditoria final refaz os trechos com o contexto que gerou o plano.
        $ctx = $ctxReal;
        etripMotorAvisar($avisos, 'A rota com as paradas é maior que o estimado; o planejamento foi revisado.');
    } elseif (($avaliacao['motivo'] ?? '') === 'piso') {
        etripMotorAvisar($avisos, 'A distância real com as paradas tornou o plano inseguro. Não recomendamos seguir sem recarregar antes.');
        $plano['bateria_final'] = null;
        $plano['situacao'] = 'inviavel_com_seguranca';
        $plano['titulo'] = 'Inviável com segurança';
        $plano['descricao'] = 'A rota conferida com as paradas não garante a reserva mínima. Recarregue antes de viajar ou revise o destino.';
    } else {
        // A rota ficou maior, mas o plano original passou na auditoria e
        // continua acima do piso de 10%. Descartá-lo aqui transformava um
        // plano possível em "erro" apenas por 5–10% de divergência da ORS.
        $estat['conferencia_rota_real'] = 'divergente_com_atencao';
        $plano['_classificacao_forcada'] = 'com_atencao';
        etripMotorAvisar(
            $avisos,
            'A rota conferida ficou maior que o estimado; mantivemos o plano auditado, mas siga com atenção às paradas.'
        );
    }
}

/** Gera planos, audita e devolve os aprovados em ordem de custo. */
function etripMotorPlanosValidos(array $ctx, array &$avisos, array &$estat, bool $silencioso = false): array
{
    $validos = [];
    foreach (etripMotorPlanejar($ctx['candidatos'], $ctx) as $bruto) {
        $plano = etripMotorMontarPlano($bruto, $ctx);
        $auditoria = etripMotorAuditar($plano, $ctx);
        if (!$auditoria['ok']) {
            $estat['planos_rejeitados'][] = $auditoria['motivo'];
            continue;
        }
        $validos[] = $plano;
    }
    if (!$validos && !$silencioso && !empty($estat['planos_rejeitados'])) {
        etripMotorAvisar($avisos, 'Nenhum plano passou na auditoria de segurança; não recomendamos seguir.');
    }
    return $validos;
}

/**
 * Ponto de entrada. Ver descrição no README e nos testes (backend/testes).
 *
 * @param array $entrada {
 *   geometria: [[lat,lon], ...], distancia_km, duracao_min,
 *   carro: ['bateria_kwh','consumo_kwh_km','conector','potencia_max_kw'],
 *   bateria_inicial_percentual, bateria_desejada_percentual,
 *   origem_lat, origem_lon, destino_lat, destino_lon,
 *   postos, buscar_postos, buscar_cidades, rota_com_paradas, fonte_rota
 * }
 */
function etripParadasCalcular(array $entrada): array
{
    $capacidade = (float) ($entrada['carro']['bateria_kwh'] ?? 0);
    $consumo = (float) ($entrada['carro']['consumo_kwh_km'] ?? 0);
    $distancia = (float) ($entrada['distancia_km'] ?? 0);
    $bateriaInicial = (float) ($entrada['bateria_inicial_percentual'] ?? 0);
    $desejada = (float) ($entrada['bateria_desejada_percentual'] ?? 20);

    if ($capacidade <= 0 || $consumo <= 0) {
        return etripParadasErro('Dados técnicos do carro incompletos. Escolha outro veículo.');
    }
    if ($distancia <= 0) {
        return etripParadasErro('Não foi possível calcular a rota agora. Tente novamente.');
    }

    $geometriaBruta = [];
    foreach ((array) ($entrada['geometria'] ?? []) as $ponto) {
        if (is_numeric($ponto[0] ?? null) && is_numeric($ponto[1] ?? null)) {
            $geometriaBruta[] = [(float) $ponto[0], (float) $ponto[1]];
        }
    }
    if (count($geometriaBruta) < 2) {
        return etripParadasErro('Não foi possível posicionar a rota no mapa. Tente novamente.');
    }

    $reserva = CalculoServico::reservaEfetiva($desejada);
    $reservaFinal = (float) $reserva['percentual'];
    $avisos = [];
    if (!empty($reserva['aviso'])) {
        etripMotorAvisar($avisos, (string) $reserva['aviso']);
    }
    etripMotorAvisar($avisos, 'Valores estimados: clima, vento, relevo, ar-condicionado, velocidade e carregadores podem alterar o resultado.');

    $preparada = etripGeometriaPreparar($geometriaBruta);
    if ($bateriaInicial < RESERVA_MINIMA_PERCENTUAL) {
        $mensagem = 'Com ' . rtrim(rtrim(number_format($bateriaInicial, 0, ',', '.'), '0'), ',')
            . '% na saída você já estaria abaixo do mínimo seguro de '
            . number_format(RESERVA_MINIMA_PERCENTUAL, 0, ',', '.') . '%. Recarregue antes de viajar.';
        $avisos[] = $mensagem;
        $erro = etripParadasErro($mensagem);
        $erro['descricao'] = $mensagem;
        $erro['reserva_percentual_efetiva'] = $reservaFinal;
        $erro['avisos'] = $avisos;
        $erro['fonte'] = (string) ($entrada['fonte_rota'] ?? 'api');
        return $erro;
    }
    if ($bateriaInicial <= $reservaFinal) {
        // Sair abaixo da reserva desejada não é, por si só, inviável: basta
        // existir um carregador compatível logo após a origem. O grafo ainda
        // exige >= 10% em todo nó e >= reserva desejada na chegada.
        etripMotorAvisar(
            $avisos,
            'Você começa com ' . rtrim(rtrim(number_format($bateriaInicial, 0, ',', '.'), '0'), ',')
            . '% e a reserva desejada é de ' . number_format($reservaFinal, 0, ',', '.')
            . '%. A primeira parada será obrigatória e precisa estar próxima da origem.'
        );
    }

    $origemLat = (float) ($entrada['origem_lat'] ?? $geometriaBruta[0][0]);
    $origemLon = (float) ($entrada['origem_lon'] ?? $geometriaBruta[0][1]);
    $ultimo = $geometriaBruta[count($geometriaBruta) - 1];
    $destinoLat = (float) ($entrada['destino_lat'] ?? $ultimo[0]);
    $destinoLon = (float) ($entrada['destino_lon'] ?? $ultimo[1]);

    $contexto = [
        'carro' => (array) ($entrada['carro'] ?? []),
        'aceitos' => etripConectoresAceitos($entrada['carro']['conector'] ?? ''),
        'distancia_km' => $distancia,
        'duracao_min' => max(1, (int) ($entrada['duracao_min'] ?? (int) round($distancia / VELOCIDADE_MEDIA_KMH * 60))),
        'bateria_inicial' => $bateriaInicial,
        'reserva_final' => $reservaFinal,
        'capacidade' => $capacidade,
        'consumo' => $consumo,
        'geometria' => $geometriaBruta,
        'origem_lat' => $origemLat,
        'origem_lon' => $origemLon,
        'destino_lat' => $destinoLat,
        'destino_lon' => $destinoLon,
        'avisos' => &$avisos,
        'fontes' => [(string) ($entrada['fonte_rota'] ?? 'api')],
        'tem_local' => false,
        'postos_consultados' => [],
        'consultas_ocm' => 0,
        'cidades' => [],
    ];

    if (array_key_exists('postos', $entrada) && !isset($entrada['buscar_postos'])) {
        $fixos = (array) $entrada['postos'];
        $entrada['buscar_postos'] = function (float $lat, float $lon, float $raio) use ($fixos): array {
            $proximos = [];
            foreach ($fixos as $posto) {
                if (is_numeric($posto['lat'] ?? null) && is_numeric($posto['lon'] ?? null)
                    && etripDistanciaKm($lat, $lon, (float) $posto['lat'], (float) $posto['lon']) <= $raio) {
                    $proximos[] = $posto;
                }
            }
            return ['fonte' => 'api', 'aviso' => null, 'postos' => $proximos];
        };
    }

    $contexto['candidatos'] = etripMotorColetar($entrada, $preparada, $contexto);
    $contexto['cidades'] = etripMotorCidadesNaRota($preparada, $entrada, $contexto);
    $estat = [
        'consultas_ocm' => (int) $contexto['consultas_ocm'],
        'consultas_ors' => 0,
        'iteracoes' => 1,
        'planos_rejeitados' => [],
        'conferencia_rota_real' => 'nao_realizada',
    ];

    $postosConsultados = $contexto['postos_consultados'];
    $contexto['candidatos'] = etripMotorReduzirCandidatos($contexto['candidatos']);

    $fortes = array_values(array_filter(
        $contexto['candidatos'],
        fn($p) => (float) ($p['potencia_max_kw'] ?? 0) >= POTENCIA_MIN_VIAGEM_KW
    ));
    $usarFortes = count($fortes) > 0;
    if (!$usarFortes && $contexto['candidatos']) {
        etripMotorAvisar($avisos, 'Não havia carregador rápido no trecho; postos com potência menor foram considerados, com atenção.');
    }
    $contexto['candidatos'] = $usarFortes ? $fortes : $contexto['candidatos'];

    $planos = etripMotorPlanosValidos($contexto, $avisos, $estat);
    if (!$planos && $usarFortes) {
        $contexto['candidatos'] = etripMotorReduzirCandidatos($postosConsultados);
        $contexto['candidatos'] = array_values(array_filter(
            $contexto['candidatos'], fn($p) => !empty($p['aceito'])
        ));
        etripMotorAvisar($avisos, 'Nenhum carregador rápido permitiu um plano seguro; postos mais lentos foram avaliados, com atenção.');
        $planos = etripMotorPlanosValidos($contexto, $avisos, $estat);
    }

    // Último recurso antes de declarar inviável: tentar fechar apenas o piso
    // absoluto de 10%. Nunca se aceita plano abaixo dele, e a auditoria roda
    // com o MESMO contexto usado para gerar o plano.
    $reservaPlano = $reservaFinal;
    if (!$planos && $reservaFinal > RESERVA_MINIMA_PERCENTUAL) {
        $ctxAtencao = $contexto;
        $ctxAtencao['reserva_final'] = RESERVA_MINIMA_PERCENTUAL;
        $planos = etripMotorPlanosValidos($ctxAtencao, $avisos, $estat);
        if ($planos) {
            $contexto = $ctxAtencao;
            $reservaPlano = RESERVA_MINIMA_PERCENTUAL;
            etripMotorAvisar(
                $avisos,
                'Não foi possível garantir a reserva desejada de '
                . number_format($reservaFinal, 0, ',', '.')
                . '%. O plano encontrado mantém somente o mínimo seguro de 10%: siga com atenção.'
            );
        }
    }

    if (!$planos) {
        $avisosFinais = $avisos;
        $erro = etripParadasErro(
            'Não encontramos carregadores compatíveis e operacionais que garantam a chegada com o mínimo seguro. '
            . 'Não recomendamos seguir esta viagem com a bateria atual.'
        );
        $erro['avisos'] = $avisosFinais;
        $erro['reserva_percentual_efetiva'] = $reservaFinal;
        $erro['postos_consultados'] = $postosConsultados;
        $erro['consultas_ocm'] = (int) $contexto['consultas_ocm'];
        // O trecho problemático é a maior lacuna real entre postos aceitos,
        // não metade da viagem inventada.
        $marcos = [0.0];
        foreach ($postosConsultados as $posto) {
            if (!empty($posto['aceito'])) {
                $marcos[] = max(0.0, min($distancia, (float) $posto['km_rota']));
            }
        }
        $marcos[] = $distancia;
        sort($marcos, SORT_NUMERIC);
        $maiorLacuna = 0.0;
        for ($i = 1; $i < count($marcos); $i++) {
            $maiorLacuna = max($maiorLacuna, $marcos[$i] - $marcos[$i - 1]);
        }
        $erro['trecho_problematico_km'] = round($maiorLacuna > 0 ? $maiorLacuna : $distancia, 1);
        $maisPerto = null;
        foreach ($postosConsultados as $posto) {
            if (empty($posto['aceito']) || ($posto['status'] ?? '') === 'fora_de_servico') {
                continue;
            }
            $dist = etripDistanciaKm($origemLat, $origemLon, (float) $posto['lat'], (float) $posto['lon']);
            if ($maisPerto === null || $dist < $maisPerto['distancia_km']) {
                $maisPerto = [
                    'id' => (int) $posto['id'], 'nome' => (string) $posto['nome'],
                    'endereco' => (string) $posto['endereco'],
                    'lat' => (float) $posto['lat'], 'lon' => (float) $posto['lon'],
                    'cidade' => (string) $posto['cidade'], 'uf' => (string) $posto['uf'],
                    'distancia_km' => round($dist, 1),
                    'atras_da_origem' => (float) $posto['km_rota'] <= TOLERANCIA_KM,
                ];
            }
        }
        $erro['posto_sugerido_origem'] = $maisPerto;
        if ($maisPerto !== null) {
            etripMotorAvisar($erro['avisos'], 'Carregue antes de sair ou comece pelo carregador mais próximo da origem.');
        }
        return $erro;
    }

    $plano = $planos[0];
    etripMotorAplicarReservas($plano, $contexto);
    $plano['geometria'] = $geometriaBruta;
    $plano['fonte_rota'] = (string) ($entrada['fonte_rota'] ?? 'api');

    etripMotorConferirRotaReal($plano, $contexto, $entrada, $avisos, $estat);
    $auditoriaFinal = etripMotorAuditar($plano, $contexto);
    if (!$auditoriaFinal['ok']) {
        $erro = etripParadasErro('A rota conferida não passou na auditoria de segurança. Recarregue antes de viajar.');
        $erro['avisos'] = $avisos;
        $erro['postos_consultados'] = $postosConsultados;
        $erro['consultas_ocm'] = (int) $contexto['consultas_ocm'];
        $erro['consultas_ors'] = (int) $estat['consultas_ors'];
        return $erro;
    }

    $classificacao = etripMotorClassificar($plano, $contexto);
    if (($plano['_classificacao_forcada'] ?? '') === 'com_atencao' && $classificacao === 'seguro') {
        $classificacao = 'com_atencao';
    }
    unset($plano['_classificacao_forcada']);
    if ($reservaPlano < $reservaFinal) {
        $classificacao = 'com_atencao';
    }
    if ($plano['bateria_final'] === null || $plano['bateria_final'] < RESERVA_MINIMA_PERCENTUAL) {
        $classificacao = 'inviavel_com_seguranca';
        if (($plano['situacao'] ?? '') !== 'inviavel_com_seguranca') {
            $plano['situacao'] = 'inviavel_com_seguranca';
            $plano['titulo'] = 'Inviável com segurança';
            $plano['descricao'] = 'A rota conferida não garante a reserva mínima. Recarregue antes de viajar.';
        }
    }
    foreach ($plano['paradas'] as &$parada) {
        unset($parada['_indice']);
        if (!empty($parada['sem_backup_seguro'])) {
            etripMotorAvisar($avisos, 'Sem posto reserva seguro neste trecho: ' . $parada['posto']['nome'] . '.');
        }
        if ((int) $parada['bateria_chegada'] < CONFORTO_CHEGADA_POSTO_PERCENTUAL) {
            etripMotorAvisar($avisos, 'Chegada abaixo do conforto em ' . $parada['posto']['nome'] . ', mas acima do mínimo seguro.');
        }
        if (($parada['posto']['status'] ?? '') === 'desconhecido') {
            etripMotorAvisar($avisos, 'Status desconhecido em ' . $parada['posto']['nome'] . '; confirme antes de seguir.');
        }
        if ($parada['posto']['idade_dias'] !== null
            && (int) $parada['posto']['idade_dias'] > DADOS_DESATUALIZADOS_DIAS) {
            etripMotorAvisar($avisos, 'Dados desatualizados em ' . $parada['posto']['nome'] . '.');
        }
        if ($parada['minutos_carga'] === null) {
            etripMotorAvisar($avisos, 'Potência não informada em ' . $parada['posto']['nome'] . '; tempo de recarga indisponível.');
        }
    }
    unset($parada);
    if ($contexto['tem_local']) {
        etripMotorAvisar($avisos, 'Dados locais de carregadores; podem estar desatualizados.');
    }

    $fontes = array_values(array_unique(array_filter(
        $contexto['fontes'], fn($f) => is_string($f) && $f !== ''
    )));
    $fonte = in_array('local', $fontes, true) ? 'local'
        : (in_array('api', $fontes, true) ? 'api' : 'cache');

    $situacaoFinal = (string) ($plano['situacao'] ?? ($plano['paradas'] ? 'com_paradas' : 'ok'));
    $tituloPadrao = $plano['paradas']
        ? 'Viagem com ' . count($plano['paradas']) . (count($plano['paradas']) === 1 ? ' parada' : ' paradas')
        : 'Sua bateria aguenta!';
    if ($reservaPlano < $reservaFinal) {
        $descricaoPadrao = 'Rota calculada garantindo apenas o mínimo seguro de 10%; a reserva desejada não pôde ser atendida.';
    } else {
        $descricaoPadrao = $plano['paradas']
            ? 'Rota calculada com recargas suficientes para manter a reserva mínima em cada trecho.'
            : 'Você chega com a reserva de bateria que definiu, sem precisar recarregar.';
    }

    return [
        'erro' => $situacaoFinal === 'inviavel_com_seguranca',
        'situacao' => $situacaoFinal,
        'classificacao_seguranca' => $classificacao,
        'titulo' => (string) ($plano['titulo'] ?? $tituloPadrao),
        'descricao' => (string) ($plano['descricao'] ?? $descricaoPadrao),
        'distancia_km' => round((float) $plano['distancia_km'], 1),
        'duracao_min' => (int) $plano['duracao_min'],
        'tempo_carga_min' => (int) $plano['tempo_carga_min'],
        'tempo_total_min' => (int) $plano['tempo_total_min'],
        'geometria' => (array) ($plano['geometria'] ?? $geometriaBruta),
        'paradas' => $plano['paradas'],
        'trechos' => $plano['trechos'],
        'postos_consultados' => $postosConsultados,
        'avisos' => array_values(array_unique(array_filter(
            $avisos, fn($a) => is_string($a) && $a !== ''
        ))),
        'fonte' => $fonte,
        'bateria_final_percentual' => $plano['bateria_final'] === null
            ? null : (int) $plano['bateria_final'],
        'trecho_problematico_km' => null,
        'reserva_percentual_efetiva' => $reservaFinal,
        'reserva_percentual_plano' => $reservaPlano,
        'posto_sugerido_origem' => null,
        'consultas_ocm' => (int) $estat['consultas_ocm'],
        'consultas_ors' => (int) $estat['consultas_ors'],
        'iteracoes' => (int) $estat['iteracoes'],
        'conferencia_rota_real' => (string) $estat['conferencia_rota_real'],
        'distancia_real_km' => isset($estat['distancia_real_km'])
            ? round((float) $estat['distancia_real_km'], 1) : null,
        'planos_rejeitados' => $estat['planos_rejeitados'],
        'cidades_rota' => $contexto['cidades'],
    ];
}
