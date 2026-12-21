<?php
/**
 * admin_editar_carro.php — edição responsiva de carro, com os campos da Etapa A.
 */

require_once dirname(__DIR__, 2) . '/bootstrap.php';

exigirAdmin();


$pdo = conectarBanco();
$erro = null;
$mensagem = null;

$id = isset($_GET['id']) ? (int) $_GET['id'] : (isset($_POST['id']) ? (int) $_POST['id'] : 0);

if (!$id) {
    header('Location: admin.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $marcaId = (int) ($_POST['marca_id'] ?? 0);
        $marca = trim($_POST['marca'] ?? '');
        $modelo = trim($_POST['modelo'] ?? '');
        $versao = trim($_POST['versao'] ?? '');
        $bateria = (float) ($_POST['bateria_kwh'] ?? 0);
        $consumo = (float) ($_POST['consumo_kwh_km'] ?? 0);
        $autonomia = (int) ($_POST['autonomia_km'] ?? 0);
        $conector = trim($_POST['conector'] ?? '');
        $potencia = (float) ($_POST['potencia_max_kw'] ?? 0);
        $carroceria = trim($_POST['carroceria'] ?? '');

        if ($marcaId <= 0 || $marca === '' || $modelo === '' || $versao === '' || $bateria <= 0 || $consumo <= 0 || $autonomia <= 0) {
            throw new Exception('Preencha marca, modelo, versão, bateria, consumo e autonomia corretamente.');
        }

        $imagem = trim($_POST['caminho_imagem'] ?? '');
        $enviada = etripUploadImagemCarro('imagem_arquivo');
        if ($enviada !== '') {
            $imagem = $enviada;
        }

        $stmt = $pdo->prepare(
            'UPDATE carros SET marca_id = ?, marca = ?, modelo = ?, versao = ?, bateria_kwh = ?,
             consumo_kwh_km = ?, autonomia_km = ?, caminho_imagem = ?, conector = ?,
             potencia_max_kw = ?, carroceria = ? WHERE id = ?'
        );
        $stmt->execute([
            $marcaId, $marca, $modelo, $versao, $bateria, $consumo, $autonomia,
            $imagem, $conector, $potencia, $carroceria, $id,
        ]);

        $mensagem = 'Carro atualizado com sucesso.';
    } catch (Exception $e) {
        $erro = $e->getMessage();
    }
}

$stmt = $pdo->prepare(
    'SELECT c.*, m.logo_caminho AS marca_logo
     FROM carros c
     LEFT JOIN marcas m ON m.id = c.marca_id
     WHERE c.id = ?'
);
$stmt->execute([$id]);
$carro = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$carro) {
    header('Location: admin.php');
    exit;
}

$marcas = $pdo->query('SELECT id, nome FROM marcas ORDER BY nome')->fetchAll(PDO::FETCH_ASSOC);
$imagemAtual = etripLogoUrl($carro['caminho_imagem'] ?? '');

