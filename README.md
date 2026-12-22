# ETRIP

Sistema de planejamento de viagem para carros elétricos no Espírito Santo.

Projeto desenvolvido para a feira de tecnologia da escola — Ensino Médio Técnico em Informática para Internet (1º IM01-EMI-IPI). Marca/assinatura do grupo: **SGX**.

**Prazo de entrega:** 13/11

---

## Instalação passo a passo (em outro computador)

> Guia rápido para rodar o ETRIP do zero. Detalhes e solução de problemas também estão em `database/LEIA-ME.md`.

**1. Pré-requisitos**
- PHP 8.x com `pdo_mysql`, `curl` e `mbstring`
- MySQL 8.0+
- Opcional: MySQL Workbench ou phpMyAdmin
- Navegador moderno

**2. Copie/clone o projeto**
Mantenha todas as pastas, principalmente `assets/` (imagens, CSS, JS e Leaflet local), `database/`, `config/`, `src/`, `backend/`, `public/`, `App/` e `SQL/`.

**3. Crie o banco de dados**
Charset `utf8mb4`, collation `utf8mb4_unicode_ci`, nome sugerido `etrip`:

```bash
mysql -u SEU_USUARIO -p -e "CREATE DATABASE IF NOT EXISTS etrip CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

No Workbench: *Server → Create Schema* (`etrip`, `utf8mb4` / `utf8mb4_unicode_ci`). No phpMyAdmin: *Databases → Create database*.

**4. Importe o SQL**
Escolha um dos dois arquivos de `database/`:
- `etrip_estrutura_e_seed.sql` — **recomendado para subir do zero**: estrutura + catálogo (`marcas`, `carros`, `postos_recarga`, `configuracoes`); sem usuários nem histórico.
- `etrip_completo.sql` — **uso pessoal**: contém estrutura + todos os dados reais (e-mails, hashes de senha, histórico, cache). Não compartilhe.

Pela linha de comando (a senha é pedida interativamente; não use `-pSUA_SENHA`):

```bash
mysql -u SEU_USUARIO -p etrip < database/etrip_estrutura_e_seed.sql
```

Pelo phpMyAdmin: selecione `etrip` → aba **Import** → escolha o `.sql` → charset `utf8mb4` → **Go**.
Pelo Workbench: **Server → Data Import** → *Import from Self-Contained File* → selecione o `.sql` → *Default Target Schema*: `etrip` → **Start Import**.

> Os `.sql` já trazem `CREATE DATABASE IF NOT EXISTS \`etrip\`` e `USE \`etrip\``. Para usar outro nome de banco, altere essas duas linhas antes de importar e ajuste `$dbname` no passo 5.

Conferência: `carros = 33`, `marcas = 12`, `postos_recarga = 42`, `configuracoes = 1` e a view `simulacoes` presente.

**5. Ajuste a conexão com o MySQL em `src/Infra/Query.php`**
Abra `src/Infra/Query.php` e edite somente as quatro variáveis de `conectarBanco()` para a sua máquina: `$host` (ex.: `localhost` ou `127.0.0.1`), `$dbname` (nome do banco, ex.: `etrip`), `$usuario` e `$senha` do seu MySQL. Não altere o PDO (`charset=utf8mb4`) e **não coloque essas credenciais em logs, commits ou arquivos compartilhados**.

**6. Onde colocar as chaves e API keys (`config/chaves.php`)**
Crie o arquivo `config/chaves.php` na pasta `config/` (ele está no `.gitignore`, para não ir para o Git) com as chaves que você obtiver nos provedores:

