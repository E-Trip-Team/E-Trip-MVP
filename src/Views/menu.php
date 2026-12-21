<?php
/**
 * menu.php — botão hambúrguer e folhas de ajustes, conta, Plus, tema e notificações.
 */

require_once __DIR__ . '/icones.php';

$nomeUsuario = function_exists('nomeUsuarioLogado') ? nomeUsuarioLogado() : '';
$emailUsuario = $_SESSION['usuario_email'] ?? '';
$logado = function_exists('usuarioLogado') && usuarioLogado();
$visitante = function_exists('ehVisitante') && ehVisitante();
$nomeCarroMenu = $_SESSION['carro_nome'] ?? 'Nenhum carro';
$iniciais = strtoupper(mb_substr($nomeUsuario, 0, 1, 'UTF-8') ?: 'E');
?>

<button type="button" class="botao botao--circulo botao--translucido" id="menu-abrir"
        data-abrir="menu-folha" aria-label="Abrir ajustes" title="Ajustes">
    <?php echo icone('menu'); ?>
</button>

<div class="folha-fundo" id="folha-fundo" aria-hidden="true"></div>

<aside class="folha" id="menu-folha" role="dialog" aria-modal="true" aria-label="Ajustes">
    <div class="folha__alca" aria-hidden="true"></div>
    <header class="folha__cabecalho">
        <h2 class="folha__titulo">Ajustes</h2>
        <button type="button" class="folha__fechar" data-fechar aria-label="Fechar ajustes">
            <?php echo icone('fechar'); ?>
        </button>
    </header>

    <div class="folha__corpo">
        <?php if ($logado): ?>
            <button type="button" class="cartao cartao--suave linha-lista" data-abrir="conta-folha">
                <span class="linha-lista__inicial"><?php echo htmlspecialchars($iniciais, ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="linha-lista__corpo">
                    <span class="linha-lista__nome"><?php echo htmlspecialchars($nomeUsuario, ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="linha-lista__detalhe"><?php echo htmlspecialchars($emailUsuario, ENT_QUOTES, 'UTF-8'); ?></span>
                </span>
                <span class="linha-lista__seta"><?php echo icone('seta'); ?></span>
            </button>
        <?php elseif ($visitante): ?>
            <a class="cartao cartao--suave linha-lista" href="login.php">
                <span class="linha-lista__inicial"><?php echo icone('perfil'); ?></span>
                <span class="linha-lista__corpo">
                    <span class="linha-lista__nome">Entrar no ETRIP</span>
                    <span class="linha-lista__detalhe">Guarde suas viagens e simulações</span>
                </span>
                <span class="linha-lista__seta"><?php echo icone('seta'); ?></span>
            </a>
        <?php else: ?>
            <a class="cartao cartao--suave linha-lista" href="login.php">
                <span class="linha-lista__inicial"><?php echo icone('perfil'); ?></span>
                <span class="linha-lista__corpo">
                    <span class="linha-lista__nome">Entrar no ETRIP</span>
                    <span class="linha-lista__detalhe">Guarde suas viagens e simulações</span>
                </span>
                <span class="linha-lista__seta"><?php echo icone('seta'); ?></span>
            </a>
        <?php endif; ?>

        <?php if ($logado): ?>
            <button type="button" class="cartao cartao--suave linha-lista" data-abrir="plus-folha">
                <span class="linha-lista__inicial"><?php echo icone('estrela'); ?></span>
                <span class="linha-lista__corpo">
                    <span class="linha-lista__nome">ETRIP+ — Assinar</span>
                    <span class="linha-lista__detalhe">Rotas inteligentes, Plano B, ida e volta e histórico ilimitado</span>
                </span>
                <span class="linha-lista__seta"><?php echo icone('seta'); ?></span>
            </button>
        <?php else: ?>
            <a class="cartao cartao--suave linha-lista" href="login.php?motivo=plus">
                <span class="linha-lista__inicial"><?php echo icone('estrela'); ?></span>
                <span class="linha-lista__corpo">
                    <span class="linha-lista__nome">ETRIP+ — Assinar</span>
                    <span class="linha-lista__detalhe">Entre na sua conta para assinar</span>
                </span>
                <span class="linha-lista__seta"><?php echo icone('seta'); ?></span>
            </a>
        <?php endif; ?>

        <div class="cartao cartao--grande">
           

            <?php if ($logado): ?>
                <a class="linha-lista" href="historico.php">
                    <span class="linha-lista__inicial"><?php echo icone('relogio'); ?></span>
                    <span class="linha-lista__corpo">
                        <span class="linha-lista__nome">Histórico</span>
                        <span class="linha-lista__detalhe">Suas viagens salvas</span>
                    </span>
                    <span class="linha-lista__seta"><?php echo icone('seta'); ?></span>
                </a>
            <?php endif; ?>

            <a class="linha-lista" href="marcas.php">
                <span class="linha-lista__inicial"><?php echo icone('carro'); ?></span>
                <span class="linha-lista__corpo">
                    <span class="linha-lista__nome">Seu carro</span>
                </span>
                <span class="linha-lista__valor"><?php echo htmlspecialchars($nomeCarroMenu, ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="linha-lista__seta"><?php echo icone('seta'); ?></span>
            </a>

            <button type="button" class="linha-lista" data-abrir="notificacoes-folha">
                <span class="linha-lista__inicial"><?php echo icone('sino'); ?></span>
                <span class="linha-lista__corpo">
                    <span class="linha-lista__nome">Notificações</span>
                </span>
                <span class="linha-lista__valor" id="notificacoes-valor">Só da viagem</span>
                <span class="linha-lista__seta"><?php echo icone('seta'); ?></span>
            </button>

            <button type="button" class="linha-lista" data-abrir="tema-folha">
                <span class="linha-lista__inicial"><?php echo icone('sol'); ?></span>
                <span class="linha-lista__corpo">
                    <span class="linha-lista__nome">Aparência</span>
                </span>
                <span class="linha-lista__valor" id="tema-valor">Igual ao celular</span>
                <span class="linha-lista__seta"><?php echo icone('seta'); ?></span>
            </button>
        </div>

        <?php if (function_exists('souAdmin') && souAdmin()): ?>
            <a class="cartao cartao--suave linha-lista" href="admin.php">
                <span class="linha-lista__inicial"><?php echo icone('escudo'); ?></span>
                <span class="linha-lista__corpo"><span class="linha-lista__nome">Painel admin</span></span>
                <span class="linha-lista__seta"><?php echo icone('seta'); ?></span>
            </a>
        <?php endif; ?>

        <div>
            <p class="olho-pequeno rotulo-secao">Ajuda</p>
            <div class="cartao cartao--grande">
                <a class="linha-lista" href="suporte.php">
                    <span class="linha-lista__inicial"><?php echo icone('informacao'); ?></span>
                    <span class="linha-lista__corpo"><span class="linha-lista__nome">Suporte</span></span>
                    <span class="linha-lista__seta"><?php echo icone('externo'); ?></span>
                </a>
                <a class="linha-lista" href="termos.php">
                    <span class="linha-lista__inicial"><?php echo icone('documento'); ?></span>
                    <span class="linha-lista__corpo"><span class="linha-lista__nome">Termos de Uso</span></span>
                    <span class="linha-lista__seta"><?php echo icone('externo'); ?></span>
                </a>
                <a class="linha-lista" href="privacidade.php">
                    <span class="linha-lista__inicial"><?php echo icone('escudo'); ?></span>
                    <span class="linha-lista__corpo"><span class="linha-lista__nome">Política de Privacidade</span></span>
                    <span class="linha-lista__seta"><?php echo icone('externo'); ?></span>
                </a>
            </div>
        </div>

        <?php if ($logado): ?>
            <a class="botao botao--secundario" href="logout.php">
                <?php echo icone('sair'); ?> Sair
            </a>
        <?php endif; ?>

        <p class="folha__rodape">ETRIP 2.0.0</p>
    </div>
</aside>

<section class="folha" id="tema-folha" role="dialog" aria-modal="true" aria-label="Aparência">
    <div class="folha__alca" aria-hidden="true"></div>
    <header class="folha__cabecalho">
        <h2 class="folha__titulo">Aparência</h2>
        <button type="button" class="folha__fechar" data-fechar aria-label="Fechar"><?php echo icone('fechar'); ?></button>
    </header>
    <div class="folha__corpo">
        <button type="button" class="opcao-lista" data-tema-opcao="auto">Igual ao celular <span class="opcao-lista__marca"><?php echo icone('telefone', 'icone--pequeno'); ?></span></button>
        <button type="button" class="opcao-lista" data-tema-opcao="claro">Claro <span class="opcao-lista__marca"><?php echo icone('sol', 'icone--pequeno'); ?></span></button>
        <button type="button" class="opcao-lista" data-tema-opcao="escuro">Escuro <span class="opcao-lista__marca"><?php echo icone('lua', 'icone--pequeno'); ?></span></button>
    </div>
</section>

<section class="folha" id="notificacoes-folha" role="dialog" aria-modal="true" aria-label="Notificações">
    <div class="folha__alca" aria-hidden="true"></div>
    <header class="folha__cabecalho">
        <h2 class="folha__titulo">Notificações</h2>
        <button type="button" class="folha__fechar" data-fechar aria-label="Fechar"><?php echo icone('fechar'); ?></button>
    </header>
    <div class="folha__corpo">
        <button type="button" class="opcao-lista" data-notif-opcao="viagem">Só da viagem</button>
        <button type="button" class="opcao-lista" data-notif-opcao="desativadas">Desativadas</button>
        <p class="aviso aviso--alerta">Sua escolha fica salva neste dispositivo. O ETRIP ainda não envia avisos automáticos: consulte o planejador e o histórico quando quiser.</p>
    </div>
</section>

<section class="folha" id="plus-folha" role="dialog" aria-modal="true" aria-label="ETRIP+ Premium">
    <div class="folha__alca" aria-hidden="true"></div>
    <header class="folha__cabecalho">
        <h2 class="folha__titulo">ETRIP+ </h2>
        <button type="button" class="folha__fechar" data-fechar aria-label="Fechar"><?php echo icone('fechar'); ?></button>
    </header>
    <div class="folha__corpo">
        <a href="index.php" class="logo-app--centralizado" aria-label="Ir para o início">
            <?php echo etripLogoMini('logo-app'); ?>
        </a>
        <div class="cartao cartao--suave">
            <div class="linha-lista">
                <span class="linha-lista__inicial"><?php echo icone('raio'); ?></span>
                <span class="linha-lista__corpo">
                    <span class="linha-lista__nome">Rotas inteligentes <span class="selo-breve">Em breve</span></span>
                </span>
            </div>
            <div class="linha-lista">
                <span class="linha-lista__inicial"><?php echo icone('escudo'); ?></span>
                <span class="linha-lista__corpo">
                    <span class="linha-lista__nome">Plano B <span class="selo-breve">Em breve</span></span>
                </span>
            </div>
            <div class="linha-lista">
                <span class="linha-lista__inicial"><?php echo icone('voltar'); ?></span>
                <span class="linha-lista__corpo">
                    <span class="linha-lista__nome">Ida e volta <span class="selo-breve">Em breve</span></span>
                </span>
            </div>
            <div class="linha-lista">
                <span class="linha-lista__inicial"><?php echo icone('relogio'); ?></span>
                <span class="linha-lista__corpo">
                    <span class="linha-lista__nome">Histórico ilimitado</span>
                </span>
            </div>
        </div>

        <div class="cartao cartao--suave">
            <p class="cartao__titulo">Free x ETRIP+</p>
            <div class="plus-comparacao" role="table" aria-label="Comparação de planos">
                <div class="plus-comparacao__linha plus-comparacao__linha--cabeca" role="row">
                    <span role="columnheader">Recurso</span>
                    <span role="columnheader">Free</span>
                    <span role="columnheader">ETRIP+</span>
                </div>
                <div class="plus-comparacao__linha" role="row">
                    <span role="cell">Mapa e rotas</span>
                    <span role="cell" class="plus-comparacao__sim">Incluído</span>
                    <span role="cell" class="plus-comparacao__sim">Incluído</span>
                </div>
                <div class="plus-comparacao__linha" role="row">
                    <span role="cell">Multiparadas</span>
                    <span role="cell" class="plus-comparacao__sim">Incluído</span>
                    <span role="cell" class="plus-comparacao__sim">Incluído</span>
                </div>
                <div class="plus-comparacao__linha" role="row">
                    <span role="cell">Consulta de carregadores</span>
                    <span role="cell" class="plus-comparacao__sim">Incluído</span>
                    <span role="cell" class="plus-comparacao__sim">Incluído</span>
                </div>
                <div class="plus-comparacao__linha" role="row">
                    <span role="cell">Cálculo de autonomia</span>
                    <span role="cell" class="plus-comparacao__sim">Incluído</span>
                    <span role="cell" class="plus-comparacao__sim">Incluído</span>
                </div>
                <div class="plus-comparacao__linha" role="row">
                    <span role="cell">Histórico</span>
                    <span role="cell">Até <?php echo defined('ETRIP_LIMITE_HISTORICO_FREE') ? (int) ETRIP_LIMITE_HISTORICO_FREE : 10; ?> viagens</span>
                    <span role="cell" class="plus-comparacao__sim">Ilimitado</span>
                </div>
                <div class="plus-comparacao__linha" role="row">
                    <span role="cell">Rotas inteligentes</span>
                    <span role="cell" class="plus-comparacao__nao">—</span>
                    <span role="cell">Em breve</span>
                </div>
                <div class="plus-comparacao__linha" role="row">
                    <span role="cell">Plano B</span>
                    <span role="cell" class="plus-comparacao__nao">—</span>
                    <span role="cell">Em breve</span>
                </div>
                <div class="plus-comparacao__linha" role="row">
                    <span role="cell">Ida e volta</span>
                    <span role="cell" class="plus-comparacao__nao">—</span>
                    <span role="cell">Em breve</span>
                </div>
            </div>
        </div>

        <div class="cartao">
            <p class="linha-lista__detalhe">Mensal</p>
            <p class="cartao__titulo">R$ 5,90 no primeiro mês</p>
            <p class="cartao__texto">Depois, R$ 11,90 por mês.</p>
            <p class="linha-lista__detalhe margem-topo">Anual</p>
            <p class="cartao__titulo">R$ 132,80 por ano</p>
        </div>
        <button type="button" class="botao botao--primario" disabled>Cobrança indisponível nesta versão</button>
    </div>
</section>

<section class="folha" id="conta-folha" role="dialog" aria-modal="true" aria-label="Minha conta">
    <div class="folha__alca" aria-hidden="true"></div>
    <header class="folha__cabecalho">
        <h2 class="folha__titulo">Minha conta</h2>
        <button type="button" class="folha__fechar" data-fechar aria-label="Fechar"><?php echo icone('fechar'); ?></button>
    </header>
    <div class="folha__corpo">
        <div class="cartao cartao--suave">
            <p class="cartao__titulo"><?php echo htmlspecialchars($nomeUsuario, ENT_QUOTES, 'UTF-8'); ?></p>
            <p class="cartao__texto"><?php echo htmlspecialchars($emailUsuario, ENT_QUOTES, 'UTF-8'); ?></p>
            <p class="linha-lista__detalhe margem-topo">Plano: <?php echo (function_exists('souPremium') && souPremium()) ? 'ETRIP+' : 'Gratuito'; ?></p>
            <p class="linha-lista__detalhe">Carro salvo: <?php echo htmlspecialchars($nomeCarroMenu, ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
        <a class="botao botao--secundario" href="logout.php"><?php echo icone('sair'); ?> Sair da conta</a>
    </div>
</section>
