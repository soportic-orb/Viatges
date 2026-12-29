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

  // Botó que es desactiva i canvia el text mentre el formulari s'envia (cerques lentes com «Busca vols»).
  // Ús: <form x-data="busySubmit" @submit="submit"> amb <button :disabled="busy"> i <span x-show="idle">/<span x-show="busy">.
  Alpine.data('busySubmit', function () {
    return {
      busy: false,
      get idle() { return !this.busy; },
      submit: function () { this.busy = true; }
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

  // Calendari: tria d'un interval de dies a la graella (primer clic = primer dia, segon = últim).
  // Els dies són <button data-date data-label>; els ja marcats són <a data-marked>. Textos traduïts als data-* del contenidor.
  Alpine.data('rangePicker', function () {
    return {
      start: '',
      end: '',
      error: '',
      get hasSelection() { return this.start !== ''; },
      get waitingEnd() { return this.start !== '' && this.end === ''; },
      get startsOn() { return this.start; },
      get endsOn() { return this.end || this.start; },
      get blocked() { return this.error !== ''; },
      get pickEndLabel() { return this.$root.dataset.labelPickEnd || ''; },
      get days() {
        if (!this.start) { return 0; }
        return Math.round((Date.parse(this.endsOn) - Date.parse(this.startsOn)) / 86400000) + 1;
      },
      label: function (date) {
        var el = this.$root.querySelector('[data-date="' + date + '"]');
        return el ? (el.dataset.label || date) : date;
      },
      get summary() {
        if (!this.start) { return ''; }
        var ds = this.$root.dataset;
        if (this.days === 1) { return (ds.labelOne || ':date').replace(':date', this.label(this.start)); }
        return (ds.labelRange || ':from – :to').replace(':from', this.label(this.startsOn)).replace(':to', this.label(this.endsOn)).replace(':n', String(this.days));
      },
      pick: function (event) {
        var btn = event.target.closest('button[data-date]');
        if (!btn) { return; }
        var d = btn.dataset.date;
        if (!this.start || this.end) {
          this.start = d; this.end = '';
        } else if (d < this.start) {
          this.end = this.start; this.start = d;
        } else {
          this.end = d === this.start ? '' : d;
        }
        this.paint();
      },
      clear: function () { this.start = ''; this.end = ''; this.paint(); },
      paint: function () {
        var from = this.startsOn, to = this.endsOn, overlap = false;
        this.$root.querySelectorAll('[data-date]').forEach(function (el) {
          var inside = from !== '' && el.dataset.date >= from && el.dataset.date <= to;
          if (el.dataset.marked) { if (inside) { overlap = true; } return; }
          el.classList.toggle('is-selected', inside);
          el.classList.toggle('is-first', inside && el.dataset.date === from);
          el.classList.toggle('is-last', inside && el.dataset.date === to);
          el.setAttribute('aria-pressed', inside ? 'true' : 'false');
        });
        var ds = this.$root.dataset, max = parseInt(ds.maxDays || '60', 10);
        this.error = overlap ? (ds.errorOverlap || '') : (this.days > max ? (ds.errorLong || '') : '');
        // Per defecte: fins a 4 dies, escapada; més llarg, viatge.
        var kind = this.days > 0 && this.days <= 4 ? 'getaway' : 'trip';
        if (this.$refs['kind_' + kind]) { this.$refs['kind_' + kind].checked = true; }
      },
      // Passa les dates (i el tipus) al formulari complet, amb transports, tipus de viatge i nota.
      moreOptions: function () {
        var form = document.getElementById('nova-finestra');
        if (!form) { return; }
        var s = form.querySelector('[name="starts_on"]'), e = form.querySelector('[name="ends_on"]'), k = form.querySelector('[name="kind"]');
        var checked = this.$root.querySelector('input[name="kind"]:checked');
        if (s) { s.value = this.startsOn; }
        if (e) { e.value = this.endsOn; }
        if (k && checked) { k.value = checked.value; }
        form.scrollIntoView({ behavior: 'smooth', block: 'start' });
        var focus = form.querySelector('select, input:not([type=hidden])');
        if (focus) { focus.focus({ preventScroll: true }); }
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
