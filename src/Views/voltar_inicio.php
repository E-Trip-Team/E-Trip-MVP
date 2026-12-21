<?php
/**
 * voltar_inicio.php — atalho para o planejador (início), sem passar pela escolha de carro.
 * Usado em páginas acessadas pelo menu: histórico, suporte, termos e privacidade.
 */

require_once __DIR__ . '/icones.php';
?>
<div class="voltar-inicio">
    <a class="botao-voltar-inicio" href="index.php" aria-label="Voltar ao início">
        <?php echo icone('voltar', 'icone--pequeno'); ?>
        Início
    </a>
</div>
