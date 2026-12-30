/* Mapa con un marcador que se puede mover (Leaflet + OpenStreetMap, sin clave).
 * dcMapaPunto(div, { punto:{lat,lng}, zoom, alMover(p) }) -> Promise<{ poner(p, zoom), ajustar() }> */
(function () {
  var V = 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet';
  var carga = null;
  function leaflet() {
    return carga || (carga = new Promise(function (ok, mal) {
      if (window.L) return ok(window.L);
      var c = document.createElement('link'); c.rel = 'stylesheet'; c.href = V + '.css'; document.head.appendChild(c);
      var s = document.createElement('script'); s.src = V + '.js';
      s.onload = function () { ok(window.L); }; s.onerror = function () { carga = null; mal(new Error('mapa')); };
      document.head.appendChild(s);
    }));
  }
  window.dcLeaflet = leaflet;
  window.dcMapaPunto = function (div, op) {
    return leaflet().then(function (L) {
      var m = L.map(div).setView([op.punto.lat, op.punto.lng], op.zoom || 15);
      L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(m);
      var pin = L.marker([op.punto.lat, op.punto.lng], {
        draggable: true, autoPan: true, keyboard: true, title: 'Mueve el marcador',
        icon: L.divIcon({ className: 'pin-mapa', html: '<svg viewBox="0 0 24 32" width="36" height="48" aria-hidden="true"><path d="M12 0a12 12 0 0 0-12 12c0 8.500 12 20 12 20s12-11.500 12-20A12 12 0 0 0 12 0z" fill="#c8101e" stroke="#fff" stroke-width="1.500"/><circle cx="12" cy="12" r="4.500" fill="#fff"/></svg>', iconSize: [36, 48], iconAnchor: [18, 48] })
      }).addTo(m);
      function avisar(p) { if (op.alMover) op.alMover({ lat: +p.lat.toFixed(6), lng: +p.lng.toFixed(6) }); }
      pin.on('dragend', function () { avisar(pin.getLatLng()); });
      m.on('click', function (e) { pin.setLatLng(e.latlng); avisar(e.latlng); });
      return {
        poner: function (p, z) { pin.setLatLng([p.lat, p.lng]); m.setView([p.lat, p.lng], z || m.getZoom()); },
        ajustar: function () { m.invalidateSize(); m.panTo(pin.getLatLng(), { animate: false }); }
      };
    });
  };
})();
