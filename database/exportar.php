<?php
/**
 * exportar.php — gera dumps SQL portáteis do banco de dados do ETRIP.
 *
 * Uso (na raiz do projeto):
 *   php database/exportar.php
 *   php database/exportar.php --tipo=seed
 *   php database/exportar.php --tipo=completo
 *   php database/exportar.php --dir=/caminho/de/saida
 *
 * A conexão vem exclusivamente de conectarBanco() (src/Infra/Query.php),
 * carregada via bootstrap.php. Este script NÃO aceita host, usuário ou senha
 * por argumento de linha de comando e NÃO imprime credenciais.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Execução permitida apenas por linha de comando (CLI).\n");
}

date_default_timezone_set('America/Sao_Paulo');

function etripAjuda(): void
{
    echo "ETRIP - exportação de dumps SQL portáteis\n\n";
    echo "Uso: php database/exportar.php [opções]\n\n";
    echo "Opções:\n";
    echo "  --tipo=ambos|completo|seed   Qual dump gerar (padrão: ambos)\n";
    echo "  --completo                   Atalho para --tipo=completo\n";
    echo "  --seed                       Atalho para --tipo=seed\n";
    echo "  --dir=CAMINHO                Pasta de saída (padrão: database/)\n";
    echo "  --ajuda                      Mostra esta ajuda\n\n";
    echo "Host, banco, usuário e senha são lidos apenas de src/Infra/Query.php.\n";
    echo "Nenhuma credencial deve ser passada por argumento.\n";
}

function etripIdentificador(string $nome): string
{
    return '`' . str_replace('`', '``', $nome) . '`';
}

/** Remove DEFINER e força SQL SECURITY INVOKER para tornar a VIEW portátil. */
function etripViewPortatil(string $sql): string
{
    $sql = rtrim(trim($sql), "; \t\n\r\0\x0B");
    $sql = preg_replace(
        '/\s+DEFINER\s*=\s*(?:`[^`]*`|[^\s@]+)\s*@\s*(?:`[^`]*`|\S+)/i',
        '',
        $sql
    ) ?? $sql;

    if (preg_match('/SQL\s+SECURITY\s+DEFINER/i', $sql)) {
        $sql = preg_replace('/SQL\s+SECURITY\s+DEFINER/i', 'SQL SECURITY INVOKER', $sql) ?? $sql;
    } elseif (!preg_match('/SQL\s+SECURITY\s+INVOKER/i', $sql)) {
        $sql = preg_replace('/\bVIEW\b/i', 'SQL SECURITY INVOKER VIEW', $sql, 1) ?? $sql;
    }

    return $sql . ";\n";
}

/** Tipos numéricos do MySQL cujos valores devem sair sem aspas no INSERT. */
function etripEhNumerico(string $tipo): bool
{
    return in_array(
        strtolower($tipo),
        ['int', 'integer', 'tinyint', 'smallint', 'mediumint', 'bigint',
            'decimal', 'numeric', 'float', 'double', 'real', 'year', 'bit'],
        true
    );
}

/** Retorna [COLUMN_NAME => DATA_TYPE] de uma tabela do banco atual. */
function etripTiposColunas(PDO $pdo, string $tabela): array
{
    $stmt = $pdo->prepare(
        'SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS '
        . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION'
    );
    $stmt->execute([$tabela]);
    $tipos = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $coluna) {
        $tipos[$coluna['COLUMN_NAME']] = (string) $coluna['DATA_TYPE'];
    }
    return $tipos;
}

/** Formata um valor para INSERT, com escape seguro via PDO::quote. */
function etripValorSql(PDO $pdo, $valor, string $tipo): string
{
    if ($valor === null) {
        return 'NULL';
    }
    if (etripEhNumerico($tipo)) {
        return (string) $valor;
    }
    if (is_resource($valor)) {
        $valor = stream_get_contents($valor);
    }
    $valor = (string) $valor;
    // Dados binários (ou inválidos em UTF-8) saem como literal hexadecimal.
    if (
        !mb_check_encoding($valor, 'UTF-8')
        || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $valor) === 1
    ) {
        return '0x' . bin2hex($valor);
    }
    return $pdo->quote($valor);
}

