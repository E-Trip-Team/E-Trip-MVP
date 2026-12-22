# Banco de dados — importação em outro computador

Este guia explica como levar o banco do ETRIP para outra máquina, sem expor host, usuário ou senha do MySQL.

## 1. Qual arquivo importar

| Arquivo | Conteúdo | Quando usar |
|---|---|---|
| `database/etrip_estrutura_e_seed.sql` | Estrutura completa (8 tabelas + view `simulacoes`) e dados de catálogo: `marcas`, `carros`, `postos_recarga` e `configuracoes`. **Sem** usuários, histórico, cache nem limites de requisição. | **Recomendado** para subir o projeto do zero em outro computador. |
| `database/etrip_completo.sql` | Estrutura + **todos** os dados atuais, incluindo contas reais (e-mails e hashes de senha), histórico de simulações, cache de APIs e limites. | Somente para uso pessoal, backup ou continuar exatamente do estado atual. |

**Aviso de segurança:** `etrip_completo.sql` contém dados reais de usuários (e-mails e hashes de senha) e histórico. Não compartilhe, não publique em repositório aberto e não envie por e-mail. O dump de seed foi feito justamente para evitar isso.

Nenhum dos dois arquivos contém host, usuário ou senha de acesso ao MySQL, e a view `simulacoes` é exportada sem `DEFINER` (com `SQL SECURITY INVOKER`), para funcionar em qualquer instalação.

## 2. Pré-requisitos

- PHP 8.x com extensões `pdo_mysql`, `curl` e `mbstring`
- MySQL 8.0 ou superior
- Opcional: MySQL Workbench ou phpMyAdmin
- Navegador moderno

## 3. Copie/clone o projeto inteiro

Mantenha a estrutura de pastas completa, em especial `assets/` (imagens, CSS, JS e Leaflet local), `database/`, `config/`, `src/`, `backend/`, `public/`, `App/`, `SQL/` e os arquivos da raiz (`bootstrap.php`, `router.php`, `index.php`, `auth.php`, `Resultado.php`, `README.md`).

## 4. Crie o banco de dados

Use **charset `utf8mb4`** e **collation `utf8mb4_unicode_ci`**. O nome sugerido é `etrip`.

**Pela linha de comando** (a senha será pedida interativamente):

```bash
mysql -u SEU_USUARIO -p -e "CREATE DATABASE IF NOT EXISTS etrip CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

**Pelo MySQL Workbench:** abra a conexão → menu *Server* → *Create Schema* (ou aba *Schemas* → botão direito → *Create Schema*), nome `etrip`, *Default Character Set* `utf8mb4`, *Default Collation* `utf8mb4_unicode_ci` → *Apply*.

**Pelo phpMyAdmin:** aba *Databases* → *Create database*, nome `etrip`, collation `utf8mb4_unicode_ci` → *Create*.

> Os arquivos `.sql` já incluem `CREATE DATABASE IF NOT EXISTS \`etrip\`` e `USE \`etrip\``. Se quiser dar outro nome ao banco, altere **essas duas linhas** no arquivo antes de importar (e ajuste `$dbname` no passo 6). Se mantiver `etrip`, não precisa editar nada.

## 5. Importe o SQL

### Opção A — linha de comando (recomendado, especially para o dump completo)

Na raiz do projeto:

```bash
mysql -u SEU_USUARIO -p etrip < database/etrip_estrutura_e_seed.sql
```

Para o dump completo (uso pessoal):

```bash
mysql -u SEU_USUARIO -p etrip < database/etrip_completo.sql
```

Use `-p` **sem a senha colada**: `mysql -pSUA_SENHA` grava a senha no histórico do terminal. O comando pede a senha de forma interativa.

### Opção B — phpMyAdmin

1. Selecione o banco `etrip` no menu lateral.
2. Aba **Import** → *Choose file* → selecione `database/etrip_estrutura_e_seed.sql` (ou `etrip_completo.sql`).
3. Confirme o charset `utf8mb4` (ou `-auto-`) e clique em **Go**.
4. Se o arquivo completo for grande demais, aumente `upload_max_filesize`, `post_max_size` e `max_execution_time` no `php.ini`, ou use a linha de comando (Opção A).

### Opção C — MySQL Workbench

1. Menu **Server** → **Data Import**.
2. Selecione *Import from Self-Contained File* e escolha o arquivo `.sql`.
3. Em *Default Target Schema*, selecione `etrip`.
4. Clique em **Start Import** e aguarde o log terminar sem erros.

### Conferência após a importação

```bash
mysql -u SEU_USUARIO -p -e "USE etrip; SHOW FULL TABLES; SELECT COUNT(*) AS carros FROM carros; SELECT COUNT(*) AS marcas FROM marcas; SELECT COUNT(*) AS postos FROM postos_recarga;"
```

Esperado: **8 tabelas base + 1 view `simulacoes`**; `carros = 33`, `marcas = 12`, `postos_recarga = 42`, `configuracoes = 1`. No dump de seed, `usuarios`, `historico_simulacoes`, `cache_api` e `limite_requisicoes` têm `0` linhas. No dump completo, os dados de origem são preservados integralmente.

## 6. Ajuste a conexão em `src/Infra/Query.php`

Abra `src/Infra/Query.php` e edite apenas as quatro variáveis locais dentro de `conectarBanco()`:

- `$host` — endereço do MySQL (por exemplo `localhost` ou `127.0.0.1`; se usar outra porta, `127.0.0.1:3307`)
- `$dbname` — nome do banco criado (`etrip`, ou o nome que você escolheu)
- `$usuario` — usuário do MySQL com permissão sobre esse banco
- `$senha` — senha desse usuário

