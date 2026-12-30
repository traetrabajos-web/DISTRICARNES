/* Piezas comunes de las páginas del panel. Todo cuelga de P. */
(function () {
  const P = window.P = {};
  window.dcPuede = window.dcPuede || (() => true);
  P.$ = id => document.getElementById(id);
  P.esc = t => String(t ?? '').replace(/[&<>"']/g, s => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[s]);
  P.pesos = n => '$' + Math.round(Number(n) || 0).toLocaleString('es-CO');
  P.num = n => (Number(n) || 0).toLocaleString('es-CO', { maximumFractionDigits: 2 });
  P.sinTildes = t => String(t ?? '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  P.oracion = t => { t = String(t || '').toLowerCase(); return t.charAt(0).toUpperCase() + t.slice(1); };
  P.es = f => { const d = f instanceof Date ? f : new Date(String(f || '').replace(' ', 'T')); return isNaN(d) ? null : d; };
  const BOG = { timeZone: 'America/Bogota' };
  P.dia = d => P.es(d)?.toLocaleDateString('en-CA', BOG) || '';
  P.hora = d => P.es(d)?.toLocaleTimeString('es-CO', { ...BOG, hour: 'numeric', minute: '2-digit' }) || '';
  P.fecha = d => { const x = P.es(d); if (!x) return 'Sin fecha'; const o = { ...BOG, day: 'numeric', month: 'short' }; if (P.dia(x).slice(0, 4) !== P.dia(new Date()).slice(0, 4)) o.year = 'numeric'; return x.toLocaleDateString('es-CO', o).replace(/ de /g, ' ').replace('.', ''); };
  // "Hoy", "Ayer" o la fecha
  P.cuando = d => { const k = P.dia(d); return k === P.dia(new Date()) ? 'Hoy' : k === P.dia(new Date(Date.now() - 864e5)) ? 'Ayer' : P.fecha(d); };
  // Rango de días { desde, hasta } en formato AAAA-MM-DD
  P.rango = (v, a, b) => {
    const h = P.dia(new Date()), atras = n => P.dia(new Date(Date.now() - n * 864e5)), [y, m] = h.split('-').map(Number);
    const mes = (yy, mm) => `${yy}-${String(mm).padStart(2, '0')}`;
    if (v === 'hoy') return [h, h];
    if (v === 'ayer') return [atras(1), atras(1)];
    if (v === 'semana') return [atras(6), h];
    if (v === 'mes') return [mes(y, m) + '-01', h];
    if (v === 'mespasado') { const yy = m === 1 ? y - 1 : y, mm = m === 1 ? 12 : m - 1; return [mes(yy, mm) + '-01', mes(yy, mm) + '-' + new Date(yy, mm, 0).getDate()]; }
    if (v === 'fechas') return a && b ? (a <= b ? [a, b] : [b, a]) : ['', ''];
    return ['', ''];
  };

  // ---------- Servidor ----------
  const B = '../backend/php/';
  P.get = async url => { const r = await fetch(B + url, { credentials: 'same-origin', cache: 'no-store' }); return r.json(); };
  P.form = async (url, datos) => {
    let f = datos;
    if (!(f instanceof FormData)) { f = new FormData(); Object.entries(datos).forEach(([k, v]) => f.append(k, v ?? '')); }
    return (await window.dcFetchJson(B + url, { method: 'POST', body: f })).json();
  };
  P.json = async (url, datos) => (await window.dcFetchJson(B + url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(datos) })).json();

  // Lee de una sección del panel; si el servidor explica un problema, se muestra tal cual
  P.leer = async url => { const r = await P.get(url); if (!r.ok) { const e = new Error(r.error || 'Error'); e.aviso = r.error; throw e; } return r; };
  // Guarda y avisa. Devuelve la respuesta, o null si no se pudo
  P.guardar = async (url, datos) => { try { const r = await P.json(url, datos); if (!r.ok) { P.fallo(r.error); return null; } return r; } catch (e) { P.fallo(); return null; } };

  // ---------- Avisos ----------
  let tt;
  P.toast = (texto, accion, alPulsar) => {
    document.querySelector('.p-toast')?.remove(); clearTimeout(tt);
    const t = document.createElement('div'); t.className = 'p-toast'; t.setAttribute('role', 'status');
    t.append(texto);
    if (accion) { const b = document.createElement('button'); b.type = 'button'; b.textContent = accion; b.onclick = () => { t.remove(); alPulsar(); }; t.append(b); }
    document.body.append(t); tt = setTimeout(() => t.remove(), accion ? 8000 : 3200);
  };
  P.fallo = (texto) => Swal.fire({ icon: 'error', title: 'No se pudo', text: texto || 'No hay conexión con el servidor. Inténtalo de nuevo.', confirmButtonText: 'Entendido' });
  P.confirmar = async (titulo, texto, boton) => (await Swal.fire({ title: titulo, text: texto, showCancelButton: true, confirmButtonText: boton, cancelButtonText: 'Volver', reverseButtons: true })).isConfirmed;

  // ---------- Panel lateral ----------
  let abierto = null;
  P.cerrar = () => {
    if (!abierto) return;
    abierto.fondo.remove(); abierto.caja.remove();
    ['mainContent', 'sidebar'].forEach(i => { if (P.$(i)) P.$(i).inert = false; });
    document.body.style.overflow = ''; const f = abierto.foco, al = abierto.alCerrar; abierto = null;
    if (f && document.contains(f)) f.focus({ preventScroll: true });
    if (al) al();
  };
  P.lateral = ({ titulo, cuerpo, pie = '', alCerrar }) => {
    const mismo = abierto; const foco = mismo ? mismo.foco : document.activeElement;
    if (mismo) { mismo.fondo.remove(); mismo.caja.remove(); }
    const fondo = document.createElement('div'); fondo.className = 'p-fondo'; fondo.onclick = P.cerrar;
    const caja = document.createElement('aside'); caja.className = 'p-lateral'; caja.tabIndex = -1;
    caja.setAttribute('role', 'dialog'); caja.setAttribute('aria-modal', 'true'); caja.setAttribute('aria-label', titulo);
    if (mismo) { fondo.style.animation = caja.style.animation = 'none'; }
    caja.innerHTML = `<header><h2>${P.esc(titulo)}</h2><button type="button" class="p-btn solo plano" data-cerrar aria-label="Cerrar"><i class="fas fa-xmark"></i></button></header><div class="cuerpo">${cuerpo}</div>${pie ? `<footer>${pie}</footer>` : ''}`;
    caja.querySelector('[data-cerrar]').onclick = P.cerrar;
    document.body.append(fondo, caja); document.body.style.overflow = 'hidden';
    ['mainContent', 'sidebar'].forEach(i => { if (P.$(i)) P.$(i).inert = true; });
    abierto = { fondo, caja, foco, alCerrar }; caja.focus({ preventScroll: true });
    return caja;
  };
  // Panel lateral con formulario. enviar(datos, form) devuelve un texto si algo está mal, o la promesa de guardar
  P.formulario = ({ titulo, cuerpo, boton, url, datos, listo }) => {
    const caja = P.lateral({ titulo, cuerpo: `<form id="pForm" novalidate autocomplete="off"><div class="p-error" role="alert" hidden></div>${cuerpo}</form>`, pie: `<button type="submit" form="pForm" class="p-btn fuerte">${boton}</button><button type="button" class="p-btn" onclick="P.cerrar()">Volver</button>` });
    const f = caja.querySelector('form'), er = caja.querySelector('.p-error'), mal = t => { er.textContent = t; er.hidden = !t; if (t) er.scrollIntoView({ block: 'center' }); };
    f.addEventListener('submit', async e => {
      e.preventDefault(); mal('');
      const d = datos(f); if (typeof d === 'string') return mal(d);
      const b = caja.querySelector('[type=submit]'); b.disabled = true;
      try { const r = await P.json(url, d); if (!r.ok) { b.disabled = false; return mal(r.error || 'No se pudo guardar.'); } P.cerrar(); listo(r, d); }
      catch (err) { b.disabled = false; mal('No hay conexión con el servidor. Inténtalo de nuevo.'); }
    });
    f.querySelector('input:not([type=hidden]), select')?.focus();
    return f;
  };
  P.hayLateral = () => !!abierto;
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && abierto && !document.querySelector('.swal2-container')) P.cerrar();
    // "/" lleva al buscador
    if (e.key === '/' && !abierto && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) { const b = document.querySelector('.p-buscar input'); if (b) { e.preventDefault(); b.focus(); } }
  });
  document.addEventListener('click', e => document.querySelectorAll('.p-menu-exp[open]').forEach(d => { if (!d.contains(e.target) || e.target.closest('div button')) d.open = false; }));

  // ---------- Pestañas con conteo ----------
  P.tabs = (el, lista, alCambiar) => {
    let actual = lista[0][0];
    el.setAttribute('role', 'tablist');
    el.innerHTML = lista.map(([k, t]) => `<button type="button" role="tab" data-t="${k}">${t} <b>0</b></button>`).join('');
    const pinta = () => el.querySelectorAll('button').forEach(b => b.setAttribute('aria-selected', b.dataset.t === actual));
    el.onclick = e => { const b = e.target.closest('button'); if (b) { actual = b.dataset.t; pinta(); alCambiar(actual); } };
    pinta();
    return { get valor() { return actual; }, poner(k) { actual = k; pinta(); alCambiar(k); }, contar(c) { el.querySelectorAll('button').forEach(b => { b.querySelector('b').textContent = c[b.dataset.t] ?? 0; }); } };
  };

  // ---------- Tabla: ordenar por encabezado, páginas y abrir fila ----------
  P.tabla = (el, { cols, alAbrir, id = f => f.id, orden = '', porPagina = 20, vacio = ['No hay nada para mostrar', ''] }) => {
    let filas = [], pag = 1, cargada = false;
    const mostrar = () => {
      const col = cols.find(c => c.k === orden.replace('-', '')), dir = orden.startsWith('-') ? -1 : 1;
      if (col) filas.sort((a, b) => { const x = col.orden(a), y = col.orden(b); return (typeof x === 'string' ? x.localeCompare(y, 'es') : x - y) * dir; });
      const total = Math.max(1, Math.ceil(filas.length / porPagina)); pag = Math.min(pag, total);
      const ver = filas.slice((pag - 1) * porPagina, pag * porPagina);
      el.innerHTML = `<div class="p-rueda"><table class="p-tabla"><thead><tr>${cols.map(c => `<th class="${c.cls || ''}" scope="col"${orden.replace('-', '') === c.k ? ` aria-sort="${dir < 0 ? 'descending' : 'ascending'}"` : ''}>${c.orden ? `<button type="button" data-o="${c.k}">${c.t} <i class="fas fa-${orden.replace('-', '') === c.k ? (dir < 0 ? 'arrow-down' : 'arrow-up') : 'sort'}" aria-hidden="true" style="font-size:11px;opacity:${orden.replace('-', '') === c.k ? 1 : .45}"></i></button>` : c.t || '<span class="sr">Acciones</span>'}</th>`).join('')}</tr></thead><tbody>${
        ver.length ? ver.map(f => `<tr data-id="${P.esc(id(f))}"${alAbrir ? ' tabindex="0"' : ''}>${cols.map(c => `<td class="${c.cls || ''} ${c.mov || ''}"${c.t ? ` data-l="${c.t}"` : ''}>${c.celda(f)}</td>`).join('')}</tr>`).join('')
          : `<tr><td colspan="${cols.length}" class="p-vacio"><strong>${vacio[0]}</strong>${vacio[1]}</td></tr>`}</tbody></table></div>${
        total > 1 ? `<div class="p-pag"><span>${(pag - 1) * porPagina + 1} a ${Math.min(pag * porPagina, filas.length)} de ${filas.length}</span><div><button type="button" class="p-btn mini" data-p="-1" ${pag === 1 ? 'disabled' : ''}>Anterior</button><button type="button" class="p-btn mini" data-p="1" ${pag === total ? 'disabled' : ''}>Siguiente</button></div></div>` : ''}`;
    };
    const abrir = e => { const tr = e.target.closest('tr[data-id]'); if (tr && alAbrir && !e.target.closest('button, a, input, label')) alAbrir(filas.find(f => String(id(f)) === tr.dataset.id)); };
    el.addEventListener('click', e => {
      const o = e.target.closest('[data-o]'), p = e.target.closest('[data-p]');
      if (o) { orden = orden === o.dataset.o ? '-' + o.dataset.o : o.dataset.o; pag = 1; mostrar(); el.querySelector(`[data-o="${o.dataset.o}"]`).focus(); }
      else if (p) { pag += Number(p.dataset.p); mostrar(); el.scrollIntoView({ block: 'nearest' }); }
      else abrir(e);
    });
    el.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('tr[data-id]')) abrir(e); });
    el.innerHTML = '<div class="p-cargando" aria-label="Cargando"></div>';
    return {
      poner(l, misma) { filas = [...l]; if (!misma && cargada) pag = 1; cargada = true; mostrar(); },
      falla(reintentar, aviso) { el.innerHTML = '<div class="p-vacio"><strong>No se pudo cargar</strong>' + (aviso ? P.esc(aviso) : 'Revisa la conexión e inténtalo otra vez.') + '<br><button type="button" class="p-btn">Reintentar</button></div>'; el.querySelector('button').onclick = reintentar; },
      fila: i => filas.find(f => String(id(f)) === String(i))
    };
  };

  // Cambia un botón por un campo: Enter o salir guarda, Escape deja como estaba
  P.editarNumero = (boton, valor, etiqueta, { min = 0, guardar, cancelar }) => {
    const i = document.createElement('input');
    i.type = 'number'; i.min = min; i.step = 1; i.value = valor; i.className = 'p-stock-in'; i.setAttribute('aria-label', etiqueta);
    boton.replaceWith(i); i.focus(); i.select();
    let listo = false;
    const fin = si => {
      if (listo) return; listo = true;
      const v = i.value.trim();
      if (!si || v === '' || Number(v) === Number(valor)) return cancelar();
      if (!/^\d+$/.test(v) || Number(v) < min) { P.fallo(`Escribe un número entero de ${min} en adelante.`); return cancelar(); }
      i.disabled = true; guardar(Number(v));
    };
    i.addEventListener('keydown', e => { e.stopPropagation(); if (e.key === 'Enter') fin(true); if (e.key === 'Escape') fin(false); });
    i.addEventListener('blur', () => fin(true));
  };
  P.param = k => new URLSearchParams(location.search).get(k) || '';
  // "JUAN VEGA" o "juan vega" se escriben Juan Vega
  P.nombre = n => { n = String(n || '').trim(); return n === n.toUpperCase() || n === n.toLowerCase() ? n.toLowerCase().replace(/(^|\s)\S/g, x => x.toUpperCase()) : n; };
  P.iniciales = n => String(n || '?').trim().split(/\s+/).slice(0, 2).map(x => x[0]).join('').toUpperCase();

  // ---------- Pedidos ----------
  const EST = { PENDING: ['Pendiente', 'ambar'], PAID: ['Pagado', 'morado'], PROCESSING: ['En proceso', 'azul'], COMPLETED: ['Completado', 'verde'], CANCELLED: ['Cancelado', 'gris'] };
  P.estado = s => { const k = String(s || '').toUpperCase().replace('CANCELED', 'CANCELLED'); return EST[k] ? k : 'PENDING'; };
  P.estadoTexto = s => EST[P.estado(s)][0];
  P.estadoHtml = s => `<span class="p-est ${EST[P.estado(s)][1]}">${P.estadoTexto(s)}</span>`;
  P.entrega = m => m === 'punto' ? 'Recoge en la tienda' : 'Domicilio';
  P.pago = m => ({ nequi: 'Nequi', efectivo: 'Efectivo', cash: 'Efectivo', paypal: 'PayPal', payu: 'PayU', card: 'Tarjeta', tarjeta: 'Tarjeta', transferencia: 'Transferencia', transfer: 'Transferencia' })[String(m || '').toLowerCase()] || (m ? P.oracion(m) : 'Sin registrar');
  P.direccion = a => a ? [a.street, a.city, a.dept].filter(Boolean).join(', ') : '';
  P.lineas = (items) => (items || []).map(i => `<tr><td>${P.esc(i.title || i.name || 'Producto')}<span class="p-sub">${P.num(i.qty || 1)} kg × ${P.pesos(i.price)}</span></td><td>${P.pesos(i.price * (i.qty || 1))}</td></tr>`).join('');
  P.whatsapp = (tel, texto) => { let n = String(tel || '').replace(/\D/g, ''); if (n.length === 10) n = '57' + n; return n.length >= 11 ? `https://wa.me/${n}?text=${encodeURIComponent(texto)}` : ''; };

  // ---------- Exportar ----------
  const LIB = { xlsx: ['https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js'], pdf: ['https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js', 'https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js'], csv: [] };
  const cargar = src => new Promise((ok, mal) => { if (document.querySelector(`script[src="${src}"]`)) return ok(); const s = document.createElement('script'); s.src = src; s.onload = ok; s.onerror = () => { s.remove(); mal(new Error(src)); }; document.head.append(s); });
  P.bajar = (blob, nombre) => { const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = nombre; a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 5000); };
  // hojas: [{ nombre, cols: ['Cliente', ...], filas: [[...], ...] }]
  P.exportar = async (formato, titulo, hojas) => {
    hojas = hojas.filter(h => h.filas.length);
    if (!hojas.length) return P.toast('No hay datos para exportar con estos filtros');
    const nombre = `${P.sinTildes(titulo).replace(/[^a-z0-9]+/g, '-')}-${P.dia(new Date())}.${formato}`;
    // Un texto que empieza por = + - @ se ejecutaría como fórmula al abrirlo en Excel
    const seguro = v => typeof v === 'string' && /^[=+\-@]/.test(v) ? "'" + v : v;
    try {
      for (const u of LIB[formato]) await cargar(u);
      if (formato === 'csv') {
        const c = v => `"${String(seguro(v) ?? '').replace(/"/g, '""')}"`;
        P.bajar(new Blob(['\uFEFF' + hojas.map(h => [h.cols, ...h.filas].map(f => f.map(c).join(';')).join('\r\n')).join('\r\n\r\n')], { type: 'text/csv;charset=utf-8' }), nombre);
      } else if (formato === 'xlsx') {
        const wb = XLSX.utils.book_new();
        hojas.forEach(h => { const ws = XLSX.utils.aoa_to_sheet([h.cols, ...h.filas.map(f => f.map(seguro))]); ws['!cols'] = h.cols.map((c, i) => ({ wch: Math.min(40, Math.max(c.length, ...h.filas.map(f => String(f[i] ?? '').length)) + 2) })); XLSX.utils.book_append_sheet(wb, ws, h.nombre.slice(0, 31)); });
        XLSX.writeFile(wb, nombre);
      } else {
        const doc = new window.jspdf.jsPDF({ orientation: hojas.some(h => h.cols.length > 6) ? 'landscape' : 'portrait' });
        doc.setFontSize(17); doc.text(`${titulo} - DistriCarnes`, 14, 17); doc.setFontSize(10); doc.text(`Generado el ${new Date().toLocaleString('es-CO', BOG)}`, 14, 23);
        let y = 30;
        hojas.forEach(h => { if (hojas.length > 1) { if (y > 170) { doc.addPage(); y = 18; } doc.setFontSize(12); doc.text(h.nombre, 14, y); y += 3; } doc.autoTable({ head: [h.cols], body: h.filas.map(f => f.map(v => typeof v === 'number' ? P.num(v) : v ?? '')), startY: y, styles: { fontSize: 9 }, headStyles: { fillColor: [196, 16, 31] } }); y = doc.lastAutoTable.finalY + 11; });
        doc.save(nombre);
      }
      P.toast('Archivo descargado');
    } catch (e) { console.error(e); P.fallo('No se pudo crear el archivo. Revisa tu conexión e inténtalo de nuevo.'); }
  };
  document.querySelectorAll('[data-exportar]').forEach(d => { d.innerHTML = '<summary class="p-btn"><i class="fas fa-download" aria-hidden="true"></i> <span class="txt">Exportar</span></summary><div><button type="button" data-f="xlsx"><i class="fas fa-file-excel"></i> Excel</button><button type="button" data-f="pdf"><i class="fas fa-file-pdf"></i> PDF</button><button type="button" data-f="csv"><i class="fas fa-file-csv"></i> CSV</button></div>'; d.addEventListener('click', e => { const b = e.target.closest('[data-f]'); if (b) window.exportarPagina(b.dataset.f); }); });
})();
