<?php
/**
 * cadastro.php — validações mantidas, visual atualizado.
 */

require_once dirname(__DIR__) . '/bootstrap.php';


iniciarSessao();

if (usuarioLogado()) {
    header('Location: ' . destinoAposLogin());
    exit;
}

$erro = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nome = trim($_POST['nome'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';
    $confirmarSenha = $_POST['confirmar_senha'] ?? '';

    try {
        if ($nome === '' || $email === '' || $senha === '') {
            throw new Exception('Preencha todos os campos.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('E-mail inválido.');
        }
        if (strlen($senha) < 6) {
            throw new Exception('A senha precisa ter pelo menos 6 caracteres.');
        }
        if ($senha !== $confirmarSenha) {
            throw new Exception('As senhas não coincidem.');
        }

        $pdo = conectarBanco();
        $stmt = $pdo->prepare('SELECT id FROM usuarios WHERE email = ?');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            throw new Exception('Já existe uma conta com esse e-mail.');
        }

        $senhaHash = password_hash($senha, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare(
            'INSERT INTO usuarios (nome, email, senha_hash, tema, plano) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$nome, $email, $senhaHash, 'auto', 'free']);

        $_SESSION['usuario_id'] = (int) $pdo->lastInsertId();
        $_SESSION['usuario_nome'] = $nome;
        $_SESSION['usuario_email'] = $email;
        $_SESSION['is_admin'] = false;
        $_SESSION['tema'] = 'auto';
        $_SESSION['plano'] = 'free';
        $_SESSION['plus_ate'] = null;
        unset($_SESSION['visitante']);

        header('Location: marcas.php');
        exit;
    } catch (Exception $e) {
        $erro = $e->getMessage();
    }
}

$tituloPagina = 'Criar conta — ETRIP';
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
            <h1 class="titulo">Criar conta</h1>
            <p class="subtitulo">Suas viagens ficam salvas só para você.</p>
        </header>

        <section class="login-cartao">
            <?php if ($erro): ?>
                <p class="aviso aviso--erro" role="alert"><?php echo htmlspecialchars($erro, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>

            <form method="post" action="cadastro.php">
                <p class="campo">
                    <label class="etiqueta" for="nome">Nome</label>
                    <input class="entrada" type="text" name="nome" id="nome" required autocomplete="name"
                           value="<?php echo htmlspecialchars($_POST['nome'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </p>
                <p class="campo">
                    <label class="etiqueta" for="email">E-mail</label>
                    <input class="entrada" type="email" name="email" id="email" required autocomplete="email"
                           value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </p>
                <p class="campo">
                    <label class="etiqueta" for="senha">Senha</label>
                    <input class="entrada" type="password" name="senha" id="senha" required minlength="6" autocomplete="new-password">
                </p>
                <p class="campo">
                    <label class="etiqueta" for="confirmar_senha">Confirmar senha</label>
                    <input class="entrada" type="password" name="confirmar_senha" id="confirmar_senha" required minlength="6" autocomplete="new-password">
                </p>

                <div class="login-acoes">
                    <button type="submit" class="botao botao--primario botao--grande">Criar conta</button>
                </div>
            </form>

            <p class="login-link">Já tem conta? <a href="login.php">Entrar</a></p>
        </section>
    </main>

    <script src="/assets/js/tema.js"></script>
</body>
</html>
