<?php
/**
 * CalculoServico.php — FONTE ÚNICA das regras de cálculo do ETRIP.
 *
 * calcular() reproduz exatamente calcularViagem() do Resultado.php original:
 * mesmas fórmulas, mesmos arredondamentos, mesma ordem de validação e
 * mesmas mensagens. A prova está em backend/testes/testar_paridade.php.
 *
 * As regras novas (piso de 10%, multiparadas, avisos) entram POR CIMA,
 * em funções separadas — nunca alterando calcular().
 */

/** Piso absoluto e demais limites do motor: único lugar → ParadasConfig.php. */
require_once __DIR__ . '/../../backend/servicos/ParadasConfig.php';

/** Tarifa única do cálculo. Declarada AQUI e em nenhum outro lugar. */
const ETRIP_TARIFA_KWH = 0.75;

class CalculoServico
{
    /**
     * Réplica exata de calcularViagem() do Resultado.php original.
     * A distância pode vir da tabela fixa ou da ORS — a fórmula é a mesma.
     */
    public static function calcular(
        $capacidadeBateriaKwh,
        $consumoMedioKwhKm,
        $percentualSaida,
        $percentualChegadaDesejado,
        $distanciaKm
    ) {
        if ($percentualSaida < 0 || $percentualSaida > 100) {
            throw new Exception('Percentual de saída inválido. Deve estar entre 0 e 100.');
        }
        if ($percentualChegadaDesejado < 0 || $percentualChegadaDesejado > 100) {
            throw new Exception('Percentual de chegada inválido. Deve estar entre 0 e 100.');
        }
        if ($percentualSaida <= $percentualChegadaDesejado) {
            throw new Exception('O percentual de bateria ao sair deve ser maior que o percentual desejado na chegada.');
        }
        if ($distanciaKm <= 0) {
            throw new Exception('Distância inválida.');
        }

        $disponivel = $capacidadeBateriaKwh * ($percentualSaida / 100);
        $reserva = $capacidadeBateriaKwh * ($percentualChegadaDesejado / 100);
        $utilizavel = $disponivel - $reserva;
        $necessaria = $distanciaKm * $consumoMedioKwhKm;
        $distanciaMaxima = $consumoMedioKwhKm > 0 ? $disponivel / $consumoMedioKwhKm : 0;

        if ($necessaria <= $utilizavel) {
            $situacao = 'ok';
        } elseif ($distanciaKm <= $distanciaMaxima) {
            $situacao = 'chega_sem_reserva';
        } else {
            $situacao = 'precisa_parar';
        }

        $faltante = $situacao === 'ok' ? 0 : round($necessaria - $utilizavel, 2);

        $resultado = [
            'situacao'               => $situacao,
            'bateria_disponivel_kwh' => round($disponivel, 2),
            'bateria_reserva_kwh'    => round($reserva, 2),
            'bateria_utilizavel_kwh' => round($utilizavel, 2),
            'energia_necessaria_kwh' => round($necessaria, 2),
            'energia_faltante_kwh'   => $faltante,
            'distancia_maxima_km'    => round($distanciaMaxima, 1),
        ];

        // Derivado dos campos acima, exatamente como o cálculo antigo permitia
        // inferir a bateria restante. Nenhuma regra nova entra em calcular().
        $resultado['bateria_chegada'] = self::bateriaChegada($resultado, (float) $capacidadeBateriaKwh);
        $resultado['custo_estimado'] = self::custo($resultado['energia_necessaria_kwh']);
        return $resultado;
    }

