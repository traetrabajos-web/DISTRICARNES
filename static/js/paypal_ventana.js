// Ventana de pago con PayPal dentro de la tienda (checkout/direccion.php).
// Los botones y el formulario de tarjeta son de PayPal: la tienda nunca ve claves ni tarjetas.
// El valor y el cobro los decide el servidor.
(function () {
    'use strict';
    var cfg, caja, cuerpo, sdk = null, ocupada = false, anterior = null, idActual = '';
    var $ = function (s) { return caja.querySelector(s); };
    var pesos = function (n) { return '$' + Number(n).toLocaleString('es-CO', { maximumFractionDigits: 0 }); };

    function cargarSdk() {
        if (window.paypal && window.paypal.Buttons) return Promise.resolve();
        if (sdk) return sdk;
        sdk = new Promise(function (bien, mal) {
            var s = document.createElement('script'), t = setTimeout(function () { mal(new Error('tiempo')); }, 15000);
            s.src = 'https://www.paypal.com/sdk/js?' + new URLSearchParams({ 'client-id': cfg.cliente, currency: 'USD', intent: 'capture', components: 'buttons', locale: 'es_CO', 'disable-funding': 'credit,paylater,venmo' });
            s.setAttribute('data-page-type', 'checkout');
            s.onload = function () { clearTimeout(t); window.paypal && window.paypal.Buttons ? bien() : mal(new Error('vacío')); };
            s.onerror = function () { clearTimeout(t); s.remove(); mal(new Error('bloqueado')); };
            document.head.appendChild(s);
        });
        sdk.catch(function () { sdk = null; });
        return sdk;
    }

    function crearCaja() {
        caja = document.createElement('div');
        caja.className = 'pp-fondo'; caja.hidden = true;
        caja.innerHTML = '<div class="pp-caja" role="dialog" aria-modal="true" aria-labelledby="ppTitulo"><button type="button" class="pp-cerrar" aria-label="Cerrar"><i class="fas fa-times" aria-hidden="true"></i></button>' +
            '<h2 id="ppTitulo" tabindex="-1">Pagar con PayPal</h2><div id="ppCuerpo"></div></div>';
        document.body.appendChild(caja); cuerpo = $('#ppCuerpo');
        $('.pp-cerrar').addEventListener('click', cerrar);
        caja.addEventListener('mousedown', function (e) { if (e.target === caja) cerrar(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !caja.hidden) cerrar(); });
    }
    // Lo que queda detrás no se puede usar mientras la ventana está abierta
    function detras(quieto) { document.querySelectorAll('main, header, .header, .mobile-header, footer').forEach(function (e) { e.inert = quieto; }); document.body.style.overflow = quieto ? 'hidden' : ''; }
    function cerrar() {
        if (ocupada) return;
        caja.hidden = true; cuerpo.innerHTML = ''; detras(false);
        if (cfg.alCerrar) cfg.alCerrar();
        if (anterior) anterior.focus();
    }

    function resumen() {
        var t = cfg.total();
        return '<dl class="pp-resumen"><div><dt>Total de tu pedido</dt><dd>' + pesos(t.cop) + '</dd></div><div><dt>Pagas en dólares</dt><dd>' + (t.usd ? 'US$' + t.usd.toLocaleString('es-CO', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : 'Se muestra en PayPal') + '</dd></div></dl>';
    }
    function aviso(texto) { var a = $('#ppAviso'); if (a) { a.textContent = texto || ''; a.hidden = !texto; if (texto) a.scrollIntoView({ block: 'nearest' }); } }

    function mostrarBotones(mensaje) {
        ocupada = false; $('.pp-cerrar').hidden = false; $('#ppTitulo').textContent = 'Pagar con PayPal';
        cuerpo.innerHTML = resumen() + (cfg.pruebas ? '<p class="pp-nota"><strong>Modo de prueba:</strong> no se cobra dinero real.</p>' : '') +
            '<p id="ppAviso" class="pp-aviso" role="alert" hidden></p><div class="pp-botones"><div id="ppCargando" class="pp-cargando" role="status">Cargando PayPal…</div><div id="ppBotones"></div></div>' +
            '<p class="pp-nota">Con tu cuenta, PayPal abre una ventana pequeña para que escribas allí tu correo y contraseña. DistriCarnes no ve esos datos ni los de tu tarjeta.</p>';
        aviso(mensaje);
        cargarSdk().then(function () {
            if (caja.hidden || !$('#ppBotones')) return;
            return window.paypal.Buttons({
                style: { layout: 'vertical', shape: 'rect', color: 'gold', label: 'paypal', height: 46, tagline: false },
                createOrder: function () {
                    aviso('');
                    return cfg.pedir('../backend/php/payments/create_paypal_order.php', Object.assign({ ventana: true }, cfg.datos())).then(function (r) {
                        if (!r || !r.ok) { var e = new Error('servidor'); e.texto = (r && r.error) || 'No pudimos preparar el pago.'; throw e; }
                        return idActual = r.id;
                    }).catch(function (e) { e.texto = e.texto || 'Se interrumpió la conexión. No se te cobró nada.'; ultimo = e.texto; throw e; });
                },
                onApprove: function (d) { return cobrar(d.orderID); },
                onCancel: function () { aviso('Cancelaste el pago. No se te cobró nada.'); },
                onError: function (e) { if (ocupada) return; aviso(ultimo || 'PayPal no pudo completar el pago. No se te cobró nada. Inténtalo de nuevo.'); ultimo = ''; console.error(e); }
            }).render('#ppBotones').then(function () { var c = $('#ppCargando'); if (c) c.remove(); });
        }).catch(sinSdk);
    }
    var ultimo = '';

    function sinSdk() {
        if (caja.hidden || !$('.pp-botones')) return;
        $('.pp-botones').innerHTML = '<p>Tu navegador no dejó cargar PayPal en esta ventana. Si usas un bloqueador de anuncios o Brave, desactívalo para esta tienda, o continúa en la página de PayPal.</p><button type="button" class="btn btn-primary" id="ppReintentar">Intentar de nuevo</button><button type="button" class="btn" id="ppPagina">Continuar en PayPal</button>';
        $('#ppReintentar').onclick = function () { mostrarBotones(); };
        $('#ppPagina').onclick = function () { this.disabled = true; cfg.enPagina().then(function (t) { if (t) { aviso(t); $('#ppPagina').disabled = false; } }); };
    }

    function cobrar(id) {
        ocupada = true; $('.pp-cerrar').hidden = true; $('#ppTitulo').textContent = 'Confirmando tu pago';
        // Los botones se esconden, no se quitan: PayPal todavía los usa mientras termina
        [].forEach.call(cuerpo.children, function (e) { e.style.display = 'none'; });
        cuerpo.insertAdjacentHTML('beforeend', '<div class="pp-espera" role="status"><span></span><p>Un momento, no cierres esta página.</p></div>');
        return cfg.pedir('../backend/php/payments/capture_paypal_order.php', { id: id }).catch(function () { return { estado: 'confirmando' }; }).then(function (r) { fin(r || {}, id); });
    }

    function fin(r, id) {
        ocupada = false; $('.pp-cerrar').hidden = false;
        if (r.estado === 'pagado' || r.estado === 'en_revision') {
            cfg.alPagar(r.pedido);
            $('#ppTitulo').textContent = r.estado === 'pagado' ? 'Pago recibido' : 'PayPal está revisando tu pago';
            cuerpo.innerHTML = '<div class="pp-listo ' + (r.estado === 'pagado' ? 'ok' : 'espera') + '"><i class="fas ' + (r.estado === 'pagado' ? 'fa-check' : 'fa-clock') + '" aria-hidden="true"></i></div><p class="pp-centro">' + (r.estado === 'pagado' ? 'Ya estamos preparando tu pedido #' + Number(r.pedido) + '.' : 'Tu pedido #' + Number(r.pedido) + ' quedó registrado. Te avisaremos cuando PayPal lo confirme.') + '</p>' +
                '<a class="btn btn-primary" href="../backend/php/orders/order_invoice.php?order_id=' + Number(r.pedido) + '">Ver la factura</a><a class="btn" href="../productos.php">Seguir comprando</a>';
            // Al cerrar no se vuelve al pago: el carrito ya está vacío
            cfg.alCerrar = function () { location.href = '../historial.php'; };
        } else if (r.estado === 'confirmando') {
            $('#ppTitulo').textContent = 'Estamos confirmando tu pago';
            cuerpo.innerHTML = '<p class="pp-centro">PayPal tardó en responder. No pagues otra vez.</p><button type="button" class="btn btn-primary" id="ppOtra">Consultar de nuevo</button><a class="btn" href="../historial.php">Ver mis compras</a>';
            $('#ppOtra').onclick = function () { cobrar(id); };
        } else {
            mostrarBotones(r.estado === 'rechazado' ? 'PayPal no aprobó el pago y no se te cobró nada. Prueba con otra tarjeta o con tu cuenta.' : r.estado === 'sin_sesion' ? 'Tu sesión terminó. Inicia sesión de nuevo; no se te cobró nada.' : r.mensaje || 'No se completó el pago y no se te cobró nada.');
        }
        $('#ppTitulo').focus();
    }

    window.dcPaypalVentana = {
        preparar: function (c) { cfg = c; if (!caja) crearCaja(); cargarSdk().catch(function () {}); },
        abrir: function () { anterior = document.activeElement; caja.hidden = false; detras(true); mostrarBotones(); $('#ppTitulo').focus(); }
    };
})();
