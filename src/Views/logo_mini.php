<?php
/**
 * logo_mini.php — logo mini com variante por tema.
 *
 * O tema é resolvido no CSS usando data-tema no <html> (claro/escuro/auto),
 * então a troca acontece também quando o usuário muda o tema sem recarregar.
 */

function etripLogoMini(string $classes = ''): string
{
    $classes = trim($classes);
    $classesHtml = $classes === '' ? '' : ' ' . htmlspecialchars($classes, ENT_QUOTES, 'UTF-8');
    $alt = htmlspecialchars('ETRIP', ENT_QUOTES, 'UTF-8');

    return '<span class="logo-mini' . $classesHtml . '" role="img" aria-label="' . $alt . '">' .
        '<img class="logo-mini__imagem logo-mini__imagem--claro" src="/assets/img/etrip-logo-mini-tema:C.png" alt="" aria-hidden="true">' .
        '<img class="logo-mini__imagem logo-mini__imagem--escuro" src="/assets/img/etrip-logo-mini-tema:E.png" alt="" aria-hidden="true">' .
        '</span>';
}
