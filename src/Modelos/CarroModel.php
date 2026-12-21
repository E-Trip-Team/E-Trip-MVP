<?php
/**
 * backend/modelos/CarroModel.php — consultas usadas pela nova interface.
 * Toda consulta com parâmetro usa prepared statement.
 */

require_once __DIR__ . '/../Infra/Query.php';

function etripListarMarcasComContagem()
{
    $pdo = conectarBanco();
    $stmt = $pdo->query(
        'SELECT m.id, m.nome, m.logo_caminho, COUNT(DISTINCT c.modelo) AS total_modelos
         FROM marcas m
         LEFT JOIN carros c ON c.marca_id = m.id
         GROUP BY m.id, m.nome, m.logo_caminho
         ORDER BY m.nome'
    );
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function etripBuscarMarca($id)
{
    $pdo = conectarBanco();
    $stmt = $pdo->prepare('SELECT id, nome, logo_caminho FROM marcas WHERE id = ?');
    $stmt->execute([(int) $id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function etripModelosDaMarca($marcaId)
{
    $pdo = conectarBanco();
    $stmt = $pdo->prepare(
        'SELECT DISTINCT modelo FROM carros WHERE marca_id = ? ORDER BY modelo'
    );
    $stmt->execute([(int) $marcaId]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function etripVersoesDoModelo($marcaId, $modelo)
{
    $pdo = conectarBanco();
    $stmt = $pdo->prepare(
        'SELECT id, versao, bateria_kwh, conector, potencia_max_kw, carroceria, caminho_imagem
         FROM carros
         WHERE marca_id = ? AND modelo = ?
         ORDER BY versao'
    );
    $stmt->execute([(int) $marcaId, $modelo]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Busca um carro pelo id.
 *
 * Carros oficiais continuam usando a tabela carros. Carros personalizados
 * usam um identificador textual na sessão (p123, p-1) ou o id negativo
 * devolvido ao restante da aplicação (-123). Nenhuma coluna nova é exigida
 * na tabela carros: os dados ficam em carros_personalizados (migracao_v4.sql).
 */
function etripBuscarCarro($id)
{
    $bruto = is_scalar($id) ? trim((string) $id) : '';
    $numerico = is_numeric($bruto) ? (int) $bruto : 0;

    if (preg_match('/^p-?\d+$/i', $bruto) === 1) {
        return etripBuscarCarroPersonalizado($bruto);
    }

    if ($numerico <= 0) {
        iniciarSessao();
        $publico = $_SESSION['carro_id_publico'] ?? '';
        if (!is_string($publico)) {
            $publico = '';
        }
        // carro_id é numérico (id negativo exposto); carro_id_publico guarda
        // o token estável 'p123' / 'p-1'. Quando os ids batem, o token decide
        // entre um carro da sessão e um carro salvo no banco.
        if ($publico !== '' && preg_match('/^p-?\d+$/i', trim($publico)) === 1) {
            $publico = trim($publico);
            if ($numerico === 0 || etripIdNegativoPersonalizado($publico) === $numerico) {
                return etripBuscarCarroPersonalizado($publico);
            }
        }
        if ($numerico === 0) {
            $daSessao = $_SESSION['carro_id'] ?? '';
            if (is_string($daSessao) && preg_match('/^p-?\d+$/i', trim($daSessao)) === 1) {
                return etripBuscarCarroPersonalizado($daSessao);
            }
        }
        if ($numerico < 0) {
            return etripBuscarCarroPersonalizado($bruto);
        }
    }

    $pdo = conectarBanco();
    $stmt = $pdo->prepare('SELECT * FROM carros WHERE id = ?');
    $stmt->execute([(int) $id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Converte 'p123' em -123 e 'p-1' em -1 (id exposto ao restante do app). */
function etripIdNegativoPersonalizado($identificador)
{
    $bruto = is_scalar($identificador) ? trim((string) $identificador) : '';
    if (preg_match('/^p(-?\d+)$/i', $bruto, $partes) !== 1) {
        return null;
    }
    $numero = (int) $partes[1];
    return $numero > 0 ? -$numero : $numero;
}

function etripNomeCarro($carro)
{
    if (!$carro) {
        return '';
    }
    return trim($carro['marca'] . ' ' . $carro['modelo'] . ' ' . $carro['versao']);
}

function etripImagemCarro($carro)
{
    $caminho = trim($carro['caminho_imagem'] ?? '');
    if ($caminho === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $caminho) || str_starts_with($caminho, '/')) {
        return $caminho;
    }
    return '/' . ltrim($caminho, '/');
}

/* --------------------------------------------------------------------------
   Carros personalizados ("Meu carro não está na lista")

   Logado: linhas em carros_personalizados, filtradas por usuario_id.
   Visitante: itens em $_SESSION['carros_personalizados'].
   Identificador público: 'p' + id do banco (logado) ou 'p-' + sequência da
   sessão (visitante). Para o restante do código o carro expõe id negativo,
   sem colidir com os ids da tabela carros.
   -------------------------------------------------------------------------- */

const ETRIP_CARRO_PERSONALIZADO_IMAGEM = '/assets/img/carros/nonecar.png';

const ETRIP_CARRO_PERSONALIZADO_CONECTORES = ['CCS2', 'Type 2', 'CHAdeMO', 'GB/T'];

const ETRIP_CARRO_PERSONALIZADO_COLUNAS =
    'id, marca, modelo, versao, bateria_kwh, autonomia_km, consumo_kwh_km, conector, potencia_max_kw, caminho_imagem';

/** Número decimal aceitando vírgula como separador; null quando inválido. */
function etripNumeroCarroPersonalizado($valor)
{
    if (is_int($valor) || is_float($valor)) {
        return (float) $valor;
    }
    $texto = trim((string) $valor);
    $texto = str_replace(',', '.', $texto);
    return preg_match('/^\d+(?:\.\d{1,4})?$/', $texto) === 1 ? (float) $texto : null;
}

/** Texto limpo e limitado; o limite também é aplicado no banco (VARCHAR). */
function etripTextoCarroPersonalizado($valor, $limite)
{
    $texto = trim((string) $valor);
    $texto = preg_replace('/\s+/u', ' ', $texto) ?? '';
    return mb_substr($texto, 0, $limite, 'UTF-8');
}

/** Validação no servidor. Devolve ['dados' => array, 'erros' => array]. */
function etripValidarCarroPersonalizado(array $post)
{
    $erros = [];
    $marca = etripTextoCarroPersonalizado($post['marca'] ?? '', 60);
    $modelo = etripTextoCarroPersonalizado($post['modelo'] ?? '', 80);
    $versao = etripTextoCarroPersonalizado($post['versao'] ?? '', 80);
    $bateria = etripNumeroCarroPersonalizado($post['bateria_kwh'] ?? null);
    $potencia = etripNumeroCarroPersonalizado($post['potencia_max_kw'] ?? null);
    $autonomiaBruta = trim((string) ($post['autonomia_km'] ?? ''));
    $consumoBruto = trim((string) ($post['consumo_kwh_km'] ?? ''));
    $conector = trim((string) ($post['conector'] ?? ''));
    $autonomia = null;

    if ($marca === '') {
        $erros[] = 'Informe a marca do carro.';
    }
    if ($modelo === '') {
        $erros[] = 'Informe o modelo do carro.';
    }
    if ($bateria === null || $bateria < 10 || $bateria > 250) {
        $erros[] = 'A bateria deve estar entre 10 e 250 kWh.';
    }
    if ($potencia === null || $potencia < 3 || $potencia > 400) {
        $erros[] = 'A potência máxima de carga deve estar entre 3 e 400 kW.';
    }
    if (!in_array($conector, ETRIP_CARRO_PERSONALIZADO_CONECTORES, true)) {
        $erros[] = 'Escolha um conector válido (CCS2, Type 2, CHAdeMO ou GB/T).';
    }

    if ($autonomiaBruta !== '' && preg_match('/^\d+$/', $autonomiaBruta) === 1) {
        $autonomia = (int) $autonomiaBruta;
    } elseif ($autonomiaBruta !== '') {
        $erros[] = 'A autonomia deve ser um número inteiro de km.';
    }

    // O consumo é opcional: quando a autonomia não foi informada, ele define
    // a autonomia. Quando as duas vêm preenchidas, a autonomia prevalece.
    if ($autonomia === null && $consumoBruto !== '') {
        $consumoInformado = etripNumeroCarroPersonalizado($consumoBruto);
        if ($consumoInformado === null || $consumoInformado <= 0 || $consumoInformado > 5) {
            $erros[] = 'O consumo deve estar entre 0,001 e 5 kWh/km.';
        } elseif ($bateria !== null && $bateria > 0) {
            $autonomia = (int) round($bateria / $consumoInformado);
        }
    }

    if ($autonomia !== null && ($autonomia < 50 || $autonomia > 1000)) {
        $erros[] = 'A autonomia deve estar entre 50 e 1000 km.';
    }
    if ($autonomia === null && $erros === []) {
        $erros[] = 'Informe a autonomia em km ou o consumo em kWh/km.';
    }

    $consumo = null;
    if ($bateria !== null && $autonomia !== null && $autonomia > 0) {
        $consumo = round($bateria / $autonomia, 4);
    }

    return [
        'erros' => $erros,
        'dados' => [
            'marca' => $marca,
            'modelo' => $modelo,
            'versao' => $versao,
            'bateria_kwh' => $bateria,
            'autonomia_km' => $autonomia,
            'consumo_kwh_km' => $consumo,
            'conector' => $conector,
            'potencia_max_kw' => $potencia,
            'caminho_imagem' => ETRIP_CARRO_PERSONALIZADO_IMAGEM,
        ],
    ];
}

/** Mapa de carros personalizados da sessão (visitante). */
function etripCarrosPersonalizadosSessao()
{
    iniciarSessao();
    if (!isset($_SESSION['carros_personalizados']) || !is_array($_SESSION['carros_personalizados'])) {
        $_SESSION['carros_personalizados'] = [];
    }
    return $_SESSION['carros_personalizados'];
}

/** Normaliza uma linha do banco sem exigir colunas novas em carros. */
function etripNormalizarCarroPersonalizadoBanco(array $linha)
{
    $id = (int) $linha['id'];
    $imagem = trim((string) ($linha['caminho_imagem'] ?? ''));
    return [
        'id' => -$id,
        'id_publico' => 'p' . $id,
        'db_id' => $id,
        'usuario_id' => (int) ($linha['usuario_id'] ?? 0),
        'marca' => (string) ($linha['marca'] ?? ''),
        'modelo' => (string) ($linha['modelo'] ?? ''),
        'versao' => (string) ($linha['versao'] ?? ''),
        'bateria_kwh' => (float) ($linha['bateria_kwh'] ?? 0),
        'autonomia_km' => (int) ($linha['autonomia_km'] ?? 0),
        'consumo_kwh_km' => (float) ($linha['consumo_kwh_km'] ?? 0),
        'conector' => (string) ($linha['conector'] ?? ''),
        'potencia_max_kw' => (float) ($linha['potencia_max_kw'] ?? 0),
        'caminho_imagem' => $imagem !== '' ? $imagem : ETRIP_CARRO_PERSONALIZADO_IMAGEM,
        'personalizado' => 1,
    ];
}

/** Carros do usuário logado: somente os dele, nunca as marcas oficiais. */
function etripListarCarrosPersonalizados($usuarioId)
{
    $pdo = conectarBanco();
    $stmt = $pdo->prepare(
        'SELECT usuario_id, ' . ETRIP_CARRO_PERSONALIZADO_COLUNAS . '
         FROM carros_personalizados
         WHERE usuario_id = ? AND personalizado = 1
         ORDER BY atualizado_em DESC, id DESC'
    );
    $stmt->execute([(int) $usuarioId]);
    $carros = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
        $carros[] = etripNormalizarCarroPersonalizadoBanco($linha);
    }
    return $carros;
}

/** Busca um personalizado do banco desde que pertença ao usuário logado. */
function etripBuscarCarroPersonalizadoBanco($id)
{
    if (!usuarioLogado()) {
        return null;
    }
    $pdo = conectarBanco();
    $stmt = $pdo->prepare(
        'SELECT usuario_id, ' . ETRIP_CARRO_PERSONALIZADO_COLUNAS . '
         FROM carros_personalizados
         WHERE id = ? AND usuario_id = ? AND personalizado = 1'
    );
    $stmt->execute([(int) $id, idUsuarioLogado()]);
    $linha = $stmt->fetch(PDO::FETCH_ASSOC);
    return $linha ? etripNormalizarCarroPersonalizadoBanco($linha) : null;
}

/**
 * Resolve identificadores 'p123', 'p-1', -123 ou 123 (id do banco) para um
 * carro personalizado. Nunca devolve carros de outro usuário.
 */
function etripBuscarCarroPersonalizado($identificador)
{
    iniciarSessao();
    $bruto = is_scalar($identificador) ? trim((string) $identificador) : '';
    $mapa = etripCarrosPersonalizadosSessao();

    if (preg_match('/^p(-?\d+)$/i', $bruto, $partes) === 1) {
        $chave = 'p' . (int) $partes[1];
        if (isset($mapa[$chave]) && is_array($mapa[$chave])) {
            return $mapa[$chave];
        }
        return (int) $partes[1] > 0 ? etripBuscarCarroPersonalizadoBanco((int) $partes[1]) : null;
    }

    if (preg_match('/^-(\d+)$/', $bruto, $partes) === 1) {
        $chave = 'p-' . (int) $partes[1];
        if (isset($mapa[$chave]) && is_array($mapa[$chave])) {
            return $mapa[$chave];
        }
        return etripBuscarCarroPersonalizadoBanco((int) $partes[1]);
    }

    return null;
}

/** Grava (insert ou update) um personalizado do usuário logado. */
function etripGravarCarroPersonalizadoBanco(array $dados, $usuarioId, $id = null)
{
    $colunas = [
        'marca' => $dados['marca'],
        'modelo' => $dados['modelo'],
        'versao' => $dados['versao'],
        'bateria_kwh' => $dados['bateria_kwh'],
        'autonomia_km' => $dados['autonomia_km'],
        'consumo_kwh_km' => $dados['consumo_kwh_km'],
        'conector' => $dados['conector'],
        'potencia_max_kw' => $dados['potencia_max_kw'],
        'caminho_imagem' => $dados['caminho_imagem'],
    ];
    $pdo = conectarBanco();

    if ($id !== null) {
        $sql = 'UPDATE carros_personalizados
                SET marca = ?, modelo = ?, versao = ?, bateria_kwh = ?, autonomia_km = ?,
                    consumo_kwh_km = ?, conector = ?, potencia_max_kw = ?, caminho_imagem = ?
                WHERE id = ? AND usuario_id = ? AND personalizado = 1';
        $parametros = array_values($colunas);
        $parametros[] = (int) $id;
        $parametros[] = (int) $usuarioId;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($parametros);
        return (int) $id;
    }

    $sql = 'INSERT INTO carros_personalizados
            (usuario_id, personalizado, marca, modelo, versao, bateria_kwh, autonomia_km,
             consumo_kwh_km, conector, potencia_max_kw, caminho_imagem)
            VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $parametros = [(int) $usuarioId];
    $parametros = array_merge($parametros, array_values($colunas));
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    return (int) $pdo->lastInsertId();
}

function etripExcluirCarroPersonalizadoBanco($id, $usuarioId)
{
    $stmt = conectarBanco()->prepare(
        'DELETE FROM carros_personalizados
         WHERE id = ? AND usuario_id = ? AND personalizado = 1'
    );
    $stmt->execute([(int) $id, (int) $usuarioId]);
    return $stmt->rowCount() > 0;
}

/** Guarda um personalizado de visitante apenas na sessão. */
function etripSalvarCarroPersonalizadoSessao(array $dados, $idPublico = null)
{
    iniciarSessao();
    $mapa = etripCarrosPersonalizadosSessao();

    if ($idPublico === null) {
        $sequencia = isset($_SESSION['pcarro_seq']) ? (int) $_SESSION['pcarro_seq'] + 1 : 1;
        $_SESSION['pcarro_seq'] = $sequencia;
        $idPublico = 'p-' . $sequencia;
    }

    $carro = array_merge($dados, [
        'id' => (int) str_replace('p-', '-', $idPublico),
        'id_publico' => $idPublico,
        'db_id' => null,
        'personalizado' => 1,
    ]);
    $mapa[$idPublico] = $carro;
    $_SESSION['carros_personalizados'] = $mapa;
    return $carro;
}

function etripExcluirCarroPersonalizadoSessao($idPublico)
{
    iniciarSessao();
    $mapa = etripCarrosPersonalizadosSessao();
    $chave = is_scalar($idPublico) ? trim((string) $idPublico) : '';
    if ($chave === '' || !isset($mapa[$chave])) {
        return false;
    }
    unset($mapa[$chave]);
    $_SESSION['carros_personalizados'] = $mapa;
    return true;
}

/**
 * Seleciona o personalizado. Mantém carro_id numérico (compatível com
 * carroSelecionadoId()/api de cálculo) e guarda o token textual estável
 * em carro_id_publico para diferenciar sessão de banco.
 */
function etripSelecionarCarroPersonalizado($carro)
{
    selecionarCarro(
        (int) ($carro['id'] ?? 0),
        etripNomeCarro($carro),
        etripImagemCarro($carro)
    );
    $_SESSION['carro_id_publico'] = (string) ($carro['id_publico'] ?? '');
}
