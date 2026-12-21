<?php
/**
 * api/calcular.php — origem e destino digitados livremente no Brasil.
 * Geocoding ORS -> rota ORS -> postos OCM -> regras das 3 situações.
 * Visitantes calculam; só quem está logado salva no histórico (fora do modo teste).
 */

require_once dirname(__DIR__, 2) . '/bootstrap.php';
require_once ETRIP_RAIZ . '/backend/servicos/GoogleMapsLinks.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    etripApiErro('Método não permitido.', 405);
}
if (!etripLimitePermitir('calcular', 20)) {
    etripLimiteExcedido();
}

iniciarSessao();
$dados = etripApiCorpoJson();
if (!$dados) {
    etripApiErro('Requisição inválida.', 400);
}

$origemTexto = trim((string) ($dados['origem'] ?? ''));
$destinoTexto = trim((string) ($dados['destino'] ?? ''));
$saida = (float) ($dados['percentual_saida'] ?? 80);
$chegada = (float) ($dados['percentual_chegada'] ?? 20);

function etripPontoDaRequisicao(
    string $texto,
    array $dados,
    string $prefixo,
    array &$fontes,
    array &$avisos
): array {
    $lat = isset($dados[$prefixo . '_lat']) && is_numeric($dados[$prefixo . '_lat'])
        ? (float) $dados[$prefixo . '_lat'] : null;
    $lon = isset($dados[$prefixo . '_lon']) && is_numeric($dados[$prefixo . '_lon'])
        ? (float) $dados[$prefixo . '_lon'] : null;

    if (($lat === null) !== ($lon === null)) {
        throw new RuntimeException('Informe as coordenadas completas ou digite o endereço.');
    }
    if ($lat !== null && $lon !== null) {
        if (!etripRotaPontoValido($lat, $lon)) {
            throw new RuntimeException('Localização inválida.');
        }
        // Coordenadas vêm da escolha no autocomplete ou do GPS: não são fallback.
        return ['nome' => $texto, 'lat' => $lat, 'lon' => $lon];
    }
    if (mb_strlen($texto, 'UTF-8') < 3) {
        throw new RuntimeException('Digite ao menos 3 caracteres para a origem e o destino.');
    }
    if (mb_strlen($texto, 'UTF-8') > 120) {
        throw new RuntimeException('Endereço muito longo.');
    }

    $resposta = etripGeocodingSearch($texto);
    $fonte = (string) ($resposta['fonte'] ?? 'local');
    if ($fonte !== 'api') {
        $fontes[] = $fonte;
    }
    if (!empty($resposta['aviso'])) {
        $avisos[] = (string) $resposta['aviso'];
    }
    $resultados = (array) ($resposta['resultados'] ?? []);
    if (!$resultados) {
        throw new RuntimeException('Não encontramos esse local. Tente outro endereço.');
    }
    $primeiro = (array) $resultados[0];
    return [
        'nome' => (string) ($primeiro['nome'] ?? $texto),
        'lat' => (float) ($primeiro['lat'] ?? 0),
        'lon' => (float) ($primeiro['lon'] ?? 0),
    ];
}

$carroId = carroSelecionadoId();
$carro = $carroId ? etripBuscarCarro($carroId) : null;
if (!$carro) {
    etripApiErro('Escolha um carro antes de calcular.', 400);
}

