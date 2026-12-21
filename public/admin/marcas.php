<?php
/**
 * admin_marcas.php — CRUD de marcas, com logo e vínculo aos carros.
 */

require_once dirname(__DIR__, 2) . '/bootstrap.php';

exigirAdmin();


$pdo = conectarBanco();
$mensagem = null;
$erro = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';

    try {
        if ($acao === 'adicionar_marca' || $acao === 'atualizar_marca') {
            $id = $acao === 'atualizar_marca' ? (int) ($_POST['id'] ?? 0) : 0;
            $nome = trim($_POST['nome'] ?? '');
            if ($nome === '') {
                throw new Exception('Informe o nome da marca.');
            }
            if ($acao === 'atualizar_marca' && $id <= 0) {
                throw new Exception('Marca inválida.');
            }

            $logo = trim($_POST['logo_caminho'] ?? '');
            $enviada = etripUploadLogo('logo_arquivo');
            if ($enviada !== '') {
                $logo = $enviada;
            }

            if ($acao === 'adicionar_marca') {
                $stmt = $pdo->prepare('INSERT INTO marcas (nome, logo_caminho) VALUES (?, ?)');
                $stmt->execute([$nome, $logo]);
                $mensagem = 'Marca adicionada ao banco.';
            } else {
                $stmt = $pdo->prepare('UPDATE marcas SET nome = ?, logo_caminho = ? WHERE id = ?');
                $stmt->execute([$nome, $logo, $id]);
                $mensagem = 'Marca atualizada no banco.';
            }
        } elseif ($acao === 'excluir_marca') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0) {
                throw new Exception('Marca inválida.');
            }
            $stmt = $pdo->prepare('DELETE FROM marcas WHERE id = ?');
            $stmt->execute([$id]);
            $mensagem = 'Marca excluída. Os carros vinculados ficaram sem marca.';
        }
    } catch (PDOException $e) {
        $erro = 'Não foi possível salvar. Verifique se o nome da marca já existe.';
    } catch (Exception $e) {
        $erro = $e->getMessage();
    }
}

$marcas = $pdo->query(
    'SELECT m.id, m.nome, m.logo_caminho,
            COUNT(c.id) AS total_carros,
            COUNT(DISTINCT c.modelo) AS total_modelos
     FROM marcas m
     LEFT JOIN carros c ON c.marca_id = m.id
     GROUP BY m.id, m.nome, m.logo_caminho
     ORDER BY m.nome'
)->fetchAll(PDO::FETCH_ASSOC);