```php
<?php
// OpenRouteService (geocoding, autocomplete e rotas): https://openrouteservice.org/dev/#/signup
define('ORS_KEY', 'SUA_CHAVE_ORS');

// Open Charge Map (carregadores próximos): https://openchargemap.org/site/develop/api
define('OCM_KEY', 'SUA_CHAVE_OCM');

// Opcional: provedor próprio de tiles de mapa (use {key} na URL)
// define('TILES_URL', 'https://seu-provedor/{key}/{z}/{x}/{y}.png');
// define('TILES_KEY', 'SUA_CHAVE_TILES');
// define('TILES_ATTRIBUTION', 'Atribuição do provedor');
// define('TILES_MAX_ZOOM', 19);
```

- `ORS_KEY` — rotas e busca de endereços (`api/calcular.php`, `api/geocoding.php`).
- `OCM_KEY` — postos de recarga reais da região (`api/postos.php`).
- `TILES_KEY` / `TILES_URL` — só se usar um provedor de mapa próprio; sem isso, o Leaflet usa os tiles padrão do OSM.

**Sem chaves o sistema continua funcionando** com fallback local (7 cidades do ES, postos cadastrados) e avisa na tela. As chaves nunca são enviadas ao navegador nem gravadas em logs/JSON/HTML.

**7. Confira as imagens**
Verifique `assets/img/`, `assets/img/carrosimg/` (fotos dos carros), `assets/img/marcas/` (logos) e `assets/img/carros/` (`nonecar.png` padrão). Se faltar alguma, copie a pasta `assets/` inteira.

**8. Crie o primeiro administrador**
O dump de seed não cria usuários. Acesse `/cadastro.php`, crie sua conta e promova-a no MySQL:

```sql
UPDATE usuarios SET is_admin = 1 WHERE email = 'seuemail@exemplo.com';
```

Depois faça login novamente: o link **Admin** aparece no menu. Nunca insira senha em texto puro via SQL; o cadastro já salva o hash.

**9. Rode o projeto**
Na raiz:

```bash
php -S 127.0.0.1:8000 router.php
```

Abra `http://127.0.0.1:8000`. Para regenerar os dumps quando o banco mudar: `php database/exportar.php` (sem passar senha por argumento).

---

## Etapa A + Etapa 2 — versão atual (branch `nova-fase`)

> A Etapa A criou a casca mobile-first. A Etapa 2 trocou o placeholder por mapa Leaflet e ligou o cálculo a OpenRouteService e Open Charge Map, com cache no MySQL e fallback local avisado. A Etapa 3 unificou o cálculo em `CalculoServico` e acrescentou planejamento de múltiplas paradas, com piso de 10% de reserva, cartões, linha do tempo e carregadores da região no mapa. `Resultado.php` agora delega ao cálculo único; a branch `versao-estavel` permanece intacta.

**Fluxo:** `login.php` → `marcas.php` → `modelos.php` → `index.php`. O login é **opcional**: o botão "Continuar sem login" entra como visitante sem exigir e-mail/senha. Histórico exige conta e redireciona para o login. No menu, "Início" leva ao planejador sem passar pela escolha de carro e "Histórico" só aparece para usuários logados. O carro escolhido fica salvo em `usuarios.carro_id` e é restaurado a cada login.

