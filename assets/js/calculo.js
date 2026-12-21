/* calculo.js — autocomplete, cálculo, cartões de paradas e linha do tempo. */

(function () {
    'use strict';

    var ETRIP = window.ETRIP || (window.ETRIP = {});
    var FONTE_TEXTO = { api: 'Dados em tempo real', cache: 'Dados recentes', local: 'Dados locais (aproximados)' };
    var SITUACAO_TEXTO = {
        operacional: 'Operacional',
        desconhecido: 'Status não informado',
        fora_de_servico: 'Fora de serviço'
    };
    var CLASSIFICACAO_TEXTO = {
        seguro: 'Viagem segura',
        com_atencao: 'Viagem com atenção',
        exige_planejamento_especial: 'Planejamento especial',
        inviavel_com_seguranca: 'Inviável com segurança'
    };
    var DIAS_DESATUALIZADO = 365;

    function escapar(texto) {
        var div = document.createElement('div');
        div.textContent = texto == null ? '' : String(texto);
        return div.innerHTML;
    }

    /** Três pontos animados para o texto "Calculando...". */
    function pontosAnimadosHtml() {
        return '<span class="pontos-carregando" aria-hidden="true">' +
            '<i>.</i><i>.</i><i>.</i>' +
            '</span>';
    }

    function numero(valor, casas) {
        var n = Number(valor);
        if (!isFinite(n)) {
            return '—';
        }
        return n.toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas });
    }

    function potenciaTexto(valor) {
        var kw = Number(valor);
        return !isFinite(kw) || kw <= 0
            ? 'Potência não informada'
            : numero(kw, 1).replace(',0', '') + ' kW';
    }

    function bateriaTexto(valor) {
        return isFinite(Number(valor)) ? numero(valor, 0) + '%' : 'Não informada';
    }

    function kmTexto(valor) {
        return isFinite(Number(valor)) ? numero(valor, 1) + ' km' : 'Não informado';
    }

    function textoOu(valor, alternativo) {
        return valor === null || valor === undefined || String(valor).trim() === ''
            ? alternativo : String(valor);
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

    function dadosDesatualizados(valor) {
        if (!valor) {
            return false;
        }
        var data = new Date(String(valor));
        if (isNaN(data.getTime())) {
            return false;
        }
        return (Date.now() - data.getTime()) / 86400000 > DIAS_DESATUALIZADO;
    }

    function dado(rotulo, valor) {
        return '<div class="resultado-dado"><span class="resultado-dado__rotulo">' +
            escapar(rotulo) + '</span><span class="resultado-dado__valor">' +
            escapar(valor) + '</span></div>';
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
                    setTimeout(function () { botao.textContent = 'Copiar endereço'; }, 1800);
                }).catch(function () {
                    botao.textContent = 'Não foi possível copiar';
                });
            });
        });
    }

    function listaAvisos(dados) {
        var avisos = (dados.avisos || []).slice();
        if (!avisos.length && dados.aviso) {
            avisos.push(dados.aviso);
        }
        var paradas = dados.paradas || [];
        var semReserva = paradas.filter(function (parada) {
            return parada.sem_backup_seguro ||
                (parada.backup == null && parada.posto && parada.posto.status !== 'operacional');
        });
        var desatualizados = paradas.filter(function (parada) {
            return parada.posto && dadosDesatualizados(parada.posto.atualizado_em);
        });
        var desconhecidos = paradas.filter(function (parada) {
            var status = parada.posto ? parada.posto.status : '';
            return !status || status === 'desconhecido' || status === 'unknown';
        });

        if (dados.fonte === 'local' && !avisos.some(function (a) {
            return /local|fallback|aproximad/i.test(String(a));
        })) {
            avisos.push('Fallback local ativo: os dados podem estar desatualizados. Confirme os carregadores antes de viajar.');
        }
        if (semReserva.length && !avisos.some(function (a) {
            return /reserva|backup|alternativ/i.test(String(a));
        })) {
            avisos.push('Sem posto reserva seguro em ' + semReserva.length +
                (semReserva.length === 1 ? ' parada.' : ' paradas.'));
        }
        if (desatualizados.length && !avisos.some(function (a) {
            return /desatualiz|atualiza/i.test(String(a));
        })) {
            avisos.push('Dados desatualizados em ' + desatualizados.length +
                (desatualizados.length === 1 ? ' carregador.' : ' carregadores.'));
        }
        if (desconhecidos.length && !avisos.some(function (a) {
            return /status|situação|operacional/i.test(String(a));
        })) {
            avisos.push('Status desconhecido em ' + desconhecidos.length +
                (desconhecidos.length === 1 ? ' carregador.' : ' carregadores.'));
        }
        if (avisos.length && !avisos.some(function (a) {
            return /estimativa|estimad/i.test(String(a));
        })) {
            avisos.push('Horários, consumo e bateria são estimativas: confira as condições reais da viagem.');
        }

        var vistos = {};
        var unicos = avisos.filter(function (aviso) {
            var texto = textoOu(aviso, '').trim();
            if (!texto || vistos[texto]) {
                return false;
            }
            vistos[texto] = true;
            return true;
        });
        if (!unicos.length) {
            return '';
        }
        return '<section class="resultado-avisos-bloco">' +
            '<h3 class="linha-tempo__titulo">Avisos importantes</h3>' +
            '<ul class="resultado-avisos">' + unicos.map(function (aviso) {
                return '<li>' + escapar(textoOu(aviso, '')) + '</li>';
            }).join('') + '</ul></section>';
    }

    function enderecoPosto(posto) {
        return [posto.endereco, posto.cidade, posto.uf].filter(Boolean).join(' · ');
    }

    function classificacao(dados) {
        var valor = String(dados.classificacao_seguranca || dados.situacao_paradas || dados.situacao || '');
        if (valor === 'seguro' && dados.fonte === 'local') {
            valor = 'com_atencao';
        }
        var classe = CLASSIFICACAO_TEXTO[valor] ? valor : 'com_atencao';
        var descricao = {
            seguro: 'Rota planejada com reserva suficiente em todos os trechos.',
            com_atencao: 'A viagem é possível, mas exige atenção aos avisos abaixo.',
            exige_planejamento_especial: 'Esta viagem exigiria muitas paradas; revise o veículo ou o destino.',
            inviavel_com_seguranca: 'Não encontramos um plano que garanta a reserva mínima com segurança.'
        }[classe];
        return { classe: classe, titulo: CLASSIFICACAO_TEXTO[classe], descricao: descricao };
    }

    function cabecalhoEstado(dados) {
        var paradas = dados.paradas || [];
        var situacao = String(dados.situacao_paradas || '');
        var selo = classificacao(dados);
        var titulo;
        var descricao;
        var classe = '';

        if (situacao === 'inviavel_com_seguranca') {
            classe = ' resultado-card--erro';
            titulo = 'Inviável com segurança';
            descricao = selo.descricao;
        } else if (situacao === 'exige_planejamento_especial') {
            classe = ' resultado-card--alerta';
            titulo = 'Planejamento especial necessário';
            descricao = 'Esta viagem exigiria muitas paradas. Revise o veículo, a bateria de saída ou o destino.';
        } else if (paradas.length) {
            titulo = 'Viagem com ' + paradas.length + (paradas.length === 1 ? ' parada' : ' paradas');
            descricao = selo.classe === 'seguro'
                ? 'Recargas suficientes para manter a reserva mínima em cada trecho.'
                : selo.descricao;
        } else if (dados.situacao === 'chega_sem_reserva') {
            classe = ' resultado-card--alerta';
            titulo = 'Você chega, mas abaixo da reserva';
            descricao = dados.descricao || 'Considere recarregar antes de chegar.';
        } else {
            titulo = 'Aguenta tranquilo';
            descricao = 'Você chega com a reserva de bateria definida, sem precisar parar.';
        }

        if (selo.classe === 'com_atencao' && classe === '') {
            classe = ' resultado-card--alerta';
        }
        if (selo.classe === 'inviavel_com_seguranca') {
            classe = ' resultado-card--erro';
        }
        return { titulo: titulo, descricao: descricao, classe: classe, selo: selo };
    }

    function seloHtml(selo) {
        var icone = {
            seguro: '✓', com_atencao: '!',
            exige_planejamento_especial: '!', inviavel_com_seguranca: '×'
        }[selo.classe];
        return '<div class="selo-seguranca selo-seguranca--' + escapar(selo.classe) + '" role="status">' +
            '<span class="selo-seguranca__icone" aria-hidden="true">' + escapar(icone) + '</span>' +
            '<span class="selo-seguranca__texto"><strong>' + escapar(selo.titulo) + '</strong>' +
            '<small>' + escapar(selo.descricao) + '</small></span></div>';
    }

    function conectoresTexto(posto) {
        var lista = (posto.conectores || []).map(function (conector) {
            var tipo = textoOu(conector.tipo, '');
            var potencia = Number(conector.potencia_kw);
            if (tipo && isFinite(potencia) && potencia > 0) {
                return tipo + ' (' + potenciaTexto(potencia) + ')';
            }
            return tipo;
        }).filter(Boolean).filter(function (valor, indice, array) {
            return array.indexOf(valor) === indice;
        });
        return lista.length ? lista.join(', ') : 'Conectores não informados';
    }

    function cartaoParada(parada) {
        var posto = parada.posto || {};
        var endereco = enderecoPosto(posto);
        var backup = parada.backup || null;
        var status = textoOu(posto.status, 'desconhecido');
        var minutos = parada.minutos_carga === null || parada.minutos_carga === undefined
            ? 'Tempo indisponível'
            : numero(parada.minutos_carga, 0) + ' min';
        var potenciaEfetiva = parada.potencia_efetiva_kw;
        if (potenciaEfetiva === null || potenciaEfetiva === undefined) {
            potenciaEfetiva = posto.potencia_max_kw;
        }
        var html = '<article class="parada-cartao">' +
            '<div class="parada-cartao__cabecalho">' +
            '<span class="parada-cartao__numero" aria-label="Parada ' + escapar(parada.ordem) + '">' +
            escapar(parada.ordem) + '</span>' +
            '<div><strong>' + escapar(textoOu(posto.nome, 'Carregador')) + '</strong>' +
            '<span class="parada-status parada-status--' + escapar(status) + '">' +
            escapar(SITUACAO_TEXTO[status] || 'Status não informado') + '</span></div>' +
            '</div>' +
            (endereco ? '<p class="parada-cartao__linha">' + escapar(endereco) + '</p>' : '') +
            '<div class="parada-cartao__dados">' +
            dado('Bateria ao chegar', bateriaTexto(parada.bateria_chegada)) +
            dado('Bateria ao sair', bateriaTexto(parada.bateria_saida)) +
            dado('Tempo de carga', minutos) +
            dado('Potência', potenciaTexto(potenciaEfetiva)) +
            dado('Km acumulado', kmTexto(parada.km_acumulado)) +
            dado('Desvio', kmTexto(parada.desvio_km)) +
            '</div>' +
            '<p class="parada-cartao__linha"><span class="parada-cartao__rotulo">Conectores:</span> ' +
            escapar(conectoresTexto(posto)) + '</p>' +
            '<p class="parada-cartao__linha"><span class="parada-cartao__rotulo">Atualização:</span> ' +
            escapar(atualizadoTexto(posto.atualizado_em)) + '</p>' +
            '<p class="parada-cartao__linha"><span class="parada-cartao__rotulo">Motivo:</span> ' +
            escapar(textoOu(parada.motivo, 'Parada necessária para manter a reserva mínima.')) + '</p>';
        if (backup) {
            html += '<p class="parada-cartao__linha parada-cartao__backup">' +
                '<span class="parada-cartao__rotulo">Posto reserva:</span> ' +
                escapar(textoOu(backup.nome, 'Carregador alternativo')) +
                (backup.endereco ? ' · ' + escapar(backup.endereco) : '') +
                (backup.distancia_km !== undefined && isFinite(Number(backup.distancia_km))
                    ? ' · ' + numero(backup.distancia_km, 1) + ' km' : '') +
                '</p>';
        } else if (parada.sem_backup_seguro) {
            html += '<p class="parada-cartao__linha parada-cartao__sem-reserva">' +
                'Sem posto reserva seguro nas proximidades.</p>';
        }
        var linkNavegar = textoOu(parada.link_navegar, '');
        html += '<div class="parada-cartao__acoes">' +
            '<button type="button" class="botao botao--secundario botao--pequeno" data-parada="' +
            escapar(parada.ordem) + '">Ver no mapa</button>' +
            (linkNavegar ? '<a class="botao botao--secundario botao--pequeno" href="' + escapar(linkNavegar) +
                '" target="_blank" rel="noopener noreferrer" aria-label="Navegar até a parada ' + escapar(parada.ordem) + ' no Google Maps">Navegar até aqui</a>' : '') +
            (endereco ? '<button type="button" class="botao botao--secundario botao--pequeno" data-copiar="' +
                escapar(endereco) + '">Copiar endereço</button>' : '') +
            '</div></article>';
        return html;
    }

    function linhaTempo(dados) {
        var paradas = dados.paradas || [];
        var origem = dados.origem || {};
        var destino = dados.destino || {};
        var saida = dados.percentual_saida;
        if (saida === null || saida === undefined) {
            saida = (dados.bateria || {}).saida_percentual;
        }
        var html = '<section class="linha-tempo-bloco" aria-label="Linha do tempo da viagem">' +
            '<h3 class="linha-tempo__titulo">Sua viagem, passo a passo</h3>' +
            '<ol class="linha-tempo">';
        html += '<li class="linha-tempo__item">' +
            '<span class="linha-tempo__ponto linha-tempo__ponto--inicio">A</span>' +
            '<div class="linha-tempo__conteudo"><strong>Origem · ' +
            escapar(textoOu(origem.nome, 'Origem')) + '</strong>' +
            '<span>Bateria atual: ' + bateriaTexto(saida) + '</span>' +
            '<span>0 km · sai com ' + bateriaTexto(saida) + '</span></div></li>';

        paradas.forEach(function (parada) {
            var posto = parada.posto || {};
            var cidade = [posto.cidade, posto.uf].filter(Boolean).join(' · ');
            var minutos = parada.minutos_carga === null || parada.minutos_carga === undefined
                ? 'Tempo indisponível' : numero(parada.minutos_carga, 0) + ' min';
            html += '<li class="linha-tempo__item">' +
                '<span class="linha-tempo__ponto">' + escapar(parada.ordem) + '</span>' +
                '<div class="linha-tempo__conteudo"><strong>' +
                escapar(textoOu(posto.nome, 'Carregador')) +
                (cidade ? ' · ' + escapar(cidade) : '') + '</strong>' +
                '<span>' + kmTexto(parada.km_acumulado) + ' · bateria: ' +
                bateriaTexto(parada.bateria_chegada) + ' ao chegar → ' +
                bateriaTexto(parada.bateria_saida) + ' ao sair</span>' +
                '<span>Carga: ' + escapar(minutos) + ' · ' +
                escapar(textoOu(parada.motivo, 'Parada necessária para manter a reserva mínima.')) +
                '</span></div></li>';
        });

        var bateriaFinal = dados.bateria_final_percentual;
        if (bateriaFinal === null || bateriaFinal === undefined) {
            bateriaFinal = (dados.bateria || {}).chegada_percentual;
        }
        html += '<li class="linha-tempo__item">' +
            '<span class="linha-tempo__ponto linha-tempo__ponto--fim">B</span>' +
            '<div class="linha-tempo__conteudo"><strong>Destino · ' +
            escapar(textoOu(destino.nome, 'Destino')) + '</strong>' +
            '<span>' + numero(dados.distancia_km, 1) + ' km · bateria estimada na chegada: ' +
            bateriaTexto(bateriaFinal) + '</span></div></li>';
        html += '</ol></section>';
        return html;
    }

    function desenharResultado(dados) {
        var area = document.getElementById('resultado-area');
        var regiaoArea = document.getElementById('regiao-area');
        if (!area) {
            return;
        }
        if (regiaoArea) {
            regiaoArea.innerHTML = '';
        }
        var estado = cabecalhoEstado(dados);
        var paradas = dados.paradas || [];
        var html = '<article class="resultado-card' + estado.classe + '">';
        html += seloHtml(estado.selo);
        html += '<h2 class="resultado-titulo">' + escapar(dados.titulo || estado.titulo) + '</h2>';
        if (estado.classe !== '' && estado.titulo !== dados.titulo) {
            html += '<h3 class="resultado-subtitulo">' + escapar(estado.titulo) + '</h3>';
        }
        html += '<p class="cartao__texto">' + escapar(estado.descricao || dados.descricao) + '</p>';

        // Um plano inviável não tem distância, tempo ou custo confiáveis.
        // Mostrar zeros aqui passaria a impressão de que a viagem foi calculada.
        var temNumeros = Number(dados.distancia_km) > 0
            && estado.selo.classe !== 'inviavel_com_seguranca';
        if (temNumeros) {
            html += '<div class="resultado-dados resultado-dados--resumo">' +
                dado('Tempo total', numero(dados.tempo_total_min, 0) + ' min') +
                dado('Distância', numero(dados.distancia_km, 1) + ' km') +
                dado('Custo estimado', 'R$ ' + numero(dados.custo_estimado, 2)) +
                dado('Reserva efetiva', numero(dados.reserva_percentual_efetiva, 0) + '%') +
                dado('Rodagem', numero(dados.duracao_min, 0) + ' min') +
                dado('Recarga', numero(dados.tempo_carga_min, 0) + ' min') +
                dado('Informação', FONTE_TEXTO[dados.fonte] || 'Dados locais (aproximados)') +
                '</div>';
        }

        html += listaAvisos(dados);
        html += linhaTempo(dados);

        var linksGm = dados.links_google_maps || [];
        var clsGm = String(dados.classificacao_seguranca || dados.situacao_paradas || dados.situacao || '');
        if (linksGm.length && clsGm !== 'inviavel_com_seguranca' && clsGm !== 'erro') {
            html += '<section class="gmaps-bloco" aria-label="Abrir no Google Maps">' +
                '<h3 class="linha-tempo__titulo">Navegar no Google Maps</h3>' +
                '<div class="gmaps-bloco__acoes">' +
                linksGm.map(function (l) {
                    var rotulo = textoOu(l.rotulo, 'Abrir no Google Maps');
                    return '<a class="botao botao--secundario botao--pequeno" href="' + escapar(l.url) +
                        '" target="_blank" rel="noopener noreferrer" aria-label="' + escapar(rotulo) + '">' +
                        escapar(rotulo) + '</a>';
                }).join('') +
                '</div>' +
                (linksGm.length > 1 ? '<p class="gmaps-bloco__nota">A viagem foi dividida por limite do Google Maps. A próxima parte começa na última parada da anterior.</p>' : '') +
                '<p class="gmaps-bloco__aviso">O Google Maps pode traçar um caminho ligeiramente diferente e não conhece a bateria do seu carro. Mantenha as paradas planejadas.</p>' +
                '</section>';
        }

        if (paradas.length) {
            html += '<section class="paradas-lista" aria-label="Detalhes das paradas">' +
                '<h3 class="linha-tempo__titulo">Detalhes das paradas</h3>' +
                paradas.map(cartaoParada).join('') + '</section>';
        } else if (estado.classe.indexOf('erro') !== -1) {
            html += '<p class="estado-vazio">Sem carregadores seguros para este trecho. Reduza a distância, aumente a bateria de saída ou escolha outro veículo.</p>';
        }

        html += '</article>';
        area.innerHTML = html;
        ligarCopia(area);
        area.querySelectorAll('[data-parada]').forEach(function (botao) {
            botao.addEventListener('click', function () {
                if (ETRIP.mapa && ETRIP.mapa.destacarParada) {
                    ETRIP.mapa.destacarParada(textoOu(botao.getAttribute('data-parada'), '1'));
                }
            });
        });

        if (ETRIP.sheet && typeof ETRIP.sheet.mostrarResultado === 'function') {
            ETRIP.sheet.mostrarResultado();
        }
        if (ETRIP.mapa && !dados.erro) {
            ETRIP.mapa.desenharViagem(dados);
        }
        if (ETRIP.fecharFolhas) {
            ETRIP.fecharFolhas();
        }
        area.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function erro(texto) {
        var area = document.getElementById('calculo-erro');
        if (area) {
            area.textContent = texto === '' ? '' : (texto || 'Não foi possível calcular agora. Tente de novo.');
        }
    }

    function cartaoErro(texto) {
        return '<article class="resultado-card resultado-card--erro">' +
            '<h2 class="resultado-titulo">Não foi possível calcular</h2>' +
            '<p class="cartao__texto">' + escapar(texto) + '</p>' +
            '<p class="estado-vazio">Ajuste os dados ou tente novamente em instantes.</p>' +
            '</article>';
    }

    function validarPonto(campo, prefixo) {
        var texto = campo.value.trim();
        var lat = parseFloat(document.getElementById(prefixo + '_lat').value);
        var lon = parseFloat(document.getElementById(prefixo + '_lon').value);
        var temCoordenadas = isFinite(lat) && isFinite(lon) && texto !== '';
        if (!temCoordenadas && texto.length < 3) {
            throw new Error('Digite ao menos 3 caracteres para origem e destino.');
        }
        return {
            nome: texto,
            lat: isFinite(lat) ? lat : null,
            lon: isFinite(lon) ? lon : null
        };
    }

    function configurarAutocomplete(prefixo) {
        var campo = document.getElementById(prefixo);
        var lista = document.getElementById(prefixo + '-sugestoes');
        if (!campo || !lista) {
            return;
        }
        var temporizador = null;
        var controle = null;

        function fechar() {
            lista.innerHTML = '';
            lista.hidden = true;
        }

        function limparCoordenadas() {
            document.getElementById(prefixo + '_lat').value = '';
            document.getElementById(prefixo + '_lon').value = '';
        }

        campo.addEventListener('input', function () {
            limparCoordenadas();
            if (temporizador) {
                clearTimeout(temporizador);
            }
            var texto = campo.value.trim();
            if (texto.length < 3) {
                fechar();
                return;
            }
            temporizador = setTimeout(function () {
                if (controle) {
                    controle.abort();
                }
                controle = new AbortController();
                fetch('/api/geocoding.php?modo=autocomplete&q=' + encodeURIComponent(texto), {
                    signal: controle.signal
                }).then(function (r) { return r.json(); }).then(function (dados) {
                    var resultados = dados.resultados || [];
                    if (!resultados.length) {
                        fechar();
                        return;
                    }
                    lista.innerHTML = resultados.map(function (item, indice) {
                        return '<button type="button" role="option" data-indice="' + indice + '">' +
                            escapar(item.nome) + '</button>';
                    }).join('');
                    lista.hidden = false;
                    lista.querySelectorAll('[data-indice]').forEach(function (opcao) {
                        opcao.addEventListener('click', function () {
                            var escolhido = resultados[Number(opcao.dataset.indice)];
                            campo.value = escolhido.nome;
                            document.getElementById(prefixo + '_lat').value = escolhido.lat;
                            document.getElementById(prefixo + '_lon').value = escolhido.lon;
                            fechar();
                        });
                    });
                }).catch(function (e) {
                    if (e.name !== 'AbortError') {
                        fechar();
                    }
                });
            }, 250);
        });

        campo.addEventListener('blur', function () {
            setTimeout(fechar, 180);
        });
    }

    function preencherComLocalizacao(lat, lon) {
        fetch('/api/geocoding.php?modo=reverse&lat=' + encodeURIComponent(lat) +
            '&lon=' + encodeURIComponent(lon)).then(function (r) {
            return r.json();
        }).then(function (dados) {
            var primeiro = (dados.resultados || [])[0] || {};
            var campo = document.getElementById('origem');
            campo.value = primeiro.nome || 'Minha localização';
            document.getElementById('origem_lat').value = lat;
            document.getElementById('origem_lon').value = lon;
        }).catch(function () {
            erro('Não foi possível identificar o endereço deste ponto. Você pode digitá-lo.');
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        configurarAutocomplete('origem');
        configurarAutocomplete('destino');

        var geolocalizar = document.getElementById('origem-geolocalizar');
        if (geolocalizar && ETRIP.mapa) {
            geolocalizar.addEventListener('click', function () {
                ETRIP.mapa.geolocalizar(preencherComLocalizacao);
            });
        }
        ETRIP.aoLocalizar = preencherComLocalizacao;

        var bateria = document.getElementById('bateria-saida');
        if (bateria) {
            var pintar = function () {
                var valor = Number(bateria.value);
                bateria.style.setProperty('--p', valor + '%');
                bateria.style.setProperty('--cor', valor < 15 ? 'var(--erro)' : valor < 30 ? 'var(--alerta)' : 'var(--sucesso)');
                var etiqueta = document.getElementById('bateria-pct');
                if (etiqueta) {
                    etiqueta.textContent = valor + '%';
                }
            };
            bateria.addEventListener('input', pintar);
            pintar();
        }

        var desejada = document.getElementById('bateria-chegada-desejada');
        if (desejada) {
            var pintarDesejada = function () {
                desejada.style.setProperty('--p', desejada.value + '%');
                var etiqueta = document.getElementById('bateria-chegada-valor');
                if (etiqueta) {
                    etiqueta.textContent = desejada.value + '%';
                }
            };
            desejada.addEventListener('input', pintarDesejada);
            pintarDesejada();
        }

        var botao = document.getElementById('btn-calcular');
        if (!botao) {
            return;
        }

        botao.addEventListener('click', function () {
            var area = document.getElementById('resultado-area');
            var regiaoArea = document.getElementById('regiao-area');
            var mensagemErro = document.getElementById('calculo-erro');
            var statusMapa = document.getElementById('mapa-status');
            if (mensagemErro) {
                mensagemErro.textContent = '';
            }
            if (statusMapa) {
                statusMapa.hidden = true;
                statusMapa.textContent = '';
            }
            var origem;
            var destino;
            try {
                origem = validarPonto(document.getElementById('origem'), 'origem');
                destino = validarPonto(document.getElementById('destino'), 'destino');
            } catch (e) {
                erro(e.message);
                return;
            }

            var corpo = {
                origem: origem.nome,
                destino: destino.nome,
                percentual_saida: Number((document.getElementById('bateria-saida') || {}).value || 80),
                percentual_chegada: Number((document.getElementById('bateria-chegada-desejada') || {}).value || 20)
            };
            if (origem.lat !== null && origem.lon !== null) {
                corpo.origem_lat = origem.lat;
                corpo.origem_lon = origem.lon;
            }
            if (destino.lat !== null && destino.lon !== null) {
                corpo.destino_lat = destino.lat;
                corpo.destino_lon = destino.lon;
            }

            botao.disabled = true;
            botao.setAttribute('aria-busy', 'true');
            botao.setAttribute('aria-label', 'Calculando viagem');
            botao.innerHTML = 'Calculando' + pontosAnimadosHtml();
            if (area) {
                area.innerHTML = '<article class="resultado-card resultado-card--carregando">' +
                    '<h2 class="resultado-titulo">Calculando sua viagem' + pontosAnimadosHtml() + '</h2>' +
                    '<p class="cartao__texto">Consultando rota, bateria e carregadores no caminho.</p>' +
                    '<div class="indicador-carregando" aria-hidden="true"><i></i><i></i><i></i></div>' +
                    '</article>';
            }
            if (regiaoArea) {
                regiaoArea.innerHTML = '';
            }
            if (ETRIP.mapa) {
                ETRIP.mapa.limpar();
            }

            fetch('/api/calcular.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(corpo)
            }).then(function (r) {
                return r.json();
            }).then(function (dados) {
                // "Inviável com segurança" também é um resultado: o cartão
                // mostra os avisos e o posto sugerido, em vez de um erro genérico.
                if (!dados.titulo) {
                    throw new Error(dados.descricao || 'Não foi possível calcular agora. Tente de novo.');
                }
                erro('');
                desenharResultado(dados);
                var alvo = document.getElementById('busca-campo-texto');
                if (alvo) {
                    alvo.textContent = (dados.destino || {}).nome || destino.nome;
                }
            }).catch(function (e) {
                erro(e.message || 'Não foi possível calcular agora. Tente de novo.');
                if (area) {
                    area.innerHTML = cartaoErro(e.message);
                }
                if (ETRIP.mapa) {
                    ETRIP.mapa.limpar();
                    ETRIP.mapa.recarregarRegiao();
                }
            }).finally(function () {
                botao.disabled = false;
                botao.removeAttribute('aria-busy');
                botao.removeAttribute('aria-label');
                botao.textContent = 'Calcular viagem';
            });
        });

        var reabrir = window.ETRIP_REABRIR;
        if (reabrir && reabrir.origem && reabrir.destino) {
            document.getElementById('origem').value = reabrir.origem.nome;
            document.getElementById('destino').value = reabrir.destino.nome;
            document.getElementById('origem_lat').value = reabrir.origem.lat;
            document.getElementById('origem_lon').value = reabrir.origem.lon;
            document.getElementById('destino_lat').value = reabrir.destino.lat;
            document.getElementById('destino_lon').value = reabrir.destino.lon;
            if (document.getElementById('bateria-saida')) {
                document.getElementById('bateria-saida').value = reabrir.percentual_saida;
                document.getElementById('bateria-saida').dispatchEvent(new Event('input'));
            }
            if (document.getElementById('bateria-chegada-desejada')) {
                document.getElementById('bateria-chegada-desejada').value = reabrir.percentual_chegada;
                document.getElementById('bateria-chegada-desejada').dispatchEvent(new Event('input'));
            }
            botao.click();
        }
    });
})();
