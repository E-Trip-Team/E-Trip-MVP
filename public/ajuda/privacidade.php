<?php

require_once dirname(__DIR__, 2) . '/bootstrap.php';

$tituloPagina = 'Política de Privacidade — ETRIP';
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
            <h1 class="titulo">Política de Privacidade</h1>
            <p class="subtitulo">Como o ETRIP trata seus dados pessoais.</p>
        </header>

        <section class="cartao">
            <h2 class="cartao__titulo">Dados que coletamos</h2>
            <p class="cartao__texto">
                Se você criar conta, guardamos nome, e-mail e senha com hash. Guardamos também
                as simulações que você faz, o carro escolhido e preferências como tema e
                notificações.
            </p>

            <h2 class="cartao__titulo margem-topo">Localização</h2>
            <p class="cartao__texto">
                A <strong>localização é um dado pessoal</strong> quando identificada ou associada
                a você. O ETRIP usa cidades/coordenadas escolhidas por você para calcular rotas e
                estimar carregadores. Quando você usa a localização do dispositivo, ela é usada para
                preencher a busca no mapa.
            </p>

            <h2 class="cartao__titulo margem-topo">Links para o Google Maps</h2>
            <p class="cartao__texto">
                Ao tocar em "Abrir no Google Maps" ou "Navegar até aqui",
                o ETRIP abre um link oficial do Google Maps em nova aba. Nesse momento, as
                <strong>coordenadas do ponto/rota</strong> são enviadas ao Google Maps para montar a
                busca ou a navegação. A navegação acontece fora do ETRIP e fica sujeita aos termos e à
                política de privacidade do Google. O ETRIP não envia seus dados de conta nem o estado da
                bateria ao Google Maps por esses links.
            </p>

            <h2 class="cartao__titulo margem-topo">LGPD</h2>
            <p class="cartao__texto">
                Tratamos os dados conforme a Lei Geral de Proteção de Dados (Lei nº 13.709/2018):
                apenas para as finalidades informadas, com acesso restrito e segurança adequada.
                Você pode pedir correção ou exclusão dos seus dados pelos canais de suporte.
            </p>

            <h2 class="cartao__titulo margem-topo">Preferências no navegador</h2>
            <p class="cartao__texto">
                Tema e preferência de notificações ficam no armazenamento local do navegador.
                Nunca guardamos senhas nesses mecanismos.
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