$tituloPagina = 'Editar carro — ETRIP';
$cssPagina = [];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require_once ETRIP_RAIZ . '/src/Views/head.php'; ?>
</head>
<body>
    <main class="app app--estreito">
        <header class="modelos-topo">
            <a class="modelos-voltar" href="admin_carros.php" aria-label="Voltar para carros do admin">
                <?php echo icone('voltar'); ?>
            </a>
            <div class="modelos-titulos">
                <span class="olho-pequeno">Admin</span>
                <h1 class="titulo">Editar carro</h1>
                <p class="modelos-dica">
                    <?php echo htmlspecialchars(trim($carro['marca'] . ' ' . $carro['modelo'] . ' ' . $carro['versao']), ENT_QUOTES, 'UTF-8'); ?>
                </p>
            </div>
        </header>

        <?php if ($mensagem): ?>
            <p class="aviso aviso--sucesso"><?php echo htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>
        <?php if ($erro): ?>
            <p class="aviso aviso--erro" role="alert"><?php echo htmlspecialchars($erro, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>

        <section class="cartao">
            <form method="post" action="admin_editar_carro.php?id=<?php echo $id; ?>" enctype="multipart/form-data">
                <input type="hidden" name="id" value="<?php echo $id; ?>">

                <div class="admin-logo">
                    <img id="carro-editar-preview" class="admin-logo__imagem" alt="Prévia da imagem do carro"
                         <?php echo $imagemAtual !== ''
                             ? 'src="' . htmlspecialchars($imagemAtual, ENT_QUOTES, 'UTF-8') . '"'
                             : 'hidden'; ?>>
                    <span id="carro-editar-inicial" class="admin-logo__inicial" aria-hidden="true"
                          <?php echo $imagemAtual !== '' ? 'hidden' : ''; ?>>?</span>
                </div>

                <p class="campo">
                    <label class="etiqueta" for="marca_id">Marca</label>
                    <select class="seletor" name="marca_id" id="marca_id" required
                            onchange="this.form.marca.value=this.options[this.selectedIndex].text">
                        <?php foreach ($marcas as $marca): ?>
                            <option value="<?php echo (int) $marca['id']; ?>"
                                <?php echo (int) $marca['id'] === (int) $carro['marca_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($marca['nome'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="marca" value="<?php echo htmlspecialchars($carro['marca'], ENT_QUOTES, 'UTF-8'); ?>">
                    <?php $logoMarca = etripLogoUrl($carro['marca_logo'] ?? ''); ?>
                    <?php if ($logoMarca !== ''): ?>
                        <span class="margem-topo">
                            <img class="admin-linha__logo" src="<?php echo htmlspecialchars($logoMarca, ENT_QUOTES, 'UTF-8'); ?>"
                                 alt="Logo <?php echo htmlspecialchars($carro['marca'], ENT_QUOTES, 'UTF-8'); ?>">
                        </span>
                    <?php endif; ?>
                </p>
                <p class="campo">
                    <label class="etiqueta" for="modelo">Modelo</label>
                    <input class="entrada" type="text" name="modelo" id="modelo" required value="<?php echo htmlspecialchars($carro['modelo'], ENT_QUOTES, 'UTF-8'); ?>">
                </p>
                <p class="campo">
                    <label class="etiqueta" for="versao">Versão</label>
                    <input class="entrada" type="text" name="versao" id="versao" required value="<?php echo htmlspecialchars($carro['versao'], ENT_QUOTES, 'UTF-8'); ?>">
                </p>
                <p class="campo">
                    <label class="etiqueta" for="bateria_kwh">Bateria (kWh)</label>
                    <input class="entrada" type="number" step="0.01" name="bateria_kwh" id="bateria_kwh" required value="<?php echo htmlspecialchars($carro['bateria_kwh'], ENT_QUOTES, 'UTF-8'); ?>">
                </p>
                <p class="campo">
                    <label class="etiqueta" for="consumo_kwh_km">Consumo (kWh/km)</label>
                    <input class="entrada" type="number" step="0.001" name="consumo_kwh_km" id="consumo_kwh_km" required value="<?php echo htmlspecialchars($carro['consumo_kwh_km'], ENT_QUOTES, 'UTF-8'); ?>">
                </p>
                <p class="campo">
                    <label class="etiqueta" for="autonomia_km">Autonomia (km)</label>
                    <input class="entrada" type="number" name="autonomia_km" id="autonomia_km" required value="<?php echo htmlspecialchars($carro['autonomia_km'], ENT_QUOTES, 'UTF-8'); ?>">
                </p>
                <p class="campo">
                    <label class="etiqueta" for="conector">Conector</label>
                    <input class="entrada" type="text" name="conector" id="conector" placeholder="CCS2" value="<?php echo htmlspecialchars($carro['conector'], ENT_QUOTES, 'UTF-8'); ?>">
                </p>
                <p class="campo">
                    <label class="etiqueta" for="potencia_max_kw">Potência máx. (kW)</label>
                    <input class="entrada" type="number" min="0" step="0.01" name="potencia_max_kw" id="potencia_max_kw"
                           placeholder="Não informada"
                           value="<?php echo (float) $carro['potencia_max_kw'] > 0 ? htmlspecialchars($carro['potencia_max_kw'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    <span class="campo__ajuda">Deixe em branco ou zero quando a ficha técnica não informar. O ETRIP mostrará “Potência não informada” e não inventará tempo de recarga.</span>
                </p>
                <p class="campo">
                    <label class="etiqueta" for="carroceria">Carroceria</label>
                    <input class="entrada" type="text" name="carroceria" id="carroceria" placeholder="Hatch / SUV" value="<?php echo htmlspecialchars($carro['carroceria'], ENT_QUOTES, 'UTF-8'); ?>">
                </p>
                <p class="campo">
                    <label class="etiqueta" for="caminho_imagem">Caminho da imagem (opcional)</label>
                    <input class="entrada" type="text" name="caminho_imagem" id="caminho_imagem"
                           value="<?php echo htmlspecialchars($carro['caminho_imagem'], ENT_QUOTES, 'UTF-8'); ?>"
                           data-preview="carro-editar-preview" data-inicial="carro-editar-inicial">
                </p>
                <p class="campo">
                    <label class="etiqueta" for="imagem_arquivo">Ou envie a imagem (PNG/JPG/WEBP, até 2 MB)</label>
                    <input class="entrada" type="file" name="imagem_arquivo" id="imagem_arquivo"
                           accept="image/png,image/jpeg,image/webp"
                           data-preview="carro-editar-preview" data-inicial="carro-editar-inicial"
                           data-caminho="caminho_imagem">
                </p>

                <div class="login-acoes">
                    <button type="submit" class="botao botao--primario botao--grande">Salvar alterações</button>
                    <a class="botao botao--secundario botao--grande" href="admin_carros.php">Cancelar</a>
                </div>
            </form>
        </section>

        <?php require ETRIP_RAIZ . '/src/Views/menu.php'; ?>
    </main>

    <script src="/assets/js/tema.js"></script>
    <script src="/assets/js/menu.js"></script>
    <script src="/assets/js/admin.js"></script>
</body>
</html>
