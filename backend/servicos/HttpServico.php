<?php
/**
 * HttpServico — único ponto de saída HTTP para APIs externas.
 * Nenhuma chave é gravada em log,resposta ou HTML.
 */

/**
 * Lê uma chave de config/chaves.php sem jamais devolvê-la ao navegador.
 * Retorna null se o arquivo não existir (nesse caso os serviços usam fallback).
 */
function etripChaveApi(string $constante): ?string {
    // Interruptor de teste: simula API sem chave para validar o fallback.
    if (getenv('ETRIP_SEM_CHAVES') === '1') {
        return null;
    }
    static $carregado = false;
    if (!$carregado) {
        $arquivo = dirname(__DIR__, 2) . '/config/chaves.php';
        if (is_file($arquivo)) {
            require_once $arquivo;
        }
        $carregado = true;
    }
    if (!defined($constante)) {
        return null;
    }
    $valor = (string) constant($constante);
    return $valor !== '' ? $valor : null;
}

/**
 * Registra falha de forma segura: sem chaves, sem URL completa e sem corpo de resposta.
 */
function etripRegistrarFalha(string $servico, $motivo): void {
    $texto = $motivo instanceof Throwable ? $motivo->getMessage() : (string) $motivo;

    foreach (['ORS_KEY', 'OCM_KEY', 'TILES_KEY'] as $constante) {
        if (defined($constante)) {
            $texto = str_replace((string) constant($constante), '[REDIGIDO]', $texto);
        }
    }
    $texto = preg_replace('~https?://\S+~i', '[url]', $texto);
    error_log('ETRIP/' . $servico . ': ' . mb_substr((string) $texto, 0, 200));
}

/**
 * GET JSON com timeout de 4s. Retorna null em qualquer falha (silencioso para o usuário).
 */
function etripHttpGetJson(string $url, array $headers = []): ?array {
    if (!function_exists('curl_init')) {
        etripRegistrarFalha('http', 'cURL indisponível');
        return null;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_USERAGENT => 'ETRIP-SGX',
        CURLOPT_FOLLOWLOCATION => false,
    ]);

    $corpo = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erro = curl_error($ch);
    curl_close($ch);

    if ($erro !== '') {
        etripRegistrarFalha('http', $erro);
        return null;
    }
    if ($status < 200 || $status >= 300) {
        etripRegistrarFalha('http', 'HTTP ' . $status . ' em ' . (string) parse_url($url, PHP_URL_PATH));
        return null;
    }

    $dados = json_decode((string) $corpo, true);
    if (!is_array($dados)) {
        etripRegistrarFalha('http', 'resposta inválida');
        return null;
    }
    return $dados;
}

/**
 * POST JSON com timeout de 4s (usado pela rota com paradas intermediárias).
 * Nenhuma chave é registrada em log; falhas viram null para o chamador.
 */
function etripHttpPostJson(string $url, array $headers, array $payload): ?array {
    if (!function_exists('curl_init')) {
        etripRegistrarFalha('http', 'cURL indisponível');
        return null;
    }

    $corpoJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($corpoJson === false) {
        etripRegistrarFalha('http', 'payload inválido');
        return null;
    }
    $headers[] = 'Content-Type: application/json';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $corpoJson,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_USERAGENT => 'ETRIP-SGX',
        CURLOPT_FOLLOWLOCATION => false,
    ]);

    $corpo = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erro = curl_error($ch);
    curl_close($ch);

    if ($erro !== '') {
        etripRegistrarFalha('http', $erro);
        return null;
    }
    if ($status < 200 || $status >= 300) {
        etripRegistrarFalha('http', 'HTTP ' . $status . ' em ' . (string) parse_url($url, PHP_URL_PATH));
        return null;
    }

    $dados = json_decode((string) $corpo, true);
    if (!is_array($dados)) {
        etripRegistrarFalha('http', 'resposta inválida');
        return null;
    }
    return $dados;
}
