<?php
/**
 * auth.php
 */

function iniciarSessao() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}


function usuarioLogado() {
    iniciarSessao();
    return isset($_SESSION['usuario_id']);
}


function exigirLogin() {
    iniciarSessao();
    if (!usuarioLogado()) {
        header('Location: login.php');
        exit;
    }
}


function idUsuarioLogado() {
    iniciarSessao();
    return $_SESSION['usuario_id'] ?? null;
}

function nomeUsuarioLogado() {
    iniciarSessao();
    return $_SESSION['usuario_nome'] ?? '';
}

function souAdmin() {
    iniciarSessao();
    return !empty($_SESSION['is_admin']);
}


function exigirAdmin() {
    exigirLogin();
    if (!souAdmin()) {
        header('Location: index.php');
        exit;
    }
}

/**
 * Novas funções da versão mobile-first (login opcional).
 */

function ehVisitante() {
    iniciarSessao();
    return !usuarioLogado() && !empty($_SESSION['visitante']);
}

function marcarVisitante() {
    iniciarSessao();
    $_SESSION['visitante'] = true;
}

function temCarroSelecionado() {
    iniciarSessao();
    return !empty($_SESSION['carro_id']);
}

function carroSelecionadoId() {
    iniciarSessao();
    return temCarroSelecionado() ? (int) $_SESSION['carro_id'] : null;
}

function selecionarCarro($id, $nome = '', $imagem = '') {
    iniciarSessao();
    $_SESSION['carro_id'] = (int) $id;
    $_SESSION['carro_nome'] = $nome;
    $_SESSION['carro_imagem'] = $imagem;
}

function limparCarroSelecionado() {
    iniciarSessao();
    unset($_SESSION['carro_id'], $_SESSION['carro_nome'], $_SESSION['carro_imagem']);
}

function souPremium() {
    iniciarSessao();
    if (!usuarioLogado() || ($_SESSION['plano'] ?? 'free') !== 'plus') {
        return false;
    }
    $ate = $_SESSION['plus_ate'] ?? null;
    return $ate === null || $ate === '' || strtotime($ate) >= strtotime(date('Y-m-d'));
}

function destinoAposLogin() {
    return temCarroSelecionado() ? 'index.php' : 'marcas.php';
}

/**
 * Decide a página da raiz sem redirecionar (evita laços).
 *
 * Ordem:
 * - logado com carro na sessão → index.php
 * - logado sem carro na sessão → marcas.php
 * - visitante com carro na sessão → index.php
 * - visitante sem carro na sessão → login.php
 *
 * Retorna só o nome do arquivo em public/, para ser reaproveitado por router.php
 * e por um front controller de Apache/Nginx.
 */
function paginaInicial() {
    iniciarSessao();
    if (usuarioLogado()) {
        return temCarroSelecionado() ? 'index.php' : 'marcas.php';
    }
    return temCarroSelecionado() ? 'index.php' : 'login.php';
}