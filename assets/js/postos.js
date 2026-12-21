/* postos.js — copiar endereço e buscar perto de mim, sem alert()/confirm() */

(function () {
    'use strict';

    function mensagem(texto) {
        var area = document.getElementById('postos-erro');
        if (area) {
            area.textContent = texto;
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.btn-copiar').forEach(function (botao) {
            botao.addEventListener('click', function () {
                if (!navigator.clipboard) {
                    botao.textContent = 'Copia automática indisponível';
                    return;
                }
                navigator.clipboard.writeText(botao.dataset.endereco || '').then(function () {
                    botao.textContent = 'Copiado!';
                }).catch(function () {
                    botao.textContent = 'Não foi possível copiar';
                });
            });
        });

        var botaoLocalizacao = document.getElementById('postos-geolocalizar');
        if (!botaoLocalizacao) {
            return;
        }
        botaoLocalizacao.addEventListener('click', function () {
            if (!navigator.geolocation) {
                mensagem('Este navegador não oferece localização automática.');
                return;
            }
            mensagem('Buscando sua localização...');
            navigator.geolocation.getCurrentPosition(function (posicao) {
                document.querySelector('input[name="lat"]').value = posicao.coords.latitude.toFixed(5);
                document.querySelector('input[name="lon"]').value = posicao.coords.longitude.toFixed(5);
                document.querySelector('form.postos-filtros').submit();
            }, function () {
                mensagem('Não conseguimos acessar sua localização. Use o centro do mapa.');
            }, { enableHighAccuracy: false, timeout: 8000, maximumAge: 60000 });
        });
    });
})();