**Telas e componentes**
- `index.php`: mapa Leaflet real com bottom sheet de altura livre (mínimo ~130 px, máximo ~88% de `100dvh`, abertura inicial ~45%, persistência e ímã); no desktop (≥900 px) o painel vira coluna lateral fixa e o mapa ocupa o restante. Origem e destino são digitados livremente no Brasil, com autocomplete e "Minha localização". O mapa mostra o traçado, marcadores A/B distintos, paradas numeradas com alvo ≥44 px, posto reserva menor/tracejado, carregadores ⚡ da região (debounce de 600 ms), atribuição OSM/OCM e, na folha de ajustes, "Mostrar carregadores na rota".
- `assets/css/`: `tema.css` (paleta clara/escura), `base.css`, `login.css`, `marcas.css`, `modelos.css`, `mapa.css`. `style.css` permanece como fallback da versão antiga.
- `assets/js/`: `tema.js`, `menu.js`, `bottomsheet.js`, `carrossel.js`, `mapa.js`, `postos.js`, `calculo.js` — JavaScript puro. Leaflet está em `assets/vendor/leaflet/` (arquivos locais, sem CDN em runtime).
- Tema com 3 opções (`auto`, `claro`, `escuro`) via `data-tema` no `<html>`, aplicado antes do CSS para evitar flash. Preferência em `localStorage` (`etrip-tema`) e, quando logado, em `usuarios.tema`.
- CSS e JS locais são versionados por `filemtime`, evitando que uma atualização de paradas apareça com cartões da versão antiga em cache.
- Menu em folha com Ajustes, ETRIP+ (vitrine), seu carro, notificações, aparência, ajuda e saída. Todas as folhas fecham com X, Esc, clique fora ou toque na alça; sem `alert()`/`confirm()`.
- `api/calcular.php`: recebe origem/destino em texto (ou coordenadas), calcula a rota uma única vez e devolve situação, classificação (`seguro`/`com_atencao`/`inviavel_com_seguranca`), distância/tempos, geometria final, `trechos`, pontos completos (ordem, posto, km, bateria de chegada/saída, minutos, desvio, motivo, reserva, backup), `postos_consultados`, contagem de chamadas e avisos legíveis. Reaproveita os postos consultados pelo planejador para não repetir varreduras; limita a 20 consultas de carregadores por cálculo e a 1 chamada extra à ORS para conferir a rota com paradas (no máximo 2 iterações). Visitantes calculam; só usuários logados salvam no histórico (respeitando o modo teste). Sem rota/cache/local, devolve "Não foi possível planejar com segurança agora" e nenhuma distância inventada.
- `api/geocoding.php`: autocomplete, busca e reverse (ORS/Pelias) para os campos de endereço.
- `api/postos.php`: carregadores próximos (OCM com fallback local), usado pela página `postos.php`, pelo botão de raio e pela busca automática de postos da região quando não há rota.
- `api/tema.php`: grava a aparência no perfil quando há login.
- `historico.php`: **página** (não folha), mais simples; cards clicáveis reabrem a simulação com os mesmos parâmetros.
- Painel admin separado por área: `admin.php` (visão geral, modo teste e usuários), `admin_marcas.php` (CRUD de marcas com logo) e `admin_carros.php` (CRUD de carros vinculados à marca); `admin_editar_carro.php` continua como edição detalhada. A logo da marca aparece em `marcas.php` e `modelos.php`.
- `suporte.php`, `termos.php`, `privacidade.php`: páginas de ajuda. A privacidade cita localização como dado pessoal e a LGPD.
- ETRIP+ mostra Rotas inteligentes, Plano B, Ida e volta e Histórico ilimitado, com preços de R$ 5,90 no primeiro mês, R$ 11,90/mês depois e R$ 132,80/ano — tudo marcado como demonstração. Os três primeiros recursos aparecem como "Em breve"; Histórico ilimitado já funciona. No plano Free o histórico mostra as 10 viagens mais recentes e, ao salvar a 11ª, a mais antiga é removida automaticamente (quem perde o ETRIP+ mantém as antigas guardadas, mas vê apenas as 10 mais recentes).

**Banco (migrações aplicadas):** `SQL/migracao_v2.sql` cria `marcas`, vincula `carros.marca_id`, adiciona `conector`, `potencia_max_kw`, `carroceria`, `usuarios.tema/plano/plus_ate/carro_id` e coordenadas aproximadas em `historico_simulacoes`. `SQL/migracao_v3.sql` cria `cache_api` (TTL de 7 dias para geocoding, 24 h para rota e 6 h para postos), `limite_requisicoes` e a view `simulacoes`, que expõe `origem_nome`/`destino_nome` sem renomear a tabela física. Os campos antigos de texto permanecem para compatibilidade. Backups pré-migração ficam fora do repositório. Valores de `conector`, carroceria e coordenadas são revisáveis no admin. **`SQL/migracao_v4.sql` (carros personalizados) está escrita, mas NÃO foi executada:** o SQL foi apresentado antes de qualquer alteração e só deve ser aplicado após backup recente.

