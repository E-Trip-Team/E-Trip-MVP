<?php
/**
 * index.php — planejador com mapa Leaflet e origem/destino digitados livremente.
 * Login é opcional; é preciso ter um carro selecionado na sessão.
 */

require_once dirname(__DIR__) . '/bootstrap.php';

iniciarSessao();

if (!temCarroSelecionado()) {
    header('Location: marcas.php');
    exit;
}

$carro = etripBuscarCarro(carroSelecionadoId());
if (!$carro) {
    limparCarroSelecionado();
    header('Location: marcas.php');
    exit;
}

$reabrir = null;
if (isset($_GET['reabrir']) && usuarioLogado()) {
    $reabrir = etripBuscarHistorico($_GET['reabrir'], idUsuarioLogado());
    if ($reabrir) {
        $carroReaberto = etripBuscarCarro($reabrir['carro_id']);
        if ($carroReaberto) {
            selecionarCarro(
                $carroReaberto['id'],
                etripNomeCarro($carroReaberto),
                etripImagemCarro($carroReaberto)
            );
            $stmt = conectarBanco()->prepare('UPDATE usuarios SET carro_id = ? WHERE id = ?');
            $stmt->execute([$carroReaberto['id'], idUsuarioLogado()]);
            $carro = $carroReaberto;
        }
    }
}

$origemInicial = $reabrir['origem'] ?? '';
$destinoInicial = $reabrir['destino'] ?? '';
$bateriaInicial = $reabrir ? (int) round((float) $reabrir['percentual_saida']) : 93;
$desejadaInicial = $reabrir ? (int) round((float) $reabrir['percentual_chegada']) : 20;

$reabrirDados = null;
if ($reabrir && isset($reabrir['origem_lat'], $reabrir['destino_lat'])) {
    $reabrirDados = [
        'origem' => [
            'nome' => (string) $reabrir['origem'],
            'lat' => (float) $reabrir['origem_lat'],
            'lon' => (float) $reabrir['origem_lon'],
        ],
        'destino' => [
            'nome' => (string) $reabrir['destino'],
            'lat' => (float) $reabrir['destino_lat'],
            'lon' => (float) $reabrir['destino_lon'],
        ],
        'percentual_saida' => $bateriaInicial,
        'percentual_chegada' => $desejadaInicial,
    ];
}

$foco = null;
if (isset($_GET['foco']) && preg_match('/^(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)$/', (string) $_GET['foco'], $partesFoco)) {
    $focoLat = (float) $partesFoco[1];
    $focoLon = (float) $partesFoco[2];
    if (etripRotaPontoValido($focoLat, $focoLon)) {
        $foco = ['lat' => $focoLat, 'lon' => $focoLon];
    }
}

