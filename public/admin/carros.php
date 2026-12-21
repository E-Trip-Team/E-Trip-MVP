<?php
/**
 * admin_carros.php — CRUD de carros, sempre vinculados a uma marca.
 */

require_once dirname(__DIR__, 2) . '/bootstrap.php';

exigirAdmin();


$pdo = conectarBanco();
$mensagem = null;
$erro = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';

    try {
        if ($acao === 'adicionar_carro') {
            $marcaId = (int) ($_POST['marca_id'] ?? 0);
            $modelo = trim($_POST['modelo'] ?? '');
            $versao = trim($_POST['versao'] ?? '');
            $bateria = (float) ($_POST['bateria_kwh'] ?? 0);
            $consumo = (float) ($_POST['consumo_kwh_km'] ?? 0);
            $autonomia = (int) ($_POST['autonomia_km'] ?? 0);
            if ($marcaId <= 0 || $modelo === '' || $versao === '' || $bateria <= 0 || $consumo <= 0 || $autonomia <= 0) {
                throw new Exception('Preencha marca, modelo, versão, bateria, consumo e autonomia.');
            }

            $stmtMarca = $pdo->prepare('SELECT nome FROM marcas WHERE id = ?');
            $stmtMarca->execute([$marcaId]);
            $nomeMarca = $stmtMarca->fetchColumn();
            if (!$nomeMarca) {
                throw new Exception('Marca não encontrada. Crie a marca antes de adicionar o carro.');
            }

            $imagem = trim($_POST['caminho_imagem'] ?? '');
            $enviada = etripUploadImagemCarro('imagem_arquivo');
            if ($enviada !== '') {
                $imagem = $enviada;
            }

            $stmt = $pdo->prepare(
                'INSERT INTO carros
                    (marca_id, marca, modelo, versao, bateria_kwh, consumo_kwh_km, autonomia_km,
                     caminho_imagem, conector, potencia_max_kw, carroceria)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $marcaId,
                $nomeMarca,
                $modelo,
                $versao,
                $bateria,
                $consumo,
                $autonomia,
                $imagem,
                trim($_POST['conector'] ?? ''),
                (float) ($_POST['potencia_max_kw'] ?? 0),
                trim($_POST['carroceria'] ?? ''),
            ]);
            $mensagem = 'Carro adicionado ao banco e vinculado à marca ' . $nomeMarca . '.';
        } elseif ($acao === 'excluir_carro') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0) {
                throw new Exception('Carro inválido.');
            }
            $stmt = $pdo->prepare('DELETE FROM carros WHERE id = ?');
            $stmt->execute([$id]);
            $mensagem = 'Carro excluído do banco.';
        }
    } catch (PDOException $e) {
        $erro = 'Não foi possível salvar no banco.';
    } catch (Exception $e) {
        $erro = $e->getMessage();
    }
}

$marcas = $pdo->query('SELECT id, nome, logo_caminho FROM marcas ORDER BY nome')->fetchAll(PDO::FETCH_ASSOC);
$carros = $pdo->query(
    'SELECT c.*, m.nome AS marca_nome, m.logo_caminho AS marca_logo
     FROM carros c
     LEFT JOIN marcas m ON m.id = c.marca_id
     ORDER BY m.nome, c.modelo, c.versao'
)->fetchAll(PDO::FETCH_ASSOC);

