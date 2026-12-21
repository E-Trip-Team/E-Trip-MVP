<?php
/**
 * api/geocoding.php — autocomplete, busca e reverse da ORS/Pelias.
 * Somente texto e coordenadas chegam aqui; nenhuma chave sai do servidor.
 */

require_once dirname(__DIR__, 2) . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    etripApiErro('Método não permitido.', 405);
}
if (!etripLimitePermitir('geocoding', 30)) {
    etripLimiteExcedido();
}

$modo = (string) ($_GET['modo'] ?? 'autocomplete');
if (!in_array($modo, ['autocomplete', 'search', 'reverse'], true)) {
    etripApiErro('Consulta inválida.', 400);
}

$texto = trim((string) ($_GET['q'] ?? ''));
$lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float) $_GET['lat'] : null;
$lon = isset($_GET['lon']) && is_numeric($_GET['lon']) ? (float) $_GET['lon'] : null;

if ($modo === 'reverse') {
    if ($lat === null || $lon === null || !etripRotaPontoValido($lat, $lon)) {
        etripApiErro('Informe uma localização válida.', 400);
    }
    $resposta = etripGeocodingReverse($lat, $lon);
} else {
    if (mb_strlen($texto, 'UTF-8') > 120) {
        etripApiErro('Consulta muito longa.', 400);
    }
    $resposta = $modo === 'search'
        ? etripGeocodingSearch($texto, $lat, $lon)
        : etripGeocodingAutocomplete($texto, $lat, $lon);
}

etripApiResponder($resposta);