**Para rodar:** `php -S 127.0.0.1:8000 router.php`. A raiz `/` e `/index.php` usam `paginaInicial()` (`src/auth.php`): logado com carro → `index.php`, logado sem carro → `marcas.php`, visitante com carro → `index.php`, visitante sem carro → `login.php`. A decisão é um `require` interno, sem `Location`, para evitar laços. Em Apache/Nginx, o `index.php` da raiz chama a mesma função. O roteador entrega `assets/` (incluindo imagens), `api/` sempre em JSON e `Resultado.php`; pastas internas e `404.php` só aparecem para URLs inexistentes.

**Chaves (opcionais):** `config/chaves.php` está listado no `.gitignore` e define `ORS_KEY`, `OCM_KEY` e, se um provedor de tiles próprio for usado, `TILES_URL`/`TILES_KEY`/`TILES_ATTRIBUTION`/`TILES_MAX_ZOOM`. Sem chaves, o sistema usa geocoding/fallback e dados locais das 7 cidades e avisa na tela. Nenhuma chave é escrita em logs, respostas JSON, HTML ou JavaScript — só a URL de tiles autorizada pode chegar ao navegador, e mesmo assim apenas quando configurada.

**Limites e fallback:** cada endpoint aceita no máximo 20 requisições por minuto por sessão (`geocoding` usa 30). Cache é consultado antes da API; timeout de 4 s; na falha, o local é usado com `fonte=local`, aviso legível e classificação no máximo "com atenção". Cada cálculo consulta no máximo 20 regiões de carregadores (cache de 6 h por região); o corredor eliminatório é 3 km preferido / 8 km máximo e a busca usa passos de 40 km com raio de 20 km para não deixar lacunas. Se a rota falhar e não houver uma das 7 cidades antigas, o cálculo devolve "Não foi possível planejar com segurança agora." Sem distância inventada.

**Etapa 3 (concluída):** `Resultado.php` e `api/calcular.php` usam a mesma função de cálculo. `ParadasServico` percorre a geometria `[lat, lon]`, pede a classificação de cada trecho ao cálculo antigo e aplica por cima o fator de segurança 1.15, o piso de 10%, o teto de 80%, desvio, posto reserva em cada parada, recuo em passos de 10 km e limite de 15 paradas. O plano é otimizado com passo de bateria de 5%, conferido pela rota real com as paradas e auditado de forma independente (bateria <10%, ordem/corredor, compatibilidade, status e somas divergentes rejeitam o plano). Sem posto seguro a viagem aparece como "Inviável com segurança"; nunca é sugerida como segura. Cobrança e notificações push seguem fora do escopo, com texto honesto e sem promessa de data.

**Carros personalizados:** `marcas.php` tem a seção "Meu carro não está na lista" com formulário validado (bateria 10–250 kWh, autonomia 50–1000 km, potência 3–400 kW), CSRF, escape e prepared statements. Visitantes guardam o carro só na sessão e veem o aviso "Entre para guardar seu carro"; quem entra passa a salvar em `carros_personalizados`, visível apenas ao dono. O carro personalizado vira o carro selecionado e segue para o mapa. A imagem padrão é `/assets/img/carros/nonecar.png`. O SQL está em `SQL/migracao_v4.sql` e não foi executado automaticamente.

---

## O que é o ETRIP

O ETRIP ajuda donos de carro elétrico a planejar uma viagem, respondendo três perguntas principais:

1. A bateria do carro aguenta chegar até o destino?
2. Se não aguentar, onde parar para recarregar no caminho — sem nunca deixar o carro descarregar completamente antes de chegar a um posto?
3. Quanto tempo a viagem leva e quanto custa?