/** Gera a seção de estrutura + dados de uma tabela. */
function etripDumpTabela(PDO $pdo, string $tabela, bool $incluirDados, array $tipos): string
{
    $ident = etripIdentificador($tabela);
    $criar = $pdo->query('SHOW CREATE TABLE ' . $ident)->fetch(PDO::FETCH_ASSOC);
    if ($criar === false || !isset($criar['Create Table'])) {
        throw new RuntimeException('Não foi possível ler a estrutura de uma tabela.');
    }
    $sql = "-- --------------------------------------------------------\n";
    $sql .= "-- Estrutura: {$tabela}\n";
    $sql .= "-- --------------------------------------------------------\n";
    $sql .= rtrim(trim((string) $criar['Create Table']), "; \t\n\r\0\x0B") . ";\n\n";

    if (!$incluirDados) {
        return $sql . "-- Dados de {$tabela}: OMITIDOS nesta versão.\n\n";
    }

    $stmt = $pdo->query('SELECT * FROM ' . $ident);
    $colunas = [];
    $totalColunas = $stmt->columnCount();
    for ($i = 0; $i < $totalColunas; $i++) {
        $meta = $stmt->getColumnMeta($i);
        $colunas[] = (string) ($meta['name'] ?? '');
    }
    $linhas = $stmt->fetchAll(PDO::FETCH_NUM);
    $quantidade = count($linhas);
    $sql .= "-- Dados: {$tabela} ({$quantidade} linhas)\n";
    if ($quantidade === 0) {
        return $sql . "\n";
    }

    $listaColunas = implode(', ', array_map(static fn($c) => etripIdentificador($c), $colunas));
    $sql .= 'INSERT INTO ' . $ident . ' (' . $listaColunas . ") VALUES\n";
    $registros = [];
    foreach ($linhas as $linha) {
        $valores = [];
        foreach ($linha as $indice => $valor) {
            $nomeColuna = $colunas[$indice];
            $valores[] = etripValorSql($pdo, $valor, $tipos[$nomeColuna] ?? 'varchar');
        }
        $registros[] = '(' . implode(', ', $valores) . ')';
    }
    $sql .= implode(",\n", $registros) . ";\n\n";
    return $sql;
}

/** Grava o dump em arquivo temporário e troca o destino só ao concluir. */
function etripGravarArquivo(string $caminho, string $conteudo): void
{
    $temporario = $caminho . '.tmp';
    $handle = @fopen($temporario, 'wb');
    if ($handle === false) {
        throw new RuntimeException('Não foi possível criar o arquivo de saída.');
    }
    try {
        if (fwrite($handle, $conteudo) === false) {
            throw new RuntimeException('Não foi possível escrever o dump.');
        }
        fclose($handle);
        $handle = null;
        if (!rename($temporario, $caminho)) {
            throw new RuntimeException('Não foi possível finalizar o arquivo de saída.');
        }
    } finally {
        if ($handle !== null) {
            fclose($handle);
        }
        if (is_file($temporario)) {
            @unlink($temporario);
        }
    }
}

/** Monta e escreve um dos dois dumps suportados. */
function etripGerarDump(PDO $pdo, string $tipo, string $diretorio, array $tabelas, array $views, array $tiposPorTabela): string
{
    $banco = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    $versaoMysql = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    $ehCompleto = $tipo === 'completo';
    $omitidas = ['cache_api', 'historico_simulacoes', 'limite_requisicoes', 'usuarios'];

    $descricao = $ehCompleto
        ? 'COMPLETO (estrutura + todos os dados). CONTÉM DADOS REAIS DE USUÁRIOS - uso pessoal.'
        : 'ESTRUTURA + SEED DE CATÁLOGO (sem usuarios, sem histórico, sem cache, sem limites de requisição)';
    $arquivo = $ehCompleto ? 'etrip_completo.sql' : 'etrip_estrutura_e_seed.sql';

    $sql = "-- ETRIP - dump SQL portátil\n";
    $sql .= '-- Gerado em: ' . date('Y-m-d H:i:s P') . "\n";
    $sql .= "-- Banco: {$banco}\n";
    $sql .= "-- MySQL: {$versaoMysql}\n";
    $sql .= "-- Tipo: {$descricao}\n";
    $sql .= "--\n";
    $sql .= "-- Importação: crie o banco com utf8mb4 e importe este arquivo.\n";
    $sql .= "-- Este arquivo NÃO contém host, usuário ou senha.\n\n";
    $sql .= "SET NAMES utf8mb4;\n";
    $sql .= "SET time_zone = \"+00:00\";\n";
    $sql .= "SET foreign_key_checks = 0;\n";
    $sql .= "SET sql_mode = \"NO_AUTO_VALUE_ON_ZERO\";\n";
    $sql .= "SET UNIQUE_CHECKS = 0;\n\n";
    $sql .= 'CREATE DATABASE IF NOT EXISTS ' . etripIdentificador($banco)
        . " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n";
    $sql .= 'USE ' . etripIdentificador($banco) . ";\n\n";

    foreach ($views as $view) {
        $sql .= 'DROP VIEW IF EXISTS ' . etripIdentificador($view) . ";\n";
    }
    foreach ($tabelas as $tabela) {
        $sql .= 'DROP TABLE IF EXISTS ' . etripIdentificador($tabela) . ";\n";
    }
    $sql .= "\n";

    foreach ($tabelas as $tabela) {
        $incluirDados = $ehCompleto || !in_array($tabela, $omitidas, true);
        $sql .= etripDumpTabela($pdo, $tabela, $incluirDados, $tiposPorTabela[$tabela] ?? []);
    }

    foreach ($views as $view) {
        $criar = $pdo->query('SHOW CREATE VIEW ' . etripIdentificador($view))->fetch(PDO::FETCH_ASSOC);
        if ($criar === false || !isset($criar['Create View'])) {
            throw new RuntimeException('Não foi possível ler a estrutura de uma view.');
        }
        $sql .= "-- --------------------------------------------------------\n";
        $sql .= "-- View: {$view}\n";
        $sql .= "-- --------------------------------------------------------\n";
        $sql .= 'DROP VIEW IF EXISTS ' . etripIdentificador($view) . ";\n";
        $sql .= etripViewPortatil((string) $criar['Create View']) . "\n";
    }

    $sql .= "SET foreign_key_checks = 1;\n";
    $sql .= "SET UNIQUE_CHECKS = 1;\n\n";
    $sql .= "-- Fim do dump.\n";

    $caminho = rtrim($diretorio, '/\\') . DIRECTORY_SEPARATOR . $arquivo;
    etripGravarArquivo($caminho, $sql);
    return $caminho;
}

