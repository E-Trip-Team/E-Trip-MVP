<?php
/**
 * FallbackLocalServico — dados locais usados SOMENTE quando uma API falha.
 * Nunca inventa distância: rotas usam a tabela fixa antiga e postos usam
 * coordenadas aproximadas do centro da cidade, sempre sinalizadas ao usuário.
 */

function etripTextoNormalizado(string $texto): string {
    $texto = mb_strtolower(trim($texto), 'UTF-8');
    $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto);
    if ($ascii === false) {
        $ascii = $texto;
    }
    return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower($ascii)));
}

/** Coordenadas aproximadas das 7 cidades-base (mesmas da migração v2). */
function etripCidadesLocais(): array {
    return [
        'pinheiros'  => ['nome' => 'Pinheiros',  'lat' => -18.3869, 'lon' => -40.5106],
        'sao mateus' => ['nome' => 'São Mateus', 'lat' => -18.7176, 'lon' => -39.8575],
        'linhares'   => ['nome' => 'Linhares',   'lat' => -19.3919, 'lon' => -40.0722],
        'ibiracu'    => ['nome' => 'Ibiraçu',    'lat' => -19.8339, 'lon' => -40.6078],
        'serra'      => ['nome' => 'Serra',      'lat' => -20.1219, 'lon' => -40.3072],
        'vitoria'    => ['nome' => 'Vitória',    'lat' => -20.3155, 'lon' => -40.3128],
        'vila velha' => ['nome' => 'Vila Velha', 'lat' => -20.3297, 'lon' => -40.2925],
    ];
}

function etripCidadeLocalPorTexto(string $texto): ?array {
    $busca = etripTextoNormalizado($texto);
    if ($busca === '') {
        return null;
    }
    foreach (etripCidadesLocais() as $chave => $cidade) {
        if ($busca === $chave || strpos($busca, $chave) !== false || strpos($chave, $busca) !== false) {
            return $cidade;
        }
    }
    return null;
}

function etripCidadeLocalPorCoordenada(float $lat, float $lon, float $toleranciaKm = 15.0): ?string {
    $melhorNome = null;
    $menorDistancia = PHP_FLOAT_MAX;
    foreach (etripCidadesLocais() as $cidade) {
        $distancia = etripDistanciaKm($lat, $lon, (float) $cidade['lat'], (float) $cidade['lon']);
        if ($distancia < $menorDistancia) {
            $menorDistancia = $distancia;
            $melhorNome = (string) $cidade['nome'];
        }
    }
    // Cidades próximas não podem competir: escolhe a mais próxima, não a primeira da lista.
    return $menorDistancia <= $toleranciaKm ? $melhorNome : null;
}

/** Distância fixa antiga entre duas cidades conhecidas. */
function etripDistanciaLocal(string $origem, string $destino): ?array {
    $tabela = $GLOBALS['distancias'] ?? [];
    if (!function_exists('buscarDistancia') || !$tabela) {
        return null;
    }
    return buscarDistancia($origem, $destino, $tabela);
}

/** Postos locais: coordenadas aproximadas por cidade, com aviso obrigatório. */
function etripPostosFallback(float $lat, float $lon, float $raioKm): array {
    $postos = [];
    try {
        $linhas = conectarBanco()->query(
            'SELECT id, nome, cidade, endereco, tipo_conector, potencia_kw FROM postos_recarga'
        )->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        if (function_exists('etripRegistrarFalha')) {
            etripRegistrarFalha('postos_local', $e);
        }
        return [];
    }

    foreach ($linhas as $linha) {
        $cidade = etripCidadeLocalPorTexto((string) ($linha['cidade'] ?? ''));
        if (!$cidade) {
            continue;
        }
        $distancia = etripDistanciaKm($lat, $lon, (float) $cidade['lat'], (float) $cidade['lon']);
        if ($distancia > $raioKm) {
            continue;
        }
        $conectores = [];
        if ((string) ($linha['tipo_conector'] ?? '') !== '') {
            $conectores[] = [
                'tipo' => (string) $linha['tipo_conector'],
                'potencia_kw' => (float) ($linha['potencia_kw'] ?? 0),
            ];
        }
        $postos[] = etripPostoNormalizado(
            (int) $linha['id'],
            (string) ($linha['nome'] ?? 'Carregador'),
            (string) ($linha['endereco'] ?? ''),
            (string) ($cidade['nome'] ?? ''),
            '',
            (float) $cidade['lat'],
            (float) $cidade['lon'],
            $lat,
            $lon,
            'desconhecido',
            null,
            $conectores
        );
    }

    usort($postos, fn($a, $b) => $a['distancia_km'] <=> $b['distancia_km']);
    return $postos;
}
