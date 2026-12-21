<?php
/**
 * marcas.php — primeira etapa do fluxo: marcas oficiais e carros informados pelo usuário.
 */

require_once dirname(__DIR__) . '/bootstrap.php';

iniciarSessao();

$h = static function ($valor) {
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
};

$erros = [];
$aviso = '';
$abrirFormulario = false;
$valores = [
    'id_publico' => '',
    'marca' => '',
    'modelo' => '',
    'versao' => '',
    'bateria_kwh' => '',
    'autonomia_km' => '',
    'consumo_kwh_km' => '',
    'conector' => 'CCS2',
    'potencia_max_kw' => '',
];

$valorPost = static function ($chave, $limite) use ($valores) {
    if (!isset($_POST[$chave]) || !is_scalar($_POST[$chave])) {
        return $valores[$chave];
    }
    return etripTextoCarroPersonalizado($_POST[$chave], $limite);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = isset($_POST['acao']) && is_string($_POST['acao']) ? $_POST['acao'] : '';
    foreach ($valores as $chave => $padrao) {
        $limite = in_array($chave, ['bateria_kwh', 'autonomia_km', 'consumo_kwh_km', 'potencia_max_kw'], true)
            ? 20 : ($chave === 'id_publico' ? 40 : 80);
        $valores[$chave] = $valorPost($chave, $limite);
    }

    if (!etripCsrfValidar($_POST['csrf_token'] ?? null)) {
        // Não registra o token recebido: nenhum dado do formulário vai a log.
        $erros[] = 'Não foi possível confirmar o formulário. Tente novamente.';
        $abrirFormulario = $acao === 'salvar';
    } else {
        try {
            if ($acao === 'salvar') {
                // Apenas escalares já normalizados entram na validação.
                $validacao = etripValidarCarroPersonalizado($valores);
                $idPublico = trim($valores['id_publico']);
                $existente = $idPublico !== '' ? etripBuscarCarroPersonalizado($idPublico) : null;

                if ($idPublico !== '' && !$existente) {
                    $erros[] = 'Não encontramos esse carro personalizado.';
                }
                if ($erros === []) {
                    $erros = $validacao['erros'];
                }

                if ($erros === []) {
                    if (usuarioLogado()) {
                        $idBanco = etripGravarCarroPersonalizadoBanco(
                            $validacao['dados'],
                            idUsuarioLogado(),
                            $existente ? (int) $existente['db_id'] : null
                        );
                        $carro = etripBuscarCarroPersonalizado('p' . $idBanco);
                    } else {
                        marcarVisitante();
                        $carro = etripSalvarCarroPersonalizadoSessao(
                            $validacao['dados'],
                            $existente ? (string) $existente['id_publico'] : null
                        );
                    }

                    if ($carro) {
                        etripSelecionarCarroPersonalizado($carro);
                        header('Location: index.php');
                        exit;
                    }
                    $erros[] = 'Não foi possível guardar o carro agora. Tente de novo.';
                }
                $abrirFormulario = true;
            } elseif ($acao === 'escolher') {
                $carro = etripBuscarCarroPersonalizado($valores['id_publico']);
                if ($carro) {
                    etripSelecionarCarroPersonalizado($carro);
                    header('Location: index.php');
                    exit;
                }
                $erros[] = 'Esse carro personalizado não está mais disponível.';
            } elseif ($acao === 'excluir') {
                $idPublico = $valores['id_publico'];
                $carro = etripBuscarCarroPersonalizado($idPublico);
                if ($carro) {
                    $removido = $carro['db_id'] !== null
                        ? etripExcluirCarroPersonalizadoBanco($carro['db_id'], idUsuarioLogado())
                        : etripExcluirCarroPersonalizadoSessao($idPublico);
                    if ($removido) {
                        $selecionado = (string) ($_SESSION['carro_id'] ?? '');
                        if (
                            $selecionado === $idPublico
                            || $selecionado === (string) $carro['id']
                            || (string) ($_SESSION['carro_id_publico'] ?? '') === $idPublico
                        ) {
                            limparCarroSelecionado();
                            unset($_SESSION['carro_id_publico']);
                        }
                        $aviso = 'Carro personalizado excluído.';
                    } else {
                        $erros[] = 'Não foi possível excluir o carro. Tente novamente.';
                    }
                } else {
                    $erros[] = 'Carro personalizado não encontrado.';
                }
            }
        } catch (Throwable $e) {
            // Detalhes técnicos nunca vão para a resposta, log ou JSON.
            $erros[] = 'Não foi possível concluir a ação agora. Tente novamente.';
            if ($acao === 'salvar') {
                $abrirFormulario = true;
            }
        }
    }
}

