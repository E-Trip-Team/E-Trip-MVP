<?php
/**
 * login.php — acesso opcional: entrar, criar conta ou continuar como visitante.
 */

require_once dirname(__DIR__) . '/bootstrap.php';


iniciarSessao();

if (usuarioLogado()) {
    header('Location: ' . destinoAposLogin());
    exit;
}

$erro = null;
$motivo = $_GET['motivo'] ?? '';
$avisos = [
    'historico' => 'Entre na sua conta para ver seu histórico de viagens.',
    'plus'      => 'Entre na sua conta para assinar o ETRIP+.',
];
$aviso = $avisos[$motivo] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['visitante'])) {
    marcarVisitante();
    header('Location: ' . destinoAposLogin());
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';

    try {
        if ($email === '' || $senha === '') {
            throw new Exception('Preencha e-mail e senha.');
        }

        $pdo = conectarBanco();
        $stmt = $pdo->prepare(
            'SELECT id, nome, email, senha_hash, is_admin, tema, plano, plus_ate, carro_id
             FROM usuarios WHERE email = ?'
        );
        $stmt->execute([$email]);
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$usuario || !password_verify($senha, $usuario['senha_hash'])) {
            throw new Exception('E-mail ou senha incorretos.');
        }

        $_SESSION['usuario_id'] = (int) $usuario['id'];
        $_SESSION['usuario_nome'] = $usuario['nome'];
        $_SESSION['usuario_email'] = $usuario['email'];
        $_SESSION['is_admin'] = (bool) $usuario['is_admin'];
        $_SESSION['tema'] = $usuario['tema'] ?? 'auto';
        $_SESSION['plano'] = $usuario['plano'] ?? 'free';
        $_SESSION['plus_ate'] = $usuario['plus_ate'] ?? null;
        unset($_SESSION['visitante']);

        // O carro escolhido fica salvo no perfil e volta para a sessão a cada login.
        if (!empty($usuario['carro_id'])) {
            $carroSalvo = etripBuscarCarro($usuario['carro_id']);
            if ($carroSalvo) {
                selecionarCarro(
                    $carroSalvo['id'],
                    etripNomeCarro($carroSalvo),
                    etripImagemCarro($carroSalvo)
                );
            }
        }

        header('Location: ' . destinoAposLogin());
        exit;
    } catch (Exception $e) {
        $erro = $e->getMessage();
    }
}

$tituloPagina = 'Entrar — ETRIP';
$cssPagina = ['login'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require_once ETRIP_RAIZ . '/src/Views/head.php'; ?>
</head>
<body class="pagina-login">
    <main class="app app--central app--estreito">
        <header class="cabecalho-app">
            <img src="/assets/img/etrip-logo-completa.png" alt="ETRIP" class="logo-app logo-app--completa">
            <h1 class="titulo">Bem-vindo de volta</h1>
            <p class="subtitulo">Planeje sua próxima viagem elétrica pelo Espírito Santo.</p>
        </header>

        <section class="login-cartao">
            <?php if ($erro): ?>
                <p class="aviso aviso--erro" role="alert"><?php echo htmlspecialchars($erro, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <?php if ($aviso): ?>
                <p class="aviso aviso--alerta"><?php echo htmlspecialchars($aviso, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>

            <form method="post" action="login.php">
                <p class="campo">
                    <label class="etiqueta" for="email">E-mail</label>
                    <input class="entrada" type="email" name="email" id="email" required autocomplete="email"
                           value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </p>
                <p class="campo">
                    <label class="etiqueta" for="senha">Senha</label>
                    <input class="entrada" type="password" name="senha" id="senha" required autocomplete="current-password">
                </p>

                <div class="login-acoes">
                    <button type="submit" class="botao botao--primario botao--grande">Entrar</button>
                </div>
            </form>

            <?php if ($motivo === 'plus'): ?>
                <p class="login-link"><a href="index.php">Voltar para o início</a></p>
            <?php else: ?>
                <form method="post" action="login.php" class="margem-topo">
                    <button type="submit" name="visitante" value="1" class="botao botao--secundario botao--grande">
                        Continuar sem login
                    </button>
                </form>
            <?php endif; ?>

            <p class="login-link">Não tem conta? <a href="cadastro.php">Criar conta</a></p>
            <p class="login-dica">Sem login você ainda pode escolher carro e calcular rotas.</p>
        </section>
    </main>

    <script src="/assets/js/tema.js"></script>
</body>
</html>
