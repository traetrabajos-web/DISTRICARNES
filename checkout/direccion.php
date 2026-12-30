<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Checkout – Dirección y Pago | DISTRICARNES</title>
    <link rel="stylesheet" href="../static/css/nav_pills.css?v=20261229" />
    <link rel="icon" href="../assets/icon/image-removebg-preview sin fondo (1).ico" />
    <link rel="stylesheet" href="../static/css/header_en_general.css?v=20261229" />
    <link rel="stylesheet" href="../static/css/base.css?v=20261229" />
    <link rel="stylesheet" href="../static/css/theme.css?v=20261229" />
    <link rel="stylesheet" href="../static/css/cart.css?v=20261229" />
    <link rel="stylesheet" href="../static/css/Estilo_direccion_compra.css?v=20261230b">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.2.1/css/all.min.css"
        integrity="sha512-MV7K8+y+gLIBoVD59lQIYicR65iaqukzvf/nwasF0nqhPay5w/9lJmVM2hMDcnK1OnMGCdVK+iQrJ7lzPJQd1w=="
        crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="../static/css/responsive.css?v=20261229" />
    <script src="../static/js/auth_utils.js?v=20261229"></script>

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="../static/js/csrf_client.js?v=20261229"></script>
    <script src="../static/js/mapa_punto.js?v=20261230"></script>
    <script src="../static/js/paypal_ventana.js?v=20261230"></script>
    <script src="../static/js/theme.js?v=20261229"></script>
    <script src="../static/js/primera_visita.js?v=20261230c"></script>
    <link rel="stylesheet" href="../static/css/ajustes.css?v=20261229">
</head>

