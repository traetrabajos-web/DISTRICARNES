/* Menú lateral del panel. Para agregar una página, añádela en GRUPOS. */
(function () {
  var nav = document.getElementById('sidebar');
  if (!nav) return;
  var GRUPOS = [
    ['', [['dashboard', 'house', 'Inicio']]],
    ['Vender', [['orders', 'bag-shopping', 'Pedidos'], ['invoices', 'file-invoice', 'Facturas'], ['sales', 'cash-register', 'Ventas']]],
    ['Catálogo', [['products', 'drumstick-bite', 'Productos'], ['categories', 'tags', 'Categorías'], ['inventory', 'boxes-stacked', 'Inventario'], ['promotions', 'percent', 'Promociones']]],
    ['Negocio', [['reports', 'chart-column', 'Reportes'], ['users', 'users', 'Usuarios'], ['settings', 'gear', 'Configuración']]]
  ];
  var actual = (location.pathname.split('/').pop() || '').replace(/^admin_|\.html$/g, '');
  function enlace(e) {
    return '<a class="p-link" href="./admin_' + e[0] + '.html" title="' + e[2] + '" data-menu="' + e[0] + '"' + (e[0] === actual ? ' aria-current="page"' : '') + '><i class="fas fa-' + e[1] + '" aria-hidden="true"></i><span>' + e[2] + '</span></a>';
  }
  nav.className = 'sidebar p-menu';
  nav.setAttribute('aria-label', 'Menú del panel');
  nav.innerHTML = '<a class="p-logo" href="./admin_dashboard.html"><img src="../assets/icon/LOGO-DISTRICARNES.png" alt="DistriCarnes, inicio del panel"></a><div class="p-grupos">' +
    GRUPOS.map(function (g) { return (g[0] ? '<p class="p-grupo">' + g[0] + '</p>' : '') + g[1].map(enlace).join(''); }).join('') +
    '</div><div class="p-pie"><a class="p-link" href="./admin_profile.html" title="Mi perfil" data-menu="profile"' + (actual === 'profile' ? ' aria-current="page"' : '') + '><i class="fas fa-circle-user" aria-hidden="true"></i><span id="menuNombre">Mi perfil</span></a><a class="p-link" href="../index.php" title="Ver la tienda"><i class="fas fa-store" aria-hidden="true"></i><span>Ver la tienda</span></a>' +
    '<a class="p-link" href="#" id="menuSalir" title="Cerrar sesión"><i class="fas fa-right-from-bracket" aria-hidden="true"></i><span>Cerrar sesión</span></a></div>';
  try {
    var yo = JSON.parse(localStorage.getItem('userData') || '{}'); yo = yo.user || yo;
    var nom = String(yo.nombre || yo.nombres_completos || '').trim().toLowerCase().split(/\s+/).slice(0, 2).map(function (x) { return x.charAt(0).toUpperCase() + x.slice(1); }).join(' ');
    if (nom) document.getElementById('menuNombre').textContent = nom;
  } catch (e) {}
  document.getElementById('menuSalir').addEventListener('click', function (e) { e.preventDefault(); if (window.logout) window.logout(); });

  var grande = function () { return window.innerWidth > 992; };
  try { if (localStorage.getItem('dc_menu_angosto') === '1') nav.classList.add('collapsed'); } catch (e) {}
  function movil(abrir) {
    nav.classList.toggle('active', abrir);
    var o = document.getElementById('sidebarOverlay');
    if (o) o.classList.toggle('active', abrir);
    document.body.style.overflow = abrir ? 'hidden' : '';
  }
  // Un solo lugar maneja el botón ☰: antes lo hacían dos scripts a la vez y se anulaban
  window.addEventListener('click', function (e) {
    if (!e.target.closest || !e.target.closest('#menuToggle')) return;
    e.preventDefault(); e.stopImmediatePropagation();
    if (!grande()) return movil(!nav.classList.contains('active'));
    var angosto = nav.classList.toggle('collapsed');
    try { localStorage.setItem('dc_menu_angosto', angosto ? '1' : '0'); } catch (er) {}
  }, true);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && nav.classList.contains('active')) movil(false); });

  // Pendientes a la vista: pedidos por atender y productos por agotarse
  window.dcMenuNumero = function (pagina, n) {
    var a = nav.querySelector('[data-menu="' + pagina + '"]'); if (!a) return;
    var s = a.querySelector('.p-num');
    if (!n) { if (s) s.remove(); return; }
    if (!s) { s = document.createElement('span'); s.className = 'p-num'; a.appendChild(s); }
    s.textContent = n > 99 ? '99+' : n;
    a.title = a.querySelector('span').textContent + ': ' + n + (pagina === 'orders' ? ' por atender' : ' por agotarse');
  };
  fetch('../backend/php/sales/dashboard_stats.php', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
    if (!d || !d.ok) return;
    if (d.pendingOrders !== undefined && !nav.querySelector('[data-menu="orders"] .p-num')) window.dcMenuNumero('orders', Number(d.pendingOrders));
    if (!nav.querySelector('[data-menu="inventory"] .p-num')) window.dcMenuNumero('inventory', Number(d.lowStockItems) || 0);
  }).catch(function () {});
})();
