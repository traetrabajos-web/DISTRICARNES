<?php
// Factura para ver, imprimir o guardar como PDF. Los datos salen de core/factura.php
require_once __DIR__ . '/../core/conexion.php';
require_once __DIR__ . '/../core/factura.php';
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');

$orderId = (int)($_GET['order_id'] ?? 0);
$aviso = function (int $codigo, string $titulo, string $texto, string $boton = '') {
    http_response_code($codigo);
    echo '<!DOCTYPE html><html lang="es"><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $titulo . '</title><body style="font-family:Arial,sans-serif;max-width:460px;margin:15vh auto;padding:0 20px;text-align:center;color:#231f20"><h1 style="font-size:22px">' . $titulo . '</h1><p>' . $texto . '</p>' . $boton . '</body></html>';
    exit;
};
if ($orderId <= 0) $aviso(400, 'Falta el número del pedido', 'Abre la factura desde tu historial de compras.');
$f = dc_factura_cargar($conexion, $orderId);
if (!$f) $aviso(404, 'No encontramos esta factura', 'Revisa el enlace o ábrela desde tu historial de compras.');
if (!dc_puede_ver_pedido($conexion, $orderId, $f['correo_cliente'])) {
    $aviso(403, 'Inicia sesión para ver esta factura', 'Solo la persona que hizo el pedido puede abrirla.', '<p><a href="/login/login.php" style="display:inline-block;background:#c0121f;color:#fff;padding:12px 22px;border-radius:8px;text-decoration:none">Iniciar sesión</a></p>');
}