$tiles = etripTilesConfig();
$tituloPagina = 'ETRIP — Planejar viagem';
$cssPagina = ['mapa'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require_once ETRIP_RAIZ . '/src/Views/head.php'; ?>
<link rel="stylesheet" href="/assets/vendor/leaflet/leaflet.css">
</head>
<body>
    <div class="tela-mapa">
        <div id="mapa" role="application" aria-label="Mapa da viagem"></div>
        <div class="mapa-status" id="mapa-status" role="status" aria-live="polite" hidden></div>

        <header class="topbar-mapa">
            <div class="topbar-mapa__grupo">
                <a class="botao botao--circulo botao--translucido" href="index.php" aria-label="Ir para o início" title="Início">
                    <?php echo etripLogoMini('busca-campo__icone'); ?>
                </a>
                <button type="button" class="botao botao--circulo botao--translucido" id="btn-localizacao"
                        aria-label="Usar minha localização" title="Minha localização">
                    <?php echo icone('mira'); ?>
                </button>
                <a class="botao botao--circulo botao--translucido" id="btn-postos" href="postos.php"
                   aria-label="Ver carregadores por perto" title="Carregadores por perto">
                    <?php echo icone('raio'); ?>
                </a>

                <?php if (ehVisitante()): ?>
                    <a class="botao botao--pastilha" href="login.php">Entrar</a>
                <?php elseif (usuarioLogado()): ?>
                    <a class="botao botao--circulo botao--translucido" href="historico.php"
                       aria-label="Histórico de viagens" title="Histórico">
                        <?php echo icone('relogio'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </header>

        <section class="bottomsheet" id="sheet-mapa" aria-label="Planejar viagem">
            <div class="bottomsheet__cabecalho" id="sheet-cabecalho">
                <button type="button" class="bottomsheet__alca" id="sheet-alca"
                        role="slider" aria-label="Ajustar altura do painel"
                        aria-valuemin="0" aria-valuemax="100" aria-valuenow="45"
                        aria-orientation="vertical">
                    <span></span>
                </button>

                <div class="busca-linha" id="sheet-busca-linha">
                    <button type="button" class="busca-campo" id="busca-campo" data-abrir="busca-folha">
                        <?php echo etripLogoMini('busca-campo__icone'); ?>
                        <span class="busca-campo__texto" id="busca-campo-texto">
                            <?php echo $destinoInicial !== '' ? htmlspecialchars($destinoInicial, ENT_QUOTES, 'UTF-8') : 'Para onde vamos?'; ?>
                        </span>
                    </button>
                    <button type="button" class="busca-ajustes" data-abrir="ajustes-folha" aria-label="Ajustes da viagem" title="Ajustes">
                        <?php echo icone('ajustes'); ?>
                    </button>
                </div>
            </div>

            <div class="bottomsheet__corpo" id="sheet-corpo">

                <article class="cartao-carro">
                    <div class="cartao-carro__topo">
                        <h2 class="cartao-carro__nome"><?php echo htmlspecialchars(etripNomeCarro($carro), ENT_QUOTES, 'UTF-8'); ?></h2>
                        <a class="cartao-carro__trocar" href="marcas.php" aria-label="Trocar carro" title="Trocar carro">
                            <?php echo icone('trocar'); ?>
                        </a>
                    </div>

                    <div class="cartao-carro__corpo">
                        <div class="bateria-info">
                            <span class="bateria-pct">
                                <?php echo icone('bateria', 'icone--grande'); ?>
                                <span id="bateria-pct"><?php echo $bateriaInicial; ?>%</span>
                            </span>
                            <span class="bateria-legenda">Bateria ao sair · <?php echo htmlspecialchars(etripPotenciaTexto($carro['potencia_max_kw'] ?? 0), ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <?php if (($carro['caminho_imagem'] ?? '') !== ''): ?>
                            <img class="cartao-carro__foto" src="<?php echo htmlspecialchars(etripImagemCarro($carro), ENT_QUOTES, 'UTF-8'); ?>"
                                 alt="<?php echo htmlspecialchars(etripNomeCarro($carro), ENT_QUOTES, 'UTF-8'); ?>">
                        <?php endif; ?>
                    </div>

                    <label class="sr-only" for="bateria-saida">Bateria ao sair</label>
                    <input type="range" class="slider" id="bateria-saida" min="1" max="100"
                           value="<?php echo $bateriaInicial; ?>">
                </article>

                <?php if (ehVisitante() || !usuarioLogado()): ?>
                    <p class="aviso-visitante">
                        <a href="login.php">Entre</a> para salvar suas viagens.
                    </p>
                <?php endif; ?>

                <div id="resultado-area" aria-live="polite"></div>
                <div id="regiao-area" aria-live="polite"></div>
            </div>
        </section>

        <section class="folha" id="busca-folha" role="dialog" aria-modal="true" aria-label="Para onde vamos?">
            <div class="folha__alca" aria-hidden="true"></div>
            <header class="folha__cabecalho">
                <h2 class="folha__titulo">Para onde vamos?</h2>
                <button type="button" class="folha__fechar" data-fechar aria-label="Fechar"><?php echo icone('fechar'); ?></button>
            </header>
            <div class="folha__corpo">
                <div class="campo campo--autocomplete">
                    <label class="etiqueta" for="origem">Origem</label>
                    <input class="campo-texto" type="text" id="origem" autocomplete="off" spellcheck="false"
                           placeholder="Cidade, bairro ou endereço"
                           value="<?php echo htmlspecialchars($origemInicial, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" id="origem_lat" value="">
                    <input type="hidden" id="origem_lon" value="">
                    <div class="sugestoes" id="origem-sugestoes" role="listbox" hidden></div>
                </div>
                <button type="button" class="botao botao--secundario botao--pequeno" id="origem-geolocalizar">
                    <?php echo icone('mira', 'icone--pequeno'); ?> Usar minha localização
                </button>

                <div class="campo campo--autocomplete">
                    <label class="etiqueta" for="destino">Destino</label>
                    <input class="campo-texto" type="text" id="destino" autocomplete="off" spellcheck="false"
                           placeholder="Cidade, bairro ou endereço"
                           value="<?php echo htmlspecialchars($destinoInicial, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" id="destino_lat" value="">
                    <input type="hidden" id="destino_lon" value="">
                    <div class="sugestoes" id="destino-sugestoes" role="listbox" hidden></div>
                </div>

                <p class="campo__ajuda">Você pode digitar qualquer local no Brasil. Escolha uma sugestão para maior precisão.</p>
                <p class="aviso aviso--erro" id="calculo-erro" role="alert"></p>
                <button type="button" class="botao botao--primario botao--grande" id="btn-calcular">Calcular viagem</button>
            </div>
        </section>

        <section class="folha" id="ajustes-folha" role="dialog" aria-modal="true" aria-label="Ajustes da viagem">
            <div class="folha__alca" aria-hidden="true"></div>
            <header class="folha__cabecalho">
                <h2 class="folha__titulo">Ajustes da viagem</h2>
                <button type="button" class="folha__fechar" data-fechar aria-label="Fechar"><?php echo icone('fechar'); ?></button>
            </header>
            <div class="folha__corpo">
                <div class="campo">
                    <label class="etiqueta" for="bateria-chegada-desejada">Bateria desejada ao chegar</label>
                    <span class="linha-lista__detalhe" id="bateria-chegada-valor"><?php echo $desejadaInicial; ?>%</span>
                    <input type="range" class="slider" id="bateria-chegada-desejada" min="0" max="99"
                           value="<?php echo $desejadaInicial; ?>">
                </div>
                <div class="campo">
                    <label class="etiqueta" for="raio-postos">Distância para buscar carregadores</label>
                    <select class="seletor" id="raio-postos">
                        <option value="10">Até 10 km</option>
                        <option value="25" selected>Até 25 km</option>
                        <option value="50">Até 50 km</option>
                    </select>
                </div>
                <div class="campo campo--ajuste">
                    <label class="ajuste-linha" for="btn-carregadores">
                        <input type="checkbox" id="btn-carregadores" checked>
                        <span class="ajuste-linha__texto">
                            <span class="ajuste-linha__titulo">Mostrar carregadores na rota</span>
                            <span class="linha-lista__detalhe">Liga ou desliga os marcadores pequenos ⚡</span>
                        </span>
                    </label>
                </div>
                <p class="campo__ajuda">Rotas e carregadores vêm de serviços atualizados. Quando não há conexão, o ETRIP avisa e usa dados locais.</p>
            </div>
        </section>
    </div>

    <?php require ETRIP_RAIZ . '/src/Views/menu.php'; ?>

    <script>
        window.ETRIP_TILES = <?php echo json_encode($tiles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        window.ETRIP_REABRIR = <?php echo json_encode($reabrirDados, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        window.ETRIP_FOCO = <?php echo json_encode($foco, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    </script>
    <script src="/assets/vendor/leaflet/leaflet.js"></script>
    <script src="/assets/js/tema.js?v=<?php echo etripVersaoAsset('js/tema.js'); ?>"></script>
    <script src="/assets/js/menu.js?v=<?php echo etripVersaoAsset('js/menu.js'); ?>"></script>
    <script src="/assets/js/bottomsheet.js?v=<?php echo etripVersaoAsset('js/bottomsheet.js'); ?>"></script>
    <script src="/assets/js/mapa.js?v=<?php echo etripVersaoAsset('js/mapa.js'); ?>"></script>
    <script src="/assets/js/calculo.js?v=<?php echo etripVersaoAsset('js/calculo.js'); ?>"></script>
</body>
</html>
