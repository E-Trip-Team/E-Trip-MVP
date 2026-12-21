<?php
/**
 * admin.php — visão geral do painel: atalhos para os CRUDs, modo teste e usuários.
 * Os CRUDs de marcas e carros ficam em páginas próprias.
 */

require_once dirname(__DIR__, 2) . '/bootstrap.php';

exigirAdmin();


$pdo = conectarBanco();
$mensagem = null;
$erro = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';

    try {
        if ($acao === 'alternar_modo_teste') {
            definirModoTeste(!modoTesteAtivo());
            $mensagem = 'Modo teste atualizado.';
        } elseif ($acao === 'alternar_admin' && isset($_POST['usuario_id'])) {
            $stmt = $pdo->prepare('UPDATE usuarios SET is_admin = NOT is_admin WHERE id = ?');
            $stmt->execute([(int) $_POST['usuario_id']]);
            $mensagem = 'Permissão atualizada.';
        }
    } catch (PDOException $e) {
        $erro = 'Não foi possível salvar a alteração.';
    }
}

$totais = [
    'marcas' => (int) $pdo->query('SELECT COUNT(*) FROM marcas')->fetchColumn(),
    'carros' => (int) $pdo->query('SELECT COUNT(*) FROM carros')->fetchColumn(),
    'usuarios' => (int) $pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn(),
    'simulacoes' => (int) $pdo->query('SELECT COUNT(*) FROM historico_simulacoes')->fetchColumn(),
];
$usuarios = $pdo->query(
    'SELECT id, nome, email, is_admin, criado_em FROM usuarios ORDER BY criado_em DESC'
)->fetchAll(PDO::FETCH_ASSOC);
$modoTeste = modoTesteAtivo();

$tituloPagina = 'Admin — ETRIP';
$cssPagina = [];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require_once ETRIP_RAIZ . '/src/Views/head.php'; ?>
</head>
<body>
    <main class="app">
        <header class="cabecalho-app">
            <a href="../index.php" aria-label="Ir para o início">
                <?php echo etripLogoMini('logo-app'); ?>
            </a>
            <h1 class="titulo">Painel admin</h1>
            <p class="subtitulo">Gerencie o banco ETRIP por áreas.</p>
        </header>

        <?php etripAvisosAdmin($mensagem, $erro); ?>

        <nav class="admin-cards" aria-label="Áreas do painel">
            <a class="admin-card" href="admin_marcas.php">
                <span class="admin-card__icone"><?php echo icone('lista'); ?></span>
                <span class="admin-card__corpo">
                    <span class="admin-card__titulo">Marcas</span>
                    <span class="admin-card__detalhe">Criar, editar, logo e excluir</span>
                </span>
                <span class="admin-card__contador"><?php echo $totais['marcas']; ?></span>
                <span class="admin-card__seta"><?php echo icone('seta'); ?></span>
            </a>
            <a class="admin-card" href="admin_carros.php">
                <span class="admin-card__icone"><?php echo icone('carro'); ?></span>
                <span class="admin-card__corpo">
                    <span class="admin-card__titulo">Carros</span>
                    <span class="admin-card__detalhe">Criar, editar, vincular marca e excluir</span>
                </span>
                <span class="admin-card__contador"><?php echo $totais['carros']; ?></span>
                <span class="admin-card__seta"><?php echo icone('seta'); ?></span>
            </a>
        </nav>

        <section class="cartao">
            <h2 class="cartao__titulo">Resumo do banco</h2>
            <div class="admin-numeros">
                <div><strong><?php echo $totais['marcas']; ?></strong><span>Marcas</span></div>
                <div><strong><?php echo $totais['carros']; ?></strong><span>Carros</span></div>
                <div><strong><?php echo $totais['usuarios']; ?></strong><span>Usuários</span></div>
                <div><strong><?php echo $totais['simulacoes']; ?></strong><span>Simulações</span></div>
            </div>
        </section>

        <section class="cartao">
            <h2 class="cartao__titulo">Modo teste</h2>
            <p class="cartao__texto">
                <?php echo $modoTeste ? 'LIGADO — simulações não são salvas.' : 'DESLIGADO — simulações normais.'; ?>
            </p>
            <form method="post" action="admin.php" class="margem-topo">
                <input type="hidden" name="acao" value="alternar_modo_teste">
                <button type="submit" class="botao botao--secundario">
                    <?php echo $modoTeste ? 'Desligar modo teste' : 'Ligar modo teste'; ?>
                </button>
            </form>
        </section>

        <section class="cartao">
            <h2 class="cartao__titulo">Usuários (<?php echo count($usuarios); ?>)</h2>
            <div class="tabela-admin__rolagem margem-topo">
                <table class="tabela-admin">
                    <thead><tr><th>Nome</th><th>E-mail</th><th>Admin?</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($usuarios as $usuario): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($usuario['nome'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars($usuario['email'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo $usuario['is_admin'] ? 'Sim' : '—'; ?></td>
                                <td>
                                    <form method="post" action="admin.php">
                                        <input type="hidden" name="acao" value="alternar_admin">
                                        <input type="hidden" name="usuario_id" value="<?php echo (int) $usuario['id']; ?>">
                                        <button type="submit" class="botao-pequeno">
                                            <?php echo $usuario['is_admin'] ? 'Remover admin' : 'Tornar admin'; ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php require ETRIP_RAIZ . '/src/Views/menu.php'; ?>
    </main>

    <script src="/assets/js/tema.js"></script>
    <script src="/assets/js/menu.js"></script>
</body>
</html>
