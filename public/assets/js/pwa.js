// Webapp instal·lable (0.14.0): registre del service worker, botó «Instal·la l'app» (navegadors que ho
// permeten) i targeta d'ajuda per a iPhone i iPad (Safari no permet cap botó d'instal·lació).
(function () {
  'use strict';

  var meta = document.querySelector('meta[name="app-version"]');
  var secure = location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1';
  if ('serviceWorker' in navigator && secure && meta) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('/sw.js?v=' + encodeURIComponent(meta.content), { scope: '/' }).then(function () {
        return navigator.serviceWorker.ready;
      }).then(function (registration) {
        // Idioma de la interfície, perquè la pàgina sense connexió surti en el mateix idioma.
        if (registration.active) {
          registration.active.postMessage({ lang: document.documentElement.lang });
        }
      }).catch(function () {
        // Sense service worker el web funciona igual; només no es pot instal·lar.
      });
    });
  }

  var deferred = null;
  window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault();
    deferred = event;
    window.dispatchEvent(new CustomEvent('viatges:installable'));
  });
  window.addEventListener('appinstalled', function () {
    deferred = null;
    window.dispatchEvent(new CustomEvent('viatges:installed'));
  });

  var HINT_KEY = 'viatges.ios-hint';

  document.addEventListener('alpine:init', function () {
    // Botó «Instal·la l'app»: només es mostra quan el navegador ofereix instal·lar-la.
    Alpine.data('installApp', function () {
      return {
        available: deferred !== null,
        init: function () {
          var self = this;
          window.addEventListener('viatges:installable', function () { self.available = true; });
          window.addEventListener('viatges:installed', function () { self.available = false; });
        },
        install: function () {
          var self = this;
          if (deferred === null) {
            return;
          }
          deferred.prompt();
          deferred.userChoice.finally(function () {
            deferred = null;
            self.available = false;
          });
        },
      };
    });

    // Targeta per a iPhone i iPad: com afegir Viatges a la pantalla d'inici. Un cop tancada, no torna.
    Alpine.data('iosInstallHint', function () {
      return {
        show: false,
        init: function () {
          var ua = navigator.userAgent;
          var ios = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
          var installed = navigator.standalone === true || window.matchMedia('(display-mode: standalone)').matches;
          var closed = false;
          try {
            closed = localStorage.getItem(HINT_KEY) === 'closed';
          } catch (e) {
            closed = false;
          }
          this.show = ios && !installed && !closed;
        },
        close: function () {
          this.show = false;
          try {
            localStorage.setItem(HINT_KEY, 'closed');
          } catch (e) {
            // Sense emmagatzematge local: tornarà a sortir la propera vegada.
          }
        },
      };
    });
  });
})();
