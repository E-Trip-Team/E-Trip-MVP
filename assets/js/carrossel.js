/* carrossel.js — modelos com scroll-snap, versões e folha "Ver todos" */

(function () {
    'use strict';

    var ETRIP = window.ETRIP || (window.ETRIP = {});

    document.addEventListener('DOMContentLoaded', function () {
        var trilha = document.getElementById('carrossel-trilha');
        var modelos = window.ETRIP_MODELOS || [];
        if (!trilha || !modelos.length) {
            return;
        }

        var indice = 0;
        var titulo = document.getElementById('modelo-titulo');
        var contador = document.getElementById('modelo-contador');
        var bateria = document.getElementById('modelo-bateria');
        var conector = document.getElementById('modelo-conector');
        var carroceria = document.getElementById('modelo-carroceria');
        var versaoAtual = document.getElementById('versao-atual');
        var versaoId = document.getElementById('versao-id');
        var versaoLinha = document.getElementById('versao-linha');
        var listaVersoes = document.getElementById('lista-versoes');
        var itens = Array.prototype.slice.call(trilha.querySelectorAll('.carrossel-item'));

        function pintarVersao() {
            if (!versaoId || !modelos[indice]) {
                return;
            }
            var versoes = modelos[indice].versoes || [];
            var escolhida = versoes.find(function (v) {
                return String(v.id) === String(versaoId.value);
            }) || versoes[0];
            if (!escolhida) {
                return;
            }
            versaoId.value = escolhida.id;
            if (versaoAtual) {
                versaoAtual.textContent = escolhida.versao;
            }
            if (versaoLinha) {
                versaoLinha.classList.toggle('versao-linha--sem-seta', versoes.length <= 1);
            }
            if (listaVersoes) {
                listaVersoes.innerHTML = '';
                versoes.forEach(function (versao) {
                    var botao = document.createElement('button');
                    botao.type = 'button';
                    botao.className = 'opcao-lista';
                    botao.textContent = versao.versao;
                    if (String(versao.id) === String(escolhida.id)) {
                        botao.setAttribute('selecionado', '');
                    }
                    botao.addEventListener('click', function () {
                        versaoId.value = versao.id;
                        pintarVersao();
                        ETRIP.fecharFolhas();
                    });
                    listaVersoes.appendChild(botao);
                });
            }
        }

        function pintar() {
            var modelo = modelos[indice];
            if (!modelo) {
                return;
            }
            if (titulo) {
                titulo.textContent = modelo.modelo;
            }
            if (contador) {
                contador.textContent = (indice + 1) + ' de ' + modelos.length;
            }
            if (bateria) {
                bateria.textContent = modelo.bateria + ' kWh';
            }
            if (conector) {
                conector.textContent = modelo.conector || '—';
            }
            if (carroceria) {
                carroceria.textContent = modelo.carroceria || '—';
            }
            pintarVersao();
        }

        function irPara(novoIndice) {
            indice = Math.max(0, Math.min(modelos.length - 1, novoIndice));
            if (itens[indice]) {
                itens[indice].scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
            }
            pintar();
        }

        var atualizandoPorScroll = false;
        trilha.addEventListener('scroll', function () {
            if (atualizandoPorScroll) {
                return;
            }
            atualizandoPorScroll = true;
            var meio = trilha.scrollLeft + trilha.clientWidth / 2;
            var menor = Infinity;
            itens.forEach(function (item, i) {
                var centro = item.offsetLeft + item.offsetWidth / 2;
                var distancia = Math.abs(centro - meio);
                if (distancia < menor) {
                    menor = distancia;
                    indice = i;
                }
            });
            pintar();
            requestAnimationFrame(function () {
                atualizandoPorScroll = false;
            });
        }, { passive: true });

        var anterior = document.getElementById('carrossel-anterior');
        var proximo = document.getElementById('carrossel-proximo');
        if (anterior) {
            anterior.addEventListener('click', function () { irPara(indice - 1); });
        }
        if (proximo) {
            proximo.addEventListener('click', function () { irPara(indice + 1); });
        }

        var listaTodos = document.getElementById('lista-todos-modelos');
        if (listaTodos) {
            modelos.forEach(function (modelo, i) {
                var botao = document.createElement('button');
                botao.type = 'button';
                botao.className = 'opcao-lista';
                botao.textContent = modelo.modelo;
                botao.addEventListener('click', function () {
                    irPara(i);
                    ETRIP.fecharFolhas();
                });
                listaTodos.appendChild(botao);
            });
        }

        if (versaoLinha) {
            versaoLinha.addEventListener('click', function () {
                pintarVersao();
                ETRIP.abrirFolha('versoes-folha');
            });
        }

        ETRIP.modeloAtual = function () { return modelos[indice]; };
        ETRIP.irParaModelo = irPara;
        pintar();
    });
})();
