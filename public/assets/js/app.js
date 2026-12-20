// Components d'Alpine (build CSP: no es permeten expressions en línia complexes,
// per això tota la lògica viu aquí).
document.addEventListener('alpine:init', function () {
  // Commutador de tema clar/fosc.
  Alpine.data('themeToggle', function () {
    return {
      dark: document.documentElement.classList.contains('dark'),
      // Textos traduïts a data-label-dark / data-label-light (vegeu partials/header.php).
      get label() { return this.dark ? (this.$el.dataset.labelDark || 'Activa el mode clar') : (this.$el.dataset.labelLight || 'Activa el mode fosc'); },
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
  // Finestra modal amb <dialog> natiu (focus atrapat i tecla Esc del navegador).
  // Ús: x-data="modal", un botó amb @click="show" i un <dialog x-ref="dialog"> amb un botó @click="hide".
  Alpine.data('modal', function () {
    return {
      // data-open="1": s'obre en carregar (p. ex. per mostrar un error de validació del formulari).
      init: function () { if (this.$el.dataset.open === '1') { this.$refs.dialog.showModal(); } },
      show: function () { this.$refs.dialog.showModal(); },
      hide: function () { this.$refs.dialog.close(); }
    };
  });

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

  // Progrés d'una feina del servidor: consulta data-url cada 2,5 s i recarrega la pàgina en acabar.
  // Ús: x-data="pollStatus" data-url="/…/estat" data-progress="10" data-label="…".
  Alpine.data('pollStatus', function () {
    return {
      progress: 0,
      label: '',
      timer: null,
      init: function () {
        var self = this;
        this.progress = parseInt(this.$el.dataset.progress || '0', 10);
        this.label = this.$el.dataset.label || '';
        this.timer = setInterval(function () { self.check(); }, 2500);
      },
      destroy: function () { clearInterval(this.timer); },
      check: function () {
        var self = this;
        fetch(this.$el.dataset.url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin', cache: 'no-store' })
          .then(function (r) { return r.ok ? r.json() : null; })
          .then(function (data) {
            if (!data) { return; }
            self.progress = data.progress;
            self.label = data.label;
            if (data.finished) { clearInterval(self.timer); window.location.reload(); }
          })
          .catch(function () { /* es tornarà a provar al següent interval */ });
      }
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
