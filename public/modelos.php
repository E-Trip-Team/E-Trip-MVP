<?php
/**
 * modelos.php — carrossel de modelos, versões e seleção do carro.
 */

require_once dirname(__DIR__) . '/bootstrap.php';


iniciarSessao();

$marcaId = isset($_GET['marca']) ? (int) $_GET['marca'] : 0;
$marca = $marcaId ? etripBuscarMarca($marcaId) : null;
if (!$marca) {
    header('Location: marcas.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['carro_id'])) {
    $carro = etripBuscarCarro($_POST['carro_id']);
    if ($carro && (int) $carro['marca_id'] === $marcaId) {
        selecionarCarro(
            $carro['id'],
            etripNomeCarro($carro),
            etripImagemCarro($carro)
        );
        if (usuarioLogado()) {
            $stmt = conectarBanco()->prepare('UPDATE usuarios SET carro_id = ? WHERE id = ?');
            $stmt->execute([$carro['id'], idUsuarioLogado()]);
        }
        header('Location: index.php');
        exit;
    }
}

$logoMarca = trim($marca['logo_caminho'] ?? '');
if ($logoMarca !== '') {
    $logoMarca = preg_match('#^https?://#i', $logoMarca) || str_starts_with($logoMarca, '/')
        ? $logoMarca
        : '/' . ltrim($logoMarca, '/');
}

$modelos = [];
foreach (etripModelosDaMarca($marcaId) as $nomeModelo) {
    $versoes = etripVersoesDoModelo($marcaId, $nomeModelo);
    if (!$versoes) {
        continue;
    }
    $imagem = '';
    foreach ($versoes as $versao) {
        if (trim($versao['caminho_imagem'] ?? '') !== '') {
            $imagem = etripImagemCarro($versao);
            break;
        }
    }
    $modelos[] = [
        'modelo' => $nomeModelo,
        'imagem' => $imagem,
        'bateria' => (float) $versoes[0]['bateria_kwh'],
        'conector' => $versoes[0]['conector'] ?? '',
        'carroceria' => $versoes[0]['carroceria'] ?? '',
        'versoes' => array_map(function ($versao) {
            return ['id' => (int) $versao['id'], 'versao' => $versao['versao']];
        }, $versoes),
    ];
}

if (!$modelos) {
    header('Location: marcas.php');
    exit;
}

$primeiro = $modelos[0];
$tituloPagina = $marca['nome'] . ' — ETRIP';
$cssPagina = ['modelos'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require_once ETRIP_RAIZ . '/src/Views/head.php'; ?>
</head>
<body>
    <main class="app modelos-app">
        <header class="modelos-topo">
            <a class="modelos-voltar" href="marcas.php" aria-label="Voltar para marcas">
                <?php echo icone('voltar'); ?>
            </a>
            <div class="modelos-titulos">
                <span class="olho-pequeno"><?php echo htmlspecialchars($marca['nome'], ENT_QUOTES, 'UTF-8'); ?></span>
                <h1 class="olho-grande" id="modelo-titulo"><?php echo htmlspecialchars($primeiro['modelo'], ENT_QUOTES, 'UTF-8'); ?></h1>
                <p class="modelos-dica">Arraste para ver os outros modelos.</p>
            </div>
        </header>

        <section class="carrossel" aria-label="Modelos da marca">
            <button type="button" class="carrossel-seta carrossel-seta--esq" id="carrossel-anterior" aria-label="Modelo anterior">
                <?php echo icone('voltar'); ?>
            </button>
            <button type="button" class="carrossel-seta carrossel-seta--dir" id="carrossel-proximo" aria-label="Próximo modelo">
                <?php echo icone('seta'); ?>
            </button>

            <div class="carrossel-trilha" id="carrossel-trilha">
                <?php foreach ($modelos as $modelo): ?>
                    <div class="carrossel-item">
                        <?php if ($logoMarca !== ''): ?>
                            <img class="carrossel-item__marca" src="<?php echo htmlspecialchars($logoMarca, ENT_QUOTES, 'UTF-8'); ?>" alt="" aria-hidden="true">
                        <?php else: ?>
                            <span class="carrossel-item__marca-texto" aria-hidden="true">
                                <?php echo htmlspecialchars(mb_substr($marca['nome'], 0, 1, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        <?php endif; ?>
                        <?php if ($modelo['imagem'] !== ''): ?>
                            <img class="carrossel-item__foto" src="<?php echo htmlspecialchars($modelo['imagem'], ENT_QUOTES, 'UTF-8'); ?>"
                                 alt="<?php echo htmlspecialchars($marca['nome'] . ' ' . $modelo['modelo'], ENT_QUOTES, 'UTF-8'); ?>">
                        <?php else: ?>
                            <span class="carrossel-item__marca-texto" aria-hidden="true">?</span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <div class="modelos-pastilha">
            <?php echo icone('lista', 'icone--pequeno'); ?>
            <span id="modelo-contador">1 de <?php echo count($modelos); ?></span>
            <button type="button" data-abrir="todos-folha">Ver todos</button>
        </div>

        <div class="especificacoes" aria-label="Especificações do modelo">
            <div class="especificacao">
                <span class="especificacao__valor" id="modelo-bateria"><?php echo (float) $primeiro['bateria']; ?> kWh</span>
                <span class="especificacao__rotulo">Bateria</span>
            </div>
            <div class="especificacao">
                <span class="especificacao__valor" id="modelo-conector"><?php echo htmlspecialchars($primeiro['conector'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="especificacao__rotulo">Conector</span>
            </div>
            <div class="especificacao">
                <span class="especificacao__valor" id="modelo-carroceria"><?php echo htmlspecialchars($primeiro['carroceria'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="especificacao__rotulo">Carroceria</span>
            </div>
        </div>

        <button type="button" class="versao-linha" id="versao-linha" aria-label="Escolher versão">
            <span class="linha-lista__inicial"><?php echo icone('carro'); ?></span>
            <span class="linha-lista__corpo"><span class="linha-lista__nome">Versão</span></span>
            <span class="versao-linha__valor" id="versao-atual"><?php echo htmlspecialchars($primeiro['versoes'][0]['versao'], ENT_QUOTES, 'UTF-8'); ?></span>
            <span class="linha-lista__seta"><?php echo icone('seta'); ?></span>
        </button>

        <form method="post" action="modelos.php?marca=<?php echo $marcaId; ?>" class="modelos-confirmar">
            <input type="hidden" name="carro_id" id="versao-id" value="<?php echo (int) $primeiro['versoes'][0]['id']; ?>">
            <button type="submit" class="botao botao--primario botao--grande">Escolher este carro</button>
        </form>

        <?php require ETRIP_RAIZ . '/src/Views/menu.php'; ?>

        <section class="folha" id="todos-folha" role="dialog" aria-modal="true" aria-label="Todos os modelos">
            <div class="folha__alca" aria-hidden="true"></div>
            <header class="folha__cabecalho">
                <h2 class="folha__titulo">Todos os modelos</h2>
                <button type="button" class="folha__fechar" data-fechar aria-label="Fechar"><?php echo icone('fechar'); ?></button>
            </header>
            <div class="folha__corpo" id="lista-todos-modelos"></div>
        </section>

        <section class="folha" id="versoes-folha" role="dialog" aria-modal="true" aria-label="Versões">
            <div class="folha__alca" aria-hidden="true"></div>
            <header class="folha__cabecalho">
                <h2 class="folha__titulo">Versões</h2>
                <button type="button" class="folha__fechar" data-fechar aria-label="Fechar"><?php echo icone('fechar'); ?></button>
            </header>
            <div class="folha__corpo" id="lista-versoes"></div>
        </section>
    </main>

    <script>
        window.ETRIP_MODELOS = <?php echo json_encode($modelos, JSON_UNESCAPED_UNICODE); ?>;
    </script>
    <script src="/assets/js/tema.js"></script>
    <script src="/assets/js/menu.js"></script>
    <script src="/assets/js/carrossel.js"></script>
</body>
</html>
