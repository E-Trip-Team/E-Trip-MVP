<?php

require_once dirname(__DIR__, 2) . '/bootstrap.php';

$tituloPagina = 'Termos de Uso — ETRIP';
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
            <h1 class="titulo">Termos de Uso</h1>
            <p class="subtitulo">Regras simples para usar o ETRIP com segurança.</p>
        </header>

        <section class="cartao">
            <h2 class="cartao__titulo">Uso permitido</h2>
            <p class="cartao__texto">
                O ETRIP é uma ferramenta de apoio ao planejamento de viagens com carros elétricos
                no Espírito Santo. Os cálculos são estimativas: não substituem informações de
                fabricantes, postos de recarga ou condições reais de trânsito e bateria.
            </p>

            <h2 class="cartao__titulo margem-topo">Contas e dados</h2>
            <p class="cartao__texto">
                Você pode usar o planejador sem conta. Ao criar uma conta, suas simulações e
                preferências ficam vinculadas ao seu usuário. Não compartilhe sua senha.
            </p>

            <h2 class="cartao__titulo margem-topo">Disponibilidade</h2>
            <p class="cartao__texto">
                Projeto desenvolvido para fins educacionais. Recursos podem mudar durante o
                desenvolvimento, sem garantia de funcionamento contínuo.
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
