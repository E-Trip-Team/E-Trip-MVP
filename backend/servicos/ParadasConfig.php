<?php
/**
 * ParadasConfig.php — ÚNICO arquivo de constantes do motor de multiparadas.
 *
 * Regra: nenhuma margem, corredor, peso, raio, potência, passo ou limite de
 * segurança pode ser escrito como número fora deste arquivo. Ajuste aqui.
 *
 * A conversão km -> % de bateria NÃO está aqui: continua em
 * CalculoServico::calcular() (cópia exata da lógica antiga do Resultado.php).
 * FATOR_SEGURANCA_CONSUMO é um multiplicador aplicado POR CIMA do resultado
 * dessa função; ele não altera a função antiga nem a prova de paridade.
 */

/** Piso absoluto de bateria em qualquer ponto da viagem (%). */
const RESERVA_MINIMA_PERCENTUAL = 10.0;

/** Chegada confortável a um posto (%). Abaixo disso ainda é seguro, mas gera aviso/penalidade. */
const CONFORTO_CHEGADA_POSTO_PERCENTUAL = 15.0;

/** Planejar com consumo 15% maior que o nominal, sem mexer em calcular(). */
const FATOR_SEGURANCA_CONSUMO = 1.15;

/** Teto de carga nas paradas intermediárias; o último trecho carrega só o necessário. */
const TETO_CARGA_PERCENTUAL = 80.0;

/** Distância do posto até a linha da rota: preferida e limite eliminatório (km). */
const CORREDOR_PADRAO_KM = 3.0;
const CORREDOR_MAXIMO_KM = 8.0;

/** Carregador rápido em CC. Abaixo disso só entra se não houver alternativa no trecho. */
const POTENCIA_MIN_VIAGEM_KW = 50.0;

/** Ganho mínimo que justifica parar (%, ou ~minutos equivalentes). */
const CARGA_MINIMA_VALE_PARADA_PERCENTUAL = 10.0;
const CARGA_MINIMA_VALE_PARADA_MINUTOS = 10.0;

/** Potência média real = pico × 0,7 (filas, temperamento, curva de carga). */
const FATOR_POTENCIA_MEDIA = 0.7;

/** Granularidade da bateria no grafo de decisão (%). */
const PASSO_BATERIA_DP_PERCENTUAL = 5.0;

/** Folga extra além de "próximo trecho + reserva" ao escolher a carga de saída (%). */
const FOLGA_PROXIMO_TRECHO_PERCENTUAL = 5.0;

/** Teto contra laço: acima disso a viagem pede planejamento especial, nunca uma 16ª parada. */
const MAX_PARADAS_ALERTA = 15;

/**
 * Pontos de consulta à OCM ao longo da rota e raio de cada consulta (km).
 * O raio da CONSULTA é maior que o corredor para não deixar lacunas entre
 * amostras; o corredor eliminatório (3 km/8 km) é aplicado depois na projeção.
 */
const INTERVALO_BUSCA_KM = 40.0;
const RAIO_BUSCA_KM = 20.0;

/**
 * Proteção de cota: mínimo e teto de consultas OCM por cálculo.
 * O motor usa no mínimo 20 consultas e, em rotas longas, estende o orçamento
 * até cobrir TODA a rota (um ponto a cada INTERVALO_BUSCA_KM), limitado a 60
 * para não transformar o cálculo em uma varredura sem fim.
 */
const MAX_CONSULTAS_OCM_POR_CALCULO = 20;
const MAX_CONSULTAS_OCM_ROTA_LONGA = 60;

/** Cache de postos por região: 6 horas. */
const CACHE_REGIAO_SEGUNDOS = 21600;

/** Arredondamento das coordenadas da chave de região (casas decimais). */
const ARREDONDAR_REGIAO_CASAS = 1;

/** Distância máxima entre pontos consecutivos depois de densificar (km). */
const ADENSAMENTO_MAXIMO_KM = 1.0;

/** Trava contra explosão de pontos se a geometria vier degenerada. */
const MAX_PONTOS_DENSIFICADOS = 20000;

/** Ida e volta do posto até o traçado. */
const FATOR_DESVIO_IDA_E_VOLTA = 2.0;

/** Velocidade média apenas para estimar o tempo dos desvios (km/h). */
const VELOCIDADE_MEDIA_KMH = 50.0;

/** Teto de candidatos e de planos avaliados: mantém a otimização previsível. */
const MAX_CANDIDATOS_PLANO = 24;
const MAX_CANDIDATOS_POR_FAIXA = 3;
const LARGURA_FAIXA_CANDIDATOS_KM = 50.0;
const MAX_PLANOS_CANDIDATOS = 5;
const MAX_CONSULTAS_CIDADE_POR_CALCULO = 6;

/** Tolerância para pontos repetidos/comparações de km. */
const TOLERANCIA_KM = 0.01;

/** Raio da Terra usado no haversine e na projeção local (km). */
const RAIO_TERRA_KM = 6371.0;

/** "Atualizado em" mais antigo que isso recebe penalidade (dias). */
const DADOS_DESATUALIZADOS_DIAS = 365;

/** Replanejamento com a rota real: no máximo 2 iterações e 1 chamada extra à ORS. */
const MAX_ITERACOES_REPLANEJAMENTO = 2;
const MAX_CHAMADAS_ROTA_EXTRA_POR_CALCULO = 1;

/**
 * Pesos em "minutos equivalentes" usados no custo do grafo.
 * A segurança nunca é trocada por eles: são desempates entre planos seguros.
 */
const PENALIDADE_CHEGADA_DESCONFORTO_MIN = 2.0;   // por ponto % abaixo de CONFORTO_CHEGADA_POSTO
const PENALIDADE_STATUS_DESCONHECIDO_MIN = 45.0;  // forte: só aceitar sem operacional no trecho
const PENALIDADE_POTENCIA_BAIXA_MIN = 15.0;
const PENALIDADE_SEM_CIDADE_MIN = 5.0;
const PENALIDADE_SEM_ENDERECO_MIN = 5.0;
const PENALIDADE_DADOS_DESATUALIZADOS_MIN = 20.0;
const PENALIDADE_PARADA_EXTRA_MIN = 8.0;          // pequena: evita paradas inúteis, nunca sacrifica a reserva
const BONUS_CIDADE_NA_ROTA_MIN = 6.0;             // cidade atravessada: mais serviços e movimento
const BONUS_MULTIPLOS_CONECTORES_MIN = 4.0;       // menos chance de fila