O restante da função (PDO com `charset=utf8mb4` e `ERRMODE_EXCEPTION`) já está pronto e não precisa mudar. **Não compartilhe nem commite esse arquivo com credenciais reais** — ele é ajuste local de cada máquina.

Teste rápido na raiz do projeto:

```bash
php -r 'require "bootstrap.php"; $pdo = conectarBanco(); echo count($pdo->query("SHOW FULL TABLES")->fetchAll()), " tabelas/views acessíveis\n";'
```

## 7. Chaves de API (`config/chaves.php`, opcional)

`config/chaves.php` está listado no `.gitignore` para não acompanhar novos clones. Crie o arquivo apenas se quiser usar APIs externas:

```php
<?php
// Chaves opcionais — substitua pelos seus valores reais.
define('ORS_KEY', 'SUA_CHAVE_OPENROUTESERVICE');
define('OCM_KEY', 'SUA_CHAVE_OPENCHARGEMAP');

// Opcional: provedor próprio de tiles (use {key} no lugar da chave na URL).
// define('TILES_URL', 'https://seu-provedor/{key}/{z}/{x}/{y}.png');
// define('TILES_KEY', 'SUA_CHAVE_TILES');
// define('TILES_ATTRIBUTION', 'Atribuição do provedor');
// define('TILES_MAX_ZOOM', 19);
```

**Sem chaves o aplicativo continua funcionando** com o fallback local (7 cidades do Espírito Santo, postos cadastrados e geocoding limitado) e exibe um aviso na tela. As chaves nunca são enviadas ao navegador, nem gravadas em logs, HTML ou JSON.

## 8. Confira as imagens

Verifique se a pasta `assets/` veio completa:

- `assets/img/` — logotipos do ETRIP e do grupo SGX
- `assets/img/carrosimg/` — imagens dos carros do catálogo (referenciadas em `carros.caminho_imagem`)
- `assets/img/marcas/` — logos das marcas exibidas em `marcas.php` e `modelos.php`
- `assets/img/carros/` — imagem padrão (`nonecar.png`) para carros personalizados

Se alguma pasta faltar, as telas carregam mas os carros/marcas ficam sem imagem. Copie a pasta `assets/` inteira do repositório.

## 9. Crie o primeiro administrador

O dump de seed **não inclui nenhum usuário nem administrador** (por segurança).

1. Inicie o sistema (passo 10) e cadastre sua conta em `/cadastro.php`, com e-mail e senha. O sistema grava a senha com hash (`password_hash`), nunca em texto puro.
2. Promova a conta a administradora no MySQL:

```sql
UPDATE usuarios SET is_admin = 1 WHERE email = 'seuemail@exemplo.com';
```

3. Faça login novamente (ou recarregue a página). O link **Admin** aparecerá no menu, permitindo gerenciar modo teste, marcas, carros e usuários.

> Se precisar criar um usuário direto por SQL, **nunca** insira a senha em texto puro: gere o hash com `php -r "echo password_hash('SUA_SENHA', PASSWORD_DEFAULT), PHP_EOL;"` e use o hash gerado no campo `senha_hash`.

## 10. Rode o projeto

Na raiz do projeto:

```bash
php -S 127.0.0.1:8000 router.php
```

Abra `http://127.0.0.1:8000` no navegador. Em Apache/Nginx, aponte o *document root* para a raiz do projeto: `/` já decide a página inicial (`login.php`, `marcas.php` ou `index.php`) via `index.php` / `router.php`.

## 11. Regenerar os dumps quando o banco mudar

```bash
php database/exportar.php              # gera os dois arquivos
php database/exportar.php --tipo=seed  # só o dump de catálogo
php database/exportar.php --tipo=completo
php database/exportar.php --dir=/pasta/de/saida
```

O script usa a conexão existente (`bootstrap.php` → `conectarBanco()`), **não aceita nem imprime senha**, mantém o cabeçalho portátil (data, banco, versão do MySQL, `SET NAMES utf8mb4`), omite dados sensíveis no seed e remove `DEFINER` da view `simulacoes`. Os arquivos em `database/` são sobrescritos — faça backup antes se precisar preservar uma versão anterior.

> **Atenção:** `SQL/migracao_v4.sql` (carros personalizados) está escrita mas **não foi executada** no banco original. Não a execute sem backup recente e revisão explícita.

## 12. Problemas comuns

| Sintoma | Verificação |
|---|---|
| `Access denied for user` | Ajuste `$usuario`/`$senha` em `src/Infra/Query.php` e conceda permissões ao usuário no banco (`GRANT ALL PRIVILEGES ON etrip.* TO ...`). |
| `Unknown database 'etrip'` | Crie o banco (passo 4) ou garanta que o usuário tem permissão para `CREATE DATABASE`, já que o dump cria o banco. |
| Erro em `simulacoes` / `DEFINER` | Use os dumps gerados por `database/exportar.php` (sem `DEFINER`, `SQL SECURITY INVOKER`) ou remova a cláusula `DEFINER` manualmente. |
| Acentos quebrados (`Ibiraçu`, `Vitória`) | Confira charset `utf8mb4` / collation `utf8mb4_unicode_ci`, `SET NAMES utf8mb4` e que o arquivo `.sql` está em UTF-8 sem BOM. |
| Carros/logos sem imagem | Copie a pasta `assets/` completa (passo 8). |
| phpMyAdmin recusa o arquivo completo | Importe pela linha de comando ou aumente os limites de upload no `php.ini`. |
