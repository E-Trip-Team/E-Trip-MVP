/* bottomsheet.js — painel inferior com altura livre (arrasto). */

(function () {
    'use strict';

    var ETRIP = window.ETRIP || (window.ETRIP = {});
    var CHAVE = 'etrip-painel-altura-v1';
    var MIN_ALTURA = 130;
    var MAX_FATOR = 0.88;
    var INICIAL_FATOR = 0.45;
    var IMA = 40;
    var TRANSICAO_MS = 200;

    document.addEventListener('DOMContentLoaded', function () {
        var sheet = document.getElementById('sheet-mapa');
        var alca = document.getElementById('sheet-alca');
        var cabecalho = document.getElementById('sheet-cabecalho');
        var corpo = document.getElementById('sheet-corpo');
        if (!sheet || !alca || !corpo) {
            return;
        }

        var reduzMovimento = window.matchMedia('(prefers-reduced-motion: reduce)');
        var desktop = window.matchMedia('(min-width: 900px)');
        var altura = 0;
        var ultimaMobile = null;
        var arrasto = null;
        var arrastou = false;
        var suprimirClique = false;
        var raf = 0;
        var pendente = null;
        var timerAnim = 0;
        var timerTeclado = 0;

        function viewport() {
            return window.visualViewport || null;
        }

        function viewportAltura() {
            var vv = viewport();
            return Math.max(240, (vv && vv.height) || window.innerHeight || 600);
        }

        function maxAltura() {
            return Math.round(viewportAltura() * MAX_FATOR);
        }

        function minAltura() {
            var seguro = parseFloat(getComputedStyle(sheet).paddingBottom) || 0;
            // Alça (44px) + busca (50px) + respiro (6px), no mínimo ~130px.
            return Math.max(MIN_ALTURA, Math.round(100 + seguro));
        }

        function limitar(valor) {
            var min = minAltura();
            var max = Math.max(min, maxAltura());
            var numero = Number(valor);
            if (!isFinite(numero)) {
                numero = min;
            }
            return Math.min(max, Math.max(min, numero));
        }

        function noMaximo(valor) {
            return valor >= maxAltura() - 2;
        }

        function lerSalva() {
            try {
                var valor = parseFloat(localStorage.getItem(CHAVE));
                return isFinite(valor) ? valor : null;
            } catch (e) {
                return null;
            }
        }

        function salvar(valor) {
            try {
                localStorage.setItem(CHAVE, String(Math.round(valor)));
            } catch (e) {
                // Preferência local: não bloqueia se o navegador negar.
            }
        }

        function bottomMapa(valor) {
            return Math.round(valor + 16);
        }

        function atualizarMapa(valor) {
            var bottom = bottomMapa(valor);
            document.documentElement.style.setProperty('--sheet-altura-atual', bottom + 'px');
            if (ETRIP.mapa && typeof ETRIP.mapa.definirPaddingInferior === 'function') {
                ETRIP.mapa.definirPaddingInferior(bottom);
            }
        }

        function atualizarAria(valor) {
            var min = minAltura();
            var max = Math.max(min, maxAltura());
            var pct = max === min ? 100 : Math.round(((valor - min) / (max - min)) * 100);
            pct = Math.min(100, Math.max(0, pct));
            alca.setAttribute('aria-valuemin', '0');
            alca.setAttribute('aria-valuemax', '100');
            alca.setAttribute('aria-valuenow', String(pct));
            alca.setAttribute('aria-valuetext', pct + '% da altura do painel');
        }

        function definirAltura(valor, opcoes) {
            opcoes = opcoes || {};

            if (desktop.matches) {
                sheet.style.removeProperty('--altura-painel');
                sheet.classList.remove(
                    'bottomsheet--arrastando', 'bottomsheet--animando', 'bottomsheet--maximo'
                );
                corpo.style.overflowY = '';
                alca.setAttribute('aria-valuenow', '100');
                alca.setAttribute('aria-valuetext', 'Painel lateral fixo');
                document.documentElement.style.setProperty('--sheet-altura-atual', '24px');
                if (ETRIP.mapa && typeof ETRIP.mapa.definirPaddingInferior === 'function') {
                    ETRIP.mapa.definirPaddingInferior(24);
                }
                return;
            }

            var alvo = limitar(valor);
            altura = alvo;
            ultimaMobile = alvo;
            sheet.style.setProperty('--altura-painel', alvo + 'px');
            var maximizado = noMaximo(alvo);
            sheet.classList.toggle('bottomsheet--maximo', maximizado);
            corpo.style.overflowY = maximizado ? 'auto' : 'hidden';
            atualizarAria(alvo);

            if (opcoes.animar && !reduzMovimento.matches) {
                sheet.classList.add('bottomsheet--animando');
                window.clearTimeout(timerAnim);
                timerAnim = window.setTimeout(function () {
                    sheet.classList.remove('bottomsheet--animando');
                }, TRANSICAO_MS);
            } else {
                sheet.classList.remove('bottomsheet--animando');
            }

            if (opcoes.salvar) {
                salvar(alvo);
            }
            atualizarMapa(alvo);
        }

        function alturaAtual() {
            if (altura) {
                return altura;
            }
            var calculada = parseFloat(getComputedStyle(sheet).height);
            return limitar(isFinite(calculada) ? calculada : viewportAltura() * INICIAL_FATOR);
        }

        function agendarAltura(valor) {
            pendente = limitar(valor);
            if (raf) {
                return;
            }
            raf = window.requestAnimationFrame(function () {
                raf = 0;
                if (pendente === null) {
                    return;
                }
                definirAltura(pendente, { animar: false, salvar: false });
                pendente = null;
            });
        }

        function finalizarArrasto(evento) {
            if (!arrasto) {
                return;
            }
            var cancelado = evento.type === 'pointercancel';
            var velocidade = arrasto.velocidade;
            arrasto = null;

            if (raf) {
                window.cancelAnimationFrame(raf);
                raf = 0;
            }
            if (pendente !== null) {
                definirAltura(pendente, { animar: false, salvar: false });
                pendente = null;
            }
            sheet.classList.remove('bottomsheet--arrastando');

            var alvo = alturaAtual();
            if (!cancelado && !reduzMovimento.matches && arrastou) {
                // Inércia curta: move no máximo ~180ms de gesto, sem "solta e voa".
                alvo = limitar(alvo - velocidade * 180);
            }

            var min = minAltura();
            var max = Math.max(min, maxAltura());
            if (Math.abs(alvo - min) <= IMA) {
                alvo = min;
            } else if (Math.abs(alvo - max) <= IMA) {
                alvo = max;
            }

            definirAltura(alvo, { animar: true, salvar: true });
            if (ETRIP.mapa && typeof ETRIP.mapa.aoPainelSoltar === 'function') {
                ETRIP.mapa.aoPainelSoltar(bottomMapa(alvo));
            }
        }

        function iniciarArrasto(evento, origem) {
            if (desktop.matches || arrasto) {
                return;
            }
            if (evento.button !== undefined && evento.button !== 0) {
                return;
            }
            var alvo = evento.target;
            /*A causa do bug: o gesto iniciado na barra de busca/botões era ignorado.
              Agora ele também vira arrasto; o clique só é suprimido se houver movimento.*/
            var interativo = origem !== 'alca' && !!(alvo && alvo.closest &&
                alvo.closest('button, a, input, select, textarea, label, [role="button"]'));

            arrasto = {
                pointerId: evento.pointerId,
                inicioY: evento.clientY,
                inicioAltura: alturaAtual(),
                ultimoY: evento.clientY,
                ultimoT: performance.now(),
                velocidade: 0,
                interativo: interativo
            };
            arrastou = false;
            suprimirClique = false;
            sheet.classList.add('bottomsheet--arrastando');
            sheet.classList.remove('bottomsheet--animando');
            try {
                (evento.currentTarget || sheet).setPointerCapture(evento.pointerId);
            } catch (e) {
                // Navegadores sem Pointer Events completos ainda recebem window.pointermove.
            }
            /* Em alça/cabeçalho puro, bloqueia o click/toque padrão.
              Em botões da busca, preserva o tap para abrir a folha. */
            if (!interativo) {
                evento.preventDefault();
            }
        }

        function moverArrasto(evento) {
            if (!arrasto || evento.pointerId !== arrasto.pointerId) {
                return;
            }
            var dy = evento.clientY - arrasto.inicioY;
            if (Math.abs(dy) > 4) {
                arrastou = true;
                if (arrasto.interativo) {
                    suprimirClique = true;
                }
            }
            var agora = performance.now();
            var dt = agora - arrasto.ultimoT;
            if (dt > 0) {
                var instantanea = (evento.clientY - arrasto.ultimoY) / dt;
                arrasto.velocidade = arrasto.velocidade * 0.7 + instantanea * 0.3;
                arrasto.ultimoY = evento.clientY;
                arrasto.ultimoT = agora;
            }
            agendarAltura(arrasto.inicioAltura - dy);
            evento.preventDefault();
        }

        function fimArrasto(evento) {
            if (!arrasto || (evento.pointerId !== undefined && evento.pointerId !== arrasto.pointerId)) {
                return;
            }
            finalizarArrasto(evento);
        }

        function alvoTexto(elemento) {
            if (!elemento || !elemento.matches) {
                return false;
            }
            return elemento.matches(
                'input:not([type="hidden"]):not([type="range"]):not([type="checkbox"]):not([type="radio"]),' +
                'textarea, [contenteditable="true"]'
            );
        }

        function garantirCampoVisivel(campo) {
            var vv = viewport();
            if (!vv || !campo || !campo.getBoundingClientRect) {
                return;
            }
            var folha = campo.closest ? campo.closest('.folha') : null;
            var sugestoes = campo.parentElement && campo.parentElement.querySelector
                ? campo.parentElement.querySelector('.sugestoes:not([hidden])')
                : null;
            var alvo = sugestoes || campo;
            var limite = Math.max(0, vv.offsetTop || 0) + vv.height - 8;
            var ret = alvo.getBoundingClientRect();
            if (ret.bottom <= limite) {
                return;
            }
            var delta = ret.bottom - limite;
            if (folha) {
                folha.scrollTop += delta;
            } else if (window.scrollY !== undefined) {
                window.scrollBy(0, delta);
            }
        }

        function verificarTeclado() {
            var vv = viewport();
            var teclado = vv
                ? Math.max(0, Math.round(window.innerHeight - vv.height - Math.max(0, vv.offsetTop || 0)))
                : 0;
            var aberto = teclado > 120 && !desktop.matches;
            document.documentElement.style.setProperty('--teclado-altura', aberto ? teclado + 'px' : '0px');
            document.documentElement.classList.toggle('teclado-aberto', aberto);
            if (!aberto) {
                return;
            }
            var ativo = document.activeElement;
            if (ativo && sheet.contains(ativo)) {
                definirAltura(Math.min(maxAltura(), Math.round(vv.height * 0.82)), {
                    animar: false,
                    salvar: false
                });
            }
            window.setTimeout(function () { garantirCampoVisivel(ativo); }, 90);
        }

        // Alça e cabeçalho: área de arrasto (>= 44px), sem mexer no mapa.
        alca.addEventListener('pointerdown', function (evento) {
            iniciarArrasto(evento, 'alca');
        }, { passive: false });
        if (cabecalho) {
            cabecalho.addEventListener('pointerdown', function (evento) {
                iniciarArrasto(evento, 'cabecalho');
            }, { passive: false });

            // Arrastou a busca? Não abre a folha; um tap normal continua abrindo.
            cabecalho.addEventListener('click', function (evento) {
                if (!suprimirClique) {
                    return;
                }
                evento.preventDefault();
                evento.stopPropagation();
                suprimirClique = false;
                arrastou = false;
            }, true);
        }
        window.addEventListener('pointermove', moverArrasto, { passive: false });
        window.addEventListener('pointerup', fimArrasto);
        window.addEventListener('pointercancel', fimArrasto);

        // Toque no painel nunca deve arrastar o mapa por engano.
        sheet.addEventListener('pointerdown', function (evento) {
            evento.stopPropagation();
        });

        // Toque na alça: alterna entre altura confortável e máxima.
        alca.addEventListener('click', function () {
            if (arrastou) {
                arrastou = false;
                return;
            }
            var confortavel = Math.max(minAltura(), Math.round(viewportAltura() * INICIAL_FATOR));
            var atual = alturaAtual();
            var alvo;
            if (noMaximo(atual)) {
                alvo = confortavel;
            } else if (atual <= confortavel + 8) {
                alvo = maxAltura();
            } else {
                alvo = confortavel;
            }
            definirAltura(alvo, { animar: true, salvar: true });
        });

        // Teclado: alça é um slider vertical acessível.
        alca.addEventListener('keydown', function (evento) {
            if (desktop.matches) {
                return;
            }
            var passo = Math.max(24, Math.round(viewportAltura() * 0.08));
            var atual = alturaAtual();
            var alvo = null;
            if (evento.key === 'ArrowUp' || evento.key === 'PageUp') {
                alvo = atual + passo;
            } else if (evento.key === 'ArrowDown' || evento.key === 'PageDown') {
                alvo = atual - passo;
            } else if (evento.key === 'Home') {
                alvo = minAltura();
            } else if (evento.key === 'End') {
                alvo = maxAltura();
            }
            if (alvo === null) {
                return;
            }
            definirAltura(alvo, { animar: true, salvar: true });
            evento.preventDefault();
        });

        // Campos de texto: expande o painel e acompanha o teclado virtual.
        document.addEventListener('focusin', function (evento) {
            if (!alvoTexto(evento.target)) {
                return;
            }
            var noPainel = sheet.contains(evento.target);
            var naFolha = !!(evento.target.closest && evento.target.closest('.folha'));
            if (!noPainel && !naFolha) {
                return;
            }
            if (noPainel) {
                definirAltura(Math.max(alturaAtual(), Math.round(viewportAltura() * 0.62)), {
                    animar: !reduzMovimento.matches,
                    salvar: false
                });
            }
            window.clearTimeout(timerTeclado);
            timerTeclado = window.setTimeout(verificarTeclado, 120);
        });

        document.addEventListener('focusout', function () {
            window.clearTimeout(timerTeclado);
            timerTeclado = window.setTimeout(verificarTeclado, 200);
        });

        if (viewport()) {
            viewport().addEventListener('resize', function () {
                if (arrasto) {
                    return;
                }
                verificarTeclado();
                definirAltura(alturaAtual(), { animar: false, salvar: false });
            });
            viewport().addEventListener('scroll', function () {
                var ativo = document.activeElement;
                if (ativo && alvoTexto(ativo)) {
                    garantirCampoVisivel(ativo);
                }
            });
        }

        window.addEventListener('resize', function () {
            if (arrasto) {
                return;
            }
            definirAltura(alturaAtual(), { animar: false, salvar: false });
        });

        function mostrarResultado() {
            if (desktop.matches) {
                atualizarMapa(24);
                return;
            }
            definirAltura(maxAltura(), { animar: !reduzMovimento.matches, salvar: false });
            window.setTimeout(function () {
                var atual = alturaAtual();
                atualizarMapa(atual);
                if (ETRIP.mapa && typeof ETRIP.mapa.aoPainelSoltar === 'function') {
                    ETRIP.mapa.aoPainelSoltar(bottomMapa(atual));
                }
            }, TRANSICAO_MS + 20);
        }

        // Estado inicial: última altura escolhida ou ~45% da viewport.
        var inicial = lerSalva();
        if (inicial === null) {
            inicial = Math.round(viewportAltura() * INICIAL_FATOR);
        }
        definirAltura(inicial, { animar: false, salvar: false });

        if (desktop.addEventListener) {
            desktop.addEventListener('change', function () {
                if (desktop.matches) {
                    ultimaMobile = altura;
                    definirAltura(altura, { animar: false, salvar: false });
                    return;
                }
                var salva = ultimaMobile !== null ? ultimaMobile : lerSalva();
                if (salva === null) {
                    salva = Math.round(viewportAltura() * INICIAL_FATOR);
                }
                definirAltura(salva, { animar: false, salvar: false });
            });
        }

        ETRIP.sheet = {
            altura: alturaAtual,
            mostrarResultado: mostrarResultado,
            expandir: function () { definirAltura(maxAltura(), { animar: !reduzMovimento.matches }); },
            minimizar: function () { definirAltura(minAltura(), { animar: !reduzMovimento.matches }); }
        };
    });
})();