// ---------------------------------------------------------------------------
// Linha de comando
// ---------------------------------------------------------------------------
$tipo = 'ambos';
$diretorio = __DIR__;

foreach (array_slice($argv, 1) as $argumento) {
    if ($argumento === '--ajuda' || $argumento === '--help') {
        etripAjuda();
        exit(0);
    }
    if ($argumento === '--completo') {
        $tipo = 'completo';
        continue;
    }
    if ($argumento === '--seed') {
        $tipo = 'seed';
        continue;
    }
    if (str_starts_with($argumento, '--tipo=')) {
        $valor = substr($argumento, strlen('--tipo='));
        if (!in_array($valor, ['ambos', 'completo', 'seed'], true)) {
            fwrite(STDERR, "Valor inválido para --tipo. Execute --ajuda.\n");
            exit(1);
        }
        $tipo = $valor;
        continue;
    }
    if (str_starts_with($argumento, '--dir=')) {
        $valor = substr($argumento, strlen('--dir='));
        if ($valor === '') {
            fwrite(STDERR, "Pasta de saída vazia. Execute --ajuda.\n");
            exit(1);
        }
        $diretorio = $valor;
        continue;
    }
    // Nunca ecoa o argumento recebido: ele pode conter uma credencial.
    fwrite(STDERR, "Opção não reconhecida. Execute --ajuda.\n");
    exit(1);
}

if (!is_dir($diretorio) && !@mkdir($diretorio, 0775, true) && !is_dir($diretorio)) {
    fwrite(STDERR, "Não foi possível usar a pasta de saída informada.\n");
    exit(1);
}

require_once dirname(__DIR__) . '/bootstrap.php';

try {
    $pdo = conectarBanco();
} catch (Throwable $e) {
    fwrite(STDERR, "Não foi possível conectar ao banco. Verifique o MySQL e os ajustes em src/Infra/Query.php.\n");
    exit(1);
}

try {
    $objetos = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
    $tabelas = [];
    $views = [];
    foreach ($objetos as $objeto) {
        $nome = (string) $objeto[0];
        $tipoObjeto = strtoupper((string) $objeto[1]);
        if ($tipoObjeto === 'VIEW') {
            $views[] = $nome;
        } else {
            $tabelas[] = $nome;
        }
    }
    sort($tabelas, SORT_STRING);
    sort($views, SORT_STRING);

    $tiposPorTabela = [];
    foreach ($tabelas as $tabela) {
        $tiposPorTabela[$tabela] = etripTiposColunas($pdo, $tabela);
    }

    $tiposDump = $tipo === 'ambos' ? ['completo', 'seed'] : [$tipo];
    foreach ($tiposDump as $umTipo) {
        $caminho = etripGerarDump($pdo, $umTipo, $diretorio, $tabelas, $views, $tiposPorTabela);
        echo 'Dump gerado: ' . basename($caminho) . "\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, "Falha ao gerar o dump. Nenhuma credencial foi exibida.\n");
    exit(1);
}
