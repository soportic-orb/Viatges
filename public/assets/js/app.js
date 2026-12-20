// Components d'Alpine (build CSP: no es permeten expressions en línia complexes,
// per això tota la lògica viu aquí).
document.addEventListener('alpine:init', function () {
  // Commutador de tema clar/fosc.
  Alpine.data('themeToggle', function () {
    return {
      dark: document.documentElement.classList.contains('dark'),
      get label() { return this.dark ? 'Activa el mode clar' : 'Activa el mode fosc'; },
      toggle: function () {
        this.dark = !this.dark;
        document.documentElement.classList.toggle('dark', this.dark);
        try { localStorage.setItem('tema', this.dark ? 'fosc' : 'clar'); } catch (e) { /* res */ }
      }
    };
  });

  // Menú de navegació per a mòbil.
  Alpine.data('mobileMenu', function () {
    return {
      open: false,
      toggle: function () { this.open = !this.open; },
      close: function () { this.open = false; }
    };
  });

  // Demana confirmació abans d'enviar un formulari destructiu (text a data-message).
  Alpine.data('confirmSubmit', function () {
    return {
      confirm: function (event) {
        if (!window.confirm(this.$el.dataset.message || 'Segur?')) { event.preventDefault(); }
      }
    };
  });

  // Mostra els camps que depenen d'un selector (data-initial amb el valor inicial).
  // Ús: x-data="kindSwitch" data-initial="child" i, als blocs, x-show="isChild" / x-show="isCampervan".
  Alpine.data('kindSwitch', function () {
    return {
      kind: '',
      init: function () { this.kind = this.$el.dataset.initial || ''; },
      setKind: function (event) { this.kind = event.target.value; },
      get isChild() { return this.kind === 'child'; },
      get isAdult() { return this.kind !== 'child'; },
      get isCampervan() { return this.kind === 'campervan'; }
    };
  });

  // Grup de filtres en forma de píndola (aria-pressed).
  Alpine.data('filterChips', function () {
    return {
      active: [],
      isActive: function (name) { return this.active.indexOf(name) !== -1; },
      toggleChip: function () {
        var name = this.$el.dataset.filter;
        var i = this.active.indexOf(name);
        if (i === -1) { this.active.push(name); } else { this.active.splice(i, 1); }
        this.$el.setAttribute('aria-pressed', i === -1 ? 'true' : 'false');
      }
    };
  });
});