Diferente de carro a combustão, carro elétrico precisa de planejamento: a autonomia é menor e os pontos de recarga são mais espalhados.

---

## Como funciona

**Tela inicial (`index.php`)** — login opcional; basta ter um carro selecionado na sessão:

O usuário escolhe:
- Marca, modelo e versão do carro elétrico
- Origem e destino: qualquer local do Brasil, digitado livremente com autocomplete (ou "Minha localização"); as 7 cidades antigas ficam só como fallback
- Percentual de bateria ao sair
- Percentual de bateria desejado ao chegar

**Cálculo (`src/Servicos/CalculoServico.php`)**

`Resultado.php`, `ViagemServico.php` e `ParadasServico.php` chamam a mesma função. A lógica antiga foi congelada como referência em `backend/testes/fixtures/calculo_antigo.php` e a paridade é provada por `backend/testes/testar_paridade.php`. O sistema continua classificando a viagem em 3 situações e nunca assume que o carro pode chegar descarregado:

1. **Aguenta tranquilo** — chega com a reserva de bateria desejada
2. **Chega, mas abaixo da reserva** — o carro consegue chegar fisicamente, porém abaixo do limite pedido; o piso de 10% é aplicado e avisado
3. **Precisa parar antes** — o planejador procura postos compatíveis e operacionais ao longo do traçado, amplia o raio de 10 km até 80 km, recua em passos de 10 km e escolhe o carregador que permite chegar com segurança

**Multiparadas**

Cada trecho é decidido pela função antiga; o planejador só aplica regras novas por cima. A carga é o necessário para o trecho seguinte mais a reserva, limitada a 80%. A potência efetiva é a menor entre posto e carro; quando não há ficha técnica, aparece "Potência não informada" e nenhum tempo é inventado. Cada parada traz backup, bateria de chegada/saída, minutos de carga, desvio e endereço. Se não houver posto seguro, a resposta é "Inviável com segurança" — nunca uma viagem insegura disfarçada de sugestão.

**Resultado**

A folha mostra resumo (distância, rodagem, recarga, total, custo, reserva efetiva e fonte), avisos, linha do tempo origem → paradas → destino e cartões com "Ver no mapa" (na própria tela ETRIP) e "Copiar endereço". Tudo é estimativa: clima, relevo, trânsito e carregadores podem alterar o resultado.

---

## Stack técnica

| Camada | Tecnologia |
|---|---|
| Frontend | HTML, CSS, JavaScript |
| Backend | PHP |
| Banco de dados | MySQL |
| Servidor (desenvolvimento) | Servidor embutido do PHP (`php -S`), com roteador customizado |

### Por que MySQL

O projeto migrou de arrays PHP locais para MySQL, guardando carros, postos de recarga, usuários, histórico de simulações, cache das APIs, limites de requisição e configurações do sistema. As 7 cidades antigas continuam em array (`App/data/CidadeModel.php`) apenas como fallback quando não há rede; o uso normal aceita qualquer endereço brasileiro via ORS.

---

## Contas e login

O ETRIP permite calcular sem conta (como visitante). Ao entrar, cada simulação passa a ficar vinculada ao usuário que a fez.

- **Cadastro** (`cadastro.php`) — nome, e-mail, senha (mínimo 6 caracteres, armazenada com hash via `password_hash`)
- **Login** (`login.php`) — autentica e inicia sessão
- **Logout** (`logout.php`) — encerra a sessão
- Sem login, histórico e painel admin redirecionam pro login; o planejador funciona como visitante

---

## Painel de administração

Acessível só por contas marcadas como `is_admin = 1` no banco (link "Admin" só aparece no menu pra essas contas).

**Recursos:**
- **Modo teste** — liga/desliga globalmente; com o modo teste ativo, simulações feitas por qualquer usuário não são salvas no histórico (útil pra testar sem poluir dados reais)
- **Adicionar carro** — formulário que insere direto na tabela `carros`, sem precisar mexer no banco manualmente
- **Lista de carros cadastrados**
- **Lista de usuários**, com botão pra promover/remover admin de qualquer conta

