/* Chat de ayuda. Este archivo arma el botón y la ventana, y es el ÚNICO que los abre y los cierra:
   las páginas solo tienen que cargarlo junto con chatbot.css. */
(function () {
  if (window.__dcChat) return;
  window.__dcChat = true;
  var BASE = ((document.currentScript && document.currentScript.src) || '').replace(/static\/js\/chatbot\.js.*$/, '') || '/';
  var API = BASE + 'backend/api/chat.php', WA = 'https://wa.me/573015210177';
  var MEM = 'dc_chat', abierto = false, ocupado = false, datos = null, boton, caja, lista, campo;
  var historia = [];
  try { historia = JSON.parse(sessionStorage.getItem(MEM) || '[]'); } catch (e) {}

  var esc = function (t) { return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var pesos = function (n) { return '$' + Math.round(Number(n) || 0).toLocaleString('es-CO'); };
  var llano = function (t) { return String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
  var texto = function (t) { return esc(t).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>').replace(/\n/g, '<br>'); };
  var enlace = function (u, t) { return '<a class="dcc-boton" href="' + esc(u) + '"' + (/^https/.test(u) && u.indexOf(location.origin) ? ' target="_blank" rel="noopener"' : '') + '>' + esc(t) + '</a>'; };

  // ---------- Ventana ----------
  function crear() {
    // Restos de la versión anterior que hubiera en la página
    document.querySelectorAll('.chatbot-toggle, .chatbot-container').forEach(function (e) { e.remove(); });
    boton = document.createElement('button');
    boton.type = 'button'; boton.id = 'dcChatBoton'; boton.className = 'dcc-abrir';
    boton.setAttribute('aria-expanded', 'false'); boton.setAttribute('aria-controls', 'dcChat'); boton.setAttribute('aria-label', 'Abrir el chat de ayuda');
    boton.innerHTML = '<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path class="a" d="M4 5h16v11H11l-5 4v-4H4z"/><path class="a" d="M8 9h8M8 12h5"/><path class="b" d="M6 6l12 12M18 6L6 18"/></svg>';
    caja = document.createElement('section');
    caja.id = 'dcChat'; caja.className = 'dcc-caja'; caja.hidden = true;
    caja.setAttribute('role', 'dialog'); caja.setAttribute('aria-label', 'Chat de ayuda de DistriCarnes');
    caja.innerHTML = '<header><div><strong>Ayuda DistriCarnes</strong><span>Precios, ofertas, envíos y horario</span></div><button type="button" class="dcc-x" aria-label="Cerrar el chat">&times;</button></header>' +
      '<div class="dcc-lista" role="log" aria-live="polite"></div>' +
      '<div class="dcc-temas">' + [['ofertas', 'Ofertas'], ['productos', 'Productos'], ['envio', 'Envíos'], ['horario', 'Horario'], ['persona', 'WhatsApp']].map(function (t) { return '<button type="button" data-tema="' + t[0] + '">' + t[1] + '</button>'; }).join('') + '</div>' +
      '<form><input type="text" maxlength="300" autocomplete="off" placeholder="Escribe tu pregunta" aria-label="Escribe tu pregunta"><button type="submit" aria-label="Enviar"><svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true"><path d="M3 20.500L22 12 3 3.500V10l12 2-12 2z"/></svg></button></form>';
    document.body.append(boton, caja);
    lista = caja.querySelector('.dcc-lista'); campo = caja.querySelector('input');

    boton.addEventListener('click', function () { poner(!abierto); });
    caja.querySelector('.dcc-x').addEventListener('click', function () { poner(false); });
    caja.querySelector('form').addEventListener('submit', function (e) { e.preventDefault(); var t = campo.value.trim(); if (t && !ocupado) { campo.value = ''; preguntar(t); } });
    caja.querySelector('.dcc-temas').addEventListener('click', function (e) { var b = e.target.closest('[data-tema]'); if (b && !ocupado) { agregar('yo', esc(b.textContent)); responder(b.dataset.tema); } });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && abierto) { poner(false); } });

    if (!historia.length) historia = [['bot', '¡Hola! Pregúntame por un corte, las ofertas o el valor del envío.']];
    historia.forEach(function (m) { burbuja(m[0], m[1]); });
  }
  function poner(si) {
    abierto = si; caja.hidden = !si; document.documentElement.classList.toggle('dcc-abierto', si);
    boton.classList.toggle('abierto', si); boton.setAttribute('aria-expanded', String(si)); boton.setAttribute('aria-label', si ? 'Cerrar el chat de ayuda' : 'Abrir el chat de ayuda');
    if (si) { lista.scrollTop = lista.scrollHeight; campo.focus({ preventScroll: true }); } else boton.focus({ preventScroll: true });
  }
  function burbuja(quien, html) {
    var d = document.createElement('div'); d.className = 'dcc-msj ' + quien; d.innerHTML = html;
    lista.append(d); lista.scrollTop = lista.scrollHeight; return d;
  }
  function agregar(quien, html) {
    burbuja(quien, html); historia.push([quien, html]); historia = historia.slice(-30);
    try { sessionStorage.setItem(MEM, JSON.stringify(historia)); } catch (e) {}
  }
  function esperando(si) {
    ocupado = si; var e = lista.querySelector('.dcc-espera');
    if (si && !e) { e = burbuja('bot', '<span></span><span></span><span></span>'); e.classList.add('dcc-espera'); e.setAttribute('aria-label', 'Escribiendo'); }
    if (!si && e) e.remove();
  }

  // ---------- Respuestas con los datos de la tienda ----------
  function traer() { return datos ? Promise.resolve(datos) : fetch(API + '?datos=1').then(function (r) { return r.json(); }).then(function (d) { if (!d.ok) throw new Error('datos'); return (datos = d); }); }
  function ficha(p) {
    return '<a class="dcc-ficha" href="' + esc(BASE + p.url) + '">' + (p.imagen ? '<img src="' + esc(p.imagen) + '" alt="" loading="lazy">' : '') + '<span><b>' + esc(p.nombre) + '</b><small>' + (p.antes ? '<s>' + pesos(p.antes) + '</s> ' : '') + pesos(p.precio) + ' ' + esc(p.nota || 'el kilo') + '</small></span></a>';
  }
  function buscar(q) {
    return fetch(BASE + 'backend/php/catalog/get_products.php' + (q ? '?q=' + encodeURIComponent(q) : '')).then(function (r) { return r.json(); }).then(function (d) {
      return (d.products || []).filter(function (p) { return Number(p.stock) > 0; }).map(function (p) { return { nombre: p.nombre, precio: p.precio_venta, imagen: p.imagen, url: 'detalle_producto.php?id=' + p.id_producto }; });
    });
  }
  var TEMAS = {
    ofertas: function () { return traer().then(function (d) { return d.ofertas.length ? 'Estas son las ofertas de hoy:' + d.ofertas.slice(0, 4).map(ficha).join('') + enlace(BASE + 'promociones.php', 'Ver todas las ofertas') : 'Hoy no hay ofertas publicadas.' + enlace(BASE + 'productos.php', 'Ver productos'); }); },
    productos: function () { return buscar('').then(function (l) { return 'Tenemos ' + l.length + ' productos disponibles. Algunos son:' + l.slice(0, 4).map(ficha).join('') + enlace(BASE + 'productos.php', 'Ver todos los productos'); }); },
    envio: function () { return traer().then(function (d) { var e = d.envio; return 'El envío depende de la distancia y los kilos. Empieza en <strong>' + pesos(e.base) + '</strong>, que cubre ' + e.km + ' km y el primer kilo. Después suma ' + pesos(e.por_km) + ' por km y ' + pesos(e.por_kilo) + ' por kilo.' + (e.gratis > 0 ? ' Desde <strong>' + pesos(e.gratis) + '</strong> es gratis.' : '') + (e.max > 0 ? ' Llegamos hasta ' + e.max + ' km.' : '') + ' Ves el valor exacto antes de pagar, al marcar tu casa en el mapa.'; }); },
    horario: function () { return traer().then(function (d) { return '<strong>Horario:</strong> ' + esc(d.horario) + '<br><strong>Dirección:</strong> ' + esc(d.direccion) + enlace('https://www.google.com/maps/dir/?api=1&destination=' + d.lat + ',' + d.lng, 'Cómo llegar'); }); },
    persona: function () { return Promise.resolve('Escríbenos por WhatsApp al 301 521 0177 y te atendemos en el horario de la tienda.' + enlace(WA, 'Abrir WhatsApp')); },
    pago: function () { return Promise.resolve('Puedes pagar por Nequi, subiendo el comprobante, o en efectivo al recibir. Lo eliges al terminar la compra.' + enlace(BASE + 'carrito-de-compras/index.php', 'Ir al carrito')); },
    pedido: function () { return Promise.resolve('El estado de tus compras está en tu cuenta, en Mis pedidos.' + enlace(BASE + 'historial.php', 'Ver mis pedidos')); },
    saludo: function () { return Promise.resolve('¡Hola! ¿Qué corte buscas hoy?'); },
    gracias: function () { return Promise.resolve('¡Con gusto! Aquí estoy si necesitas algo más.'); }
  };
  function tema(t) {
    t = llano(t);
    if (/oferta|promo|descuento|2x1/.test(t)) return 'ofertas';
    if (/envio|domicilio|entrega|llegan|llevan/.test(t)) return 'envio';
    if (/horario|hora|abren|cierran|abierto|direccion|ubicacion|donde (estan|queda)/.test(t)) return 'horario';
    if (/whatsapp|telefono|contact|llamar|asesor|persona/.test(t)) return 'persona';
    if (/pagar|pago|nequi|efectivo|tarjeta/.test(t)) return 'pago';
    if (/mi(s)? (pedido|compra|orden)|factura/.test(t)) return 'pedido';
    if (/^(hola|buen[oa]s)( (dias|tardes|noches))?[\s!.,]*$/.test(t)) return 'saludo';
    if (/^(muchas )?gracias|^chao|^adios/.test(t)) return 'gracias';
    if (/^(ver )?(los )?productos[\s?]*$/.test(t)) return 'productos';
    return '';
  }
  function fallo() { return 'No pude consultar eso ahora. Inténtalo en un momento o escríbenos.' + enlace(WA, 'Abrir WhatsApp'); }
  function responder(k) {
    esperando(true);
    return TEMAS[k]().catch(function (e) { console.error('chatbot:', e); return fallo(); }).then(function (h) { esperando(false); agregar('bot', h); });
  }
  // Busca los cortes que nombró, palabra por palabra
  function porNombre(t) {
    var no = /^(precio|precios|cuanto|cuesta|vale|valen|tienen|tiene|quiero|busco|kilo|kilos|carne|carnes|para|como|esta|este|estan|hay|del|los|las|una|uno|con|que|por|favor)$/;
    var ps = llano(t).split(/[^a-z0-9ñ]+/).filter(function (x) { return x.length > 2 && !no.test(x); }).map(function (x) { return x.length > 4 ? x.replace(/e?s$/, '') : x; });
    if (!ps.length) return Promise.resolve([]);
    return buscar('').then(function (l) {
      return l.map(function (p) { var n = llano(p.nombre); return [p, ps.filter(function (x) { return n.indexOf(x) >= 0; }).length]; }).filter(function (x) { return x[1]; }).sort(function (a, b) { return b[1] - a[1]; }).map(function (x) { return x[0]; });
    });
  }
  function preguntar(t) {
    agregar('yo', esc(t));
    var k = tema(t); if (k) return responder(k);
    esperando(true);
    porNombre(t).catch(function () { return []; }).then(function (l) {
      // Primero el asistente; si no está disponible, se responde con el catálogo
      return fetch(API, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ message: t }) }).then(function (r) { return r.json(); }).catch(function () { return {}; }).then(function (r) {
        var fichas = l.slice(0, 4).map(ficha).join('');
        if (r && r.reply) return texto(r.reply) + fichas;
        if (l.length) return 'Esto es lo que encontré:' + fichas;
        return 'No encontré eso en el catálogo. Prueba con el nombre de un corte, como "lomo" o "costilla", o escríbenos.' + enlace(WA, 'Abrir WhatsApp');
      });
    }).then(function (h) { esperando(false); agregar('bot', h); });
  }

  // Compatibilidad con código que llamaba al chat por su nombre anterior
  window.toggleChatbot = function () { poner(!abierto); };
  if (document.body) crear(); else document.addEventListener('DOMContentLoaded', crear);
})();
