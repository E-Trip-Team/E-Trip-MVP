/* mapa.js — Leaflet: rota, paradas numeradas, cartões e carregadores da região. */

(function () {
    'use strict';

    var ETRIP = window.ETRIP || (window.ETRIP = {});
    var mapa = null;
    var camadaRota = null;
    var grupos = { paradas: null, carregadores: null };
    var marcadores = { origem: null, destino: null };
    var marcadoresParadas = {};
    var marcadoresBackup = [];
    var paradaDestacada = null;
    var LIMITE_CARREGADORES = 20;
    var paddingInferior = 30;
    var ultimosLimites = null;
    var estado = { viagemAtiva: false, postos: [], paradas: [], mostrarCarregadores: true };
    var regiao = { temporizador: null, controle: null, chave: '' };
    var config = window.ETRIP_TILES || {
        url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
        atribuicao: '© OpenStreetMap contributors · Dados de carregadores: Open Charge Map',
        maxZoom: 19
    };

    function escapar(texto) {
        var div = document.createElement('div');
        div.textContent = texto == null ? '' : String(texto);
        return div.innerHTML;
    }

    /** Aceita apenas pontos do Brasil: evita trocar lat/lon e marcar o oceano. */
    function pontoAtendido(lat, lon) {
        return isFinite(lat) && isFinite(lon) &&
            lat >= -34 && lat <= 6 && lon >= -74 && lon <= -34;
    }

    function chavePosto(posto) {
        return String(posto.id || '') + '|' + Number(posto.lat).toFixed(5) +
            '|' + Number(posto.lon).toFixed(5);
    }

    function statusTexto(status) {
        if (status === 'operacional') { return 'Operacional'; }
        if (status === 'fora_de_servico') { return 'Fora de serviço'; }
        return 'Status não informado';
    }

    function textoOu(valor, alternativo) {
        return valor === null || valor === undefined || String(valor).trim() === ''
            ? alternativo : String(valor);
    }

    function potenciaTexto(posto) {
        var valor = Number(posto && posto.potencia_max_kw);
        if (!isFinite(valor) || valor <= 0) {
            return 'Potência não informada';
        }
        return valor.toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' kW';
    }

    function conectoresTexto(posto) {
        var lista = ((posto && posto.conectores) || []).map(function (conector) {
            var tipo = textoOu(conector && conector.tipo, '');
            var potencia = Number(conector && conector.potencia_kw);
            if (tipo && isFinite(potencia) && potencia > 0) {
                return tipo + ' (' + potencia.toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' kW)';
            }
            return tipo;
        }).filter(Boolean);
        if (!lista.length) {
            return 'Conectores não informados';
        }
        return lista.filter(function (valor, indice, array) {
            return array.indexOf(valor) === indice;
        }).join(', ');
    }

    function atualizadoTexto(valor) {
        if (!valor) {
            return 'Atualização não informada';
        }
        var data = new Date(String(valor));
        if (isNaN(data.getTime())) {
            return 'Atualizado em ' + String(valor);
        }
        return 'Atualizado em ' + data.toLocaleString('pt-BR', {
            day: '2-digit', month: '2-digit', year: 'numeric',
            hour: '2-digit', minute: '2-digit'
        });
    }

    function linhaPopup(rotulo, valor) {
        if (!valor) {
            return '';
        }
        return '<div class="popup-posto__linha"><span>' + escapar(rotulo) +
            '</span><strong>' + escapar(valor) + '</strong></div>';
    }

    function opcoesAjuste() {
        return {
            paddingTopLeft: [30, 24],
            paddingBottomRight: [30, paddingInferior],
            maxZoom: 14
        };
    }

    /** O bottom sheet informa a altura atual; a rota nunca fica atrás dele. */
    function definirPaddingInferior(valor, opcoes) {
        opcoes = opcoes || {};
        var numero = Number(valor);
        if (!isFinite(numero) || numero <= 0) {
            return;
        }
        var disponivel = mapa ? Math.max(120, mapa.getSize().y - 60) : Math.max(120, window.innerHeight - 60);
        paddingInferior = Math.max(24, Math.min(Math.round(numero), disponivel));
        if (mapa && !opcoes.semInvalidar) {
            mapa.invalidateSize({ pan: false, animate: false });
        }
        if (opcoes.reajustar && mapa && ultimosLimites && ultimosLimites.isValid && ultimosLimites.isValid()) {
            mapa.fitBounds(ultimosLimites, opcoesAjuste());
        }
    }

    function aoPainelSoltar(valor) {
        definirPaddingInferior(valor || paddingInferior, { reajustar: true });
    }

    function icone(tipo, texto, classeExtra) {
        var classes = {
            origem: 'marcador-mapa marcador-mapa--origem',
            destino: 'marcador-mapa marcador-mapa--destino',
            parada: 'marcador-mapa marcador-mapa--parada',
            backup: 'marcador-mapa marcador-mapa--backup',
            carregador: 'marcador-mapa marcador-mapa--carregador',
            posto: 'marcador-mapa marcador-mapa--posto'
        };
        var tamanhos = {
            origem: [44, 44], destino: [44, 44], parada: [48, 48],
            backup: [22, 22], carregador: [26, 26], posto: [30, 30]
        };
        var tamanho = tamanhos[tipo] || [30, 30];
        return L.divIcon({
            className: (classes[tipo] || 'marcador-mapa marcador-mapa--' + tipo) + (classeExtra || ''),
            html: '<span>' + escapar(texto) + '</span>',
            iconSize: tamanho,
            iconAnchor: [tamanho[0] / 2, tamanho[1] / 2],
            popupAnchor: [0, -Math.round(tamanho[1] / 2) + 2]
        });
    }

    function colocar(tipo, lat, lon, texto) {
        if (!mapa || !pontoAtendido(lat, lon)) {
            return null;
        }
        if (marcadores[tipo]) {
            mapa.removeLayer(marcadores[tipo]);
        }
        var zIndex = { origem: 700, destino: 700, posto: 600 };
        marcadores[tipo] = L.marker([lat, lon], {
            icon: icone(tipo, texto),
            zIndexOffset: zIndex[tipo] || 400,
            keyboard: true,
            riseOnHover: true
        }).addTo(mapa);
        return marcadores[tipo];
    }

    function garantirGrupos() {
        if (!mapa) {
            return;
        }
        if (!grupos.paradas) {
            grupos.paradas = L.layerGroup().addTo(mapa);
        }
        if (!grupos.carregadores) {
            grupos.carregadores = L.layerGroup();
            if (estado.mostrarCarregadores) {
                mapa.addLayer(grupos.carregadores);
            }
        }
    }

    function limparGrupo(grupo) {
        if (mapa && grupo) {
            grupo.clearLayers();
        }
    }

    function gmapsLinkBusca(lat, lon) {
        var la = Number(lat), lo = Number(lon);
        if (!isFinite(la) || !isFinite(lo) || la < -90 || la > 90 || lo < -180 || lo > 180) {
            return '';
        }
        return 'https://www.google.com/maps/search/?api=1&query=' + la.toFixed(5) + '%2C' + lo.toFixed(5);
    }

    function gmapsLinkNavegar(lat, lon) {
        var la = Number(lat), lo = Number(lon);
        if (!isFinite(la) || !isFinite(lo) || la < -90 || la > 90 || lo < -180 || lo > 180) {
            return '';
        }
        return 'https://www.google.com/maps/dir/?api=1&destination=' + la.toFixed(5) + '%2C' + lo.toFixed(5) + '&travelmode=driving';
    }

    function distanciaLinhaRetaKm(lat, lon) {
        if (!mapa) { return null; }
        var centro = mapa.getCenter();
        var la = Number(lat), lo = Number(lon);
        if (!isFinite(la) || !isFinite(lo)) { return null; }
        var R = 6371;
        function rad(v) { return v * Math.PI / 180; }
        var dLat = rad(la - centro.lat);
        var dLon = rad(lo - centro.lng);
        var a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
            Math.cos(rad(centro.lat)) * Math.cos(rad(la)) * Math.sin(dLon / 2) * Math.sin(dLon / 2);
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function popupPosto(posto, titulo, classeExtra, extras) {
        posto = posto || {};
        var local = [posto.cidade, posto.uf].filter(Boolean).join(' · ');
        var lat = Number(posto.lat), lon = Number(posto.lon);
        var temCoord = isFinite(lat) && isFinite(lon) && lat >= -90 && lat <= 90 && lon >= -180 && lon <= 180;
        var linkNavegar = temCoord ? gmapsLinkNavegar(lat, lon) : '';
        var dist = temCoord ? distanciaLinhaRetaKm(lat, lon) : null;
        var status = String(posto.status || 'desconhecido');
        var html = '<div class="popup-posto' + (classeExtra || '') + '">' +
            '<strong class="popup-posto__titulo">' + escapar(titulo || textoOu(posto.nome, 'Carregador')) + '</strong>';
        html += linhaPopup('Endereço', textoOu(posto.endereco, 'Endereço não informado'));
        if (local) {
            html += linhaPopup('Local', local);
        }
        if (dist !== null && isFinite(dist)) {
            html += linhaPopup('Distância (linha reta)', dist.toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' km');
        }
        html += linhaPopup('Potência', potenciaTexto(posto));
        html += linhaPopup('Conectores', conectoresTexto(posto));
        html += linhaPopup('Status', statusTexto(posto.status));
        if (status === 'fora_de_servico') {
            html += '<p class="popup-posto__aviso" role="status">Pode estar fora de serviço. Confirme antes de se deslocar.</p>';
        } else if (status === 'desconhecido') {
            html += '<p class="popup-posto__aviso" role="status">Status não informado pela fonte. Confirme antes de se deslocar.</p>';
        }
        html += linhaPopup('Atualização', atualizadoTexto(posto.atualizado_em));
        html += (extras || []).join('');
        if (linkNavegar) {
            html += '<div class="popup-posto__acoes">' +
                '<a class="popup-posto__acao" href="' + escapar(linkNavegar) + '" target="_blank" rel="noopener noreferrer" aria-label="Navegar até este carregador no Google Maps">Navegar até aqui</a>' +
                '</div>';
        }
        return html + '</div>';
    }

    function popupParada(parada) {
        var posto = parada.posto || {};
        var titulo = 'Parada ' + textoOu(parada.ordem, '?') + ' · ' + textoOu(posto.nome, 'Carregador');
        var chegada = Number(parada.bateria_chegada);
        var saida = Number(parada.bateria_saida);
        var minutos = parada.minutos_carga;
        var extras = [
            linhaPopup('Bateria ao chegar', isFinite(chegada) ? chegada + '%' : 'Não informada'),
            linhaPopup('Bateria ao sair', isFinite(saida) ? saida + '%' : 'Não informada'),
            linhaPopup('Tempo de carga', minutos === null || minutos === undefined
                ? 'Não informado' : minutos + ' min'),
            linhaPopup('Km acumulado', isFinite(Number(parada.km_acumulado))
                ? Number(parada.km_acumulado).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' km'
                : 'Não informado'),
            linhaPopup('Motivo', textoOu(parada.motivo, 'Parada necessária para manter a reserva'))
        ];
        if (parada.backup) {
            extras.push(linhaPopup('Reserva', textoOu(parada.backup.nome, 'Carregador alternativo')));
        } else if (parada.sem_backup_seguro) {
            extras.push(linhaPopup('Reserva', 'Sem alternativa segura próxima'));
        }
        return popupPosto(posto, titulo, ' popup-posto--parada', extras);
    }

    function popupBackup(backup) {
        var extras = [];
        if (isFinite(Number(backup.distancia_km))) {
            extras.push(linhaPopup('Distância', Number(backup.distancia_km).toLocaleString('pt-BR',
                { maximumFractionDigits: 1 }) + ' km'));
        }
        if (isFinite(Number(backup.bateria_chegada))) {
            extras.push(linhaPopup('Bateria ao chegar', Number(backup.bateria_chegada) + '%'));
        }
        return popupPosto(backup, 'Posto reserva · ' + textoOu(backup.nome, 'Carregador alternativo'),
            ' popup-posto--backup', extras);
    }

    function desenharCarregadores(postos, paradas) {
        garantirGrupos();
        limparGrupo(grupos.carregadores);
        if (!estado.mostrarCarregadores) {
            return;
        }
        var usados = {};
        (paradas || []).forEach(function (parada) {
            usados[chavePosto(parada.posto || {})] = true;
            if (parada.backup) {
                usados[chavePosto(parada.backup)] = true;
            }
        });
        var vistos = {};
        var quantos = 0;
        (postos || []).forEach(function (posto) {
            var lat = Number(posto.lat);
            var lon = Number(posto.lon);
            var chave = chavePosto(posto);
            if (quantos >= LIMITE_CARREGADORES || !pontoAtendido(lat, lon) || vistos[chave] || usados[chave]) {
                return;
            }
            vistos[chave] = true;
            quantos++;
            L.marker([lat, lon], {
                icon: icone('carregador', '⚡'),
                zIndexOffset: 50,
                keyboard: true
            }).bindPopup(popupPosto(posto)).addTo(grupos.carregadores);
        });
    }

    function desenharViagem(dados) {
        if (!mapa) {
            return;
        }
        garantirGrupos();
        limpar();
        garantirGrupos();
        estado.viagemAtiva = true;
        estado.paradas = (dados.paradas || []).slice();
        estado.postos = (dados.postos_consultados || []).slice();

        var pontos = (dados.geometria || []).filter(function (p) {
            return Array.isArray(p) && pontoAtendido(Number(p[0]), Number(p[1]));
        }).map(function (p) { return [Number(p[0]), Number(p[1])]; });

        if (pontos.length > 1) {
            camadaRota = L.polyline(pontos, {
                color: '#1e88e5', weight: 5, opacity: 0.92, lineCap: 'round'
            }).addTo(mapa);
        }

        var origem = dados.origem || {};
        var destino = dados.destino || {};
        var bateriaAtual = Number(dados.percentual_saida);
        var bateriaFinal = dados.bateria_final_percentual;
        if (bateriaFinal === null || bateriaFinal === undefined) {
            bateriaFinal = (dados.bateria || {}).chegada_percentual;
        }
        var marcadorOrigem = colocar('origem', Number(origem.lat), Number(origem.lon), 'A');
        if (marcadorOrigem) {
            var origemExtras = [linhaPopup('Bateria ao sair', isFinite(bateriaAtual) ? bateriaAtual + '%' : 'Não informada')];
            marcadorOrigem.bindPopup(popupPosto(
                { nome: textoOu(origem.nome, 'Origem'), endereco: '', cidade: '', uf: '' },
                'Origem · ' + textoOu(origem.nome, 'Origem'), '', origemExtras
            ));
        }
        var marcadorDestino = colocar('destino', Number(destino.lat), Number(destino.lon), 'B');
        if (marcadorDestino) {
            var destinoExtras = [linhaPopup('Bateria estimada', isFinite(Number(bateriaFinal))
                ? Number(bateriaFinal) + '%' : 'Não informada')];
            marcadorDestino.bindPopup(popupPosto(
                { nome: textoOu(destino.nome, 'Destino'), endereco: '', cidade: '', uf: '' },
                'Destino · ' + textoOu(destino.nome, 'Destino'), '', destinoExtras
            ));
        }

        marcadoresParadas = {};
        marcadoresBackup = [];
        paradaDestacada = null;
        estado.paradas.forEach(function (parada) {
            var posto = parada.posto || {};
            var lat = Number(posto.lat);
            var lon = Number(posto.lon);
            if (!pontoAtendido(lat, lon)) {
                return;
            }
            var ordem = String(textoOu(parada.ordem, Object.keys(marcadoresParadas).length + 1));
            var marcador = L.marker([lat, lon], {
                icon: icone('parada', ordem),
                zIndexOffset: 450,
                keyboard: true,
                riseOnHover: true,
                title: 'Parada ' + ordem + ' · ' + textoOu(posto.nome, 'Carregador')
            }).bindPopup(popupParada(parada)).addTo(grupos.paradas);
            marcadoresParadas[ordem] = marcador;

            var backup = parada.backup;
            var backupLat = backup ? Number(backup.lat) : NaN;
            var backupLon = backup ? Number(backup.lon) : NaN;
            if (backup && pontoAtendido(backupLat, backupLon)) {
                var marcadorBackup = L.marker([backupLat, backupLon], {
                    icon: icone('backup', '⚡'),
                    zIndexOffset: 200,
                    keyboard: true,
                    title: 'Posto reserva · ' + textoOu(backup.nome, 'Carregador alternativo')
                }).bindPopup(popupBackup(backup)).addTo(grupos.paradas);
                marcadoresBackup.push(marcadorBackup);
            }
        });

        desenharCarregadores(estado.postos, estado.paradas);

        var limites = [];
        if (camadaRota) {
            limites = camadaRota.getBounds();
        } else if (marcadorOrigem && marcadorDestino) {
            limites = L.latLngBounds([
                marcadorOrigem.getLatLng(), marcadorDestino.getLatLng()
            ]);
        }
        if (limites.isValid && limites.isValid()) {
            ultimosLimites = limites;
            mapa.fitBounds(limites, opcoesAjuste());
        } else {
            ultimosLimites = null;
        }
    }

    function limpar() {
        if (!mapa) {
            return;
        }
        if (regiao.temporizador) {
            clearTimeout(regiao.temporizador);
            regiao.temporizador = null;
        }
        if (regiao.controle) {
            regiao.controle.abort();
            regiao.controle = null;
        }
        regiao.chave = '';
        if (camadaRota) {
            mapa.removeLayer(camadaRota);
            camadaRota = null;
        }
        Object.keys(marcadores).forEach(function (chave) {
            if (marcadores[chave]) {
                mapa.removeLayer(marcadores[chave]);
                marcadores[chave] = null;
            }
        });
        Object.keys(marcadoresParadas).forEach(function (chave) {
            if (mapa.hasLayer(marcadoresParadas[chave])) {
                mapa.removeLayer(marcadoresParadas[chave]);
            }
        });
        marcadoresParadas = {};
        marcadoresBackup = [];
        paradaDestacada = null;
        limparGrupo(grupos.paradas);
        limparGrupo(grupos.carregadores);
        ultimosLimites = null;
        estado.viagemAtiva = false;
        estado.paradas = [];
        estado.postos = [];
    }

    function estadoRegiao(texto, tipo) {
        var area = document.getElementById('mapa-status');
        if (!area) {
            return;
        }
        area.textContent = texto || '';
        area.className = 'mapa-status' + (tipo ? ' mapa-status--' + tipo : '');
        area.hidden = !texto;
    }

    function ligarCopia(area) {
        area.querySelectorAll('[data-copiar]').forEach(function (botao) {
            botao.addEventListener('click', function () {
                if (!navigator.clipboard) {
                    botao.textContent = 'Copia automática indisponível';
                    return;
                }
                navigator.clipboard.writeText(botao.getAttribute('data-copiar') || '').then(function () {
                    botao.textContent = 'Copiado!';
                }).catch(function () {
                    botao.textContent = 'Não foi possível copiar';
                });
            });
        });
    }

    function cartaoRegiao(posto) {
        var endereco = [posto.endereco, posto.cidade, posto.uf].filter(Boolean).join(' · ');
        var potencia = Number(posto.potencia_max_kw) > 0
            ? Number(posto.potencia_max_kw).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' kW'
            : 'Potência não informada';
        return '<article class="parada-cartao parada-cartao--regions">' +
            '<div class="parada-cartao__cabecalho">' +
            '<strong>' + escapar(posto.nome) + '</strong>' +
            '<span class="parada-status parada-status--' + escapar(posto.status || 'desconhecido') + '">' +
            escapar(statusTexto(posto.status)) + '</span>' +
            '</div>' +
            '<span class="parada-cartao__linha">' + escapar(endereco) + '</span>' +
            '<span class="parada-cartao__linha">' + escapar(potencia) +
            (isFinite(Number(posto.distancia_km)) ? ' · ' + Number(posto.distancia_km).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' km' : '') +
            '</span>' +
            '<button type="button" class="botao botao--secundario botao--pequeno" data-copiar="' +
            escapar(endereco) + '">Copiar endereço</button>' +
            '</article>';
    }

    function mostrarRegiaoNoPainel(dados) {
        var area = document.getElementById('regiao-area');
        if (!area) {
            return;
        }
        var postos = dados.postos || [];
        if (!postos.length) {
            area.innerHTML = '<article class="resultado-card resultado-card--vazio">' +
                '<h2 class="resultado-titulo">Nenhum carregador por perto</h2>' +
                '<p class="cartao__texto">Não encontramos postos nesta região. Aproxime o mapa ou tente outra área.</p>' +
                '</article>';
            return;
        }
        area.innerHTML = '<article class="resultado-card">' +
            '<h2 class="resultado-titulo">Carregadores nesta região</h2>' +
            '<p class="cartao__texto">Marcações ⚡ no mapa. ' +
            (dados.fonte === 'local' ? 'Dados locais aproximados.' : 'Dados de carregadores atualizados.') +
            '</p><div class="regiao-lista">' +
            postos.slice(0, 8).map(cartaoRegiao).join('') +
            '</div></article>';
        ligarCopia(area);
    }

    function carregarRegiao(lat, lon, raio) {
        if (!mapa || estado.viagemAtiva || !pontoAtendido(lat, lon)) {
            return;
        }
        var raioSeguro = Math.max(1, Math.min(100, Number(raio) || 25));
        var chave = lat.toFixed(2) + ',' + lon.toFixed(2) + ',' + raioSeguro;
        if (chave === regiao.chave && estado.postos.length) {
            return;
        }
        regiao.chave = chave;
        if (regiao.controle) {
            regiao.controle.abort();
        }
        regiao.controle = new AbortController();
        estadoRegiao('Buscando carregadores na região...', 'carregando');

        fetch('/api/postos.php?lat=' + encodeURIComponent(lat) +
            '&lon=' + encodeURIComponent(lon) +
            '&raio=' + encodeURIComponent(raioSeguro) + '&max=50',
            { signal: regiao.controle.signal }
        ).then(function (resposta) {
            return resposta.json();
        }).then(function (dados) {
            if (dados.erro) {
                throw new Error(dados.erro);
            }
            estado.postos = (dados.postos || []).filter(function (posto) {
                return pontoAtendido(Number(posto.lat), Number(posto.lon));
            });
            desenharCarregadores(estado.postos, []);
            mostrarRegiaoNoPainel(dados);
            if (dados.fonte === 'local') {
                estadoRegiao('Usando dados locais de carregadores; podem estar desatualizados.', 'aviso');
            } else if (!estado.postos.length) {
                estadoRegiao('Nenhum carregador encontrado nesta região.', 'aviso');
            } else {
                estadoRegiao('', '');
            }
        }).catch(function (erro) {
            if (erro.name === 'AbortError') {
                return;
            }
            estado.postos = [];
            limparGrupo(grupos.carregadores);
            estadoRegiao('Não foi possível buscar carregadores agora. Tente novamente.', 'erro');
        });
    }

    function agendarRegiao() {
        if (!mapa || estado.viagemAtiva) {
            return;
        }
        if (regiao.temporizador) {
            clearTimeout(regiao.temporizador);
        }
        regiao.temporizador = setTimeout(function () {
            var centro = mapa.getCenter();
            var seletor = document.getElementById('raio-postos');
            carregarRegiao(centro.lat, centro.lng, (seletor && seletor.value) || 25);
        }, 600);
    }

    function atualizarLinkPostos() {
        var link = document.getElementById('btn-postos');
        if (!link || !mapa) {
            return;
        }
        var centro = mapa.getCenter();
        var raio = document.getElementById('raio-postos');
        link.href = '/postos.php?lat=' + centro.lat.toFixed(4) +
            '&lon=' + centro.lng.toFixed(4) +
            '&raio=' + encodeURIComponent(raio ? raio.value : '25');
    }

    function mensagem(texto) {
        var area = document.getElementById('calculo-erro');
        if (area) {
            area.textContent = texto;
        }
    }

    function geolocalizar(callback) {
        if (!navigator.geolocation) {
            mensagem('Este navegador não oferece localização automática. Digite o endereço.');
            return;
        }
        mensagem('Buscando sua localização...');
        navigator.geolocation.getCurrentPosition(function (posicao) {
            mensagem('');
            callback(posicao.coords.latitude, posicao.coords.longitude);
        }, function () {
            mensagem('Não conseguimos acessar sua localização. Digite o endereço ou permita o acesso no navegador.');
        }, { enableHighAccuracy: false, timeout: 8000, maximumAge: 60000 });
    }

    function sincronizarControleCarregadores() {
        var controle = document.getElementById('btn-carregadores');
        if (!controle) {
            return;
        }
        if ('checked' in controle) {
            controle.checked = estado.mostrarCarregadores;
            return;
        }
        controle.setAttribute('aria-pressed', estado.mostrarCarregadores ? 'true' : 'false');
        controle.setAttribute('aria-label', estado.mostrarCarregadores
            ? 'Desligar carregadores no mapa' : 'Ligar carregadores no mapa');
    }

    function alternarCarregadores(evento) {
        var desejado = !estado.mostrarCarregadores;
        if (evento && evento.target && 'checked' in evento.target) {
            desejado = !!evento.target.checked;
        }
        estado.mostrarCarregadores = desejado;
        sincronizarControleCarregadores();
        garantirGrupos();
        if (grupos.carregadores) {
            if (estado.mostrarCarregadores && !mapa.hasLayer(grupos.carregadores)) {
                mapa.addLayer(grupos.carregadores);
            } else if (!estado.mostrarCarregadores && mapa.hasLayer(grupos.carregadores)) {
                mapa.removeLayer(grupos.carregadores);
            }
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        var noMapa = document.getElementById('mapa');
        if (!noMapa || typeof L === 'undefined') {
            return;
        }
        mapa = L.map(noMapa, { zoomControl: false, preferCanvas: true })
            .setView([-20.3155, -40.3128], 7);
        var atribuicaoPadrao = '© <a href="https://www.openstreetmap.org/copyright">' +
            'OpenStreetMap</a> contributors';
        var atribuicao = String(config.atribuicao || atribuicaoPadrao);
        if (atribuicao.indexOf('contributors') === -1) {
            atribuicao = atribuicaoPadrao;
        }
        if (atribuicao.indexOf('Open Charge Map') === -1) {
            atribuicao += ' · Dados de carregadores: <a href="https://openchargemap.org/site/about">' +
                'Open Charge Map</a>';
        }
        L.tileLayer(config.url, {
            attribution: atribuicao,
            maxZoom: config.maxZoom || 19
        }).addTo(mapa);
        L.control.zoom({ position: 'bottomright' }).addTo(mapa);
        garantirGrupos();

        mapa.on('moveend', function () {
            atualizarLinkPostos();
            agendarRegiao();
        });
        atualizarLinkPostos();
        setTimeout(function () { mapa.invalidateSize(); }, 250);

        var foco = window.ETRIP_FOCO;
        if (foco && pontoAtendido(foco.lat, foco.lon)) {
            mapa.setView([foco.lat, foco.lon], 16);
            var marcadorFoco = colocar('posto', foco.lat, foco.lon, '⚡');
            if (marcadorFoco) {
                marcadorFoco.bindPopup('<div class="popup-posto">' +
                    '<strong class="popup-posto__titulo">Carregador no mapa</strong>' +
                    linhaPopup('Origem do dado', 'Open Charge Map') + '</div>');
            }
        }

        var botaoLocalizacao = document.getElementById('btn-localizacao');
        if (botaoLocalizacao) {
            botaoLocalizacao.addEventListener('click', function () {
                geolocalizar(function (lat, lon) {
                    mapa.setView([lat, lon], 15);
                    if (ETRIP.aoLocalizar) {
                        ETRIP.aoLocalizar(lat, lon);
                    }
                });
            });
        }

        var controleCarregadores = document.getElementById('btn-carregadores');
        if (controleCarregadores) {
            controleCarregadores.addEventListener(
                controleCarregadores.tagName === 'INPUT' ? 'change' : 'click',
                alternarCarregadores
            );
        }
        sincronizarControleCarregadores();

        var ajustes = document.getElementById('raio-postos');
        if (ajustes) {
            ajustes.addEventListener('change', function () {
                atualizarLinkPostos();
                agendarRegiao();
            });
        }

        agendarRegiao();
    });

    function destacarParada(ordem) {
        var chave = String(ordem);
        var marcador = marcadoresParadas[chave] || marcadoresParadas[Number(chave)];
        if (!marcador || !mapa) {
            return false;
        }
        if (paradaDestacada && paradaDestacada._icon) {
            paradaDestacada._icon.classList.remove('marcador-mapa--ativo');
        }
        paradaDestacada = marcador;
        if (marcador._icon) {
            marcador._icon.classList.add('marcador-mapa--ativo');
        }
        marcador.once('popupclose', function () {
            if (marcador._icon) {
                marcador._icon.classList.remove('marcador-mapa--ativo');
            }
            if (paradaDestacada === marcador) {
                paradaDestacada = null;
            }
        });
        mapa.setView(marcador.getLatLng(), mapa.getZoom(), {
            paddingBottomRight: [0, paddingInferior],
            animate: true
        });
        marcador.openPopup();
        return true;
    }

    ETRIP.mapa = {
        desenharRota: desenharViagem,
        desenharViagem: desenharViagem,
        limpar: limpar,
        colocar: colocar,
        geolocalizar: geolocalizar,
        destacarParada: destacarParada,
        recarregarRegiao: function () {
            if (!mapa || estado.viagemAtiva) {
                return;
            }
            var centro = mapa.getCenter();
            var seletor = document.getElementById('raio-postos');
            regiao.chave = '';
            carregarRegiao(centro.lat, centro.lng, (seletor && seletor.value) || 25);
        },
        definirPaddingInferior: definirPaddingInferior,
        aoPainelSoltar: aoPainelSoltar,
        centro: function () {
            return mapa ? mapa.getCenter() : null;
        }
    };
})();