A primeira conta admin precisa ser promovida manualmente via SQL:
```sql
UPDATE usuarios SET is_admin = 1 WHERE email = 'seuemail@exemplo.com';
```

---

## Estrutura de arquivos

A Etapa A separa ponto de entrada, código e legado; a Etapa 2 acrescenta os serviços de integração. As URLs públicas não mudaram: `router.php` traduz `/login.php`, `/admin.php`, `/api/*`, `/postos.php` etc. para os arquivos dentro de `public/`.

```
etrip/
│
├── index.php               Front controller da raiz para Apache/Nginx (usa paginaInicial())
├── router.php              Roteador do php -S (mapeia URLs e bloqueia pastas internas)
├── bootstrap.php           Carrega dependências comuns e define ETRIP_RAIZ
├── Resultado.php           Página legada; delega ao CalculoServico
├── auth.php                Compatibilidade do legado (aponta para src/auth.php)
│
├── public/                 Páginas acessíveis por HTTP
│   ├── index.php           Mapa Leaflet / planejador
│   ├── postos.php          Carregadores por perto (botão de raio)
│   ├── login.php, cadastro.php, logout.php
│   ├── marcas.php, modelos.php, historico.php, 404.php
│   ├── admin/              index.php (admin.php), marcas.php, carros.php, carro-editar.php
│   ├── ajuda/              suporte.php, termos.php, privacidade.php
│   └── api/                calcular.php, geocoding.php, postos.php, tema.php
│
├── backend/                Serviços da Etapa 2 (bloqueados por HTTP)
│   ├── servicos/           HttpServico, CacheServico, CoordenadaServico,
│   │                       GeocodingServico, RotaServico, PostosServico,
│   │                       ViagemServico, ParadasServico, CompatibilidadeServico,
│   │                       RotaGeometriaServico, GeometriaRotasServico,
│   │                       ParadasConfig (únicas constantes do motor),
│   │                       RespostaServico, FallbackLocalServico, LimiteServico,
│   │                       ApiRespostaServico, TilesServico
│   └── testes/             testar_servicos.php, testar_viagem.php,
│                           testar_paridade.php, testar_paradas.php,
│                           testar_geometria.php,
│                           fixtures/calculo_antigo.php (CLI, sem rede)
│
├── config/
│   └── chaves.php          Chaves locais (ignorado pelo Git; nunca enviado ao navegador)
│
├── src/                    Código da Etapa A
│   ├── auth.php            Sessão, visitante, carro e plano
│   ├── Infra/Query.php     Conexão PDO com o MySQL
│   ├── Modelos/            CarroModel.php, HistoricoModel.php
│   ├── Servicos/           CalculoServico.php (fonte única das regras), CidadeServico.php
│   └── Views/              head.php, menu.php, icones.php, rodape.php,
│                           voltar_inicio.php, admin_comum.php
│
├── App/                    Legado usado por Resultado.php (não mexer)
│   ├── classes/            Carro.php, PostoRecarga.php
│   └── data/               Query.php (ponte para src/Infra), CarroModel,
│                           PostoModel, CidadeModel, ConfigModel
│
├── assets/
│   ├── css/                tema.css, base.css, login.css, marcas.css,
│   │                       modelos.css, mapa.css, style.css (fallback)
│   ├── js/                 tema.js, menu.js, bottomsheet.js, carrossel.js,
│   │                       mapa.js, postos.js, calculo.js, admin.js,
│   │                       selects.js, sliders.js
│   ├── vendor/leaflet/     leaflet.js, leaflet.css e marcadores (cópia local)
│   └── img/                logos, carros/, marcas/, carrosimg/ (legado)
│
└── SQL/                    Schema, dados iniciais, migracao_v2.sql e migracao_v3.sql
```

