/* ¿Es la primera vez que esta persona entra? Lo usan la bienvenida y las guías para
   aparecer solas una única vez. Después, la guía queda en el botón "?". */
(function () {
  if (window.dcPrimeraVisita) return;
  var CLAVE = 'dc_visitante', nuevo = true;
  function marcar() {
    try { localStorage.setItem(CLAVE, '1'); } catch (e) {}
    // La cookie cubre los navegadores que borran o bloquean localStorage
    document.cookie = CLAVE + '=1; path=/; max-age=31536000; SameSite=Lax';
  }
  try {
    if (document.cookie.indexOf(CLAVE + '=1') >= 0) nuevo = false;
    for (var i = 0; nuevo && i < localStorage.length; i++) {
      var k = localStorage.key(i) || '';
      // Cualquier rastro de uso anterior: cuenta, carrito, favoritos, historial o una guía ya vista
      if (k === CLAVE || k === 'userData' || /^dc_tour_/.test(k) || /cart|favorit|wishlist|histor/i.test(k)) nuevo = false;
    }
    if (sessionStorage.getItem('currentSession') || sessionStorage.getItem('dc_bienvenida')) nuevo = false;
  } catch (e) {}
  if (!nuevo) marcar();
  // true solo en la primera página que abre un visitante nuevo
  window.dcPrimeraVisita = function () { return nuevo; };
  window.dcMarcarVisita = marcar;
  // En cuanto toca algo o sigue navegando, deja de ser primerizo
  ['pointerdown', 'keydown', 'pagehide'].forEach(function (e) { window.addEventListener(e, marcar, { once: true, capture: true }); });
})();