$fontes = [];
$avisos = [];
try {
    $origem = etripPontoDaRequisicao($origemTexto, $dados, 'origem', $fontes, $avisos);
    $destino = etripPontoDaRequisicao($destinoTexto, $dados, 'destino', $fontes, $avisos);

    $mesmaOrigem = etripTextoNormalizado((string) $origem['nome']) === etripTextoNormalizado((string) $destino['nome']);
    $muitoPerto = etripDistanciaKm(
        (float) $origem['lat'], (float) $origem['lon'],
        (float) $destino['lat'], (float) $destino['lon']
    ) < 1;
    if ($mesmaOrigem || $muitoPerto) {
        throw new RuntimeException('Escolha origem e destino diferentes.');
    }

    // Rota calculada UMA vez: mesma distância/duração/geometria para o
    // cálculo das 3 situações e para o planejamento de paradas.
    $rota = etripRotaCalcular(
        (float) $origem['lat'], (float) $origem['lon'],
        (float) $destino['lat'], (float) $destino['lon']
    );
    $fonteRota = (string) ($rota['fonte'] ?? 'local');
    if ($fonteRota !== 'api') {
        $fontes[] = $fonteRota;
    }
    if (!empty($rota['aviso'])) {
        $avisos[] = (string) $rota['aviso'];
    }
    if ((float) ($rota['distancia_km'] ?? 0) <= 0) {
        // Sem ORS, sem cache e sem fallback local: não inventamos distância.
        etripApiResponder([
            'erro' => true,
            'situacao' => 'inviavel_com_seguranca',
            'classificacao_seguranca' => 'inviavel_com_seguranca',
            'classificacao_texto' => 'Inviável com segurança',
            'titulo' => 'Não foi possível planejar com segurança agora',
            'descricao' => 'Não foi possível planejar com segurança agora. Tente novamente em alguns instantes.',
            'distancia_km' => null,
            'duracao_min' => null,
            'geometria' => [],
            'paradas' => [],
            'trechos' => [],
            'postos_consultados' => [],
            'origem' => $origem,
            'destino' => $destino,
            'percentual_saida' => $saida,
            'percentual_chegada' => $chegada,
            'avisos' => array_values(array_unique(array_filter(
                $avisos, fn($a) => is_string($a) && $a !== ''
            ))),
            'fonte' => 'local',
        ]);
    }

    $planejamento = etripParadasCalcular([
        'geometria' => (array) ($rota['geometria'] ?? []),
        'distancia_km' => (float) $rota['distancia_km'],
        'duracao_min' => (int) ($rota['duracao_min'] ?? 0),
        'carro' => $carro,
        'bateria_inicial_percentual' => $saida,
        'bateria_desejada_percentual' => $chegada,
        'origem_lat' => (float) $origem['lat'],
        'origem_lon' => (float) $origem['lon'],
        'destino_lat' => (float) $destino['lat'],
        'destino_lon' => (float) $destino['lon'],
        'fonte_rota' => $fonteRota,
    ]);

    $resultado = etripViagemCalcular([
        'carro' => $carro,
        'origem' => $origem,
        'destino' => $destino,
        'percentual_saida' => $saida,
        'percentual_chegada' => $chegada,
        'rota' => $rota,
        'postos' => (array) ($planejamento['postos_consultados'] ?? []),
        'fontes' => $fontes,
        'avisos_extras' => array_merge(
            $avisos,
            (array) ($planejamento['avisos'] ?? [])
        ),
    ]);

    // O motor é a fonte única de segurança, tempo, paradas e geometria final.
    foreach ([
        'situacao', 'classificacao_seguranca', 'titulo', 'descricao',
        'distancia_km', 'duracao_min', 'tempo_carga_min', 'tempo_total_min',
        'geometria', 'paradas', 'trechos', 'postos_consultados',
        'bateria_final_percentual', 'trecho_problematico_km',
        'reserva_percentual_efetiva', 'reserva_percentual_plano',
        'consultas_ocm', 'consultas_ors',
        'iteracoes', 'conferencia_rota_real', 'distancia_real_km', 'fonte',
        'planos_rejeitados', 'cidades_rota',
    ] as $campo) {
        if (array_key_exists($campo, $planejamento)) {
            $resultado[$campo] = $planejamento[$campo];
        }
    }
    $resultado['situacao_paradas'] = (string) ($planejamento['situacao'] ?? 'ok');
    $resultado['percentual_saida'] = $saida;
    $resultado['percentual_chegada'] = $chegada;
    $resultado['erro'] = (bool) ($planejamento['situacao'] === 'inviavel_com_seguranca');

    $classificacao = (string) ($planejamento['classificacao_seguranca'] ?? 'inviavel_com_seguranca');
    $resultado['classificacao_texto'] = [
        'seguro' => 'Seguro',
        'com_atencao' => 'Com atenção',
        'exige_planejamento_especial' => 'Planejamento especial',
        'inviavel_com_seguranca' => 'Inviável com segurança',
    ][$classificacao] ?? 'Inviável com segurança';

    // Cada ponto carrega sua reserva efetiva e o posto completo, sem duplicar.
    foreach ($resultado['paradas'] as &$parada) {
        $parada['reserva_percentual'] = (float) ($parada['reserva_percentual'] ?? RESERVA_MINIMA_PERCENTUAL);
        $parada['posto'] = (array) $parada['posto'];
    }
    unset($parada);

    $resultado['avisos'] = array_values(array_unique(array_filter(array_merge(
        (array) ($resultado['avisos'] ?? []),
        (array) ($planejamento['avisos'] ?? [])
    ), fn($a) => is_string($a) && $a !== '')));

    // Links oficiais do Google Maps (sem chave/SDK). Só com rota válida e
    // classificação diferente de inviável. Coordenadas já validadas no servidor.
    $classificacaoLinks = (string) ($resultado['classificacao_seguranca'] ?? $resultado['situacao'] ?? '');
    $temRota = !empty($resultado['geometria']) && !empty($resultado['origem']['lat']) && !empty($resultado['destino']['lat']);
    if ($temRota && $classificacaoLinks !== 'inviavel_com_seguranca' && $classificacaoLinks !== 'erro') {
        $linksViagem = etripGoogleMapsLinksViagem($resultado['origem'], $resultado['paradas'] ?? [], $resultado['destino']);
        $resultado['links_google_maps'] = $linksViagem['links'];
        if (!empty($linksViagem['avisos'])) {
            foreach ($linksViagem['avisos'] as $avisoLink) {
                if (!in_array($avisoLink, $resultado['avisos'], true)) {
                    $resultado['avisos'][] = $avisoLink;
                }
            }
        }
    } else {
        $resultado['links_google_maps'] = [];
    }

    // Links por parada (navegar/ver) a partir das coords validadas do posto.
    if (!empty($resultado['paradas']) && is_array($resultado['paradas'])) {
        foreach ($resultado['paradas'] as $i => $parada) {
            $posto = $parada['posto'] ?? [];
            $latP = isset($posto['lat']) ? $posto['lat'] : null;
            $lonP = isset($posto['lon']) ? $posto['lon'] : null;
            $resultado['paradas'][$i]['link_navegar'] = etripGoogleMapsLinkNavegar($latP, $lonP);
        }
    }
} catch (RuntimeException $e) {
    // Mensagens aqui são próprias do usuário; exceções internas nunca são expostas.
    etripApiErro($e->getMessage(), 400);
}

