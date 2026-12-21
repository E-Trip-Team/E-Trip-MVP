<?php
/**
 * ApiRespostaServico — resposta JSON única para os endpoints do ETRIP.
 * Nunca devolve detalhes internos, chaves, SQL ou exceções ao navegador.
 */

function etripApiResponder($dados, int $codigo = 200): void
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function etripApiErro(string $mensagem, int $codigo = 400): void
{
    etripApiResponder(['erro' => $mensagem], $codigo);
}

/** Lê o corpo JSON de uma requisição; devolve [] quando inválido. */
function etripApiCorpoJson(): array
{
    $corpo = json_decode((string) file_get_contents('php://input'), true);
    return is_array($corpo) ? $corpo : [];
}