$tituloPagina = 'Marcas — Admin ETRIP';
$cssPagina = [];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require_once ETRIP_RAIZ . '/src/Views/head.php'; ?>
</head>
<body>
    <main class="app app--estreito">
        <?php etripCabecalhoAdmin('Marcas', 'Cadastre a marca e envie a logo usada na escolha do carro.'); ?>

        <?php etripAvisosAdmin($mensagem, $erro); ?>

        <?php if (!$marcas): ?>
            <p class="aviso aviso--alerta">Nenhuma marca cadastrada. Crie a primeira logo abaixo.</p>
        <?php endif; ?>

        <section class="cartao">
            <h2 class="cartao__titulo">Adicionar marca</h2>
            <form method="post" action="admin_marcas.php" enctype="multipart/form-data" class="margem-topo">
                <input type="hidden" name="acao" value="adicionar_marca">

                <div class="admin-logo">
                    <img id="preview-nova-logo" class="admin-logo__imagem" alt="Prévia da logo" hidden>
                    <span id="preview-nova-inicial" class="admin-logo__inicial" aria-hidden="true">?</span>
                </div>

                <p class="campo">
                    <label class="etiqueta" for="marca-nome">Nome da marca</label>
                    <input class="entrada" type="text" name="nome" id="marca-nome" required placeholder="Ex.: BYD">
                </p>
                <p class="campo">
                    <label class="etiqueta" for="marca-logo-caminho">Caminho da logo (opcional)</label>
                    <input class="entrada" type="text" name="logo_caminho" id="marca-logo-caminho"
                           placeholder="assets/img/marcas/exemplo.png"
                           data-preview="preview-nova-logo" data-inicial="preview-nova-inicial">
                </p>
                <p class="campo">
                    <label class="etiqueta" for="marca-logo-arquivo">Ou envie a logo (PNG/JPG/WEBP, até 2 MB)</label>
                    <input class="entrada" type="file" name="logo_arquivo" id="marca-logo-arquivo"
                           accept="image/png,image/jpeg,image/webp" data-preview="preview-nova-logo"
                           data-inicial="preview-nova-inicial" data-caminho="marca-logo-caminho">
                </p>
                <button type="submit" class="botao botao--primario">Salvar marca no banco</button>
            </form>
        </section>

        <section class="cartao">
            <h2 class="cartao__titulo">Marcas cadastradas (<?php echo count($marcas); ?>)</h2>
            <p class="cartao__texto margem-topo">A logo aparece na tela "Qual é o seu carro?".</p>

            <div class="admin-lista margem-topo">
                <?php foreach ($marcas as $marca): ?>
                    <?php $logo = etripLogoUrl($marca['logo_caminho']); ?>
                    <div class="admin-linha">
                        <?php if ($logo !== ''): ?>
                            <img class="admin-linha__logo" src="<?php echo htmlspecialchars($logo, ENT_QUOTES, 'UTF-8'); ?>"
                                 alt="Logo <?php echo htmlspecialchars($marca['nome'], ENT_QUOTES, 'UTF-8'); ?>">
                        <?php else: ?>
                            <span class="linha-lista__inicial" aria-hidden="true">
                                <?php echo htmlspecialchars(mb_substr($marca['nome'], 0, 1, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        <?php endif; ?>

                        <span class="admin-linha__corpo">
                            <span class="admin-linha__titulo"><?php echo htmlspecialchars($marca['nome'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="admin-linha__detalhe">
                                <?php
                                $carrosTexto = (int) $marca['total_carros'] === 1 ? '1 carro' : $marca['total_carros'] . ' carros';
                                $modelosTexto = (int) $marca['total_modelos'] === 1 ? '1 modelo' : $marca['total_modelos'] . ' modelos';
                                echo htmlspecialchars($carrosTexto . ' · ' . $modelosTexto, ENT_QUOTES, 'UTF-8');
                                ?>
                            </span>
                        </span>

                        <button type="button" class="botao-pequeno"
                                data-marca-id="<?php echo (int) $marca['id']; ?>"
                                data-marca-nome="<?php echo htmlspecialchars($marca['nome'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-marca-logo="<?php echo htmlspecialchars($marca['logo_caminho'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-marca-preview="<?php echo htmlspecialchars($logo, ENT_QUOTES, 'UTF-8'); ?>"
                                aria-label="Editar <?php echo htmlspecialchars($marca['nome'], ENT_QUOTES, 'UTF-8'); ?>">Editar</button>

                        <button type="button" class="botao-pequeno botao-pequeno--perigo"
                                data-excluir-id="<?php echo (int) $marca['id']; ?>"
                                data-excluir-acao="admin_marcas.php"
                                data-excluir-id-campo="id"
                                aria-label="Excluir <?php echo htmlspecialchars($marca['nome'], ENT_QUOTES, 'UTF-8'); ?>">Excluir</button>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <?php require ETRIP_RAIZ . '/src/Views/menu.php'; ?>

        <section class="folha" id="marca-folha" role="dialog" aria-modal="true" aria-label="Editar marca">
            <div class="folha__alca" aria-hidden="true"></div>
            <header class="folha__cabecalho">
                <h2 class="folha__titulo">Editar marca</h2>
                <button type="button" class="folha__fechar" data-fechar aria-label="Fechar"><?php echo icone('fechar'); ?></button>
            </header>
            <div class="folha__corpo">
                <div class="admin-logo">
                    <img id="marca-editar-preview" class="admin-logo__imagem" alt="Prévia da logo" hidden>
                    <span id="marca-editar-inicial" class="admin-logo__inicial" aria-hidden="true">?</span>
                </div>

                <form method="post" action="admin_marcas.php" enctype="multipart/form-data">
                    <input type="hidden" name="acao" value="atualizar_marca">
                    <input type="hidden" name="id" id="marca-editar-id" value="">
                    <p class="campo">
                        <label class="etiqueta" for="marca-editar-nome">Nome</label>
                        <input class="entrada" type="text" name="nome" id="marca-editar-nome" required>
                    </p>
                    <p class="campo">
                        <label class="etiqueta" for="marca-editar-logo">Caminho da logo</label>
                        <input class="entrada" type="text" name="logo_caminho" id="marca-editar-logo"
                               data-preview="marca-editar-preview" data-inicial="marca-editar-inicial">
                    </p>
                    <p class="campo">
                        <label class="etiqueta" for="marca-editar-arquivo">Trocar arquivo</label>
                        <input class="entrada" type="file" name="logo_arquivo" id="marca-editar-arquivo"
                               accept="image/png,image/jpeg,image/webp" data-preview="marca-editar-preview"
                               data-inicial="marca-editar-inicial" data-caminho="marca-editar-logo">
                    </p>
                    <button type="submit" class="botao botao--primario">Salvar marca no banco</button>
                </form>
            </div>
        </section>

        <section class="folha" id="excluir-folha" role="dialog" aria-modal="true" aria-label="Excluir marca">
            <div class="folha__alca" aria-hidden="true"></div>
            <header class="folha__cabecalho">
                <h2 class="folha__titulo">Excluir marca?</h2>
                <button type="button" class="folha__fechar" data-fechar aria-label="Fechar"><?php echo icone('fechar'); ?></button>
            </header>
            <div class="folha__corpo">
                <p class="cartao__texto">A marca sai do cadastro e os carros vinculados ficam sem marca selecionada. Os dados antigos dos carros são preservados.</p>
                <form method="post" id="form-excluir" action="admin_marcas.php">
                    <input type="hidden" name="acao" value="excluir_marca">
                    <input type="hidden" name="id" id="excluir-id" value="">
                    <button type="submit" class="botao botao--primario botao--perigo">Excluir marca</button>
                </form>
                <button type="button" class="botao botao--secundario" data-fechar>Cancelar</button>
            </div>
        </section>
    </main>

    <script src="/assets/js/tema.js"></script>
    <script src="/assets/js/menu.js"></script>
    <script src="/assets/js/admin.js"></script>
</body>
</html>
