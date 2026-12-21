/* menu.js — folhas, menu, confirmações e preferências locais */

(function () {
    'use strict';

    var ETRIP = window.ETRIP || (window.ETRIP = {});
    var fundo = document.getElementById('folha-fundo');

    function folhas() {
        return Array.prototype.slice.call(document.querySelectorAll('.folha'));
    }

    function fecharTudo() {
        folhas().forEach(function (folha) {
            folha.removeAttribute('aberto');
        });
        if (fundo) {
            fundo.removeAttribute('aberto');
        }
        document.body.style.overflow = '';
    }

    function abrir(id) {
        var folha = document.getElementById(id);
        if (!folha) {
            return;
        }
        fecharTudo();
        folha.setAttribute('aberto', '');
        if (fundo) {
            fundo.setAttribute('aberto', '');
        }
        document.body.style.overflow = 'hidden';
        var primeiro = folha.querySelector('button, a, input, select');
        if (primeiro) {
            primeiro.focus();
        }
    }

    ETRIP.abrirFolha = abrir;
    ETRIP.fecharFolhas = fecharTudo;

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-abrir]').forEach(function (gatilho) {
            gatilho.addEventListener('click', function (evento) {
                evento.preventDefault();
                abrir(gatilho.dataset.abrir);
            });
        });

        document.querySelectorAll('[data-fechar]').forEach(function (gatilho) {
            gatilho.addEventListener('click', function (evento) {
                evento.preventDefault();
                fecharTudo();
            });
        });

        document.querySelectorAll('.folha').forEach(function (folha) {
            folha.addEventListener('click', function (evento) {
                if (evento.target === folha) {
                    fecharTudo();
                }
            });
        });

        if (fundo) {
            fundo.addEventListener('click', fecharTudo);
        }

        document.addEventListener('keydown', function (evento) {
            if (evento.key === 'Escape') {
                fecharTudo();
            }
        });

        // Confirmação de exclusão sem alert()/confirm()
        var idExcluir = document.getElementById('excluir-id');
        var formExcluir = document.getElementById('form-excluir');
        document.querySelectorAll('[data-excluir-id]').forEach(function (botao) {
            botao.addEventListener('click', function () {
                if (idExcluir) {
                    idExcluir.value = botao.dataset.excluirId;
                    idExcluir.name = botao.dataset.excluirIdCampo || 'excluir_id';
                }
                if (formExcluir && botao.dataset.excluirAcao) {
                    formExcluir.action = botao.dataset.excluirAcao;
                }
                abrir('excluir-folha');
            });
        });

        var marcaId = document.getElementById('marca-editar-id');
        var marcaNome = document.getElementById('marca-editar-nome');
        var marcaLogo = document.getElementById('marca-editar-logo');
        document.querySelectorAll('[data-marca-id]').forEach(function (botao) {
            botao.addEventListener('click', function () {
                if (marcaId) { marcaId.value = botao.dataset.marcaId; }
                if (marcaNome) { marcaNome.value = botao.dataset.marcaNome; }
                if (marcaLogo) { marcaLogo.value = botao.dataset.marcaLogo || ''; }
                abrir('marca-folha');
            });
        });

        // Notificações: guarda apenas a preferência local; não há envio automático nesta etapa
        var rotuloNotif = document.getElementById('notificacoes-valor');
        var atual = null;
        try {
            atual = localStorage.getItem('etrip-notificacoes') || 'viagem';
        } catch (erro) {
            atual = 'viagem';
        }
        function pintarNotif(valor) {
            document.querySelectorAll('[data-notif-opcao]').forEach(function (botao) {
                if (botao.dataset.notifOpcao === valor) {
                    botao.setAttribute('selecionado', '');
                } else {
                    botao.removeAttribute('selecionado');
                }
            });
            if (rotuloNotif) {
                rotuloNotif.textContent = valor === 'viagem' ? 'Só da viagem' : 'Desativadas';
            }
        }
        pintarNotif(atual);
        document.querySelectorAll('[data-notif-opcao]').forEach(function (botao) {
            botao.addEventListener('click', function () {
                var valor = botao.dataset.notifOpcao;
                try {
                    localStorage.setItem('etrip-notificacoes', valor);
                } catch (erro) {
                    // preferência local não crítica
                }
                pintarNotif(valor);
            });
        });
    });
})();