<body>
    <?php
    if (!isset($basePath)) {
        require_once __DIR__ . '/../config/bootstrap.php';
    }
    include __DIR__ . '/../includes/header.php';
    include __DIR__ . '/../includes/header-scripts.php';
    require_once __DIR__ . '/../backend/php/core/payu_config.php';
    $payuActivo = payu_is_configured();
    require_once __DIR__ . '/../backend/php/core/paypal_config.php';
    $paypalActivo = dc_paypal_activo();
    $paypalPruebas = $paypalActivo && !dc_paypal_cfg()['live'];
    ?>

    <main class="container" id="main-content">
        <div class="checkout-progress" id="checkoutProgress">
            <div class="line"><span class="line-fill"></span></div>
            <ul class="progress-steps">
                <li class="progress-step" data-id="stepDelivery"><span class="circle">1</span><span class="label">Entrega</span></li>
                <li class="progress-step" data-id="stepAddress"><span class="circle">2</span><span class="label">Dirección</span></li>
                <li class="progress-step" data-id="stepMap"><span class="circle">3</span><span class="label">Mapa</span></li>
                <li class="progress-step" data-id="stepSchedule"><span class="circle">4</span><span class="label">Horario</span></li>
                <li class="progress-step" data-id="stepPayment"><span class="circle">5</span><span class="label">Pago</span></li>
            </ul>
        </div>
        <!-- Paso 1: Forma de entrega -->
        <section class="card step active" id="stepDelivery">
            <header>Elige la forma de entrega</header>
            <div class="content">
                <div class="option">
                    <label class="radio">
                        <input type="radio" name="delivery" value="domicilio" checked />
                        <div>
                            <div class="title">Enviar a domicilio</div>
                            <div class="desc" id="deliveryAddressPreview">Selecciona una direccion de entrega
                            </div>
                            <div class="desc">Residencial</div>
                            <a href="#" class="muted-link" id="btnEditAddress">Modificar
                                domicilio o elegir otro</a>
                        </div>
                    </label>
                    <div class="price-tag" data-envio>—</div>
                </div>
                <!-- segunda opcion para elegir el punto de entrega del pedido 
                 
                    <div class="option">
                        <label class="radio">
                            <input type="radio" name="delivery" value="punto" />
                            <div>
                                <div class="title">Retiro en un punto de entrega</div>
                                <div class="desc"><?php require_once __DIR__ . '/../config/negocio.php'; echo DC_DIRECCION . ' · ' . DC_HORARIO; ?></div>
                                <div class="desc">Lu a Sá: 8:30 a 12:30 hs. Lu a Vi: 14:30 a 19:30 hs. Sá: 14:30 a 17 hs.
                                    Do: 10 a 13 hs.
                                </div>
                                <a href="#" class="muted-link">Ver punto
                                    en el mapa o elegir otro</a>
                            </div>
                        </label>
                        <div class="price-tag">Gratis</div>
                    </div>
                -->
            </div>
            <div class="actions">
                <button class="btn btn-primary" id="toStep2">Continuar</button>
            </div>
        </section>

        <!-- Paso 2: Elegir dirección -->
        <section class="card step" id="stepAddress">
            <header>Elige dónde recibir tu compra</header>
            <div class="content">
                <div class="address-list" id="addressList">
                    <!-- Direcciones cargadas dinámicamente -->
                </div>
                <div class="actions" style="justify-content:flex-start;">
                    <button class="btn" id="backToStep1">Atrás</button>
                    <button class="btn" id="btnAddAddress">Agregar nuevo domicilio</button>
                    <button class="btn btn-primary" id="toStep3">Continuar</button>
                </div>

                <!-- Formulario nuevo domicilio -->
                <div id="newAddressForm" class="card hidden" style="margin-top:15px">
                    <header>
                        Agregar Nuevo Domicilio</header>
                    <div class="content">
                        <div class="inline">
                            <input type="text" id="addrStreet" placeholder="Calle y número (Ej: Cra 45 # 12-34)" />
                            <input type="text" id="addrCity" placeholder="Ciudad (Ej: Cartagena)" />
                        </div>
                        <div class="inline">
                            <input type="text" id="addrDept" placeholder="Departamento (Ej: Bolívar)" />
                            <input type="text" id="addrZip" placeholder="Código postal (Opcional)" />
                        </div>
                        <input type="text" id="addrNotes"
                            placeholder="Indicaciones adicionales (Ej: Casa de dos pisos, frente a parque...)"
                            style="margin-bottom:0;" />
                    </div>
                    <div class="actions" style="justify-content:flex-end">
                        <button class="btn" id="cancelNewAddress">Cancelar</button>
                        <button class="btn btn-primary" id="saveNewAddress">Guardar
                            y continuar</button>
                    </div>
                </div>
            </div>
        </section>

        <!-- Paso 3: Revisar dirección con mapa -->
        <section class="card step" id="stepMap">
            <header>Marca dónde entregamos</header>
            <div class="content">
                <div class="desc" id="mapaAyuda">Mueve el marcador hasta tu puerta. El valor del envío depende de esa distancia.</div>
                <div class="map-box"><div id="mapaEntrega" style="width:100%;height:100%"></div></div>
                <div class="envio-mapa">
                    <button class="btn" type="button" id="useMyLocation"><i class="fas fa-location-crosshairs"></i> Usar mi ubicación</button>
                    <strong id="envioMapa" aria-live="polite"></strong>
                </div>
            </div>
            <div class="actions">
                <button class="btn" id="backToStep2">Atrás</button>
                <button class="btn btn-primary" id="toStep4">Entregar aquí</button>
            </div>
        </section>

        <!-- Paso 4: Calendario de entrega -->
        <section class="card step" id="stepSchedule">
            <header>Revisa cuándo llega tu compra</header>
            <div class="content" id="deliveryScheduleContent">
                <div class="schedule-item">
                    <label class="radio">
                        <input type="radio" name="schedule" value="standard" checked />
                        <div>
                            <strong>Entrega a domicilio</strong> <span
                                style="color:var(--dc-success); font-weight:700; margin-left:6px;">EXPRESS</span>
                            <div class="desc" id="deliveryDateLabel">Calculando fecha...</div>
                        </div>
                    </label>
                    <div class="price-tag" data-envio>—</div>
                </div>
            </div>
            <div class="actions">
                <button class="btn" id="backToStep3">Atrás</button>
                <button class="btn btn-primary" id="toStep5">Continuar</button>
            </div>
        </section>

        <!-- Paso 5: Pago -->
        <section class="card step" id="stepPayment">
            <header>Elige cómo pagar</header>
            <div class="content">
                <?php if ($payuActivo || $paypalActivo): ?>
                <div style="font-weight:700; margin:8px 0 6px 0;">Pago instantáneo</div>
                <?php endif; ?>
                <?php if ($paypalActivo): ?>
                <label class="payment-method" id="paypalMethod" style="cursor:pointer">
                    <input type="radio" name="pay" value="paypal" id="payPayPal" />
                    <i class="fab fa-paypal" style="font-size:22px; margin-right:8px; color:#0070e0;" aria-hidden="true"></i>
                    <div style="flex:1">
                        <div class="title">PayPal</div>
                        <small class="muted" style="display:block">Con tu cuenta o con tarjeta, sin salir de la tienda. Se cobra en dólares</small>
                        <div id="paypalPanel" class="hidden" style="margin-top:8px;">
                            <small id="paypalValor" style="display:block" aria-live="polite"></small>
                            <?php if ($paypalPruebas): ?><small style="display:block; margin-top:4px; font-weight:700;">Modo de prueba: no se cobra dinero real</small><?php endif; ?>
                        </div>
                    </div>
                </label>
                <?php endif; ?>
                <?php if ($payuActivo): ?>

                <div class="payment-method">
                    <input type="radio" name="pay" value="payu" id="payPayU" />
                    <i class="fas fa-credit-card" style="font-size:22px; margin-right:8px; color:#e85300;"></i>
                    <div>
                        <div class="title">PayU</div>
                        <small class="muted" style="display:block">Paga con tarjeta, PSE, Nequi o efectivo</small>
                    </div>
                </div>
                <div id="payuButtons" class="hidden" style="margin-top:12px;">
                    <button id="btnPayU" type="button" class="btn btn-primary"
                        style="width:100%; background:#e85300; border-color:#e85300; color:#fff; font-weight:700; padding:13px 16px; border-radius:10px; font-size:15px;">
                        <i class="fas fa-credit-card"></i> Pagar con PayU
                    </button>
                    <small style="display:block;margin-top:6px;">Serás redirigido a la pasarela segura de PayU para completar el pago.</small>
                </div>
                <?php endif; ?>
                <!--<div class="payment-method">
                    <input type="radio" name="pay" value="gpay" id="payGPay" />
                    <i class="fab fa-google" style="font-size:22px; margin-right:8px; color:#4285F4;"></i>
                    <div>
                        <div class="title">Google Pay</div>
                        <small class="muted" style="display:block">Paga con G&nbsp;Pay</small>
                    </div>
                </div>-->

                <div style="font-weight:700; margin:14px 0 6px 0;">1 día hábil</div>
                <div class="payment-method" id="nequiMethod">
                    <input type="radio" name="pay" value="nequi" id="payNequi" />
                    <i class="fas fa-wallet" style="font-size:22px; margin-right:8px; color:#6C2BD9;"></i>
                    <div style="flex:1">
                        <div class="title" style="display:flex; align-items:center; gap:6px;">
                            Nequi
                        </div>
                        <div id="nequiPanel" class="hidden" style="margin-top:8px;">
                            <label for="nequiPhone"
                                style="display:block; font-size:.9rem;  margin-bottom:6px;">Teléfono asociado
                                a Nequi</label>
                            <div style="display:flex; gap:8px; align-items:center;">
                                <input id="nequiPhone" type="tel" inputmode="numeric" placeholder="3XXXXXXXXX"
                                    style="flex:1; border:1px solid var(--dc-border); border-radius:10px; padding:10px 12px;">
                                <button id="nequiSend" type="button" class="btn btn-primary"
                                    style="background:#6C2BD9; border-color:#6C2BD9;">Enviar pago</button>
                            </div>
                            <small style="display:block;  margin-top:6px;">Este método puede tardar hasta 24h
                                en confirmarse.</small>
                        </div>
                    </div>
                </div>
                <div class="payment-method" id="efectivoMethod">
                    <input type="radio" name="pay" value="efectivo" id="payEfectivo" />
                    <i class="fas fa-money-bill-wave" style="font-size:22px; margin-right:8px; color:#008000;"></i>
                    <div style="flex:1">
                        <div class="title">Efectivo al recibir</div>
                        <small class="muted" style="display:block">Pagas cuando te entreguemos el pedido</small>
                        <div id="efectivoPanel" class="hidden" style="margin-top:8px;">
                            <small style="display:block;  margin-top:6px;">Ten el valor exacto si es posible.</small>
                        </div>
                    </div>
                </div>
                <div id="proofPanel" class="hidden" style="margin-top:14px; padding:12px; border:1px dashed var(--dc-border-strong); border-radius:10px;">
                    <div style="font-weight:700; margin-bottom:6px; ">Comprobante de pago</div>
                    <input type="file" id="paymentProofInput" accept="image/jpeg,image/png,image/webp,application/pdf" style="display:block; width:100%;" />
                    <small style="display:block;  margin-top:6px;">Sube la captura de la transferencia o del pago realizado (JPG, PNG, WEBP o PDF, máx. 4MB).</small>
                    <div id="proofPreview" style="display:none; margin-top:8px;"></div>
                </div>
            </div>
            <div class="actions">
                <button class="btn" id="backToStep4">Atrás</button>
                <button class="btn btn-primary" id="finishCheckout">Continuar</button>
            </div>
        </section>

        <!-- Resumen -->
        <aside class="summary">
            <h3>Resumen de compra</h3>
            <div class="summary-row">
                <span>Productos (<span id="itemsCount">0</span>)</span>
                <span id="summarySubtotal">$0</span>
            </div>
            <div class="summary-row">
                <span>Envío</span>
                <span id="summaryShipping">Gratis</span>
            </div>
            <div id="freeShippingMsgSummary" style="font-size:0.75rem; color:var(--dc-success); text-align:right; margin-top:-10px; margin-bottom:10px; display:none;">¡Envío gratis aplicado!</div>
            <div class="summary-row" id="summaryDiscountRow" style="display:none">
                <span>Descuento</span>
                <span id="summaryDiscount">$0</span>
            </div>
            <div class="summary-row summary-total">
                <span>Total</span>
                <span id="summaryTotal">$0</span>
            </div>
            <p id="summaryProblem" class="cart-problem" role="alert" style="display:none"></p>
        </aside>
    </main>

    <script>
        // Fallback global para navegación de pasos (por si un error impide registrar listeners)
        window.__goStep = function(id) {
            try {
                document.querySelectorAll('.step').forEach(s => s.classList.remove('active'));
                const el = document.getElementById(id);
                if (el) {
                    el.classList.add('active');
                    el.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
                try {
                    updateProgressByStepId(id);
                } catch (e) {}
            } catch (e) {}
        };
        // Utilidad de moneda
        function formatCurrency(n) {
            try {
                return Number(n || 0).toLocaleString('es-CO', {
                    style: 'currency',
                    currency: 'COP',
                    maximumFractionDigits: 0
                });
            } catch (e) {
                return '$' + Number(n || 0).toLocaleString('es-CO');
            }
        }

        function safeParsePrice(str) {
            if (typeof str === 'number') return Number(str) || 0;
            if (typeof str !== 'string') return 0;
            const num = Number(str.replace(/[^0-9.,-]/g, '').replace(',', '.'));
            return isNaN(num) ? 0 : num;
        }

        // Leer carrito (persistencia por usuario)
        function getUserKey() {
            // 1) Intentar sistema global si existe
            try {
                if (window.AuthSystem) {
                    const u = (typeof window.AuthSystem.getCurrentUser === 'function') ? window.AuthSystem.getCurrentUser() : null;
                    if (u) {
                        const email = (u.correo_electronico || u.email) || '';
                        const id = (u.id_usuario || u.id) || '';
                        const key = email || String(id || '').trim();
                        if (key) return key;
                    }
                }
            } catch (e) {}
            // 2) Fallback a userData / currentSession
            try {
                const rawStr = localStorage.getItem('userData') || sessionStorage.getItem('currentSession');
                if (rawStr) {
                    const raw = JSON.parse(rawStr);
                    const user = raw && raw.user ? raw.user : raw;
                    const email = (user && (user.correo_electronico || user.email)) || '';
                    const id = (user && (user.id_usuario || user.id)) || '';
                    const key = email || String(id || '').trim();
                    if (key) return key;
                }
            } catch (e) {}
            // 3) Último recurso: detectar primer carrito existente en localStorage
            try {
                for (let i = 0; i < localStorage.length; i++) {
                    const k = localStorage.key(i);
                    if (k && k.startsWith('cart_items:')) {
                        return k.substring('cart_items:'.length);
                    }
                }
            } catch (e) {}
            return null;
        }

        function getCartKey() {
            const userKey = getUserKey();
            return userKey ? ('cart_items:' + userKey) : 'cart_items:guest';
        }

        function getCart() {
            let key = getCartKey();
            if (!key) {
                try {
                    for (let i = 0; i < localStorage.length; i++) {
                        const k = localStorage.key(i);
                        if (k && k.startsWith('cart_items:')) {
                            key = k;
                            break;
                        }
                    }
                } catch (e) {}
            }
            if (!key) return [];
            try {
                const raw = localStorage.getItem(key);
                return raw ? (JSON.parse(raw) || []) : [];
            } catch (e) {
                return [];
            }
        }

        // Estado de checkout (en memoria)
        const CheckoutState = {
            delivery: 'domicilio',
            address: { street: '', city: '', dept: '', zip: '', notes: '' },
            schedule: {
                fecha: 'calculando...'
            },
            payMethod: null,
            orderTotal: 0,
            paymentProof: null,
            paymentProofMime: null
        };

        // Navegación de pasos
        const STEP_ORDER = ['stepDelivery', 'stepAddress', 'stepMap', 'stepSchedule', 'stepPayment'];
        let CURRENT_STEP_IDX = 0;

        function updateProgressByStepId(id) {
            try {
                const idx = Math.max(0, STEP_ORDER.indexOf(id));
                CURRENT_STEP_IDX = idx;
                const steps = document.querySelectorAll('#checkoutProgress .progress-step');
                steps.forEach((li, i) => {
                    li.classList.remove('completed', 'current', 'upcoming');
                    const circle = li.querySelector('.circle');
                    if (i < idx) {
                        li.classList.add('completed');
                        if (circle) circle.textContent = '✓';
                    } else if (i === idx) {
                        li.classList.add('current');
                        if (circle) circle.textContent = String(i + 1);
                    } else {
                        li.classList.add('upcoming');
                        if (circle) circle.textContent = String(i + 1);
                    }
                });
                const fill = document.querySelector('#checkoutProgress .line .line-fill');
                if (fill) {
                    const denom = Math.max(1, (STEP_ORDER.length - 1));
                    const pct = (idx / denom) * 100;
                    fill.style.width = pct + '%';
                }
            } catch (e) {}
        }

        function markProgressComplete() {
            try {
                const steps = document.querySelectorAll('#checkoutProgress .progress-step');
                steps.forEach(li => {
                    li.classList.add('completed');
                    li.classList.remove('current', 'upcoming');
                    const c = li.querySelector('.circle');
                    if (c) c.textContent = '✓';
                });
                const fill = document.querySelector('#checkoutProgress .line .line-fill');
                if (fill) {
                    fill.style.width = '100%';
                }
            } catch (e) {}
        }

        function showStep(id) {
            document.querySelectorAll('.step').forEach(s => s.classList.remove('active'));
            document.getElementById(id).classList.add('active');
            updateProgressByStepId(id);
        }

        // Utilidad: verificar si el usuario inició sesión
        function isLoggedIn() {
            try {
                const userData = localStorage.getItem('userData');
                const sessionData = sessionStorage.getItem('currentSession');
                const raw = userData ? JSON.parse(userData) : (sessionData ? JSON.parse(sessionData) : null);
                if (!raw) return false;
                return !!(raw.isLoggedIn || raw.user || raw.email || raw.correo_electronico);
            } catch (e) {
                return false;
            }
        }

        // Cargar direcciones existentes
        async function loadAddresses() {
            const list = document.getElementById('addressList');
            list.innerHTML = '';
            let addresses = [];
            try {
                const rawStr = localStorage.getItem('userData') || sessionStorage.getItem('currentSession');
                const raw = rawStr ? JSON.parse(rawStr) : null;
                const u = raw && raw.user ? raw.user : raw;
                const userEmail = (u && (u.correo_electronico || u.email)) || '';
                if (userEmail) {
                    const res = await fetch('../backend/php/orders/address_list.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({
                            user_email: userEmail
                        })
                    });
                    const out = await res.json();
                    if (out && out.ok && Array.isArray(out.addresses)) addresses = out.addresses;
                }
            } catch (e) {}
            if (!addresses.length) {
                list.innerHTML = '<p class="desc">Todavía no tienes direcciones guardadas. Agrega dónde quieres recibir tu pedido.</p>';
                document.getElementById('newAddressForm').classList.remove('hidden');
                return;
            }
            const esc = (t) => { const d = document.createElement('div'); d.textContent = t || ''; return d.innerHTML; };
            addresses.forEach((addr, idx) => {
                const id = 'addrOpt' + idx;
                const el = document.createElement('label');
                el.className = 'address';
                el.innerHTML = `
            <input type="radio" name="address" id="${id}" ${idx === 0 ? 'checked' : ''}/>
            <div>
                <strong>${esc(addr.street)}</strong>
                <div>${esc(addr.city)}, ${esc(addr.dept)}${addr.zip ? (', ' + esc(addr.zip)) : ''}</div>
                <div class="desc">${esc(addr.notes)}</div>
            </div>`;
                const elegir = () => {
                    CheckoutState.address = { id: addr.id, street: addr.street, city: addr.city, dept: addr.dept, zip: addr.zip || '', notes: addr.notes || '', lat: addr.lat || null, lng: addr.lng || null };
                    document.getElementById('deliveryAddressPreview').textContent = `${addr.street} - ${addr.city}, ${addr.dept}`;
                    recalcSummary();
                };
                el.addEventListener('change', elegir);
                list.appendChild(el);
                if (idx === 0) elegir(); // la predeterminada viene primero
            });
        }
        function hayDireccion() {
            const a = CheckoutState.address;
            return !!(a.street && a.city && a.dept);
        }

        // Totales
        let turnoResumen = 0;
        async function recalcSummary() {
            const turno = ++turnoResumen;
            const items = getCart();
            const subtotal = items.reduce((sum, i) => {
                const price = (typeof i.price === 'string') ? safeParsePrice(i.price) : Number(i.price || 0);
                const qty = Number(i.qty || i.quantity || 1);
                return sum + (price * qty);
            }, 0);
            const promo = (function () { try { return JSON.parse(sessionStorage.getItem('cartPromo') || 'null'); } catch (e) { return null; } })();
            CheckoutState.coupon = promo ? (promo.code || null) : null;
            let porUbicar = false, km = null, sub = subtotal, shipping = 0, discount = 0, total = subtotal, problema = '';
            if (items.length) {
                try {
                    const res = await fetch('/backend/php/orders/shipping_quote.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ items, delivery: CheckoutState.delivery, coupon: CheckoutState.coupon, address: puntoEntrega() })
                    });
                    const q = await res.json();
                    if (q && q.ok) {
                        sub = Number(q.subtotal); shipping = Number(q.cost || 0);
                        discount = Number(q.discount || 0); total = Number(q.total);
                        porUbicar = !!q.needs_location; km = q.km;
                    } else { problema = (q && q.error) || ''; }
                } catch (e) { problema = 'No pudimos calcular el envío. Revisa tu conexión.'; }
            }
            if (turno !== turnoResumen) return; // ya hay un cálculo más nuevo
            const poner = (id, t) => { const el = document.getElementById(id); if (el) el.textContent = t; };
            const envioTxt = !items.length || problema ? '—' : porUbicar ? 'Según la distancia' : (shipping > 0 ? formatCurrency(shipping) : 'Gratis');
            poner('itemsCount', String(items.length));
            poner('summarySubtotal', formatCurrency(sub));
            poner('summaryShipping', envioTxt);
            document.querySelectorAll('[data-envio]').forEach(el => { el.textContent = envioTxt; });
            poner('summaryDiscount', '-' + formatCurrency(discount));
            document.getElementById('summaryDiscountRow').style.display = discount > 0 ? '' : 'none';
            const freeMsg = document.getElementById('freeShippingMsgSummary');
            if (freeMsg) freeMsg.style.display = 'none';
            poner('summaryTotal', formatCurrency(total) + (porUbicar ? ' + envío' : ''));
            poner('envioMapa', problema || (porUbicar ? '' : 'Envío: ' + envioTxt + (km ? ' · ' + Number(km).toLocaleString('es-CO') + ' km' : '')));
            CheckoutState.envioListo = !!items.length && !problema && !porUbicar;
            const aviso = document.getElementById('summaryProblem');
            aviso.textContent = problema; aviso.style.display = problema ? 'block' : 'none';
            CheckoutState.orderTotal = total;
            if (CheckoutState.payMethod === 'paypal') valorPaypal();
        }

        // Mapa de entrega
        const puntoEntrega = () => CheckoutState.address.lat && CheckoutState.address.lng ? { lat: Number(CheckoutState.address.lat), lng: Number(CheckoutState.address.lng) } : null;
        let mapa = null;
        function moverPunto(p) {
            CheckoutState.address.lat = p.lat; CheckoutState.address.lng = p.lng;
            recalcSummary();
        }
        async function abrirMapa() {
            showStep('stepMap');
            const ayuda = document.getElementById('mapaAyuda');
            let p = puntoEntrega(), zoom = 16;
            const normal = 'Mueve el marcador hasta tu puerta. El valor del envío depende de esa distancia.';
            ayuda.textContent = p ? normal : 'Buscando tu dirección…';
            if (!p) {
                let g = {};
                try {
                    const a = CheckoutState.address;
                    g = await (await fetch('/backend/php/orders/geocodificar.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ street: a.street, city: a.city, dept: a.dept }) })).json();
                } catch (e) { /* se muestra la zona de la tienda */ }
                if (g.ok) { p = { lat: Number(g.lat), lng: Number(g.lng) }; zoom = g.exacto ? 16 : 13; }
                ayuda.textContent = g.ok && g.exacto ? normal : 'No ubicamos la calle exacta. Mueve el marcador hasta tu puerta o usa tu ubicación.';
                if (g.ok && g.exacto) moverPunto(p);
                else p = p || g.tienda || { lat: 10.4, lng: -75.5 };
            } else recalcSummary();
            try {
                if (mapa) { mapa.ajustar(); mapa.poner(p, zoom); }
                else mapa = await dcMapaPunto(document.getElementById('mapaEntrega'), { punto: p, zoom, alMover: moverPunto });
            } catch (e) { ayuda.textContent = 'No se pudo cargar el mapa. Usa el botón "Usar mi ubicación".'; }
        }

        // PayU (WebCheckout): crea la orden en el backend y redirige a la pasarela.
        // La confirmación real del pago la hace el backend vía payu_confirmation.php.
        function ensurePayU() {
            const el = document.getElementById('payuButtons');
            if (el) el.classList.remove('hidden');
        }

        function getCheckoutUser() {
            try {
                const rawStr = localStorage.getItem('userData') || sessionStorage.getItem('currentSession');
                if (!rawStr) return null;
                const raw = JSON.parse(rawStr);
                const u = raw && raw.user ? raw.user : raw;
                return {
                    id: u.id_usuario || u.id || 0,
                    email: u.correo_electronico || u.email || '',
                    name: u.nombres_completos || u.nombre || u.name || ''
                };
            } catch (e) {
                return null;
            }
        }

        // PayPal: el servidor calcula el valor y crea el cobro; el cliente lo aprueba en la página de PayPal
        // y vuelve a checkout/paypal_retorno.php
        function mostrarPaypal() {
            const pp = CheckoutState.payMethod === 'paypal';
            document.getElementById('paypalPanel')?.classList.toggle('hidden', !pp);
            document.getElementById('finishCheckout').textContent = pp ? 'Pagar con PayPal' : 'Continuar';
            if (!pp) return;
            valorPaypal();
            dcPaypalVentana.preparar({
                cliente: <?= json_encode($paypalActivo ? dc_paypal_cfg()['id'] : '', JSON_HEX_TAG) ?>, pruebas: <?= json_encode($paypalPruebas) ?>,
                total: () => ({ cop: CheckoutState.orderTotal, usd: CheckoutState.dolares }),
                datos: datosPaypal,
                pedir: async (u, d) => (await window.dcFetchJson(u, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(d) })).json(),
                enPagina: paypalEnPagina,
                alPagar: pedido => {
                    // Se vacía el carrito y se envía la factura al correo del cliente
                    try { sessionStorage.removeItem('cartPromo'); const k = getCartKey(); if (k) localStorage.setItem(k, '[]'); window.dispatchEvent(new CustomEvent('cart:updated', { detail: { items: [] } })); } catch (e) {}
                    try { markProgressComplete(); } catch (e) {}
                    window.dcFetchJson('../backend/php/orders/send_invoice_email.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ order_id: pedido }) }).catch(() => {});
                }
            });
        }
        const datosPaypal = () => ({ items: getCart(), delivery: CheckoutState.delivery, address: CheckoutState.address, schedule: CheckoutState.schedule, coupon: CheckoutState.coupon || null });
        async function valorPaypal() {
            const el = document.getElementById('paypalValor'); if (!el) return;
            const total = CheckoutState.orderTotal; if (!(total > 0)) { el.textContent = ''; return; } CheckoutState.dolares = 0; el.textContent = 'Calculando el valor en dólares…';
            let t = null;
            try { t = await (await fetch('/backend/php/orders/shipping_quote.php?tasa=1')).json(); } catch (e) {}
            const n = (v, d) => Number(v).toLocaleString('es-CO', { minimumFractionDigits: d, maximumFractionDigits: d });
            if (t && t.ok) CheckoutState.dolares = Math.max(0.01, Math.round(total / t.tasa * 100) / 100);
            el.textContent = t && t.ok ? `Pagarás US$${n(CheckoutState.dolares, 2)} (dólar a ${formatCurrency(t.tasa)})` : 'Verás el valor en dólares en la página de PayPal.';
        }
        // Respaldo si el navegador no deja cargar la ventana: paga en la página de PayPal y vuelve
        async function paypalEnPagina() {
            try {
                const res = await window.dcFetchJson('../backend/php/payments/create_paypal_order.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(datosPaypal()) });
                const r = await res.json();
                if (r && r.ok && r.url) { window.location.href = r.url; return ''; }
                return (r && r.error) || 'No se abrió PayPal. No se te cobró nada.';
            } catch (e) { return 'Se interrumpió la conexión. No se te cobró nada.'; }
        }
        // El navegador puede recordar la opción marcada de una visita anterior: se toma en cuenta
        function tomarPagoMarcado() {
            const r = document.querySelector('input[name="pay"]:checked');
            if (r && CheckoutState.payMethod !== r.value) r.dispatchEvent(new Event('change', { bubbles: true }));
        }
        window.addEventListener('pageshow', () => setTimeout(tomarPagoMarcado, 0));

        async function startPayU() {
            if (!isLoggedIn()) {
                Swal.fire({
                    icon: 'info',
                    title: 'Debes iniciar sesión',
                    text: 'Para pagar con PayU, inicia sesión.',
                    confirmButtonText: 'Iniciar sesión'
                }).then(() => {
                    sessionStorage.setItem('postLoginRedirect', window.location.pathname);
                    if (typeof window.openAuthModal === 'function') {
                        window.openAuthModal('login');
                    } else {
                        window.location.href = '../login/login.php?returnUrl=' + encodeURIComponent(window.location.pathname);
                    }
                });
                return;
            }
            const cartItems = getCart();
            if (!cartItems.length) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Tu carrito está vacío',
                    text: 'Agrega productos antes de continuar.',
                    confirmButtonText: 'Ver productos',
                    confirmButtonColor: '#ff0000'
                }).then(() => {
                    window.location.href = '../productos.php';
                });
                return;
            }
            const btn = document.getElementById('btnPayU');
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Redirigiendo a PayU…';
            }
            try {
                const res = await window.dcFetchJson('../backend/php/payments/create_payu_order.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        total: CheckoutState.orderTotal,
                        delivery: CheckoutState.delivery,
                        address: CheckoutState.address,
                        schedule: CheckoutState.schedule,
                        items: cartItems,
                        coupon: CheckoutState.coupon || null,
                        user: getCheckoutUser()
                    })
                });
                const data = await res.json();
                if (!data || data.ok !== true || !data.checkout) {
                    const msg = (data && data.error) ? data.error : 'No se pudo iniciar el pago con PayU.';
                    Swal.fire({ icon: 'error', title: 'No se pudo iniciar el pago', text: msg });
                    return;
                }
                // Construir formulario oculto y enviarlo a PayU (redirige al cliente a la pasarela)
                const form = document.createElement('form');
                form.method = data.checkout.method || 'POST';
                form.action = data.checkout.action;
                form.style.display = 'none';
                const fields = data.checkout.fields || {};
                Object.keys(fields).forEach((k) => {
                    const inp = document.createElement('input');
                    inp.type = 'hidden';
                    inp.name = k;
                    inp.value = String(fields[k]);
                    form.appendChild(inp);
                });
                document.body.appendChild(form);
                form.submit();
            } catch (e) {
                if (btn) {
                    btn.disabled = false;
                    btn.textContent = 'Pagar con PayU';
                }
                Swal.fire({
                    icon: 'error',
                    title: 'Error al iniciar el pago',
                    text: String(e && e.message ? e.message : e)
                });
            }
        }



        // Eventos
        document.addEventListener('DOMContentLoaded', function() {
            updateProgressByStepId('stepDelivery');
            recalcSummary();
            loadAddresses();
            // Escuchar cambios del carrito en tiempo real
            window.addEventListener('cart:updated', recalcSummary);
            window.addEventListener('storage', function(e) {
                if (e && e.key && e.key.startsWith('cart_items')) {
                    recalcSummary();
                }
            });

            // Método de entrega: guardar selección (domicilio | punto)
            (function() {
                const radios = document.querySelectorAll('input[name="delivery"]');
                const preview = document.getElementById('deliveryAddressPreview');
                const setDelivery = function() {
                    const checked = document.querySelector('input[name="delivery"]:checked');
                    CheckoutState.delivery = checked ? checked.value : 'domicilio';
                    // Opcional: atenuar vista de dirección si es retiro en punto
                    if (preview) {
                        if (CheckoutState.delivery === 'punto') {
                            preview.style.opacity = '0.6';
                        } else {
                            preview.style.opacity = '1';
                        }
                    }
                    recalcSummary();
                };
                radios.forEach(r => r.addEventListener('change', setDelivery));
                setDelivery(); // inicial
            })();

            // Habilitar clic en pasos previos de la barra de progreso
            document.querySelectorAll('#checkoutProgress .progress-step').forEach((li, i) => {
                li.style.cursor = 'pointer';
                li.addEventListener('click', () => {
                    if (i <= CURRENT_STEP_IDX) STEP_ORDER[i] === 'stepMap' ? abrirMapa() : showStep(STEP_ORDER[i]);
                });
            });

            // Paso 1
            document.getElementById('toStep2').addEventListener('click', () => {
                showStep('stepAddress');
            });
            document.getElementById('btnEditAddress').addEventListener('click', (e) => {
                e.preventDefault();
                showStep('stepAddress');
            });
            // Volver a paso 1
            document.getElementById('backToStep1').addEventListener('click', () => {
                showStep('stepDelivery');
            });

            // Paso 2
            document.getElementById('btnAddAddress').addEventListener('click', () => {
                document.getElementById('newAddressForm').classList.remove('hidden');
            });
            document.getElementById('cancelNewAddress').addEventListener('click', () => {
                document.getElementById('newAddressForm').classList.add('hidden');
            });
            document.getElementById('saveNewAddress').addEventListener('click', async () => {
                const street = document.getElementById('addrStreet').value.trim();
                const city = document.getElementById('addrCity').value.trim();
                const dept = document.getElementById('addrDept').value.trim();
                const zip = document.getElementById('addrZip').value.trim();
                const notes = document.getElementById('addrNotes').value.trim();
                if (!street || !city || !dept) {
                    Swal.fire({
                        icon: 'info',
                        title: 'Completa calle, ciudad y departamento'
                    });
                    return;
                }
                // Guardar en servidor
                try {
                    const rawStr = localStorage.getItem('userData') || sessionStorage.getItem('currentSession');
                    const raw = rawStr ? JSON.parse(rawStr) : null;
                    const u = raw && raw.user ? raw.user : raw;
                    const userEmail = (u && (u.correo_electronico || u.email)) || '';
                    const res = await window.dcFetchJson('../backend/php/orders/address_upsert.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({
                            user_email: userEmail,
                            street,
                            city,
                            dept,
                            zip,
                            notes,
                            is_default: true
                        })
                    });
                    const out = await res.json();
                    if (!out || !out.ok) {
                        throw new Error((out && out.error) || 'No se pudo guardar el domicilio');
                    }
                } catch (err) {
                    Swal.fire({ icon: 'error', title: 'No se guardó la dirección', text: isLoggedIn() ? err.message : 'Inicia sesión para guardar tu dirección.' });
                    return;
                }
                CheckoutState.address = {
                    street,
                    city,
                    dept,
                    zip,
                    notes, lat: null, lng: null
                };
                document.getElementById('deliveryAddressPreview').textContent = `${street} - ${city}, ${dept}`;
                await loadAddresses();
                document.getElementById('newAddressForm').classList.add('hidden');
                abrirMapa();
            });
            document.getElementById('toStep3').addEventListener('click', () => {
                if (!hayDireccion()) {
                    document.getElementById('newAddressForm').classList.remove('hidden');
                    document.getElementById('addrStreet').focus();
                    Swal.fire({ icon: 'info', title: 'Agrega una dirección', text: 'Necesitamos saber dónde entregar tu pedido.' });
                    return;
                }
                abrirMapa();
            });
            // Volver a paso 2
            document.getElementById('backToStep2').addEventListener('click', () => {
                showStep('stepAddress');
            });

            // Paso 3
            document.getElementById('toStep4').addEventListener('click', async () => {
                await recalcSummary();
                if (!puntoEntrega()) {
                    Swal.fire({ icon: 'info', title: 'Marca el punto de entrega', text: 'Toca el mapa donde está tu casa.' });
                    return;
                }
                if (!CheckoutState.envioListo) {
                    Swal.fire({ icon: 'info', title: 'No podemos continuar', text: document.getElementById('summaryProblem').textContent || 'No pudimos calcular el envío.' });
                    return;
                }
                // Recordar el punto para el próximo pedido
                const a = CheckoutState.address;
                if (a.id) window.dcFetchJson('../backend/php/orders/address_upsert.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ...a, is_default: true }) }).catch(() => {});
                // Calcular fecha de entrega: hoy + 1 día (o el siguiente día hábil)
                const options = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
                const deliveryDate = new Date();
                deliveryDate.setDate(deliveryDate.getDate() + 1); // Mañana
                
                // Si es domingo, pasar al lunes
                if (deliveryDate.getDay() === 0) {
                    deliveryDate.setDate(deliveryDate.getDate() + 1);
                }
                
                const dateStr = deliveryDate.toLocaleDateString('es-ES', options);
                const capitalizedDate = dateStr.charAt(0).toUpperCase() + dateStr.slice(1);
                
                CheckoutState.schedule.fecha = capitalizedDate;
                const label = document.getElementById('deliveryDateLabel');
                if (label) label.textContent = capitalizedDate;

                showStep('stepSchedule');
            });
            // Volver a paso 3
            document.getElementById('backToStep3').addEventListener('click', () => {
                abrirMapa();
            });
            document.getElementById('useMyLocation').addEventListener('click', () => {
                if (!navigator.geolocation) {
                    Swal.fire({
                        icon: 'info',
                        title: 'Geolocalización no disponible'
                    });
                    return;
                }
                navigator.geolocation.getCurrentPosition((pos) => {
                    const p = { lat: +pos.coords.latitude.toFixed(6), lng: +pos.coords.longitude.toFixed(6) };
                    if (mapa) mapa.poner(p, 17);
                    moverPunto(p);
                }, (err) => {
                    Swal.fire({
                        icon: 'info',
                        title: 'No se pudo obtener ubicación',
                        text: 'Permite la ubicación en tu navegador o mueve el marcador en el mapa.'
                    });
                }, {
                    enableHighAccuracy: true,
                    timeout: 8000
                });
            });

            // Paso 4
            document.getElementById('toStep5').addEventListener('click', () => {
                if (!isLoggedIn()) {
                    Swal.fire({
                        icon: 'info',
                        title: 'Debes iniciar sesión',
                        text: 'Para continuar con la compra, inicia sesión.',
                        confirmButtonText: 'Iniciar sesión'
                    }).then(() => {
                        sessionStorage.setItem('postLoginRedirect', window.location.pathname);
                        if (typeof window.openAuthModal === 'function') {
                            window.openAuthModal('login');
                        } else {
                            window.location.href = '../login/login.php?returnUrl=' + encodeURIComponent(window.location.pathname);
                        }
                    });
                    return;
                }
                showStep('stepPayment');
            });
            // Volver a paso 4
            document.getElementById('backToStep4').addEventListener('click', () => {
                showStep('stepSchedule');
            });

            // Paso 5 – selección de método
            document.querySelectorAll('input[name="pay"]').forEach(r => {
                r.addEventListener('change', () => {
                    CheckoutState.payMethod = r.value;
                    mostrarPaypal();
                    if (r.value === 'payu') {
                        ensurePayU();
                    } else {
                        document.getElementById('payuButtons')?.classList.add('hidden');
                    }
                    const nequiPanel = document.getElementById('nequiPanel');
                    if (nequiPanel) {
                        if (r.value === 'nequi') {
                            nequiPanel.classList.remove('hidden');
                        } else {
                            nequiPanel.classList.add('hidden');
                        }
                    }
                    const efectivoPanel = document.getElementById('efectivoPanel');
                    if (efectivoPanel) {
                        if (r.value === 'efectivo') {
                            efectivoPanel.classList.remove('hidden');
                        } else {
                            efectivoPanel.classList.add('hidden');
                        }
                    }
                    const proofPanel = document.getElementById('proofPanel');
                    if (proofPanel) {
                        if (r.value === 'nequi') {
                            proofPanel.classList.remove('hidden');
                        } else {
                            proofPanel.classList.add('hidden');
                        }
                    }
                });
            });
            const proofInput = document.getElementById('paymentProofInput');
            if (proofInput) {
                proofInput.addEventListener('change', () => {
                    const file = proofInput.files && proofInput.files[0];
                    if (!file) {
                        CheckoutState.paymentProof = null;
                        CheckoutState.paymentProofMime = null;
                        const pv = document.getElementById('proofPreview');
                        if (pv) { pv.style.display = 'none'; pv.innerHTML = ''; }
                        return;
                    }
                    const allowedMime = ['image/jpeg','image/png','image/webp','application/pdf'];
                    if (allowedMime.indexOf(file.type) === -1) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Formato no permitido',
                            text: 'Usa JPG, PNG, WEBP o PDF.'
                        });
                        proofInput.value = '';
                        return;
                    }
                    if (file.size > 4 * 1024 * 1024) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Archivo muy grande',
                            text: 'El comprobante debe pesar máximo 4MB.'
                        });
                        proofInput.value = '';
                        return;
                    }
                    const reader = new FileReader();
                    reader.onload = () => {
                        const b64 = String(reader.result || '').split(',')[1] || '';
                        CheckoutState.paymentProof = b64;
                        CheckoutState.paymentProofMime = file.type;
                        const pv = document.getElementById('proofPreview');
                        if (pv) {
                            pv.style.display = 'block';
                            pv.innerHTML = file.type === 'application/pdf'
                                ? '<small style="color:#008000;">PDF cargado correctamente.</small>'
                                : '<img src="' + reader.result + '" style="max-width:180px; max-height:140px; border-radius:8px; border:1px solid #ddd;" alt="Comprobante" />';
                        }
                    };
                    reader.readAsDataURL(file);
                });
            }
            const nequiSendBtn = document.getElementById('nequiSend');
            if (nequiSendBtn) {
                nequiSendBtn.addEventListener('click', () => {
                    const tel = (document.getElementById('nequiPhone') && document.getElementById('nequiPhone').value || '').replace(/\D/g, '');
                    if (tel.length < 9) {
                        Swal.fire({
                            icon: 'info',
                            title: 'Ingresa un número Nequi válido'
                        });
                        return;
                    }
                    CheckoutState.payMethod = 'nequi';
                    CheckoutState.nequiPhone = tel;
                    const fin = document.getElementById('finishCheckout');
                    if (fin) fin.click();
                });
            }
            // Preselección de pago si viene desde el carrito
            try {
                const pref = sessionStorage.getItem('preferredPay');
                if (pref === 'payu') {
                    const r = document.getElementById('payPayU');
                    if (r) {
                        r.checked = true;
                        CheckoutState.payMethod = 'payu';
                        ensurePayU();
                    }
                    sessionStorage.removeItem('preferredPay');
                }
            } catch (e) {
                /* noop */
            }
            const btnPayU = document.getElementById('btnPayU');
            if (btnPayU) btnPayU.addEventListener('click', startPayU);

            document.getElementById('finishCheckout').addEventListener('click', async () => {
                if (!isLoggedIn()) {
                    Swal.fire({
                        icon: 'info',
                        title: 'Debes iniciar sesión',
                        text: 'Para finalizar la compra, inicia sesión.',
                        confirmButtonText: 'Iniciar sesión'
                    }).then(() => {
                        sessionStorage.setItem('postLoginRedirect', window.location.pathname);
                        if (typeof window.openAuthModal === 'function') {
                            window.openAuthModal('login');
                        } else {
                            window.location.href = '../login/login.php?returnUrl=' + encodeURIComponent(window.location.pathname);
                        }
                    });
                    return;
                }
                const cartItems = getCart();
                if (!cartItems.length) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Tu carrito está vacío',
                        text: 'Agrega productos antes de finalizar la compra.',
                        confirmButtonText: 'Ver productos',
                        confirmButtonColor: '#ff0000'
                    }).then(() => {
                        window.location.href = '../productos.php';
                    });
                    return;
                }
                tomarPagoMarcado();
                if (!CheckoutState.payMethod) {
                    Swal.fire({
                        icon: 'info',
                        title: 'Selecciona un método de pago'
                    });
                    return;
                }
                if (CheckoutState.delivery !== 'punto' && !hayDireccion()) {
                    showStep('stepAddress');
                    Swal.fire({ icon: 'info', title: 'Falta la dirección de entrega' });
                    return;
                }
                if (CheckoutState.payMethod === 'paypal') {
                    if (!isLoggedIn()) {
                        Swal.fire({
                            icon: 'info',
                            title: 'Debes iniciar sesión',
                            text: 'Para pagar con PayPal, inicia sesión.',
                            confirmButtonText: 'Iniciar sesión'
                        }).then(() => {
                            sessionStorage.setItem('postLoginRedirect', window.location.pathname);
                            if (typeof window.openAuthModal === 'function') {
                                window.openAuthModal('login');
                            } else {
                                window.location.href = '../login/login.php?returnUrl=' + encodeURIComponent(window.location.pathname);
                            }
                        });
                        return;
                    }
                    dcPaypalVentana.abrir();
                    return;
                }
                if (CheckoutState.payMethod === 'payu') {
                    startPayU();
                    return;
                }
                if (CheckoutState.payMethod !== 'payu') {
                    Swal.fire({
                        title: 'Registrando tu pedido…',
                        allowOutsideClick: false,
                        showConfirmButton: false,
                        didOpen: () => Swal.showLoading()
                    });
                    try {
                        const items = getCart();
                        const res = await window.dcFetchJson('../backend/php/orders/orders_save_pending.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify({
                                total: CheckoutState.orderTotal,
                                delivery: CheckoutState.delivery,
                                address: CheckoutState.address,
                                schedule: CheckoutState.schedule,
                                pay: CheckoutState.payMethod,
                                coupon: CheckoutState.coupon || null,
                                nequi_phone: CheckoutState.nequiPhone || null,
                                items,
                                user: (function() {
                                    try {
                                        const rawStr = localStorage.getItem('userData') || sessionStorage.getItem('currentSession');
                                        if (!rawStr) return null;
                                        const raw = JSON.parse(rawStr);
                                        const u = raw && raw.user ? raw.user : raw;
                                        return {
                                            email: u.correo_electronico || u.email || '',
                                            name: u.nombres_completos || u.nombre || ''
                                        };
                                    } catch (e) {
                                        return null;
                                    }
                                })()
                            })
                        });
                        const out = await res.json();
                        if (out && out.ok && out.order_id) {
                            // Subir comprobante de pago si el cliente adjuntó uno
                            if (CheckoutState.paymentProof && CheckoutState.paymentProofMime) {
                                try {
                                    await window.dcFetchJson('../backend/php/orders/payment_proof_upload.php', {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json'
                                        },
                                        body: JSON.stringify({
                                            order_id: out.order_id,
                                            file_base64: CheckoutState.paymentProof,
                                            mime: CheckoutState.paymentProofMime
                                        })
                                    });
                                } catch (e) {
                                    /* opcional: el pedido ya quedó registrado */
                                }
                            }
                            // Enviar factura por correo también en métodos Nequi/Efectivo
                            try {
                                const rawStr = localStorage.getItem('userData') || sessionStorage.getItem('currentSession');
                                const raw = rawStr ? JSON.parse(rawStr) : null;
                                const u = raw && raw.user ? raw.user : raw;
                                const email = (u && (u.correo_electronico || u.email)) || null;
                                if (email) {
                                    await window.dcFetchJson('../backend/php/orders/send_invoice_email.php', {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json'
                                        },
                                        body: JSON.stringify({
                                            order_id: out.order_id,
                                            to: email
                                        })
                                    });
                                }
                            } catch (e) {
                                /* opcional */
                            }
                            try {
                                const key = getCartKey();
                                sessionStorage.removeItem('cartPromo');
                                if (key) {
                                    localStorage.setItem(key, JSON.stringify([]));
                                    window.dispatchEvent(new CustomEvent('cart:updated', {
                                        detail: {
                                            items: []
                                        }
                                    }));
                                }
                            } catch (e) {}
                            try {
                                markProgressComplete();
                            } catch (e) {}
                            
                            Swal.fire({
                                icon: 'success',
                                title: '¡Pedido Registrado!',
                                text: CheckoutState.payMethod === 'efectivo' ? 'Pagas en efectivo cuando te lo entreguemos.' : 'Confirmaremos tu pago con el comprobante y te avisaremos.',
                                confirmButtonText: 'OK',
                                confirmButtonColor: '#ff0000',
                                allowOutsideClick: false
                            }).then((result) => {
                                if (result.isConfirmed) {
                                    window.location.href = '../backend/php/orders/order_invoice.php?order_id=' + encodeURIComponent(out.order_id) + '&print=1';
                                }
                            });
                            return;
                        } else {
                            if (out && out.code === 'email_not_verified') {
                                Swal.fire({
                                    icon: 'warning',
                                    title: 'Verifica tu correo',
                                    text: out.error || 'Debes verificar tu correo para poder comprar.'
                                });
                                return;
                            }
                            Swal.fire({
                                icon: 'error',
                                title: 'No se registró el pedido',
                                text: (out && out.error) ? String(out.error) : 'Inténtalo de nuevo en unos segundos.'
                            });
                            return;
                        }
                    } catch (e) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'No pudimos confirmar tu pedido',
                            text: 'Se interrumpió la conexión. Revisa tu Historial de compra antes de volver a intentarlo.'
                        });
                        return;
                    }
                    try {
                        window.PurchaseHistoryStore && window.PurchaseHistoryStore.record({
                            method: CheckoutState.payMethod,
                            total: CheckoutState.orderTotal
                        });
                    } catch (e) {}
                }
            });
        });
    </script>
    <!-- Script de acciones del header (sesión/visibilidad) -->
    <script src="../static/js/header_actions.js?v=20261229"></script>
    <script src="../static/js/auth_modal.js?v=<?= filemtime(__DIR__ . '/../static/js/auth_modal.js') ?>"></script>
    <script src="../js/auth.js?v=20261229"></script>
    <script src="../static/js/index.js?v=20261229"></script>
    <script src="../static/js/cart_badge.js?v=20261229"></script>
    <script src="../static/js/history_favorites.js?v=20261229"></script>

    <!-- Footer (igual al de otras páginas) -->
    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script src="../static/js/loader.js?v=20261229" defer></script>
    <script src="../static/js/session_guard.js?v=20261229" defer></script>
    <script src="../static/js/network_guard.js?v=20261229" defer></script>
    <script src="../static/js/public_tour.js?v=20261230c"></script>
</body>

</html>