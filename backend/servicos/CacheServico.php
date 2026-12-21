<?php
/**
 * CacheServico — cache MySQL em cache_api.
 * A chave é sha256 do tipo + parâmetros normalizados (coordenadas com 3 casas).
 * Nenhuma chave de API é salva no banco.
 */

function etripCacheNormalizar($valor) {
    if (is_float($valor)) {
        return round($valor, 3);
    }
    if (is_array($valor)) {
        $normalizado = [];
        foreach ($valor as $chave => $item) {
            $normalizado[$chave] = etripCacheNormalizar($item);
        }
        ksort($normalizado);
        return $normalizado;
    }
    return $valor;
}

function etripCacheChave(string $tipo, array $parametros): string {
    $json = json_encode(
        etripCacheNormalizar($parametros),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    return hash('sha256', $tipo . '|' . (string) $json);
}

function etripCacheLer(string $tipo, array $parametros): ?array {
    // Interruptor de teste: força busca na API para validar fallback e falhas.
    if (getenv('ETRIP_SEM_CACHE') === '1') {
        return null;
    }
    try {
        $stmt = conectarBanco()->prepare(
            'SELECT resposta FROM cache_api WHERE chave_hash = ? AND expira_em > NOW() LIMIT 1'
        );
        $stmt->execute([etripCacheChave($tipo, $parametros)]);
        $json = $stmt->fetchColumn();
        if ($json === false || $json === null) {
            return null;
        }
        $dados = json_decode((string) $json, true);
        return is_array($dados) ? $dados : null;
    } catch (Throwable $e) {
        if (function_exists('etripRegistrarFalha')) {
            etripRegistrarFalha('cache_leitura', $e);
        }
        return null;
    }
}

function etripCacheGuardar(string $tipo, array $parametros, array $dados, int $ttlSegundos): void {
    if (getenv('ETRIP_SEM_CACHE') === '1') {
        return;
    }
    try {
        $json = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $stmt = conectarBanco()->prepare(
            'INSERT INTO cache_api (tipo, chave_hash, resposta, criado_em, expira_em)
             VALUES (?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? SECOND))
             ON DUPLICATE KEY UPDATE
                resposta = VALUES(resposta),
                criado_em = NOW(),
                expira_em = VALUES(expira_em)'
        );
        $stmt->execute([
            $tipo,
            etripCacheChave($tipo, $parametros),
            (string) $json,
            $ttlSegundos,
        ]);
    } catch (Throwable $e) {
        if (function_exists('etripRegistrarFalha')) {
            etripRegistrarFalha('cache_escrita', $e);
        }
    }
}
