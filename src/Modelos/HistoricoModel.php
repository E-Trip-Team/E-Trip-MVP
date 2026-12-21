<?php
/**
 * HistoricoModel.php — persistência das simulações da nova interface.
 */

require_once __DIR__ . '/../Infra/Query.php';

const ETRIP_LIMITE_HISTORICO_FREE = 10;

function etripSalvarHistorico($registro, $usuarioEhPremium = false)
{
    $pdo = conectarBanco();
    $usuarioId = (int) ($registro['usuario_id'] ?? 0);
    $proprioTransacao = !$pdo->inTransaction();

    try {
        if ($proprioTransacao) {
            $pdo->beginTransaction();
        }

        $stmt = $pdo->prepare(
            'INSERT INTO historico_simulacoes
                (usuario_id, carro, imagem, origem, destino, distancia_km, duracao_min, fonte, situacao,
                 carro_id, percentual_saida, percentual_chegada,
                 origem_lat, origem_lon, destino_lat, destino_lon)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $usuarioId,
            $registro['carro'],
            $registro['imagem'],
            $registro['origem'],
            $registro['destino'],
            $registro['distancia_km'],
            $registro['duracao_min'] ?? null,
            in_array($registro['fonte'] ?? 'local', ['api', 'cache', 'local'], true) ? $registro['fonte'] : 'local',
            $registro['situacao'],
            $registro['carro_id'],
            $registro['percentual_saida'],
            $registro['percentual_chegada'],
            $registro['origem_lat'] ?? null,
            $registro['origem_lon'] ?? null,
            $registro['destino_lat'] ?? null,
            $registro['destino_lon'] ?? null,
        ]);

        // Free: mantém apenas as 10 mais recentes. O excesso é apagado no
        // momento do salvamento (na mesma transação). Usuários Plus não têm limite.
        if (!$usuarioEhPremium && $usuarioId > 0) {
            $limite = ETRIP_LIMITE_HISTORICO_FREE;
            $stmt = $pdo->prepare(
                'DELETE FROM historico_simulacoes
                 WHERE usuario_id = ?
                   AND id NOT IN (
                       SELECT id FROM (
                           SELECT id FROM historico_simulacoes
                           WHERE usuario_id = ?
                           ORDER BY data_hora DESC, id DESC
                           LIMIT ' . $limite . '
                       ) recentes
                   )'
            );
            $stmt->execute([$usuarioId, $usuarioId]);
        }

        if ($proprioTransacao) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($proprioTransacao && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function etripContarHistorico($usuarioId)
{
    $pdo = conectarBanco();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM historico_simulacoes WHERE usuario_id = ?');
    $stmt->execute([(int) $usuarioId]);
    return (int) $stmt->fetchColumn();
}

function etripListarHistorico($usuarioId, $limite = 20, $premium = false)
{
    $pdo = conectarBanco();
    $maximo = $premium ? max(1, min(500, (int) $limite)) : ETRIP_LIMITE_HISTORICO_FREE;
    $stmt = $pdo->prepare(
        'SELECT * FROM historico_simulacoes
         WHERE usuario_id = ?
         ORDER BY data_hora DESC, id DESC
         LIMIT ' . $maximo
    );
    $stmt->execute([(int) $usuarioId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function etripBuscarHistorico($id, $usuarioId)
{
    $pdo = conectarBanco();
    $stmt = $pdo->prepare(
        'SELECT * FROM historico_simulacoes WHERE id = ? AND usuario_id = ?'
    );
    $stmt->execute([(int) $id, (int) $usuarioId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function etripExcluirHistorico($id, $usuarioId)
{
    $pdo = conectarBanco();
    $stmt = $pdo->prepare(
        'DELETE FROM historico_simulacoes WHERE id = ? AND usuario_id = ?'
    );
    $stmt->execute([(int) $id, (int) $usuarioId]);
    return $stmt->rowCount() > 0;
}
