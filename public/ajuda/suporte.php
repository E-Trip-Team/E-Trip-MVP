<?php

require_once dirname(__DIR__, 2) . '/bootstrap.php';

$tituloPagina = 'Suporte — ETRIP';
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
            <a href="../index.php" aria-label="Ir para o início">
                <?php echo etripLogoMini('logo-app'); ?>
            </a>
            <h1 class="titulo">Suporte</h1>
            <p class="subtitulo">Dúvidas, sugestões ou problemas com o ETRIP?</p>
        </header>

        <section class="cartao">
            <h2 class="cartao__titulo">Como podemos ajudar</h2>
            <p class="cartao__texto">
                Este é um projeto escolar do grupo SGX. Para falar com a equipe, use o canal
                da disciplina ou o e-mail institucional da turma.
            </p>
            <p class="cartao__texto margem-topo">
                Antes de escrever, informe: marca e modelo do carro, cidades da rota,
                percentual de bateria e o que aconteceu. Isso ajuda a reproduzir o problema.
            </p>
        </section>

        <div class="login-acoes">
            <a class="botao botao--secundario" href="index.php">Voltar ao planejador</a>
        </div>

        <?php require ETRIP_RAIZ . '/src/Views/menu.php'; ?>
    </main>

    <script src="/assets/js/tema.js"></script>
    <script src="/assets/js/menu.js"></script>
</body>
</html>