$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$raiz = preg_replace('#/backend/php/.*$#', '', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
$e = $f['emisor']; $c = $f['cliente']; $en = $f['entrega']; $p = $f['pago'];
$titulo = $f['electronica'] ? 'Factura electrónica de venta' : 'Factura de venta';
$qr = $f['electronica'] ? 'https://catalogo-vpfe.dian.gov.co/document/searchqr?documentkey=' . $f['cufe'] : dc_factura_url($orderId);
$archivo = 'Factura ' . $f['numero'] . ' ' . $c['nombre'];
$claseEstado = ['Pagada' => 'ok', 'Anulada' => 'no'][$p['estado']] ?? 'pend';
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($archivo) ?></title>
<link rel="icon" href="<?= $raiz ?>/assets/icon/image-removebg-preview%20sin%20fondo%20(1).ico">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700&family=Inter:wght@400;500;600;700&display=swap">
<style>
:root { --rojo: #b3101c; --tinta: #231f20; --gris: #655e5c; --linea: #ddd7d3; --papel: #fff; --suave: #f7f4f2; }
* { box-sizing: border-box; margin: 0; }
body { background: #e9e5e2; color: var(--tinta); font: 400 14px/1.5 Inter, Arial, sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.barra { max-width: 816px; margin: 0 auto; padding: 18px 0 14px; display: flex; gap: 10px; }
.barra button, .barra a { padding: 11px 18px; border: 1px solid #b9b1ad; border-radius: 8px; background: #fff; color: var(--tinta); font: 600 14.5px/1.2 Inter, Arial, sans-serif; text-decoration: none; cursor: pointer; }
.barra .fuerte { background: var(--rojo); border-color: var(--rojo); color: #fff; }
.barra :focus-visible { outline: 3px solid #1f5fbf; outline-offset: 2px; }
.hoja { position: relative; max-width: 816px; margin: 0 auto 40px; padding: 44px 48px 36px; background: var(--papel); box-shadow: 0 1px 3px rgba(35, 31, 32, .18); }
h1, h2, .numero, .total strong { font-family: "Barlow Condensed", "Arial Narrow", Arial, sans-serif; font-weight: 700; }
.cabeza { display: flex; justify-content: space-between; gap: 32px; align-items: flex-start; }
.cabeza img { display: block; width: 190px; height: auto; margin: 0 0 14px; }
.emisor strong { font-size: 15px; } .emisor p, .doc p { color: var(--gris); font-size: 13px; }
.doc { text-align: right; }
.doc h1 { font-size: 21px; line-height: 1.15; }
.numero { margin: 2px 0 8px; font-size: 31px; line-height: 1.1; color: var(--rojo); white-space: nowrap; }
.estado { display: inline-block; margin-top: 10px; padding: 4px 12px; border: 1.5px solid; border-radius: 5px; font-weight: 700; font-size: 13.5px; }
.ok { color: #17693a; } .pend { color: #8a5300; } .no { color: var(--rojo); }
.datos { display: grid; grid-template-columns: 1.15fr 1.15fr .9fr; margin: 30px 0 26px; border-block: 2px solid var(--tinta); }
.datos > div { padding: 14px 18px 15px; border-left: 1px solid var(--linea); overflow-wrap: anywhere; }
.datos > div:first-child { padding-left: 0; border: 0; } .datos > div:last-child { padding-right: 0; }
h2 { margin: 0 0 4px; font-size: 18px; line-height: 1.2; }
.datos p { font-size: 13.5px; } .datos .g, .g { color: var(--gris); }
table { width: 100%; border-collapse: collapse; }
th { padding: 0 8px 8px; border-bottom: 1px solid var(--tinta); color: var(--gris); font-size: 13px; font-weight: 600; text-align: left; vertical-align: bottom; }
td { padding: 11px 8px; border-bottom: 1px solid var(--linea); vertical-align: top; font-variant-numeric: tabular-nums; }
th:first-child, td:first-child { padding-left: 0; } th:last-child, td:last-child { padding-right: 0; }
.n { text-align: right; white-space: nowrap; } td.cod { color: var(--gris); font-size: 13px; } td.nom { font-weight: 600; }
thead { display: table-header-group; } tr { break-inside: avoid; }
.cierre { display: grid; grid-template-columns: 1fr 300px; gap: 40px; margin-top: 18px; break-inside: avoid; }
.letras { font-size: 13.5px; } .letras strong { display: block; }
.letras p + p { margin-top: 10px; }
.sumas div { display: flex; justify-content: space-between; padding: 5px 0; font-variant-numeric: tabular-nums; } .sumas span:first-child { color: var(--gris); }
.sumas .total { align-items: baseline; margin-top: 8px; padding: 10px 14px; border-radius: 6px; background: var(--rojo); color: #fff; }
.sumas .total span { color: #fff; font-weight: 600; font-size: 15px; } .total strong { font-size: 32px; line-height: 1; }
.dian { display: grid; grid-template-columns: 116px 1fr; gap: 20px; align-items: center; margin-top: 30px; padding: 16px 18px; background: var(--suave); border-radius: 8px; break-inside: avoid; }
.dian .qr { width: 116px; height: 116px; background: #fff; padding: 6px; border-radius: 4px; } .dian svg { display: block; width: 100%; height: 100%; }
.dian p { font-size: 12.5px; line-height: 1.5; color: var(--gris); } .dian strong { color: var(--tinta); font-size: 13.5px; } .cufe { overflow-wrap: anywhere; }
.pie { margin-top: 20px; color: var(--gris); font-size: 12.5px; }
.anulada { position: absolute; left: 50%; top: 46%; transform: translate(-50%, -50%) rotate(-18deg); padding: 4px 34px; border: 7px solid; border-radius: 12px; color: var(--rojo); opacity: .2; font: 700 96px/1.1 "Barlow Condensed", "Arial Narrow", Arial, sans-serif; pointer-events: none; }
@media screen and (max-width: 720px) {
    .barra { padding: 12px; } .barra button { flex: 1; }
    .hoja { padding: 24px 18px; margin-bottom: 0; }
    .cabeza { flex-direction: column; gap: 18px; } .doc { text-align: left; } .cabeza img { width: 160px; }
    .datos { grid-template-columns: 1fr; } .datos > div { padding: 12px 0; border-left: 0; border-top: 1px solid var(--linea); }
    .items thead { display: none; } .items tr { display: grid; grid-template-columns: 1fr auto; gap: 0 12px; padding: 11px 0; border-bottom: 1px solid var(--linea); }
    .items td { padding: 0; border: 0; } .items .cod, .items .iva { display: none; } .items .nom { grid-area: 1 / 1; } .items .val { grid-area: 1 / 2; font-weight: 600; }
    .items .cant, .items .pre { grid-row: 2; font-size: 13.5px; color: var(--gris); text-align: left; } .items .cant { grid-column: 1; } .items .pre { grid-column: 1; margin-left: 62px; } .items .pre::before { content: 'a '; }
    .cierre { grid-template-columns: 1fr; gap: 18px; } .sumas { order: -1; }
    .dian { grid-template-columns: 92px 1fr; gap: 14px; padding: 14px; align-items: start; } .dian .qr { width: 92px; height: 92px; }
}
@page { size: letter; margin: 13mm 14mm; }
@media print {
    body { background: #fff; font-size: 12.5px; } .barra { display: none; }
    .hoja { max-width: none; margin: 0; padding: 0; box-shadow: none; }
    .cabeza img { width: 165px; margin-bottom: 8px; } .datos { margin: 16px 0 14px; } .datos > div { padding-block: 9px 10px; }
    td { padding-block: 7px; } .cierre { margin-top: 12px; } .dian { margin-top: 16px; padding: 11px 14px; } .pie { margin-top: 12px; }
}
</style>
</head>
<body>
<div class="barra"><button type="button" class="fuerte" onclick="window.print()">Imprimir o guardar en PDF</button></div>
<main class="hoja">
    <?php if ($p['estado'] === 'Anulada'): ?><div class="anulada" aria-hidden="true">Anulada</div><?php endif; ?>
    <header class="cabeza">
        <div class="emisor">
            <img src="<?= $raiz ?>/assets/icon/logo-factura.png" alt="DistriCarnes Hermanos Navarro">
            <strong><?= $h($e['nombre']) ?></strong>
            <p><?= $e['nit'] ? 'NIT ' . $h($e['nit']) : 'NIT sin registrar' ?><?= $e['regimen'] ? '<br>' . $h($e['regimen']) : '' ?></p>
            <p><?= $h($e['direccion']) ?><br><?= $h($e['telefono']) ?><br><?= $h($e['correo']) ?></p>
        </div>
        <div class="doc">
            <h1><?= $titulo ?></h1>
            <div class="numero"><?= $h($f['numero']) ?></div>
            <p><?= dc_fecha_es($f['fecha'], true) ?><br>Pedido #<?= $f['id'] ?></p>
            <span class="estado <?= $claseEstado ?>"><?= $h($p['estado']) ?></span>
        </div>
    </header>

    <section class="datos">
        <div><h2>Cliente</h2>
            <p><strong><?= $h($c['nombre']) ?></strong></p>
            <p class="g"><?= $c['final'] ? 'Consumidor final ' : 'C. C. o NIT ' ?><?= $h($c['documento']) ?></p>
            <?php if ($c['telefono']): ?><p class="g">Tel. <?= $h($c['telefono']) ?></p><?php endif; ?>
            <?php if ($c['correo']): ?><p class="g"><?= $h($c['correo']) ?></p><?php endif; ?>
        </div>
        <div><h2><?= $en['tienda'] ? 'Recoge en la tienda' : 'Entrega a domicilio' ?></h2>
            <p><?= $h($en['direccion'] ?: 'Sin dirección registrada') ?></p>
            <?php if ($en['notas']): ?><p class="g"><?= $h($en['notas']) ?></p><?php endif; ?>
        </div>
        <div><h2>Pago</h2>
            <p>De <?= $h(mb_strtolower($p['forma'])) ?></p><p class="g"><?= $h($p['medio']) ?></p>
            <?php if ($p['dolares']): ?><p class="g"><?= $h($p['dolares']) ?></p><?php endif; ?>
            <?php if ($p['referencia']): ?><p class="g">Ref. <?= $h($p['referencia']) ?></p><?php endif; ?>
        </div>
    </section>

    <table class="items">
        <thead><tr><th>Código</th><th>Producto</th><th class="n">Cantidad</th><th class="n">Precio por kg</th><th class="n">IVA</th><th class="n">Valor</th></tr></thead>
        <tbody>
        <?php foreach ($f['lineas'] as $l): ?>
            <tr><td class="cod"><?= $h($l['codigo']) ?></td><td class="nom"><?= $h($l['nombre']) ?></td><td class="n cant"><?= dc_cantidad_texto($l['cantidad']) ?> kg</td><td class="n pre"><?= dc_pesos($l['precio']) ?></td><td class="n iva">0 %</td><td class="n val"><?= dc_pesos($l['valor']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <section class="cierre">
        <div class="letras">
            <p><strong>Son</strong><?= $h(dc_total_en_letras($f['total'])) ?>.</p>
            <p class="g"><?= count($f['lineas']) ?> <?= count($f['lineas']) === 1 ? 'producto' : 'productos' ?>, <?= dc_cantidad_texto($f['kilos']) ?> kg en total. Valores en pesos colombianos (COP).</p>
            <?php if ($f['nota']): ?><p class="g"><?= nl2br($h($f['nota'])) ?></p><?php endif; ?>
        </div>
        <div class="sumas">
            <div><span>Subtotal</span><span><?= dc_pesos($f['subtotal']) ?></span></div>
            <?php if ($f['descuento'] > 0): ?><div><span>Descuento <?= $h($f['cupon']) ?></span><span>-<?= dc_pesos($f['descuento']) ?></span></div><?php endif; ?>
            <?php if (!$en['tienda'] || $f['envio'] > 0): ?><div><span>Envío</span><span><?= $f['envio'] > 0 ? dc_pesos($f['envio']) : 'Gratis' ?></span></div><?php endif; ?>
            <div><span>IVA</span><span><?= dc_pesos($f['iva']) ?></span></div>
            <div class="total"><span>Total</span><strong><?= dc_pesos($f['total']) ?></strong></div>
        </div>
    </section>

    <section class="dian">
        <div class="qr" id="qr" role="img" aria-label="Código QR de la factura"></div>
        <?php if ($f['electronica']): ?>
        <p><strong>Documento validado por la DIAN</strong><br><span class="cufe">CUFE <?= $h($f['cufe']) ?></span><br><?= $f['resolucion'] ? $h(dc_resolucion_texto($f['resolucion'])) . ' ' : '' ?>Escanea el código para consultarla en la DIAN. Generada con Factus.</p>
        <?php else: ?>
        <p><strong>Aún no es una factura electrónica validada por la DIAN</strong><br>CUFE pendiente: lo asigna el proveedor de facturación electrónica cuando la DIAN valida el documento.<?= $f['resolucion'] ? ' ' . $h(dc_resolucion_texto($f['resolucion'])) : '' ?><br>Escanea el código para abrir esta factura en línea.</p>
        <?php endif; ?>
    </section>
    <p class="pie">Gracias por tu compra. Si algo no coincide con tu pedido, escríbenos a <?= $h($e['correo']) ?> o al <span style="white-space:nowrap"><?= $h($e['telefono']) ?></span>.</p>
</main>
<script src="<?= $raiz ?>/static/js/qrcode.js"></script>
<script>
(function () {
    var q = qrcode(0, 'M'); q.addData(<?= json_encode($qr, JSON_HEX_TAG | JSON_HEX_AMP) ?>); q.make();
    document.getElementById('qr').innerHTML = q.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
    // Con ?print=1 se abre la impresión cuando ya cargaron la letra y el logo
    if (new URLSearchParams(location.search).get('print') === '1') window.addEventListener('load', function () { (document.fonts ? document.fonts.ready : Promise.resolve()).then(function () { window.print(); }); });
})();
</script>
</body>
</html>
