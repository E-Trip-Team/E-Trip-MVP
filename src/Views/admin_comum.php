<?php
/**
 * admin_comum.php — utilitários usados pelas páginas do painel administrativo.
 * Nenhuma credencial fica aqui: a conexão continua em App/data/Query.php.
 */

/**
 * Normaliza o caminho gravado no banco para uso em HTML.
 */
function etripLogoUrl($caminho)
{
    $caminho = trim((string) $caminho);
    if ($caminho === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $caminho) || str_starts_with($caminho, '/')) {
        return $caminho;
    }
    return '/' . ltrim($caminho, '/');
}

/**
 * Recebe um arquivo de logo, valida o tipo e salva em assets/img/marcas/.
 * Retorna o caminho relativo gravado no banco, ou '' quando não há arquivo.
 */
function etripUploadLogo($campo)
{
    if (!isset($_FILES[$campo]) || !is_array($_FILES[$campo])) {
        return '';
    }
    $arquivo = $_FILES[$campo];
    if (($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    if (($arquivo['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || ($arquivo['size'] ?? 0) > 2 * 1024 * 1024) {
        throw new Exception('Logo inválida ou maior que 2 MB.');
    }
    if (!is_uploaded_file($arquivo['tmp_name'])) {
        throw new Exception('Upload inválido.');
    }

    $detectado = new finfo(FILEINFO_MIME_TYPE);
    $mime = $detectado->file($arquivo['tmp_name']);
    $extensoes = [
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];
    if (!isset($extensoes[$mime])) {
        throw new Exception('Use uma logo PNG, JPG ou WEBP.');
    }

    $destino = dirname(__DIR__, 2) . '/assets/img/marcas';
    if (!is_dir($destino) && !mkdir($destino, 0755, true)) {
        throw new Exception('Não foi possível criar a pasta de logos.');
    }

    $nome = 'marca-' . bin2hex(random_bytes(8)) . '.' . $extensoes[$mime];
    if (!move_uploaded_file($arquivo['tmp_name'], $destino . '/' . $nome)) {
        throw new Exception('Não foi possível salvar a logo.');
    }

    return 'assets/img/marcas/' . $nome;
}

/**
 * Recebe um arquivo de imagem do carro, valida o tipo e salva em
 * assets/img/carrosimg/. Mesmas regras da logo de marca: PNG/JPG/WEBP, até 2 MB.
 * Retorna o caminho relativo gravado no banco, ou '' quando não há arquivo.
 */
function etripUploadImagemCarro($campo)
{
    if (!isset($_FILES[$campo]) || !is_array($_FILES[$campo])) {
        return '';
    }
    $arquivo = $_FILES[$campo];
    if (($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    if (($arquivo['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || ($arquivo['size'] ?? 0) > 2 * 1024 * 1024) {
        throw new Exception('Imagem do carro inválida ou maior que 2 MB.');
    }
    if (!is_uploaded_file($arquivo['tmp_name'])) {
        throw new Exception('Upload inválido.');
    }

    $detectado = new finfo(FILEINFO_MIME_TYPE);
    $mime = $detectado->file($arquivo['tmp_name']);
    $extensoes = [
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];
    if (!isset($extensoes[$mime])) {
        throw new Exception('Use uma imagem PNG, JPG ou WEBP.');
    }

    $destino = dirname(__DIR__, 2) . '/assets/img/carrosimg';
    if (!is_dir($destino) && !mkdir($destino, 0755, true)) {
        throw new Exception('Não foi possível criar a pasta de imagens dos carros.');
    }

    $nome = 'carro-' . bin2hex(random_bytes(8)) . '.' . $extensoes[$mime];
    if (!move_uploaded_file($arquivo['tmp_name'], $destino . '/' . $nome)) {
        throw new Exception('Não foi possível salvar a imagem do carro.');
    }

    return 'assets/img/carrosimg/' . $nome;
}

/**
 * Imprime os avisos de sucesso/erro das ações do painel.
 */
function etripAvisosAdmin($mensagem, $erro)
{
    if ($mensagem): ?>
        <p class="aviso aviso--sucesso"><?php echo htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>
    <?php if ($erro): ?>
        <p class="aviso aviso--erro" role="alert"><?php echo htmlspecialchars($erro, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif;
}

/**
 * Cabeçalho padrão das páginas internas do admin, com link de voltar.
 */
function etripCabecalhoAdmin($titulo, $subtitulo, $voltar = 'admin.php')
{
    ?>
    <header class="modelos-topo">
        <a class="modelos-voltar" href="<?php echo htmlspecialchars($voltar, ENT_QUOTES, 'UTF-8'); ?>" aria-label="Voltar ao painel admin">
            <?php echo icone('voltar'); ?>
        </a>
        <div class="modelos-titulos">
            <span class="olho-pequeno">Admin</span>
            <h1 class="titulo"><?php echo htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8'); ?></h1>
            <p class="modelos-dica"><?php echo htmlspecialchars($subtitulo, ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
    </header>
    <?php
}