    /**
     * Função ÚNICA usada por Resultado.php e por api/calcular.php.
     * Chama calcular() (réplica exata) e aplica POR CIMA o piso de 10%.
     * Nenhuma fórmula daqui substitui a original.
     */
    public static function calcularComReservaMinima(
        $capacidadeBateriaKwh,
        $consumoMedioKwhKm,
        $percentualSaida,
        $percentualChegadaDesejado,
        $distanciaKm
    ) {
        $reserva = self::reservaEfetiva($percentualChegadaDesejado);
        if ((float) $percentualSaida <= $reserva['percentual']) {
            throw new Exception(
                'Para garantir ao menos ' . RESERVA_MINIMA_PERCENTUAL
                . '% na chegada, a bateria ao sair deve ser maior que '
                . self::numero($reserva['percentual']) . '%.'
            );
        }
        $resultado = self::calcular(
            $capacidadeBateriaKwh,
            $consumoMedioKwhKm,
            $percentualSaida,
            $reserva['percentual'],
            $distanciaKm
        );
        $resultado['reserva_percentual_efetiva'] = $reserva['percentual'];
        $resultado['reserva_percentual_desejada'] = $reserva['desejado'];
        $resultado['reserva_ajustada'] = $reserva['ajustado'];
        $resultado['avisos'] = [];
        if ($reserva['ajustado']) {
            $resultado['avisos'][] = $reserva['aviso'];
        }

        // Regra de segurança POR CIMA: chegar abaixo do piso não é aceitável.
        // A réplica calcular() continua idêntica; aqui apenas transformamos a
        // chegada insegura em uma viagem que exige parada.
        if (
            $resultado['situacao'] === 'chega_sem_reserva'
            && $resultado['bateria_chegada'] < RESERVA_MINIMA_PERCENTUAL
        ) {
            $capacidade = (float) $capacidadeBateriaKwh;
            $reservaSegura = $capacidade * (RESERVA_MINIMA_PERCENTUAL / 100);
            $utilizavelSegura = $resultado['bateria_disponivel_kwh'] - $reservaSegura;
            $resultado['situacao'] = 'precisa_parar';
            $resultado['energia_faltante_kwh'] = max(0, round(
                $resultado['energia_necessaria_kwh'] - $utilizavelSegura, 2
            ));
            $resultado['avisos'][] = 'A bateria chegaria abaixo do mínimo seguro de '
                . RESERVA_MINIMA_PERCENTUAL . '%. A viagem exige uma parada para recarregar.';
        }
        return $resultado;
    }

    /** Percentual na chegada a partir dos campos arredondados do cálculo antigo. */
    public static function bateriaChegada(array $resultado, float $capacidade): int
    {
        if ($capacidade <= 0) {
            return 0;
        }
        $restante = (float) ($resultado['bateria_disponivel_kwh'] ?? 0)
            - (float) ($resultado['energia_necessaria_kwh'] ?? 0);
        return max(0, min(100, (int) round(($restante / $capacidade) * 100)));
    }

    /** Mesma fórmula de calcularCustoEstimado() do Resultado.php. */
    public static function custo($energiaNecessariaKwh, $tarifaReaisKwh = null)
    {
        $tarifa = $tarifaReaisKwh === null ? ETRIP_TARIFA_KWH : (float) $tarifaReaisKwh;
        return round((float) $energiaNecessariaKwh * $tarifa, 2);
    }

    /** Mesma fórmula de calcularTempoRecargaMinutos() do Resultado.php. */
    public static function tempoRecarga($energiaFaltanteKwh, $potenciaCarregadorKw)
    {
        if ((float) $potenciaCarregadorKw <= 0) {
            return 0;
        }
        return round(((float) $energiaFaltanteKwh / (float) $potenciaCarregadorKw) * 60, 0);
    }

    /**
     * Regra nova: piso de 10%. Se o desejado for menor, usa 10 e avisa.
     * Se o desejado já for maior, mantém o maior.
     */
    public static function reservaEfetiva($percentualDesejado): array
    {
        $desejado = (float) $percentualDesejado;
        $efetiva = max($desejado, (float) RESERVA_MINIMA_PERCENTUAL);
        $ajustado = $efetiva > $desejado;
        return [
            'percentual' => $efetiva,
            'desejado' => $desejado,
            'ajustado' => $ajustado,
            'aviso' => $ajustado
                ? 'Você pediu ' . self::numero($desejado) . '% na chegada. Para sua segurança usamos o mínimo de '
                    . RESERVA_MINIMA_PERCENTUAL . '%.'
                : null,
        ];
    }

    private static function numero($valor): string
    {
        return rtrim(rtrim(number_format((float) $valor, 1, ',', '.'), '0'), ',');
    }

    /** Mesma escolha de melhorPostoDaCidade(): maior potência; empate = ordem recebida. */
    public static function melhorPosto($cidade, $postos)
    {
        $candidatos = [];
        foreach ((array) $postos as $posto) {
            if (($posto['cidade'] ?? '') === $cidade) {
                $candidatos[] = $posto;
            }
        }
        if (!$candidatos) {
            return null;
        }
        usort($candidatos, fn($a, $b) => ($b['potencia_kw'] ?? 0) <=> ($a['potencia_kw'] ?? 0));
        return $candidatos[0];
    }

