<?php
/**
 * icones.php — ícones de linha em SVG (sem dependências externas).
 */

function icone($nome, $classe = '')
{
    $caminhos = [
        'voltar'   => '<path d="M15 18l-6-6 6-6"/>',
        'inicio'   => '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M9 20v-6h6v6"/>',
        'seta'     => '<path d="M9 18l6-6-6-6"/>',
        'fechar'   => '<path d="M18 6L6 18M6 6l12 12"/>',
        'menu'     => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'relogio'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'mira'     => '<circle cx="12" cy="12" r="7"/><circle cx="12" cy="12" r="2"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/>',
        'raio'     => '<path d="M13 2L4 14h7l-1 8 9-12h-7l1-8z"/>',
        'ajustes'  => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
        'lista'    => '<path d="M8 6h12M8 12h12M8 18h12"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>',
        'bateria'  => '<rect x="3" y="7" width="16" height="10" rx="3"/><path d="M21 10v4"/><path d="M7 12h5"/>',
        'trocar'   => '<path d="M4 8h13l-3-3M20 16H7l3 3"/>',
        'lixeira'  => '<path d="M4 7h16M9 7V5h6v2M6 7l1 13h10l1-13"/>',
        'externo'  => '<path d="M14 4h6v6M20 4l-9 9"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
        'perfil'   => '<circle cx="12" cy="8" r="4"/><path d="M4 20a8 8 0 0 1 16 0"/>',
        'carro'    => '<path d="M5 16l1.5-5h11L19 16"/><path d="M4 16v3M20 16v3"/><circle cx="7.5" cy="17.5" r="1.5"/><circle cx="16.5" cy="17.5" r="1.5"/><path d="M7 11l1-3h8l1 3"/>',
        'sino'     => '<path d="M18 16H6l1-4V9a5 5 0 0 1 10 0v3l1 4z"/><path d="M10 19h4"/>',
        'sol'      => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5L19 19M19 5l-1.5 1.5M6.5 17.5L5 19"/>',
        'lua'      => '<path d="M20 15a8 8 0 0 1-11-11 8 8 0 1 0 11 11z"/>',
        'telefone' => '<rect x="7" y="3" width="10" height="18" rx="3"/><path d="M11 18h2"/>',
        'check'    => '<path d="M5 12l5 5L19 7"/>',
        'estrela'  => '<path d="M12 3l2.7 5.6 6.3.9-4.5 4.4 1 6.1L12 17l-5.5 3 1-6.1L3 9.5l6.3-.9L12 3z"/>',
        'informacao' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
        'documento' => '<path d="M6 3h9l4 4v14H6z"/><path d="M15 3v5h4M9 12h7M9 16h7"/>',
        'escudo'   => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6l8-3z"/>',
        'sair'     => '<path d="M10 4H5v16h5M14 8l4 4-4 4M18 12H9"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
    ];

    $conteudo = $caminhos[$nome] ?? $caminhos['informacao'];
    $classe = $classe !== '' ? ' ' . htmlspecialchars($classe, ENT_QUOTES, 'UTF-8') : '';

    return '<svg class="icone' . $classe . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' .
        $conteudo . '</svg>';
}