$marcas = etripListarMarcasComContagem();
$usuarioLogado = usuarioLogado();

if ($usuarioLogado) {
    try {
        $carrosPersonalizados = etripListarCarrosPersonalizados(idUsuarioLogado());
    } catch (Throwable $e) {
        $carrosPersonalizados = [];
        $erros[] = 'Os carros salvos ainda não estão disponíveis. Tente novamente mais tarde.';
    }
    $dicaGuardar = 'Seus carros informados ficam salvos nesta conta.';
} else {
    $carrosPersonalizados = array_values(array_filter(
        etripCarrosPersonalizadosSessao(),
        static function ($carro) {
            return is_array($carro) && empty($carro['db_id']);
        }
    ));
    $dicaGuardar = 'Entre para guardar seu carro.';
}

$tituloPagina = 'Qual é o seu carro? — ETRIP';
$cssPagina = ['marcas'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require_once ETRIP_RAIZ . '/src/Views/head.php'; ?>
</head>
<body>
    <main class="app app--estreito marcas-app">
        <header class="cabecalho-app">
            <a href="index.php" aria-label="Ir para o início">
                <?php echo etripLogoMini('logo-app'); ?>
            </a>
            <div>
                <h1 class="titulo">Qual é o seu carro?</h1>
                <p class="subtitulo">Toque na sua marca e eu mostro os modelos.</p>
            </div>
        </header>

        <section class="cartao cartao--grande marcas-lista" aria-label="Marcas disponíveis">
            <?php if (!$marcas): ?>
                <p class="aviso aviso--alerta">Nenhuma marca cadastrada ainda. Atualize a página mais tarde ou fale com o suporte.</p>
            <?php else: ?>
                <?php foreach ($marcas as $marca): ?>
                    <?php
                    $total = (int) $marca['total_modelos'];
                    $rotulo = $total === 0 ? 'Sem modelos ainda' : ($total === 1 ? '1 modelo' : $total . ' modelos');
                    $logo = trim($marca['logo_caminho'] ?? '');
                    if ($logo !== '') {
                        $logo = preg_match('#^https?://#i', $logo) || str_starts_with($logo, '/')
                            ? $logo
                            : '/' . ltrim($logo, '/');
                    }
                    ?>
                    <?php if ($total > 0): ?>
                        <a class="linha-lista" href="modelos.php?marca=<?php echo (int) $marca['id']; ?>">
                    <?php else: ?>
                        <span class="linha-lista linha-lista--vazio">
                    <?php endif; ?>
                        <?php if ($logo !== ''): ?>
                            <img class="linha-lista__logo" src="<?php echo $h($logo); ?>"
                                 alt="Logo <?php echo $h($marca['nome']); ?>">
                        <?php else: ?>
                            <span class="linha-lista__inicial" aria-hidden="true">
                                <?php echo $h(mb_substr($marca['nome'], 0, 1, 'UTF-8')); ?>
                            </span>
                        <?php endif; ?>
                        <span class="linha-lista__corpo">
                            <span class="linha-lista__nome"><?php echo $h($marca['nome']); ?></span>
                            <span class="linha-lista__detalhe"><?php echo $h($rotulo); ?></span>
                        </span>
                        <span class="linha-lista__seta"><?php echo icone('seta'); ?></span>
                    <?php if ($total > 0): ?>
                        </a>
                    <?php else: ?>
                        </span>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <p class="marcas-dica">Não achou sua marca? Informe os dados do seu carro abaixo.</p>

        <section class="cartao pcar-secao" aria-labelledby="pcar-titulo">
            <div class="pcar-secao__topo">
                <div class="pcar-secao__texto">
                    <h2 class="cartao__titulo" id="pcar-titulo">Meu carro não está na lista</h2>
                    <p class="cartao__texto">Informe marca, modelo e dados técnicos. Seu carro entra no cálculo na hora.</p>
                </div>
                <button type="button" class="botao botao--secundario pcar-botao-novo" data-abrir="pcar-form-folha">
                    <?php echo icone('plus', 'icone--pequeno'); ?> Meu carro não está na lista
                </button>
            </div>

            <?php if (!$usuarioLogado): ?>
                <p class="aviso aviso--alerta">
                    <a href="login.php">Entre</a> para guardar seu carro.
                </p>
            <?php else: ?>
                <p class="pcar-dica"><?php echo $h($dicaGuardar); ?></p>
            <?php endif; ?>

            <?php if ($aviso !== ''): ?>
                <p class="aviso aviso--sucesso" role="status"><?php echo $h($aviso); ?></p>
            <?php endif; ?>
            <?php foreach ($erros as $erro): ?>
                <p class="aviso aviso--erro" role="alert"><?php echo $h($erro); ?></p>
            <?php endforeach; ?>

            <?php if (!$carrosPersonalizados): ?>
                <p class="pcar-vazio">Você ainda não cadastrou um carro personalizado.</p>
            <?php else: ?>
                <div class="pcar-lista">
                    <?php foreach ($carrosPersonalizados as $carro): ?>
                        <?php
                        $idPublico = (string) $carro['id_publico'];
                        $nomeCarro = trim(implode(' ', [
                            $carro['marca'],
                            $carro['modelo'],
                            $carro['versao'],
                        ]));
                        $especs = (float) $carro['bateria_kwh'] . ' kWh · '
                            . (int) $carro['autonomia_km'] . ' km · '
                            . $carro['conector'] . ' · '
                            . (float) $carro['potencia_max_kw'] . ' kW';
                        $dadosEdicao = [
                            'data-pcar-editar' => $idPublico,
                            'data-pcar-marca' => $carro['marca'],
                            'data-pcar-modelo' => $carro['modelo'],
                            'data-pcar-versao' => $carro['versao'],
                            'data-pcar-bateria' => (string) $carro['bateria_kwh'],
                            'data-pcar-autonomia' => (string) $carro['autonomia_km'],
                            'data-pcar-consumo' => (string) $carro['consumo_kwh_km'],
                            'data-pcar-conector' => $carro['conector'],
                            'data-pcar-potencia' => (string) $carro['potencia_max_kw'],
                        ];
                        ?>
                        <article class="pcar-card">
                            <img class="pcar-card__foto" src="/assets/img/carros/nonecar.png" alt="" aria-hidden="true">
                            <div class="pcar-card__corpo">
                                <strong class="pcar-card__nome"><?php echo $h($nomeCarro); ?></strong>
                                <span class="pcar-card__etiqueta">Carro personalizado</span>
                                <span class="pcar-card__detalhe">baseado nos dados que você informou</span>
                                <span class="pcar-card__especs"><?php echo $h($especs); ?></span>
                            </div>
                            <div class="pcar-card__acoes">
                                <form method="post" action="marcas.php" class="pcar-card__form">
                                    <?php echo etripCsrfCampo(); ?>
                                    <input type="hidden" name="acao" value="escolher">
                                    <input type="hidden" name="id_publico" value="<?php echo $h($idPublico); ?>">
                                    <button type="submit" class="botao botao--primario pcar-acao">Escolher</button>
                                </form>
                                <button type="button" class="botao botao--secundario pcar-acao"
                                        data-abrir="pcar-form-folha"
                                        <?php foreach ($dadosEdicao as $atributo => $valor): ?>
                                            <?php echo $atributo; ?>="<?php echo $h($valor); ?>"
                                        <?php endforeach; ?>>
                                    Editar
                                </button>
                                <button type="button" class="botao botao--perigo pcar-acao"
                                        data-pcar-excluir="<?php echo $h($idPublico); ?>">
                                    Excluir
                                </button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <?php require ETRIP_RAIZ . '/src/Views/menu.php'; ?>

        <section class="folha" id="pcar-form-folha" role="dialog" aria-modal="true" aria-labelledby="pcar-form-titulo">
            <div class="folha__alca" aria-hidden="true"></div>
            <header class="folha__cabecalho">
                <h2 class="folha__titulo" id="pcar-form-titulo">Informe seu carro</h2>
                <button type="button" class="folha__fechar" data-fechar aria-label="Fechar"><?php echo icone('fechar'); ?></button>
            </header>
            <div class="folha__corpo">
                <p class="cartao__texto">Usamos esses dados para estimar consumo e compatibilidade com os carregadores.</p>
                <form method="post" action="marcas.php" id="pcar-form" novalidate>
                    <?php echo etripCsrfCampo(); ?>
                    <input type="hidden" name="acao" value="salvar">
                    <input type="hidden" name="id_publico" id="pcar-id-publico" value="<?php echo $h($valores['id_publico']); ?>">

                    <div class="campo">
                        <label class="etiqueta" for="pcar-campo-marca">Marca</label>
                        <input class="entrada" type="text" id="pcar-campo-marca" name="marca" maxlength="60"
                               autocomplete="off" placeholder="Ex.: Fiat" value="<?php echo $h($valores['marca']); ?>">
                    </div>
                    <div class="campo">
                        <label class="etiqueta" for="pcar-campo-modelo">Modelo</label>
                        <input class="entrada" type="text" id="pcar-campo-modelo" name="modelo" maxlength="80"
                               autocomplete="off" placeholder="Ex.: Mobi e-Car" value="<?php echo $h($valores['modelo']); ?>">
                    </div>
                    <div class="campo">
                        <label class="etiqueta" for="pcar-campo-versao">Versão (opcional)</label>
                        <input class="entrada" type="text" id="pcar-campo-versao" name="versao" maxlength="80"
                               autocomplete="off" placeholder="Ex.: Cryo" value="<?php echo $h($valores['versao']); ?>">
                    </div>
                    <div class="pcar-linha-campos">
                        <div class="campo">
                            <label class="etiqueta" for="pcar-campo-bateria">Bateria (kWh)</label>
                            <input class="entrada" type="number" id="pcar-campo-bateria" name="bateria_kwh"
                                   min="10" max="250" step="0.01" inputmode="decimal"
                                   value="<?php echo $h($valores['bateria_kwh']); ?>">
                            <span class="linha-lista__detalhe">10 a 250 kWh</span>
                        </div>
                        <div class="campo">
                            <label class="etiqueta" for="pcar-campo-autonomia">Autonomia (km)</label>
                            <input class="entrada" type="number" id="pcar-campo-autonomia" name="autonomia_km"
                                   min="50" max="1000" step="1" inputmode="numeric"
                                   value="<?php echo $h($valores['autonomia_km']); ?>">
                            <span class="linha-lista__detalhe">50 a 1000 km</span>
                        </div>
                    </div>
                    <div class="campo">
                        <label class="etiqueta" for="pcar-campo-consumo">Consumo (kWh/km) — opcional</label>
                        <input class="entrada" type="number" id="pcar-campo-consumo" name="consumo_kwh_km"
                               min="0.001" max="5" step="0.0001" inputmode="decimal"
                               value="<?php echo $h($valores['consumo_kwh_km']); ?>">
                        <span class="linha-lista__detalhe">Se deixar a autonomia vazia, calculamos a autonomia a partir do consumo.</span>
                    </div>
                    <div class="campo">
                        <label class="etiqueta" for="pcar-campo-conector">Conector</label>
                        <select class="seletor" id="pcar-campo-conector" name="conector">
                            <?php foreach (ETRIP_CARRO_PERSONALIZADO_CONECTORES as $conectorOpcao): ?>
                                <option value="<?php echo $h($conectorOpcao); ?>"
                                    <?php echo $valores['conector'] === $conectorOpcao ? 'selected' : ''; ?>>
                                    <?php echo $h($conectorOpcao); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="campo">
                        <label class="etiqueta" for="pcar-campo-potencia">Potência máxima de carga (kW)</label>
                        <input class="entrada" type="number" id="pcar-campo-potencia" name="potencia_max_kw"
                               min="3" max="400" step="0.01" inputmode="decimal"
                               value="<?php echo $h($valores['potencia_max_kw']); ?>">
                        <span class="linha-lista__detalhe">3 a 400 kW</span>
                    </div>
                    <button type="submit" class="botao botao--primario botao--grande">Salvar e usar no mapa</button>
                    <button type="button" class="botao botao--secundario" data-fechar>Cancelar</button>
                </form>
            </div>
        </section>

        <section class="folha" id="pcar-excluir-folha" role="dialog" aria-modal="true" aria-labelledby="pcar-excluir-titulo">
            <div class="folha__alca" aria-hidden="true"></div>
            <header class="folha__cabecalho">
                <h2 class="folha__titulo" id="pcar-excluir-titulo">Excluir carro personalizado?</h2>
                <button type="button" class="folha__fechar" data-fechar aria-label="Fechar"><?php echo icone('fechar'); ?></button>
            </header>
            <div class="folha__corpo">
                <p class="cartao__texto">O carro deixará de aparecer na sua lista. Essa ação não pode ser desfeita.</p>
                <form method="post" action="marcas.php" id="pcar-form-excluir">
                    <?php echo etripCsrfCampo(); ?>
                    <input type="hidden" name="acao" value="excluir">
                    <input type="hidden" name="id_publico" id="pcar-excluir-id" value="">
                    <button type="submit" class="botao botao--primario botao--perigo">Excluir carro</button>
                </form>
                <button type="button" class="botao botao--secundario" data-fechar>Cancelar</button>
            </div>
        </section>
    </main>

    <script>
        (function () {
            'use strict';

            function abrirFolha(id) {
                if (window.ETRIP && typeof window.ETRIP.abrirFolha === 'function') {
                    window.ETRIP.abrirFolha(id);
                    return;
                }
                var folha = document.getElementById(id);
                var fundo = document.getElementById('folha-fundo');
                if (folha) { folha.setAttribute('aberto', ''); }
                if (fundo) { fundo.setAttribute('aberto', ''); }
                document.body.style.overflow = 'hidden';
            }

            document.addEventListener('DOMContentLoaded', function () {
                var form = document.getElementById('pcar-form');
                var idPublico = document.getElementById('pcar-id-publico');
                var campos = {
                    marca: 'pcarMarca',
                    modelo: 'pcarModelo',
                    versao: 'pcarVersao',
                    bateria_kwh: 'pcarBateria',
                    autonomia_km: 'pcarAutonomia',
                    consumo_kwh_km: 'pcarConsumo',
                    conector: 'pcarConector',
                    potencia_max_kw: 'pcarPotencia'
                };

                document.querySelectorAll('[data-pcar-editar]').forEach(function (botao) {
                    botao.addEventListener('click', function () {
                        if (!form) { return; }
                        if (idPublico) { idPublico.value = botao.dataset.pcarEditar || ''; }
                        Object.keys(campos).forEach(function (nome) {
                            var campo = form.elements[nome];
                            if (campo) { campo.value = botao.dataset[campos[nome]] || ''; }
                        });
                    });
                });

                var excluirId = document.getElementById('pcar-excluir-id');
                document.querySelectorAll('[data-pcar-excluir]').forEach(function (botao) {
                    botao.addEventListener('click', function () {
                        if (excluirId) { excluirId.value = botao.dataset.pcarExcluir || ''; }
                        abrirFolha('pcar-excluir-folha');
                    });
                });

                if (<?php echo json_encode($abrirFormulario); ?>) {
                    abrirFolha('pcar-form-folha');
                }
            });
        })();
    </script>

    <script src="/assets/js/tema.js"></script>
    <script src="/assets/js/menu.js"></script>
</body>
</html>
