<?php
/**
 * postos.php — carregadores por perto (botão de raio do mapa).
 * Usa o mesmo serviço da API, com cache e fallback sinalizados ao usuário.
 */

require_once dirname(__DIR__) . '/bootstrap.php';
require_once ETRIP_RAIZ . '/backend/servicos/GoogleMapsLinks.php';

iniciarSessao();

$lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float) $_GET['lat'] : -20.3155;
$lon = isset($_GET['lon']) && is_numeric($_GET['lon']) ? (float) $_GET['lon'] : -40.3128;
$raio = isset($_GET['raio']) && is_numeric($_GET['raio']) ? (float) $_GET['raio'] : 25.0;
if (!etripRotaPontoValido($lat, $lon)) {
    $lat = -20.3155;
    $lon = -40.3128;
}
$raio = max(1.0, min(100.0, $raio));

$resposta = etripPostosListar($lat, $lon, $raio, 100);
$postos = (array) ($resposta['postos'] ?? []);

$conectores = [];
$statuses = [];
foreach ($postos as $posto) {
    foreach ((array) ($posto['conectores'] ?? []) as $conector) {
        $nome = (string) ($conector['tipo'] ?? '');
        if ($nome !== '') {
            $conectores[$nome] = true;
        }
    }
    $statuses[(string) ($posto['status'] ?? 'desconhecido')] = true;
}
ksort($conectores);
ksort($statuses);

$filtroConector = trim((string) ($_GET['conector'] ?? ''));
$filtroStatus = trim((string) ($_GET['status'] ?? ''));

$postosFiltrados = array_values(array_filter($postos, function ($posto) use ($filtroConector, $filtroStatus) {
    if ($filtroStatus !== '' && (string) ($posto['status'] ?? '') !== $filtroStatus) {
        return false;
    }
    if ($filtroConector === '') {
        return true;
    }
    foreach ((array) ($posto['conectores'] ?? []) as $conector) {
        if ((string) ($conector['tipo'] ?? '') === $filtroConector) {
            return true;
        }
    }
    return false;
}));

function etripNumeroPosto($valor): string
{
    return number_format((float) $valor, 1, ',', '.');
}

function postoStatusTexto(string $status): string
{
    if ($status === 'operacional') {
        return 'Operacional';
    }
    if ($status === 'fora_de_servico') {
        return 'Fora de serviço';
    }
    return 'Status desconhecido';
}