---

## Banco de dados — tabelas

| Tabela | Conteúdo |
|---|---|
| `carros` | Marca, modelo, versão, bateria, consumo, autonomia, imagem, conector e potência máxima |
| `postos_recarga` | Nome, cidade, endereço, conector, potência (fallback local) |
| `usuarios` | Nome, e-mail, senha (hash), admin, tema, plano e carro salvo |
| `historico_simulacoes` | Cada simulação feita, com distância, duração, fonte, coordenadas e percentuais; vinculada ao `usuario_id` |
| `simulacoes` | View de leitura com `origem_nome`/`destino_nome` (a tabela física não foi renomeada) |
| `cache_api` | Respostas das APIs por chave com coordenadas arredondadas a 3 casas e validade por tipo |
| `limite_requisicoes` | Contagem por endpoint e janela de 1 minuto, com identificador hash |
| `configuracoes` | Pares chave/valor (hoje só o `modo_teste`) |

---

## Dados cadastrados

**22 versões de carro** em 9 marcas (dados verificados em fichas técnicas e Inmetro) — mais as que forem adicionadas pelo painel admin. Quando a potência máxima não é informada, o ETRIP mostra "Potência não informada" em vez de inventar um número.

**Qualquer local do Brasil** pode ser digitado como origem ou destino. As **7 cidades do ES** antigas (Pinheiros → São Mateus → Linhares → Ibiraçu → Serra → Vitória → Vila Velha) servem apenas de fallback quando não há conexão com a ORS; nesse caso, só há distância conhecida para as combinações cadastradas.

**Carregadores reais da OCM**, com cache de 6 h. Os postos locais cadastrados cobrindo as 7 cidades ficam como fallback.

---

## Recursos da interface

- Seleção de carro em cascata (marca → modelo → versão), gerada via PHP
- Mapa Leaflet com traçado da rota, marcadores A/B, paradas numeradas, carregadores da região e botão de localização
- Ajuste "Mostrar carregadores no mapa" liga/desliga a camada ⚡; sem rota, os postos da região aparecem após 600 ms de inatividade no mapa
- Botão de raio: abre `postos.php` com carregadores ordenados por distância, status e conectores
- Origem e destino digitados livremente, com autocomplete e "Minha localização"
- Imagem do carro na tela de resultado e no histórico
- Tema claro/escuro/auto, com preferência salva no navegador e no perfil
- Histórico de simulações: cada card mostra carro, rota, distância e data; **clicar em qualquer lugar do card reabre o resultado** (recalcula com os mesmos dados); botão separado de excluir
- Cartões de parada com bateria, carga, potência, desvio, status, backup, "Ver no mapa" (na própria tela ETRIP) e "Copiar endereço" (sem `alert()`/`confirm()`)
- Linha do tempo origem → paradas → destino com km, baterias, minutos e tempo total
- Indicador de "Calculando..." e estados de erro, sem postos, inviável e fallback com texto próprio
- Aviso permanente de que clima, relevo, trânsito e carregadores podem alterar a estimativa
- Avisos legíveis quando dados vêm de cache ou fallback; erro genérico quando não há rota
- Layout mobile-first (360–430 px), com `100dvh` e áreas seguras, e coluna lateral no desktop
- Página 404 personalizada
- Tratamento de erro consistente via try/catch

---

## Escopo do MVP

**Incluído:** tudo listado acima.

**Fora do escopo (versões futuras):** otimização global de rotas com múltiplos destinos, comparação entre carros na mesma tela, ajuste do cálculo por elevação do terreno, cobrança automática, notificações push, recuperação de senha e confirmação de e-mail. Multiparadas no mesmo destino, mapa visual e integração com APIs externas já estão incluídos.

---



## Material de divulgação

Comercial em estilo "carro 0km" (dinâmico, trilha forte), roteirizado com cenas geradas por IA, com prompts detalhados prontos para cada uma.
