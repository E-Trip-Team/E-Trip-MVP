<?php
/**
 * logout.php — encerra a sessão e volta para o login.
 */

require_once dirname(__DIR__) . '/bootstrap.php';

iniciarSessao();

$_SESSION = [];
session_destroy();

header('Location: login.php');
exit;
