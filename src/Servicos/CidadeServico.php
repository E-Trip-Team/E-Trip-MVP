<?php
/**
 * CidadeServico.php — coordenadas aproximadas das 7 cidades do ES.
 * Usadas só para preencher o histórico; o cálculo da Etapa A continua
 * usando as distâncias fixas de App/data/CidadeModel.php.
 */

function coordenadasCidade($nome)
{
    $cidades = [
        'Pinheiros'  => [-18.3869, -40.5106],
        'São Mateus' => [-18.7176, -39.8575],
        'Linhares'   => [-19.3919, -40.0722],
        'Ibiraçu'    => [-19.8339, -40.6078],
        'Serra'      => [-20.1219, -40.3072],
        'Vitória'    => [-20.3155, -40.3128],
        'Vila Velha' => [-20.3297, -40.2925],
    ];

    return $cidades[$nome] ?? [null, null];
}
