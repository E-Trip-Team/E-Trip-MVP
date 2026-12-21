<?php
/**
 * LimiteServico — limita requisições por endpoint numa janela de 1 minuto.
 * O identificador é sha256(sessão + IP); nenhum IP fica em claro no banco.
 * Falha do banco nunca derruba a API: nesse caso a requisição segue (fail-open).
 */

const ETRIP_LIMITE_PADRAO = 20;
const ETRIP_LIMITE_JANELA_SEGUNDOS = 60;

function etripLimiteIdentificador(): string
{
    iniciarSessao();
    $sessao = session_id() !== '' ? session_id() : 'sem-sessao';
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return hash('sha256', $sessao . '|' . $ip);
}

function etripLimitePermitir(string $endpoint, int $limite = ETRIP_LIMITE_PADRAO): bool
{
    $endpoint = preg_replace('/[^a-z0-9_-]/i', '', $endpoint);
    if ($endpoint === '' || $limite < 1) {
        return true;
    }

    try {
        $pdo = conectarBanco();
        $janela = gmdate('Y-m-d H:i:00');
        $id = etripLimiteIdentificador();

        $stmt = $pdo->prepare(
            'INSERT INTO limite_requisicoes (identificador, endpoint, janela_inicio, contagem)
             VALUES (?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE contagem = contagem + 1'
        );
        $stmt->execute([$id, $endpoint, $janela]);

        $stmt = $pdo->prepare(
            'SELECT contagem FROM limite_requisicoes
             WHERE identificador = ? AND endpoint = ? AND janela_inicio = ? LIMIT 1'
        );
        $stmt->execute([$id, $endpoint, $janela]);
        return (int) $stmt->fetchColumn() <= $limite;
    } catch (Throwable $e) {
        if (function_exists('etripRegistrarFalha')) {
            etripRegistrarFalha('limite', $e);
        }
        return true;
    }
}

function etripLimiteExcedido(): void
{
    etripApiErro('Muitas requisições em pouco tempo. Aguarde um momento e tente de novo.', 429);
}
