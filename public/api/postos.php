<?php
/**
 * api/postos.php — carregadores próximos (Open Charge Map com fallback local).
 */

require_once dirname(__DIR__, 2) . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    etripApiErro('Método não permitido.', 405);
}
if (!etripLimitePermitir('postos', 20)) {
    etripLimiteExcedido();
}

$lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float) $_GET['lat'] : null;
$lon = isset($_GET['lon']) && is_numeric($_GET['lon']) ? (float) $_GET['lon'] : null;
$raio = isset($_GET['raio']) && is_numeric($_GET['raio']) ? (float) $_GET['raio'] : 25.0;
$max = isset($_GET['max']) && is_numeric($_GET['max']) ? (int) $_GET['max'] : 50;

if ($lat === null || $lon === null || !etripRotaPontoValido($lat, $lon)) {
    etripApiErro('Informe uma localização válida.', 400);
}
if ($raio < 1 || $raio > 100 || $max < 1 || $max > 100) {
    etripApiErro('Parâmetros de busca inválidos.', 400);
}

etripApiResponder(etripPostosListar($lat, $lon, $raio, $max));