$tituloPagina = 'Carros — Admin ETRIP';
$cssPagina = [];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require_once ETRIP_RAIZ . '/src/Views/head.php'; ?>
</head>
<body>
    <main class="app app--estreito">
        <?php etripCabecalhoAdmin('Carros', 'Cada carro é vinculado a uma marca cadastrada.'); ?>

        <?php etripAvisosAdmin($mensagem, $erro); ?>

        <?php if (!$marcas): ?>
            <p class="aviso aviso--alerta">
                Cadastre uma marca antes de adicionar carros.
                <a href="admin_marcas.php">Ir para marcas</a>.
            </p>
        <?php endif; ?>

        <section class="cartao">
            <h2 class="cartao__titulo">Adicionar carro</h2>
            <form method="post" action="admin_carros.php" enctype="multipart/form-data" class="margem-topo">
                <input type="hidden" name="acao" value="adicionar_carro">

                <div class="admin-logo">
                    <img id="preview-nova-imagem-carro" class="admin-logo__imagem" alt="Prévia da imagem do carro" hidden>
                    <span id="preview-nova-inicial-carro" class="admin-logo__inicial" aria-hidden="true">?</span>
                </div>

                <p class="campo">
                    <label class="etiqueta" for="carro-marca">Marca</label>
                    <select class="seletor" name="marca_id" id="carro-marca" required
                            onchange="this.form.marca_texto.value=this.options[this.selectedIndex].text">
                        <?php foreach ($marcas as $marca): ?>
                            <option value="<?php echo (int) $marca['id']; ?>">
                                <?php echo htmlspecialchars($marca['nome'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="marca_texto" value="<?php echo htmlspecialchars($marcas[0]['nome'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </p>
                <p class="campo"><label class="etiqueta" for="carro-modelo">Modelo</label><input class="entrada" type="text" name="modelo" id="carro-modelo" required></p>
                <p class="campo"><label class="etiqueta" for="carro-versao">Versão</label><input class="entrada" type="text" name="versao" id="carro-versao" required></p>
                <p class="campo"><label class="etiqueta" for="carro-bateria">Bateria (kWh)</label><input class="entrada" type="number" step="0.01" name="bateria_kwh" id="carro-bateria" required></p>
                <p class="campo"><label class="etiqueta" for="carro-consumo">Consumo (kWh/km)</label><input class="entrada" type="number" step="0.001" name="consumo_kwh_km" id="carro-consumo" required></p>
                <p class="campo"><label class="etiqueta" for="carro-autonomia">Autonomia (km)</label><input class="entrada" type="number" name="autonomia_km" id="carro-autonomia" required></p>
                <p class="campo"><label class="etiqueta" for="carro-conector">Conector</label><input class="entrada" type="text" name="conector" id="carro-conector" placeholder="CCS2"></p>
                <p class="campo">
                    <label class="etiqueta" for="carro-potencia">Potência máx. (kW)</label>
                    <input class="entrada" type="number" min="0" step="0.01" name="potencia_max_kw" id="carro-potencia" placeholder="Não informada">
                    <span class="campo__ajuda">Deixe em branco ou zero quando a ficha técnica não informar. O ETRIP mostrará “Potência não informada” e não inventará tempo de recarga.</span>
                </p>
                <p class="campo"><label class="etiqueta" for="carro-carroceria">Carroceria</label><input class="entrada" type="text" name="carroceria" id="carro-carroceria" placeholder="Hatch / SUV"></p>
                <p class="campo">
                    <label class="etiqueta" for="carro-imagem">Caminho da imagem (opcional)</label>
                    <input class="entrada" type="text" name="caminho_imagem" id="carro-imagem"
                           placeholder="assets/img/carrosimg/exemplo.png"
                           data-preview="preview-nova-imagem-carro" data-inicial="preview-nova-inicial-carro">
                </p>
                <p class="campo">
                    <label class="etiqueta" for="carro-imagem-arquivo">Ou envie a imagem (PNG/JPG/WEBP, até 2 MB)</label>
                    <input class="entrada" type="file" name="imagem_arquivo" id="carro-imagem-arquivo"
                           accept="image/png,image/jpeg,image/webp"
                           data-preview="preview-nova-imagem-carro" data-inicial="preview-nova-inicial-carro"
                           data-caminho="carro-imagem">
                </p>

                <button type="submit" class="botao botao--primario" <?php echo $marcas ? '' : 'disabled'; ?>>
                    Salvar carro no banco
                </button>
            </form>
        </section>

        <section class="cartao">
            <h2 class="cartao__titulo">Carros cadastrados (<?php echo count($carros); ?>)</h2>

            <div class="admin-lista margem-topo">
                <?php foreach ($carros as $carro): ?>
                    <?php
                    $imagemCarro = etripLogoUrl($carro['caminho_imagem'] ?? '');
                    $logo = $imagemCarro !== '' ? $imagemCarro : etripLogoUrl($carro['marca_logo'] ?? '');
                    ?>
                    <div class="admin-linha">
                        <?php if ($logo !== ''): ?>
                            <img class="admin-linha__logo" src="<?php echo htmlspecialchars($logo, ENT_QUOTES, 'UTF-8'); ?>"
                                 alt="Imagem de <?php echo htmlspecialchars(trim($carro['modelo'] . ' ' . $carro['versao']), ENT_QUOTES, 'UTF-8'); ?>">
                        <?php else: ?>
                            <span class="linha-lista__inicial" aria-hidden="true">
                                <?php echo htmlspecialchars(mb_substr($carro['marca_nome'] ?? '?', 0, 1, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        <?php endif; ?>

                        <span class="admin-linha__corpo">
                            <span class="admin-linha__titulo">
                                <?php echo htmlspecialchars(trim($carro['modelo'] . ' ' . $carro['versao']), ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                            <span class="admin-linha__detalhe">
                                <?php echo htmlspecialchars(
                                    ($carro['marca_nome'] ?? 'Sem marca') . ' · ' .
                                    (float) $carro['bateria_kwh'] . ' kWh · ' .
                                    ($carro['conector'] ?: 'conector a definir'),
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>
                            </span>
                        </span>

                        <a class="botao-pequeno" href="admin_editar_carro.php?id=<?php echo (int) $carro['id']; ?>"
                           aria-label="Editar <?php echo htmlspecialchars($carro['modelo'], ENT_QUOTES, 'UTF-8'); ?>">Editar</a>

                        <button type="button" class="botao-pequeno botao-pequeno--perigo"
                                data-excluir-id="<?php echo (int) $carro['id']; ?>"
                                data-excluir-acao="admin_carros.php"
                                data-excluir-id-campo="id"
                                aria-label="Excluir <?php echo htmlspecialchars($carro['modelo'], ENT_QUOTES, 'UTF-8'); ?>">Excluir</button>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <?php require ETRIP_RAIZ . '/src/Views/menu.php'; ?>

        <section class="folha" id="excluir-folha" role="dialog" aria-modal="true" aria-label="Excluir carro">
            <div class="folha__alca" aria-hidden="true"></div>
            <header class="folha__cabecalho">
                <h2 class="folha__titulo">Excluir carro?</h2>
                <button type="button" class="folha__fechar" data-fechar aria-label="Fechar"><?php echo icone('fechar'); ?></button>
            </header>
            <div class="folha__corpo">
                <p class="cartao__texto">O carro sai do cadastro. Simulações antigas mantêm o nome salvo no histórico.</p>
                <form method="post" id="form-excluir" action="admin_carros.php">
                    <input type="hidden" name="acao" value="excluir_carro">
                    <input type="hidden" name="id" id="excluir-id" value="">
                    <button type="submit" class="botao botao--primario botao--perigo">Excluir carro</button>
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
