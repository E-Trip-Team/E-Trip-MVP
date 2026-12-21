<?php
/**
 * TilesServico — configuração dos tiles do Leaflet.
 *
 * Padrão: OpenStreetMap (sem chave). Se um provedor com chave for adotado,
 * defina TILES_URL em config/chaves.php usando {key} no lugar da chave;
 * apenas essa URL vai ao navegador (é a única chave autorizada a aparecer lá).
 */

function etripTilesConfig(): array
{
    $url = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
    $atribuicao = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';
    $maxZoom = 19;

    if (defined('TILES_URL')) {
        $personalizada = trim((string) constant('TILES_URL'));
        if ($personalizada !== '') {
            $chave = etripChaveApi('TILES_KEY');
            $url = str_replace('{key}', $chave ?? '', $personalizada);
            $atribuicao = defined('TILES_ATTRIBUTION')
                ? (string) constant('TILES_ATTRIBUTION')
                : $atribuicao;
            $maxZoom = defined('TILES_MAX_ZOOM') ? (int) constant('TILES_MAX_ZOOM') : $maxZoom;
        }
    }

    return [
        'url' => $url,
        'atribuicao' => $atribuicao,
        'maxZoom' => max(1, min(22, $maxZoom)),
    ];
}