    /** Mesma ordem do array fixo norte -> sul da BR-101. */
    public static function cidadesIntermediarias($origem, $destino, $cidades)
    {
        $i = array_search($origem, $cidades);
        $j = array_search($destino, $cidades);
        if ($i === false || $j === false) {
            return [];
        }
        if ($i < $j) {
            return array_slice($cidades, $i + 1, $j - $i - 1);
        }
        return array_reverse(array_slice($cidades, $j + 1, $i - $j - 1));
    }

    /** Busca simétrica na tabela fixa, com distância e tempo. */
    public static function distanciaTabela($origem, $destino, $distancias)
    {
        foreach ((array) $distancias as $item) {
            if (
                ($item['origem'] === $origem && $item['destino'] === $destino) ||
                ($item['origem'] === $destino && $item['destino'] === $origem)
            ) {
                return $item;
            }
        }
        return null;
    }

    /**
     * Mesma regra de encontrarParadaViavel(): vence a ÚLTIMA cidade viável
     * da lista (a mais distante da origem dentro do alcance) que tenha posto.
     */
    public static function paradaViavel($origem, $destino, $alcance, $cidades, $distancias, $postos)
    {
        $melhor = null;
        foreach (self::cidadesIntermediarias($origem, $destino, $cidades) as $cidade) {
            $rota = self::distanciaTabela($origem, $cidade, $distancias);
            if (!$rota || (float) $rota['distancia_km'] > (float) $alcance) {
                continue;
            }
            $posto = self::melhorPosto($cidade, $postos);
            if ($posto) {
                $melhor = [
                    'cidade' => $cidade,
                    'distancia_km' => $rota['distancia_km'],
                    'posto' => $posto,
                ];
            }
        }
        return $melhor;
    }

    /** Montagem usada por ferramentas legadas; regras vêm dos métodos acima. */
    public static function montar($carro, $origem, $destino, $saida, $chegada, $cidades, $distancias, $postos)
    {
        if ($origem === $destino) {
            throw new Exception('A cidade de origem e destino não podem ser iguais.');
        }
        $rota = self::distanciaTabela($origem, $destino, $distancias);
        if (!$rota) {
            throw new Exception('Essa rota ainda não está cadastrada no sistema.');
        }

        $resultado = self::calcularComReservaMinima(
            (float) $carro['bateria_kwh'],
            (float) $carro['consumo_kwh_km'],
            (float) $saida,
            (float) $chegada,
            (float) $rota['distancia_km']
        );
        $resultado['origem'] = $origem;
        $resultado['destino'] = $destino;
        $resultado['distancia_km'] = (float) $rota['distancia_km'];
        $resultado['tempo_min'] = (int) $rota['tempo_min'];
        $resultado['posto'] = null;
        $resultado['cidade_parada'] = null;

        if ($resultado['situacao'] === 'ok') {
            $resultado['titulo'] = 'Sua bateria aguenta!';
            $resultado['descricao'] = 'Você chega com a reserva de bateria que definiu, sem precisar recarregar.';
        } elseif ($resultado['situacao'] === 'chega_sem_reserva') {
            $resultado['titulo'] = 'Você chega, mas abaixo da reserva desejada';
            $resultado['descricao'] = 'O carro consegue chegar ao destino, só que com menos bateria do que você gostaria. Recomendamos recarregar ao chegar.';
            $resultado['posto'] = self::melhorPosto($destino, $postos) ?: self::melhorPosto($origem, $postos);
            if ($resultado['posto']) {
                $resultado['tempo_recarga_min'] = self::tempoRecarga(
                    $resultado['energia_faltante_kwh'],
                    $resultado['posto']['potencia_kw']
                );
            }
        } else {
            $resultado['titulo'] = 'O carro não chega ao destino sem parar antes';
            $resultado['descricao'] = 'Com a bateria que você tem, o carro ficaria sem energia no meio do caminho. É necessário recarregar antes de chegar ao destino.';
            $parada = self::paradaViavel(
                $origem,
                $destino,
                $resultado['distancia_maxima_km'],
                $cidades,
                $distancias,
                $postos
            );
            if ($parada) {
                $resultado['cidade_parada'] = $parada['cidade'];
                $resultado['distancia_parada_km'] = $parada['distancia_km'];
                $resultado['posto'] = $parada['posto'];
            } elseif (self::melhorPosto($origem, $postos)) {
                $resultado['posto'] = self::melhorPosto($origem, $postos);
                $resultado['descricao'] .= ' Recarregue mais antes de sair — há um posto disponível na cidade de origem.';
            } else {
                $resultado['descricao'] .= ' Não há posto seguro dentro do alcance nem na origem. Essa viagem não é recomendada com a bateria atual.';
            }
        }
        return $resultado;
    }
}