$salvo = false;
if (!empty($resultado['erro'])) {
    etripApiResponder($resultado);
}

if (usuarioLogado() && !modoTesteAtivo()) {
    try {
        etripSalvarHistorico([
            'usuario_id' => idUsuarioLogado(),
            'carro' => etripNomeCarro($carro),
            'imagem' => (string) ($carro['caminho_imagem'] ?? ''),
            'origem' => mb_substr((string) $origem['nome'], 0, 180),
            'destino' => mb_substr((string) $destino['nome'], 0, 180),
            'distancia_km' => (float) $resultado['distancia_km'],
            'situacao' => (string) $resultado['situacao'],
            'carro_id' => (int) $carro['id'],
            'percentual_saida' => $saida,
            'percentual_chegada' => $chegada,
            'origem_lat' => (float) $origem['lat'],
            'origem_lon' => (float) $origem['lon'],
            'destino_lat' => (float) $destino['lat'],
            'destino_lon' => (float) $destino['lon'],
            'duracao_min' => (int) $resultado['duracao_min'],
            'fonte' => in_array((string) $resultado['fonte'], ['api', 'cache', 'local'], true)
                ? (string) $resultado['fonte'] : 'local',
        ], souPremium());
        $salvo = true;
    } catch (Throwable $e) {
        if (function_exists('etripRegistrarFalha')) {
            etripRegistrarFalha('historico', $e);
        }
    }
}

$resultado['salvo'] = $salvo;
// O traçado é necessário para desenhar a rota no Leaflet; sem ele, o mapa
// mostra apenas os marcadores e um aviso.
etripApiResponder($resultado);
