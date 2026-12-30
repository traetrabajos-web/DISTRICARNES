/*
 * Restaurador de sesión PHP para el panel de administración.
 * El panel identifica al usuario con localStorage (userData) y la sesión PHP
 * se pierde al reiniciar el servidor / expirar (Render, múltiples instancias).
 * Este script re-establece la sesión PHP llamando a ensure_session.php con los
 * datos del admin guardados en el navegador, ANTES de que las peticiones a los
 * endpoints protegidos se ejecuten (XHR síncrono en <head>).
 */
(function () {
  if (window.__AdminSessionRestored) return;

  function getAdminUser() {
    try {
      var raw = localStorage.getItem('userData') || sessionStorage.getItem('currentSession');
      if (!raw) return null;
      var data = JSON.parse(raw);
      var u = data && data.user ? data.user : data;
      if (!u) return null;
      var role = u.rol || u.role || u.tipo || '';
      if (['admin', 'empleado'].indexOf(String(role).toLowerCase()) < 0) return null;
      var id = u.id || u.id_usuario;
      var email = u.correo_electronico || u.email;
      if (!id || !email) return null;
      return { id: String(id), email: String(email) };
    } catch (e) {
      return null;
    }
  }

  // Sección que necesita cada página. Las que no están aquí son solo del administrador.
  var PAGINAS = window.DC_PAGINAS = { orders: 'pedidos', deliveries: 'domicilios', sales: 'ventas', cash: 'caja', invoices: 'facturas', products: 'productos', categories: 'categorias', inventory: 'inventario', waste: 'mermas', purchases: 'compras', promotions: 'promociones', customers: 'clientes', reviews: 'resenas', reports: 'reportes' };

  // Un empleado solo abre lo que le permitieron; el servidor comprueba lo mismo en cada petición
  function acceso(r) {
    window.dcYo = { rol: String(r.rol || '').toLowerCase(), permisos: r.permisos || [] };
    window.dcPuede = function (pagina) { return window.dcYo.rol === 'admin' || pagina === 'profile' || window.dcYo.permisos.indexOf(PAGINAS[pagina]) >= 0; };
    if (window.dcYo.rol === 'admin') return;
    var actual = (location.pathname.split('/').pop() || '').replace(/^admin_|\.html$/g, '');
    if (window.dcYo.rol === 'empleado' && window.dcYo.permisos.length) {
      if (window.dcPuede(actual)) return;
      var primera = Object.keys(PAGINAS).filter(window.dcPuede)[0];
      location.replace('./admin_' + primera + '.html');
      return;
    }
    if (window.dcYo.rol === 'empleado') { try { sessionStorage.setItem('dc_sin_secciones', '1'); } catch (e) {} }
    location.replace('../index.php');
  }

  function restoreSession() {
    var u = getAdminUser();
    if (!u) return;
    try {
      // XHR síncrono: garantiza que la sesión exista antes de los fetch del resto de la página.
      var xhr = new XMLHttpRequest();
      xhr.open('POST', '../backend/php/auth/ensure_session.php', false);
      xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
      xhr.send('id=' + encodeURIComponent(u.id) + '&email=' + encodeURIComponent(u.email));
      var r = JSON.parse(xhr.responseText || '{}');
      if (r && r.success) acceso(r);
      if (r && r.code === 'login_required') {
        // La sesión del servidor ya no existe: pedir el acceso otra vez en lugar de mostrar un panel vacío
        localStorage.removeItem('userData');
        sessionStorage.removeItem('currentSession');
        window.location.replace('/login/login.php');
      }
    } catch (e) {
      // Silencioso: si falla, los endpoints responderán 403 y se manejarán en cada página.
    }
  }

  restoreSession();

  // Helper de fetch para endpoints admin: siempre con cookies y sin caché.
  window.adminApi = function (path, opts) {
    var o = opts || {};
    o.credentials = 'same-origin';
    if (o.cache === undefined) o.cache = 'no-store';
    return fetch(path, o);
  };

  // Cargar cliente CSRF (inyecta el header X-CSRF-Token en escrituras).
  (function () {
    if (window.__DcCsrfLoaded) return;
    var s = document.createElement('script');
    s.src = '../static/js/csrf_client.js';
    s.async = false;
    document.head.appendChild(s);
  })();

  window.__AdminSessionRestored = true;
})();

/* ============================================================
   Overlay del sidebar para móvil — se inyecta una sola vez.
   Cierra el sidebar al tocar fuera de él en pantallas pequeñas.
   ============================================================ */
(function () {
  if (window.__AdminSidebarOverlayInit) return;
  window.__AdminSidebarOverlayInit = true;

  document.addEventListener('DOMContentLoaded', function () {
    var sidebar = document.getElementById('sidebar');
    var toggle  = document.getElementById('menuToggle');
    var mainContent = document.getElementById('mainContent');
    if (!sidebar || !toggle) return;

    /* Crear overlay */
    var overlay = document.createElement('div');
    overlay.id = 'sidebarOverlay';
    overlay.className = 'sidebar-overlay';
    document.body.appendChild(overlay);

    /* Cerrar sidebar al pulsar overlay */
    overlay.addEventListener('click', function () {
      sidebar.classList.remove('active');
      overlay.classList.remove('active');
      document.body.style.overflow = '';
    });

    /* Mejorar el toggle existente: añadir overlay y bloquear scroll */
    toggle.addEventListener('click', function () {
      var isMobile = window.innerWidth <= 992;
      if (isMobile) {
        var isOpen = sidebar.classList.contains('active');
        sidebar.classList.toggle('active');
        overlay.classList.toggle('active', !isOpen);
        document.body.style.overflow = isOpen ? '' : 'hidden';
      } else {
        /* Escritorio: colapsar sidebar y ajustar main-content */
        sidebar.classList.toggle('collapsed');
        if (mainContent) mainContent.classList.toggle('expanded');
      }
    });

    /* Al redimensionar, limpiar estado si se pasa a escritorio */
    window.addEventListener('resize', function () {
      if (window.innerWidth > 992) {
        overlay.classList.remove('active');
        document.body.style.overflow = '';
        sidebar.classList.remove('active');
      }
    });
  });
})();