$tituloPagina = 'Carregadores por perto — ETRIP';
$cssPagina = ['postos'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require_once ETRIP_RAIZ . '/src/Views/head.php'; ?>
</head>
<body>
    <main class="app app--estreito">
        <?php require ETRIP_RAIZ . '/src/Views/voltar_inicio.php'; ?>

        <header class="cabecalho-app">
            <a href="index.php" aria-label="Ir para o início">
                <?php echo etripLogoMini('logo-app'); ?>
            </a>
            <h1 class="titulo">Carregadores por perto</h1>
            <p class="subtitulo">
                <?php echo count($postosFiltrados); ?> ponto(s) em até <?php echo (int) $raio; ?> km do centro do mapa.
            </p>
        </header>

        <?php if (!empty($resposta['aviso'])): ?>
            <p class="aviso aviso--alerta" role="status"><?php echo htmlspecialchars($resposta['aviso'], ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>

        <form class="cartao postos-filtros" method="get" action="postos.php">
            <input type="hidden" name="lat" value="<?php echo htmlspecialchars((string) $lat, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="lon" value="<?php echo htmlspecialchars((string) $lon, ENT_QUOTES, 'UTF-8'); ?>">

            <div class="campo">
                <label class="etiqueta" for="raio">Distância</label>
                <select class="seletor" name="raio" id="raio">
                    <?php foreach ([5, 10, 25, 50, 100] as $opcao): ?>
                        <option value="<?php echo $opcao; ?>" <?php echo (int) $raio === $opcao ? 'selected' : ''; ?>>
                            Até <?php echo $opcao; ?> km
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="campo">
                <label class="etiqueta" for="conector">Tipo de conector</label>
                <select class="seletor" name="conector" id="conector">
                    <option value="">Todos os conectores</option>
                    <?php foreach (array_keys($conectores) as $nome): ?>
                        <option value="<?php echo htmlspecialchars($nome, ENT_QUOTES, 'UTF-8'); ?>"
                            <?php echo $nome === $filtroConector ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($nome, ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="campo">
                <label class="etiqueta" for="status">Status</label>
                <select class="seletor" name="status" id="status">
                    <option value="">Todos os status</option>
                    <?php foreach (array_keys($statuses) as $chave): ?>
                        <option value="<?php echo htmlspecialchars($chave, ENT_QUOTES, 'UTF-8'); ?>"
                            <?php echo $chave === $filtroStatus ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars(postoStatusTexto($chave), ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" class="botao botao--primario botao--grande">Atualizar busca</button>
            <button type="button" class="botao botao--secundario" id="postos-geolocalizar">
                <?php echo icone('mira', 'icone--pequeno'); ?> Buscar perto de mim
            </button>
            <p class="aviso aviso--erro" id="postos-erro" role="alert"></p>
        </form>

        <?php if (!$postosFiltrados): ?>
            <section class="cartao">
                <h2 class="cartao__titulo">Nenhum carregador encontrado</h2>
                <p class="cartao__texto">
                    Aumente a distância da busca, troque o filtro ou tente outro ponto do mapa.
                </p>
                <a class="botao botao--primario" href="index.php">Voltar ao mapa</a>
            </section>
        <?php else: ?>
            <div class="postos-lista">
                <?php foreach ($postosFiltrados as $posto): ?>
                    <?php
                    $status = (string) ($posto['status'] ?? 'desconhecido');
                    $classeStatus = $status === 'operacional' ? 'posto-status--ok' :
                        ($status === 'fora_de_servico' ? 'posto-status--erro' : 'posto-status--neutro');
                    $endereco = (string) ($posto['endereco'] ?? '');
                    $localidade = trim(((string) ($posto['cidade'] ?? '')) . ' · ' . ((string) ($posto['uf'] ?? '')), ' ·');
                    $latP = $posto['lat'] ?? null;
                    $lonP = $posto['lon'] ?? null;
                    $coordsValidas = etripGoogleCoordValida($latP, $lonP);
                    $linkMapa = $coordsValidas
                        ? '/index.php?lat=' . rawurlencode((string) $latP) . '&lon=' . rawurlencode((string) $lonP)
                        : '/index.php';
                    $linkNavegar = $coordsValidas ? etripGoogleMapsLinkNavegar($latP, $lonP) : null;
                    $distanciaPosto = isset($posto['distancia_km']) && is_numeric($posto['distancia_km']) ? (float) $posto['distancia_km'] : null;
                    $distanciaLinhaReta = $distanciaPosto;
                    if ($coordsValidas && function_exists('etripDistanciaKm')) {
                        $distanciaLinhaReta = etripDistanciaKm($lat, $lon, (float) $latP, (float) $lonP);
                    }
                    $avisoBateria = '';
                    // Aviso de alcance: usa a MESMA função de consumo existente (CalculoServico), sem fórmula nova.
                    $carroSessao = (!empty($_SESSION['carro_id']) && function_exists('etripObterCarro')) ? etripObterCarro((int) $_SESSION['carro_id']) : null;
                    $bateriaAtual = isset($_SESSION['bateria_atual']) && is_numeric($_SESSION['bateria_atual']) ? (float) $_SESSION['bateria_atual'] : null;
                    if ($carroSessao && $bateriaAtual !== null && $distanciaLinhaReta !== null && $distanciaLinhaReta > 0 && class_exists('CalculoServico')) {
                        $sim = CalculoServico::calcularComReservaMinima($carroSessao, $distanciaLinhaReta, $bateriaAtual, (float) RESERVA_MINIMA_PERCENTUAL);
                        $chegadaEst = (float) ($sim['percentual_chegada'] ?? $bateriaAtual);
                        if ($chegadaEst < (float) RESERVA_MINIMA_PERCENTUAL) {
                            $avisoBateria = 'Pode não ser alcançável com a bateria atual (estimativa em linha reta).';
                        }
                    }
                    $menuId = 'posto-menu-' . preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($posto['id'] ?? uniqid('', true)));
                    ?>
                    <article class="cartao posto-card">
                        <div class="posto-card__topo">
                            <h2 class="posto-card__nome"><?php echo htmlspecialchars((string) ($posto['nome'] ?? 'Ponto de recarga'), ENT_QUOTES, 'UTF-8'); ?></h2>
                            <span class="posto-status <?php echo $classeStatus; ?>">
                                <?php echo htmlspecialchars(postoStatusTexto($status), ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </div>
                        <p class="posto-card__distancia">
                            <?php echo icone('mira', 'icone--pequeno'); ?>
                            <?php echo $distanciaLinhaReta !== null ? number_format($distanciaLinhaReta, 1, ',', '.') : '—'; ?> km em linha reta
                        </p>
                        <?php if ($status === 'fora_de_servico' || $status === 'desconhecido'): ?>
                            <p class="posto-aviso-status" role="status">
                                <?php echo $status === 'fora_de_servico'
                                    ? 'Este carregador pode estar fora de serviço. Confirme antes de se deslocar.'
                                    : 'Status não informado pela fonte. Confirme antes de se deslocar.'; ?>
                            </p>
                        <?php endif; ?>
                        <?php if ($avisoBateria !== ''): ?>
                            <p class="posto-aviso-bateria" role="status"><?php echo htmlspecialchars($avisoBateria, ENT_QUOTES, 'UTF-8'); ?></p>
                        <?php endif; ?>
                        <?php if ($endereco !== ''): ?>
                            <p class="posto-card__endereco">
                                <?php echo htmlspecialchars($endereco, ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                        <?php endif; ?>
                        <?php if ($localidade !== ''): ?>
                            <p class="posto-card__localidade"><?php echo htmlspecialchars($localidade, ENT_QUOTES, 'UTF-8'); ?></p>
                        <?php endif; ?>
                        <ul class="posto-card__conectores">
                            <?php foreach ((array) ($posto['conectores'] ?? []) as $conector): ?>
                                <li>
                                    <?php echo htmlspecialchars((string) ($conector['tipo'] ?? 'Conector'), ENT_QUOTES, 'UTF-8'); ?>
                                    <span><?php echo htmlspecialchars(etripPotenciaTexto($conector['potencia_kw'] ?? 0), ENT_QUOTES, 'UTF-8'); ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <div class="posto-acoes">
                            <a class="botao botao--secundario botao--pequeno posto-acao-principal" href="<?php echo htmlspecialchars($linkMapa, ENT_QUOTES, 'UTF-8'); ?>">Traçar rota</a>
                            <?php if ($linkNavegar): ?>
                                <a class="botao botao--primario botao--pequeno posto-acao-principal" href="<?php echo htmlspecialchars($linkNavegar, ENT_QUOTES, 'UTF-8'); ?>"
                                   target="_blank" rel="noopener noreferrer" aria-label="Navegar até <?php echo htmlspecialchars((string) ($posto['nome'] ?? 'carregador'), ENT_QUOTES, 'UTF-8'); ?> no Google Maps">Navegar até aqui</a>
                            <?php endif; ?>
                            <?php if ($endereco !== '' || $coordsValidas): ?>
                                <details class="posto-menu">
                                    <summary class="botao botao--secundario botao--pequeno posto-menu__gatilho" aria-label="Mais ações para <?php echo htmlspecialchars((string) ($posto['nome'] ?? 'carregador'), ENT_QUOTES, 'UTF-8'); ?>" aria-controls="<?php echo htmlspecialchars($menuId, ENT_QUOTES, 'UTF-8'); ?>">
                                        <span aria-hidden="true">⋯</span>
                                    </summary>
                                    <div class="posto-menu__painel" id="<?php echo htmlspecialchars($menuId, ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php if ($endereco !== ''): ?>
                                            <button type="button" class="posto-menu__item btn-copiar" data-endereco="<?php echo htmlspecialchars($endereco, ENT_QUOTES, 'UTF-8'); ?>">Copiar endereço</button>
                                        <?php endif; ?>
                                        <?php if ($coordsValidas): ?>
                                            <a class="posto-menu__item" href="<?php echo htmlspecialchars($linkMapa, ENT_QUOTES, 'UTF-8'); ?>">Abrir no mapa</a>
                                        <?php endif; ?>
                                    </div>
                                </details>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php require ETRIP_RAIZ . '/src/Views/menu.php'; ?>
    </main>

    <script src="/assets/js/tema.js"></script>
    <script src="/assets/js/menu.js"></script>
    <script src="/assets/js/postos.js"></script>
</body>
</html>
