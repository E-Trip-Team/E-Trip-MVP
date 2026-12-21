<?php
/**
 * RespostaServico — consolidação de fontes e avisos de uma simulação.
 * 'local' é a fonte mais fraca; 'api' a mais confiável.
 */

function etripFontesConsolidadas(array $fontes, array $avisos): array
{
    $fonte = 'api';
    foreach ($fontes as $item) {
        if ($item === 'local') {
            $fonte = 'local';
            break;
        }
        if ($item === 'cache') {
            $fonte = 'cache';
        }
    }
    $avisos = array_values(array_unique(array_filter(
        $avisos,
        fn($a) => is_string($a) && $a !== ''
    )));
    return ['fonte' => $fonte, 'aviso' => $avisos ? implode(' ', $avisos) : null];
}
