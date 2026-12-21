<?php
/**
 * 404.php — página não encontrada no novo visual.
 */

require_once dirname(__DIR__) . '/bootstrap.php';


$tituloPagina = 'Página não encontrada — ETRIP';
$cssPagina = [];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require_once ETRIP_RAIZ . '/src/Views/head.php'; ?>
</head>
<body>
    <main class="app app--central app--estreito">
        <section class="cartao erro-404 animar-entrada">
            <span class="erro-404__numero">404</span>
            <h1 class="titulo">Essa rota não existe</h1>
            <p class="subtitulo">Parece que você tomou um desvio. Essa página não foi encontrada ou foi removida.</p>
            <div class="login-acoes">
                <a class="botao botao--primario botao--grande" href="/index.php">Voltar para o ETRIP</a>
            </div>
        </section>
        <?php require ETRIP_RAIZ . '/src/Views/menu.php'; ?>
    </main>

    <script src="/assets/js/tema.js"></script>
    <script src="/assets/js/menu.js"></script>
</body>
</html>
