<?php
/**
 * CompatibilidadeServico — regras compartilhadas de conector, status e potência.
 * Nenhuma chave de API é lida ou registrada aqui.
 */

require_once __DIR__ . '/FallbackLocalServico.php';

/** Potência 0 de ficha técnica/carregador = informação ausente, nunca "0 kW". */
function etripPotenciaTexto($potencia): string
{
    if ($potencia === null || (float) $potencia <= 0) {
        return 'Potência não informada';
    }
    return rtrim(rtrim(number_format((float) $potencia, 1, ',', '.'), '0'), ',') . ' kW';
}

/** Nomes da OCM que atendem cada conector cadastrado no carro. */
function etripConectoresAceitos($conectorCarro): ?array
{
    $valor = etripTextoNormalizado((string) $conectorCarro);
    if ($valor === '' || $valor === '0' || strpos($valor, 'nao informado') !== false) {
        return null; // conector desconhecido: não descarta nenhum carregador
    }
    if (strpos($valor, 'ccs2') !== false || strpos($valor, 'ccs 2') !== false) {
        return ['CCS (Type 2)'];
    }
    if (strpos($valor, 'ccs1') !== false || strpos($valor, 'ccs 1') !== false) {
        return ['CCS (Type 1)'];
    }
    if (strpos($valor, 'chademo') !== false) {
        return ['CHAdeMO'];
    }
    if (strpos($valor, 'type 2') !== false || strpos($valor, 'tipo 2') !== false) {
        return ['Type 2 (Socket Only)', 'Type 2 (Tethered Connector)'];
    }
    if (strpos($valor, 'type 1') !== false || strpos($valor, 'j1772') !== false) {
        return ['Type 1 (J1772)'];
    }
    if (strpos($valor, 'nacs') !== false || strpos($valor, 'tesla') !== false) {
        return ['NACS / Tesla'];
    }
    return null;
}

/** Posto fora de serviço nunca é sugerido. Conector desconhecido não descarta. */
function etripPostoCompativel(array $posto, ?array $aceitos): bool
{
    if (($posto['status'] ?? 'desconhecido') === 'fora_de_servico') {
        return false;
    }
    if ($aceitos === null) {
        return true;
    }
    foreach ((array) ($posto['conectores'] ?? []) as $conector) {
        if (in_array((string) ($conector['tipo'] ?? ''), $aceitos, true)) {
            return true;
        }
    }
    return false;
}

/**
 * Potência efetiva = menor entre a do posto e a máxima de carga do carro.
 * Valor 0 em qualquer ficha técnica significa "não informada": nesse caso
 * não inventamos potência — usamos a que é conhecida; se nenhuma é conhecida,
 * o tempo de recarga fica indisponível.
 */
function etripPotenciaEfetiva(array $posto, array $carro): float
{
    $potenciaPosto = (float) ($posto['potencia_max_kw'] ?? 0);
    $potenciaCarro = (float) ($carro['potencia_max_kw'] ?? 0);
    if ($potenciaPosto <= 0) {
        return $potenciaCarro > 0 ? $potenciaCarro : 0.0;
    }
    if ($potenciaCarro <= 0) {
        return $potenciaPosto;
    }
    return min($potenciaPosto, $potenciaCarro);
}

/** Ranking de status: operacional > desconhecido; fora de serviço é descartado. */
function etripStatusRank(array $posto): int
{
    $status = (string) ($posto['status'] ?? 'desconhecido');
    if ($status === 'operacional') {
        return 0;
    }
    if ($status === 'desconhecido') {
        return 1;
    }
    return 2;
}
