# Serviços das APIs (Etapa 2.2)

Toda integração externa fica aqui. Nenhuma página chama uma API diretamente.

## Documentação oficial consultada

- ORS (Core 10.2.0): `https://docs.openrouteservice.org/all/docs`
  - Geocoding (Pelias): `GET /pelias/v1/autocomplete`, `GET /pelias/v1/search`, `GET /pelias/v1/reverse`
    - `text`, `size` (máx. 5 no ETRIP), `boundary.country=BR`, `focus.point.lat` + `focus.point.lon`, `point.lat` + `point.lon` (reverse).
  - Directions: `GET /openrouteservice/v2/directions/driving-car?start=lon,lat&end=lon,lat`
    - Resposta GeoJSON; `Accept: application/geo+json`.
- OCM (3.1): especificação oficial em `https://raw.githubusercontent.com/openchargemap/ocm-docs/master/Model/schema/ocm-openapi-spec.yaml`
  - `GET /v3/poi`: `latitude`, `longitude`, `distance`, `distanceunit=km`, `countrycode=BR`, `maxresults`, `compact=true`, `verbose=false`.
  - Chave no cabeçalho `X-API-Key`, `User-Agent: ETRIP-SGX`.
  - `GET /v3/referencedata` traduz os IDs do modo compacto (status e conectores).

## Base URL

O host antigo `api.openrouteservice.org` foi aposentado (HTTP 410). Use `api.heigit.org`.

## Coordenadas

**Único lugar de conversão:** `CoordenadaServico.php`.

- ORS/Pelias: `[longitude, latitude]`
- Leaflet: `[latitude, longitude]`
- Banco: colunas separadas `lat` e `lon`

`etripParaOrs()`, `etripDeOrs()` e `etripDeOrsLinha()` são as únicas funções que trocam a ordem.

## Cache e fallback

| Serviço | Cache | API (timeout) | Fallback |
| --- | --- | --- | --- |
| Geocoding | 7 dias | 4 s | 7 cidades conhecidas |
| Rota | 24 h | 4 s | distância fixa das 7 cidades |
| Postos | 6 h | 4 s | `postos_recarga` (coordenadas aproximadas da cidade) |

Chaves de cache usam `sha256(tipo + parâmetros normalizados)` com coordenadas arredondadas a 3 casas. Todo retorno traz `fonte` (`api`, `cache` ou `local`) e `aviso` quando há fallback. Nunca se inventa distância de rota.

## Testes de falha (CLI)

```bash
ETRIP_SEM_CACHE=1 ETRIP_SEM_CHAVES=1 php backend/testes/testar_servicos.php
```

Os interruptores só existem em CLI, não são parâmetros de URL.

## Segurança

- Chaves vêm de `config/chaves.php` (fora do Git, ver `.gitignore`) e nunca são devolvidas ao navegador, log ou JSON.
- Falhas são registradas com `error_log` sem chave, sem URL completa e sem corpo de resposta.
- A pasta `backend/` é bloqueada pelo `router.php`.
