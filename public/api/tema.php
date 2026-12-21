<?php
/**
 * api/tema.php — grava a preferência de aparência no perfil (opcional).
 */

require_once dirname(__DIR__, 2) . '/bootstrap.php';


header('Content-Type: application/json; charset=utf-8');

iniciarSessao();

if (!usuarioLogado()) {
    http_response_code(401);
    echo json_encode(['erro' => 'Entre para salvar a preferência.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$corpo = json_decode(file_get_contents('php://input'), true);
$tema = is_array($corpo) ? ($corpo['tema'] ?? '') : '';

if (!in_array($tema, ['auto', 'claro', 'escuro'], true)) {
    http_response_code(400);
    echo json_encode(['erro' => 'Tema inválido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$stmt = conectarBanco()->prepare('UPDATE usuarios SET tema = ? WHERE id = ?');
$stmt->execute([$tema, idUsuarioLogado()]);
$_SESSION['tema'] = $tema;

echo json_encode(['ok' => true, 'tema' => $tema], JSON_UNESCAPED_UNICODE);
