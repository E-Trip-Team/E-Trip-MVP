<?php
/**
 * router.php — servidor embutido (php -S).
 * Mantém as URLs antigas na raiz e entrega as páginas de public/.
 * Pastas internas e bootstrap não são acessíveis por HTTP.
 */

require_once __DIR__ . '/src/auth.php';

$caminho = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
if ($caminho === '') {
    $caminho = '/';
}

function etrip404Html()
{
    http_response_code(404);
    require __DIR__ . '/public/404.php';
}

function etrip404Json()
{
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(
        ['erro' => 'Endpoint de API não encontrado.'],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
}

$rotas = [
    '/login.php'              => '/public/login.php',
    '/cadastro.php'           => '/public/cadastro.php',
    '/logout.php'             => '/public/logout.php',
    '/marcas.php'             => '/public/marcas.php',
    '/modelos.php'            => '/public/modelos.php',
    '/historico.php'          => '/public/historico.php',
    '/postos.php'             => '/public/postos.php',
    '/404.php'                => '/public/404.php',
    '/Resultado.php'          => '/Resultado.php',
    '/admin.php'              => '/public/admin/index.php',
    '/admin_marcas.php'       => '/public/admin/marcas.php',
    '/admin_carros.php'       => '/public/admin/carros.php',
    '/admin_editar_carro.php' => '/public/admin/carro-editar.php',
    '/suporte.php'            => '/public/ajuda/suporte.php',
    '/termos.php'             => '/public/ajuda/termos.php',
    '/privacidade.php'        => '/public/ajuda/privacidade.php',
    '/api/calcular.php'       => '/public/api/calcular.php',
    '/api/geocoding.php'      => '/public/api/geocoding.php',
    '/api/postos.php'         => '/public/api/postos.php',
    '/api/tema.php'           => '/public/api/tema.php',
];

/* Raiz e /index.php: decisão única, sem Location (evita laço http 302). */
if ($caminho === '/' || $caminho === '/index.php') {
    require __DIR__ . '/public/' . paginaInicial();
    return true;
}

/* API sempre responde JSON, inclusive 404; nunca cai no HTML de 404.php. */
if (strpos($caminho, '/api/') === 0) {
    if (isset($rotas[$caminho])) {
        require __DIR__ . $rotas[$caminho];
        return true;
    }
    etrip404Json();
    return true;
}

if (isset($rotas[$caminho])) {
    require __DIR__ . $rotas[$caminho];
    return true;
}

/* assets/, css, js e imagens: arquivo existente é servido direto. */
if (strpos($caminho, '/assets/') === 0) {
    $raiz = realpath(__DIR__);
    $arquivo = realpath(__DIR__ . $caminho);
    if (
        $arquivo !== false &&
        $raiz !== false &&
        str_starts_with($arquivo, $raiz . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR) &&
        is_file($arquivo)
    ) {
        return false;
    }
    etrip404Html();
    return true;
}

$partes = explode('/', trim($caminho, '/'));
$primeira = $partes[0] ?? '';
$pastasBloqueadas = ['src', 'SQL', 'App', 'config', 'public', 'backend'];

if (
    in_array($primeira, $pastasBloqueadas, true) ||
    in_array($caminho, ['/bootstrap.php', '/router.php'], true)
) {
    etrip404Html();
    return true;
}

/* Qualquer outro arquivo físico existente fora das pastas internas. */
$raiz = realpath(__DIR__);
$arquivo = realpath(__DIR__ . $caminho);
if (
    $arquivo !== false &&
    $raiz !== false &&
    str_starts_with($arquivo, $raiz . DIRECTORY_SEPARATOR) &&
    is_file($arquivo)
) {
    return false;
}

etrip404Html();
return true;
