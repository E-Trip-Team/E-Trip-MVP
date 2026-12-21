/* admin.js — prévia de logos e imagens de carros no painel administrativo. */

(function () {
    'use strict';

    function imagemSegura(url) {
        return /^(https?:\/\/|\/)/i.test(url || '') ? url : '/' + String(url || '').replace(/^\/+/, '');
    }

    function pintar(idImagem, idInicial, url, letra) {
        var imagem = document.getElementById(idImagem);
        var inicial = document.getElementById(idInicial);
        if (imagem) {
            imagem.onerror = function () {
                imagem.hidden = true;
                if (inicial) {
                    inicial.hidden = false;
                }
            };
            if (url) {
                imagem.src = imagemSegura(url);
                imagem.hidden = false;
            } else {
                imagem.hidden = true;
            }
        }
        if (inicial) {
            inicial.textContent = letra || '?';
            inicial.hidden = Boolean(url);
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        function caminhoRelacionado(campo) {
            if (!campo.dataset.caminho) {
                return '';
            }
            var outro = document.getElementById(campo.dataset.caminho);
            return outro ? outro.value.trim() : '';
        }

        // Mesmo fluxo para logos de marca e imagens de carro: escolhe o arquivo
        // ou informa o caminho e vê a prévia antes de salvar.
        document.querySelectorAll('input[type="file"][data-preview]').forEach(function (campo) {
            campo.addEventListener('change', function () {
                var arquivo = campo.files && campo.files[0];
                if (!arquivo || !/^image\//i.test(arquivo.type || '')) {
                    pintar(campo.dataset.preview, campo.dataset.inicial || '', caminhoRelacionado(campo), '?');
                    return;
                }
                var leitor = new FileReader();
                leitor.onload = function () {
                    var imagem = document.getElementById(campo.dataset.preview);
                    if (imagem) {
                        imagem.onerror = null;
                        imagem.src = String(leitor.result);
                        imagem.hidden = false;
                    }
                    var inicial = document.getElementById(campo.dataset.inicial || '');
                    if (inicial) {
                        inicial.hidden = true;
                    }
                };
                leitor.readAsDataURL(arquivo);
            });
        });

        document.querySelectorAll('input[type="text"][data-preview]').forEach(function (campo) {
            function atualizar() {
                pintar(campo.dataset.preview, campo.dataset.inicial || '', campo.value.trim(), '?');
            }
            campo.addEventListener('change', atualizar);
            campo.addEventListener('input', atualizar);
            atualizar();
        });

        document.querySelectorAll('[data-marca-id]').forEach(function (botao) {
            botao.addEventListener('click', function () {
                pintar(
                    'marca-editar-preview',
                    'marca-editar-inicial',
                    botao.dataset.marcaPreview || '',
                    (botao.dataset.marcaNome || '?').trim().charAt(0).toUpperCase()
                );
            });
        });
    });
})();
