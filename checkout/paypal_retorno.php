<?php
// A esta página vuelve el cliente desde PayPal. Aquí se cobra y se registra el pedido.
// Recargarla no cobra otra vez.
require_once __DIR__ . '/../backend/php/core/conexion.php';
require_once __DIR__ . '/../backend/php/core/sesion.php';
require_once __DIR__ . '/../backend/php/core/paypal_pago.php';
header('X-Robots-Tag: noindex');

$token = trim((string)($_GET['token'] ?? ''));
$u = dc_usuario_actual($conexion);
$r = ['estado' => 'no_existe', 'pedido' => 0, 'nuevo' => false, 'mensaje' => '', 'pago' => null];
if (isset($_GET['cancelado'])) $r['estado'] = 'cancelado';
elseif (!$u) $r['estado'] = 'sin_sesion';
elseif (preg_match('/^[A-Z0-9-]{8,64}$/i', $token)) {
    try { $r = dc_paypal_finalizar($conexion, $token, (int)$u['id']); }
    catch (Throwable $e) { error_log('paypal_retorno: ' . $e->getMessage()); $r['estado'] = 'confirmando'; }
}
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
[$icono, $clase, $titulo, $texto] = [
    'pagado' => ['bi-check-lg', 'ok', 'Pago recibido', 'Ya estamos preparando tu pedido.'],
    'en_revision' => ['bi-clock', 'wait', 'PayPal está revisando tu pago', 'Tu pedido quedó registrado. Te avisaremos cuando PayPal lo confirme.'],
    'confirmando' => ['bi-clock', 'wait', 'Estamos confirmando tu pago', 'PayPal tardó en responder. No pagues otra vez: actualiza esta página en un minuto.'],
    'rechazado' => ['bi-x-lg', 'no', 'PayPal no aprobó el pago', 'No se te cobró nada y tu carrito sigue igual. Prueba con otra tarjeta u otro medio de pago.'],
    'sin_aprobar' => ['bi-x-lg', 'no', 'No terminaste el pago', 'No se te cobró nada y tu carrito sigue igual.'],
    'cancelado' => ['bi-x-lg', 'no', 'Cancelaste el pago', 'No se te cobró nada y tu carrito sigue igual.'],
    'no_cobrado' => ['bi-x-lg', 'no', 'No pudimos completar tu pedido', $r['mensaje']],
    'sin_sesion' => ['bi-person', 'wait', 'Inicia sesión para terminar', 'Tu sesión se cerró mientras pagabas. Todavía no se te cobró nada.'],
    'no_existe' => ['bi-x-lg', 'no', 'No encontramos este pago', 'Revisa tu historial de compras antes de volver a pagar.'],
][$r['estado']];
$listo = in_array($r['estado'], ['pagado', 'en_revision'], true); $p = $r['pago'];
$cop = fn($n) => '$' . number_format((float)$n, 0, ',', '.');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Pago con PayPal | DISTRICARNES</title>
    <link rel="stylesheet" href="../static/css/base.css?v=20261229" />
    <link rel="stylesheet" href="../static/css/theme.css?v=20261229" />
    <script src="../static/js/theme.js?v=20261229"></script>
    <link rel="icon" href="../assets/icon/image-removebg-preview sin fondo (1).ico" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #0a0a0a;
            font-family: 'Segoe UI', Arial, sans-serif;
            color: #fff;
            padding: 16px;
            box-sizing: border-box;
        }
        html[data-theme="light"] body {
            background: #f5f5f5;
            color: #111;
        }
        .card {
            width: 100%;
            max-width: 440px;
            background: #171717;
            border: 1px solid #2a2a2a;
            border-radius: 18px;
            padding: 36px 28px;
            text-align: center;
            box-shadow: 0 20px 50px rgba(0,0,0,.45);
            box-sizing: border-box;
        }
        html[data-theme="light"] .card {
            background: #fff;
            border-color: #e5e7eb;
            box-shadow: 0 20px 50px rgba(0,0,0,.08);
        }
        .icon {
            width: 84px;
            height: 84px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 40px;
        }
        .icon.ok { background: rgba(16,185,129,.15); color: #10b981; }
        .icon.wait { background: rgba(245,158,11,.15); color: #f59e0b; }
        .icon.no { background: rgba(239,68,68,.15); color: #ef4444; }
        h1 { margin: 0 0 10px; font-size: 24px; }
        p { color: #9ca3af; margin: 6px 0; font-size: 14px; }
        html[data-theme="light"] p { color: #4b5563; }
        .total { font-size: 30px; font-weight: 800; margin: 16px 0 4px; color: #fff; }
        html[data-theme="light"] .total { color: #111; }
        .ref { font-size: 12px; color: #6b7280; margin-bottom: 22px; }
        .btn {
            display: block;
            width: 100%;
            padding: 13px 16px;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 700;
            font-size: 15px;
            margin-top: 10px;
            box-sizing: border-box;
            border: none;
            cursor: pointer;
        }
        .btn-primary { background: #ff0000; color: #fff; }
        .btn-primary:hover { background: #cc0000; }
        .btn-ghost { background: transparent; color: #d1d5db; border: 1px solid #3a3a3a; }
        html[data-theme="light"] .btn-ghost { color: #374151; border-color: #e5e7eb; }
        .btn-ghost:hover { border-color: #6b7280; }
        .logo img { height: 42px; margin-bottom: 24px; }
            .card .btn { text-transform: none !important; letter-spacing: 0; }
        .detalle { text-align: left; margin: 18px 0 8px; border-top: 1px solid var(--dc-border); }
        .detalle div { display: flex; justify-content: space-between; gap: 14px; padding: 9px 0; border-bottom: 1px solid var(--dc-border); font-size: 14px; }
        .detalle span { color: var(--dc-text-muted); }
    </style>
    <link rel="stylesheet" href="../static/css/ajustes.css?v=20261229">
</head>
<body>
    <main class="card">
        <div class="logo"><a href="../index.php"><img src="../assets/icon/logo-factura.png" alt="DistriCarnes" style="background:#fff;border-radius:8px;padding:6px 10px;height:52px;box-sizing:border-box"></a></div>
        <div class="icon <?= $clase ?>"><i class="bi <?= $icono ?>" aria-hidden="true"></i></div>
        <h1><?= $h($titulo) ?></h1>
        <p><?= $h($texto) ?></p>
        <?php if ($p && $r['pedido'] && $r['estado'] !== 'rechazado'): ?>
        <div class="detalle">
            <div><span>Pedido</span><strong>#<?= (int)$r['pedido'] ?></strong></div>
            <div><span>Total</span><strong><?= $cop($p['total_cop']) ?></strong></div>
            <div><span>En PayPal</span><strong>US$<?= number_format((float)$p['monto'], 2, ',', '.') ?></strong></div>
        </div>
        <?php endif; ?>
        <?php if ($listo): ?>
        <a class="btn btn-primary" href="../backend/php/orders/order_invoice.php?order_id=<?= (int)$r['pedido'] ?>">Ver la factura</a>
        <a class="btn btn-ghost" href="../productos.php">Seguir comprando</a>
        <?php elseif ($r['estado'] === 'confirmando'): ?>
        <a class="btn btn-primary" href="?token=<?= $h(rawurlencode($token)) ?>">Actualizar</a>
        <a class="btn btn-ghost" href="../historial.php">Ver mis compras</a>
        <?php elseif ($r['estado'] === 'sin_sesion'): ?>
        <a class="btn btn-primary" href="../login/login.php" onclick="try{sessionStorage.setItem('postLoginRedirect', location.pathname + location.search)}catch(e){}">Iniciar sesión</a>
        <?php else: ?>
        <a class="btn btn-primary" href="./direccion.php">Volver a pagar</a>
        <a class="btn btn-ghost" href="../carrito-de-compras/index.php">Ver el carrito</a>
        <?php endif; ?>
    </main>
    <?php if ($listo): ?>
    <script src="../static/js/csrf_client.js?v=20261229"></script>
    <script>
        // El carrito se vacía solo la primera vez que se ve este pago
        (function () {
            var k = 'dc_paypal_<?= $h(preg_replace('/[^A-Z0-9-]/i', '', $token)) ?>';
            try {
                if (localStorage.getItem(k)) return;
                localStorage.setItem(k, '1'); sessionStorage.removeItem('cartPromo');
                Object.keys(localStorage).filter(function (x) { return x.indexOf('cart_items') === 0; }).forEach(function (x) { localStorage.setItem(x, '[]'); });
            } catch (e) {}
            window.dcFetchJson('../backend/php/orders/send_invoice_email.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ order_id: <?= (int)$r['pedido'] ?> }) }).catch(function () {});
        })();
    </script>
    <?php endif; ?>
</body>
</html>
