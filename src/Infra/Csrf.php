<?php
/**
 * Csrf.php — token por sessão para os formulários do ETRIP.
 *
 * Uso: etripCsrfCampo() dentro do <form> e etripCsrfValidar($_POST['csrf_token'])
 * no processamento em POST. O token nunca é gravado em log nem devolvido em JSON.
 */

/** Cria (uma vez) e devolve o token da sessão atual. */
function etripCsrfToken()
{
    iniciarSessao();
    if (empty($_SESSION['etrip_csrf_token']) || !is_string($_SESSION['etrip_csrf_token'])) {
        $_SESSION['etrip_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['etrip_csrf_token'];
}

/** Campo hidden pronto para ser impresso no formulário. */
function etripCsrfCampo()
{
    return '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars(etripCsrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

/** Comparação em tempo constante; qualquer valor inválido reprova o POST. */
function etripCsrfValidar($token)
{
    iniciarSessao();
    $esperado = $_SESSION['etrip_csrf_token'] ?? '';
    if (!is_string($esperado) || $esperado === '' || !is_string($token)) {
        return false;
    }
    return hash_equals($esperado, $token);
}
