// Mapes amb Leaflet (servit localment). Cada element [data-map] llegeix les seves dades d'un
// <script type="application/json"> (id a data-map-data): punts amb tipus, títol, línies de text i
// enllaços; opcionalment un recorregut. Els textos ja arriben traduïts i el DOM es construeix amb
// textContent (res d'HTML de les dades). Els filtres són caselles amb data-map-filter="tipus".
(function () {
  'use strict';

  var ICONS = { trip: 'plane', getaway: 'tent', activity: 'ticket', home: 'home', meal: 'tools-kitchen-2', hotel: 'bed' };
  // Viatges i escapades per sobre de les activitats (n'hi pot haver moltes al mateix lloc).
  var Z = { trip: 1000, getaway: 900, home: 800, stop: 700, meal: 600 };

  function pin(point, sprite) {
    var html = '';
    if (point.number) {
      html = String(parseInt(point.number, 10));
    } else if (ICONS[point.type]) {
      html = '<svg aria-hidden="true" focusable="false"><use href="' + sprite + '#' + ICONS[point.type] + '"></use></svg>';
    }
    // Contenidor propi: el CSS de Leaflet (sense capa) mana sobre el display de .map-pin.
    html = '<span class="map-pin-inner">' + html + '</span>';
    return L.divIcon({
      className: 'map-pin map-pin--' + point.type,
      html: html,
      iconSize: [32, 32],
      iconAnchor: [16, 16],
      popupAnchor: [0, -14]
    });
  }

  function popup(point) {
    var box = document.createElement('div');
    box.className = 'map-popup';
    var title = document.createElement('strong');
    title.textContent = point.title;
    box.appendChild(title);
    (point.lines || []).forEach(function (line) {
      var p = document.createElement('span');
      p.textContent = line;
      box.appendChild(p);
    });
    (point.links || []).forEach(function (link) {
      if (!/^(https?:\/\/|\/)/.test(link.href)) { return; }
      var a = document.createElement('a');
      a.href = link.href;
      a.textContent = link.label;
      if (link.primary) { a.className = 'btn-primary'; }
      if (/^https?:\/\//.test(link.href)) { a.target = '_blank'; a.rel = 'noopener noreferrer'; }
      box.appendChild(a);
    });
    return box;
  }

  function init(el) {
    var source = document.getElementById(el.getAttribute('data-map-data'));
    if (!source || typeof L === 'undefined') { return; }
    var data = JSON.parse(source.textContent || '{}');
    var map = L.map(el, { scrollWheelZoom: false });
    L.tileLayer(el.getAttribute('data-tiles'), {
      maxZoom: parseInt(el.getAttribute('data-max-zoom') || '19', 10),
      attribution: el.getAttribute('data-attribution') || ''
    }).addTo(map);

    var groups = {};
    var bounds = [];
    var focused = null;
    (data.points || []).forEach(function (point) {
      if (typeof point.lat !== 'number' || typeof point.lon !== 'number') { return; }
      var group = groups[point.type] || (groups[point.type] = L.layerGroup().addTo(map));
      var marker = L.marker([point.lat, point.lon], { icon: pin(point, el.getAttribute('data-sprite') || '/assets/icons/sprite.svg'), title: point.title, alt: point.title, keyboard: true,
        zIndexOffset: point.focus ? 2000 : (Z[point.type] || 0) })
        .bindPopup(popup(point), { maxWidth: 300, maxHeight: 280, autoPanPaddingTopLeft: [56, 16], autoPanPaddingBottomRight: [16, 16] })
        .addTo(group);
      if (point.focus) { focused = marker; }
      bounds.push([point.lat, point.lon]);
    });
    if (data.route && data.route.length > 1) {
      L.polyline(data.route, { color: '#303336', weight: 3, opacity: 0.6, dashArray: '6 6' }).addTo(map);
    }

    // Filtres per tipus (caselles reals, fora del mapa).
    var scope = el.closest('[data-map-scope]') || document;
    scope.querySelectorAll('[data-map-filter]').forEach(function (input) {
      var apply = function () {
        var group = groups[input.getAttribute('data-map-filter')];
        if (!group) { return; }
        if (input.checked) { group.addTo(map); } else { map.removeLayer(group); }
      };
      input.addEventListener('change', apply);
      apply();
    });

    if (focused) {
      // «Mostrar al mapa»: centrat en el punt i amb la fitxa oberta.
      map.setView(focused.getLatLng(), 15);
      focused.openPopup();
    } else if (bounds.length > 1) {
      map.fitBounds(bounds, { padding: [30, 30], maxZoom: 15 });
    } else if (bounds.length === 1) {
      map.setView(bounds[0], 14);
    } else {
      map.setView([data.center ? data.center[0] : 41.7, data.center ? data.center[1] : 1.8], data.zoom || 8);
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-map]').forEach(function (el) {
      // Dins d'un <details> tancat el mapa no té mida: s'inicia en obrir-lo per primer cop.
      var details = el.closest('details');
      if (details && !details.open) {
        var onToggle = function () {
          if (details.open) { details.removeEventListener('toggle', onToggle); init(el); }
        };
        details.addEventListener('toggle', onToggle);
      } else {
        init(el);
      }
    });
  });
})();
