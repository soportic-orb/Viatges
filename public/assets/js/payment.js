/*
 * Formulari de pagament de Nuitee (0.18.0). Es carrega només a /reserves/{id}/pagament, després del
 * script de Nuitee (payment-wrapper.liteapi.travel), que al seu torn carrega Stripe. Les dades venen
 * dels atributs data-* del contenidor: res de scripts en línia (CSP).
 */
(function () {
  'use strict';
  var el = document.getElementById('pagament-nuitee');
  if (!el) {
    return;
  }
  var fail = document.getElementById('pagament-error');
  if (typeof window.LiteAPIPayment !== 'function') {
    if (fail) {
      fail.hidden = false;
    }
    return;
  }
  var payment = new window.LiteAPIPayment({
    publicKey: el.dataset.publicKey,
    appearance: { theme: 'flat' },
    options: { business: { name: el.dataset.business || 'Viatges' } },
    targetElement: '#pagament-nuitee',
    secretKey: el.dataset.secret,
    returnUrl: el.dataset.returnUrl,
    submitButton: { text: el.dataset.payLabel || 'Pay' }
  });
  payment.handlePayment();
})();
