<?php
/**
 * Front controller para Apache/Nginx (DirectoryIndex index.php).
 * Usa a mesma decisão da raiz do router.php, sem redirecionar (evita laços).
 */

require_once __DIR__ . '/src/auth.php';

require __DIR__ . '/public/' . paginaInicial();
