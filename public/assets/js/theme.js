// Aplica el tema (clar/fosc) abans de pintar la pàgina, per evitar el parpelleig.
(function () {
  var stored = null;
  try { stored = localStorage.getItem('tema'); } catch (e) { /* sense localStorage */ }
  var dark = stored ? stored === 'fosc' : window.matchMedia('(prefers-color-scheme: dark)').matches;
  document.documentElement.classList.toggle('dark', dark);
})();
