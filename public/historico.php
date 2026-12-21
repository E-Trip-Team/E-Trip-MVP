<?php
/**
 * historico.php — exige login. Visitantes são levados ao login.
 */

require_once dirname(__DIR__) . '/bootstrap.php';


iniciarSessao();

if (!usuarioLogado()) {
    header('Location: login.php?motivo=historico');
    exit;
}

$logado = true;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['excluir_id'])) {
    if (etripCsrfValidar($_POST['csrf_token'] ?? null)) {
        etripExcluirHistorico($_POST['excluir_id'], idUsuarioLogado());
    }
    header('Location: historico.php');
    exit;
}

$premium = souPremium();
$limiteHistorico = $premium ? 100 : ETRIP_LIMITE_HISTORICO_FREE;
$totalHistorico = $logado ? etripContarHistorico(idUsuarioLogado()) : 0;
$historico = $logado ? etripListarHistorico(idUsuarioLogado(), $limiteHistorico, $premium) : [];
$ocultasHistorico = (!$premium && $totalHistorico > count($historico)) ? ($totalHistorico - count($historico)) : 0;
$mostrarContadorHistorico = !$premium && $totalHistorico >= 8;

$tituloPagina = 'Histórico — ETRIP';
$cssPagina = [];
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
            <h1 class="titulo">Suas viagens</h1>
            <p class="subtitulo">Toque em um card para reabrir a simulação.</p>
            <?php if ($mostrarContadorHistorico): ?>
                <p class="historico-contador" aria-live="polite">
                    <?php echo (int) $totalHistorico; ?> de <?php echo (int) ETRIP_LIMITE_HISTORICO_FREE; ?> viagens
                </p>
            <?php endif; ?>
        </header>

        <?php if ($ocultasHistorico > 0): ?>
            <section class="cartao cartao--suave historico-aviso">
                <p class="cartao__titulo">Histórico completo no ETRIP+</p>
                <p class="cartao__texto">
                    Mostrando as <?php echo (int) count($historico); ?> viagens mais recentes.
                    Você tem mais <?php echo (int) $ocultasHistorico; ?> guardada<?php echo $ocultasHistorico === 1 ? '' : 's'; ?>.
                    No plano gratuito, novas viagens substituem as mais antigas quando o limite é atingido.
                </p>
                <button type="button" class="botao botao--secundario botao--pequeno" data-abrir="plus-folha">
                    Conhecer ETRIP+
                </button>
            </section>
        <?php endif; ?>

        <?php if (!$historico): ?>
            <section class="cartao">
                <h2 class="cartao__titulo">Nenhuma viagem por aqui ainda</h2>
                <p class="cartao__texto">Escolha um carro, calcule uma rota e ela aparece aqui.</p>
                <div class="login-acoes">
                    <a class="botao botao--primario" href="marcas.php">Planejar primeira viagem</a>
                </div>
            </section>
        <?php else: ?>
            <div class="historico-lista">
                <?php foreach ($historico as $item): ?>
                    <?php
                    $imagem = trim($item['imagem'] ?? '');
                    if ($imagem !== '') {
                        $imagem = preg_match('#^https?://#i', $imagem) || str_starts_with($imagem, '/')
                            ? $imagem
                            : '/' . ltrim($imagem, '/');
                    }
                    $data = DateTime::createFromFormat('Y-m-d H:i:s', $item['data_hora'] ?? '');
                    $dataTexto = $data ? $data->format('d/m/Y H:i') : '';
                    ?>
                    <div class="historico-item">
                        <form method="get" action="index.php" class="historico-abrir-form">
                            <input type="hidden" name="reabrir" value="<?php echo (int) $item['id']; ?>">
                            <button type="submit" class="cartao historico-card">
                                <?php if ($imagem !== ''): ?>
                                    <img class="historico-card__foto" src="<?php echo htmlspecialchars($imagem, ENT_QUOTES, 'UTF-8'); ?>"
                                         alt="<?php echo htmlspecialchars($item['carro'], ENT_QUOTES, 'UTF-8'); ?>">
                                <?php else: ?>
                                    <span class="historico-card__foto historico-card__foto--vazia" aria-hidden="true">
                                        <?php echo icone('carro', 'icone--grande'); ?>
                                    </span>
                                <?php endif; ?>
                                <span class="historico-card__corpo">
                                    <span class="historico-card__carro"><?php echo htmlspecialchars($item['carro'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="historico-card__rota">
                                        <?php echo htmlspecialchars($item['origem'], ENT_QUOTES, 'UTF-8'); ?> →
                                        <?php echo htmlspecialchars($item['destino'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                    <span class="historico-card__detalhe">
                                        <?php echo (float) $item['distancia_km']; ?> km ·
                                        <?php echo htmlspecialchars($dataTexto, ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </span>
                            </button>
                        </form>
                        <button type="button" class="botao-excluir"
                                data-excluir-id="<?php echo (int) $item['id']; ?>"
                                data-excluir-acao="historico.php"
                                aria-label="Excluir esta viagem" title="Excluir">
                            <?php echo icone('lixeira', 'icone--pequeno'); ?>
                        </button>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php require ETRIP_RAIZ . '/src/Views/menu.php'; ?>

        <section class="folha" id="excluir-folha" role="dialog" aria-modal="true" aria-label="Excluir viagem">
            <div class="folha__alca" aria-hidden="true"></div>
            <header class="folha__cabecalho">
                <h2 class="folha__titulo">Excluir viagem?</h2>
                <button type="button" class="folha__fechar" data-fechar aria-label="Fechar"><?php echo icone('fechar'); ?></button>
            </header>
            <div class="folha__corpo">
                <p class="cartao__texto">Essa simulação será removida do seu histórico. Essa ação não pode ser desfeita.</p>
                <form method="post" action="historico.php" id="form-excluir">
                    <?php echo etripCsrfCampo(); ?>
                    <input type="hidden" name="excluir_id" id="excluir-id" value="">
                    <button type="submit" class="botao botao--primario botao--perigo">Excluir</button>
                </form>
                <button type="button" class="botao botao--secundario" data-fechar>Cancelar</button>
            </div>
        </section>
    </main>

    <script src="/assets/js/tema.js"></script>
    <script src="/assets/js/menu.js"></script>
</body>
</html>
