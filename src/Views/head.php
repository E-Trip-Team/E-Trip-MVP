<?php
/**
 * head.php — cabeçalho HTML comum, bootstrap de tema e CSS por tela.
 * Variáveis esperadas: $tituloPagina, $cssPagina (array ou string separado por vírgula).
 */

$temaServidor = 'auto';
if (function_exists('usuarioLogado') && usuarioLogado()) {
    require_once __DIR__ . '/../Infra/Query.php';
    $stmt = conectarBanco()->prepare('SELECT tema FROM usuarios WHERE id = ?');
    $stmt->execute([idUsuarioLogado()]);
    $temaBanco = $stmt->fetchColumn();
    if (in_array($temaBanco, ['auto', 'claro', 'escuro'], true)) {
        $temaServidor = $temaBanco;
    }
}

$folhasCss = $cssPagina ?? [];
if (is_string($folhasCss)) {
    $folhasCss = array_map('trim', explode(',', $folhasCss));
}
?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#1e88e5">
<link rel="icon" type="image/png" id="favicon-etrip" href="/assets/img/etrip-logo-mini-tema:C.png">
<title><?php echo htmlspecialchars($tituloPagina ?? 'ETRIP', ENT_QUOTES, 'UTF-8'); ?></title>

<script>
    window.ETRIP_TEMA_SERVIDOR = <?php echo json_encode($temaServidor); ?>;
    window.ETRIP_USUARIO_LOGADO = <?php echo (function_exists('usuarioLogado') && usuarioLogado()) ? 'true' : 'false'; ?>;
</script>
<script>
    /* Aplica antes do CSS pintar para não piscar branco. */
    (function () {
        var opcoes = ['auto', 'claro', 'escuro'];
        var pref = null;
        try { pref = localStorage.getItem('etrip-tema'); } catch (e) { pref = null; }
        if (opcoes.indexOf(pref) === -1) { pref = window.ETRIP_TEMA_SERVIDOR || 'auto'; }
        if (opcoes.indexOf(pref) === -1) { pref = 'auto'; }
        document.documentElement.dataset.tema = pref;
        var escuro = pref === 'escuro' ||
            (pref === 'auto' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
        var favicon = document.getElementById('favicon-etrip');
        if (favicon) {
            favicon.href = '/assets/img/etrip-logo-mini-tema:' + (escuro ? 'E' : 'C') + '.png';
        }
    })();
</script>

<link rel="stylesheet" href="/assets/css/tema.css?v=<?php echo etripVersaoAsset('css/tema.css'); ?>">
<link rel="stylesheet" href="/assets/css/base.css?v=<?php echo etripVersaoAsset('css/base.css'); ?>">
<?php foreach ($folhasCss as $folhaCss): ?>
    <?php if (preg_match('/^[a-z0-9-]+$/', $folhaCss)): ?>
        <link rel="stylesheet" href="/assets/css/<?php echo $folhaCss; ?>.css?v=<?php echo etripVersaoAsset('css/' . $folhaCss . '.css'); ?>">
    <?php endif; ?>
<?php endforeach; ?>
