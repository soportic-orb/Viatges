// Avisos i espera de tot el sistema (0.19.3), sense Alpine perquè també serveixi a les pàgines d'accés.
// - Toast: els avisos del servidor (.toast) es mostren a dalt i al centre, i s'amaguen sols al cap d'uns segons.
// - «Hi estic treballant…»: modal amb punts saltarins mentre s'envia un formulari o es carrega una pàgina que triga.
(function () {
  'use strict';

  var TOAST_MS = 6500;   // temps que es veu un avís
  var FORM_DELAY = 150;  // un formulari mostra el modal gairebé de seguida
  var LINK_DELAY = 450;  // un enllaç només si la pàgina triga (les ràpides no fan pampallugues)
  var timer = null;

  function overlay() { return document.getElementById('busy'); }

  function showBusy(delay) {
    var el = overlay();
    if (!el) { return; }
    clearTimeout(timer);
    timer = setTimeout(function () {
      el.hidden = false;
      document.documentElement.classList.add('is-busy');
      var box = el.querySelector('[tabindex]');
      if (box) { box.focus(); }
    }, delay);
  }

  function hideBusy() {
    clearTimeout(timer);
    var el = overlay();
    if (el) { el.hidden = true; }
    document.documentElement.classList.remove('is-busy');
  }

  // Formularis: després dels altres gestors (una confirmació cancel·lada no mostra res).
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement)) { return; }
    if (form.hasAttribute('data-no-busy') || (form.target && form.target !== '_self')) { return; }
    showBusy(FORM_DELAY);
  });

  // Enllaços interns que carreguen una pàgina nova.
  document.addEventListener('click', function (event) {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) { return; }
    var a = event.target instanceof Element ? event.target.closest('a[href]') : null;
    if (!a || a.hasAttribute('download') || a.hasAttribute('data-no-busy') || (a.target && a.target !== '_self')) { return; }
    var url;
    try { url = new URL(a.href, location.href); } catch (e) { return; }
    if (url.origin !== location.origin || !/^https?:$/.test(url.protocol)) { return; }
    if (url.pathname === location.pathname && url.search === location.search && url.hash !== '') { return; } // àncora de la mateixa pàgina
    showBusy(LINK_DELAY);
  });

  // En tornar enrere (memòria del navegador) o si la navegació no arriba a sortir, el modal no es queda obert.
  window.addEventListener('pageshow', function (event) { if (event.persisted) { hideBusy(); } });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && document.documentElement.classList.contains('is-busy')) { hideBusy(); }
  });

  // Toasts.
  function closeToast(toast) {
    toast.classList.add('toast-leaving');
    setTimeout(function () { if (toast.parentNode) { toast.parentNode.removeChild(toast); } }, 250);
  }

  function initToasts() {
    var toasts = document.querySelectorAll('.toast');
    Array.prototype.forEach.call(toasts, function (toast) {
      var btn = toast.querySelector('.toast-close');
      if (btn) { btn.addEventListener('click', function () { closeToast(toast); }); }
      var hideTimer = setTimeout(function () { closeToast(toast); }, TOAST_MS);
      // Mentre s'hi posa el ratolí o el focus, no s'amaga (WCAG 2.2.1).
      function pause() { clearTimeout(hideTimer); }
      function resume() { clearTimeout(hideTimer); hideTimer = setTimeout(function () { closeToast(toast); }, TOAST_MS / 2); }
      toast.addEventListener('mouseenter', pause);
      toast.addEventListener('focusin', pause);
      toast.addEventListener('mouseleave', resume);
      toast.addEventListener('focusout', resume);
    });
  }

  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', initToasts); } else { initToasts(); }
})();
