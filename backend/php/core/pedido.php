<?php
// =============================================
// Cálculo único de un pedido: cantidades en kilos (de 0,5 en 0,5), precios de la
// base de datos, ofertas vigentes, cupones y envío. Lo usan la cotización del
// carrito, el checkout y todos los métodos de pago, para que el cliente pague
// exactamente lo que vio.
// =============================================
require_once __DIR__ . '/../../../config/env.php';

class DcPedidoError extends Exception {
    public $codigo; public $producto;
    public function __construct(string $msg, string $codigo, $producto = null) {
        parent::__construct($msg); $this->codigo = $codigo; $this->producto = $producto;
    }
    public function respuesta(): array {
        $r = ['ok' => false, 'error' => $this->getMessage(), 'code' => $this->codigo];
        if ($this->producto !== null) $r['product_id'] = $this->producto;
        return $r;
    }
}

function dc_cantidad($it): float {
    $q = round((float)($it['qty'] ?? ($it['quantity'] ?? 1)), 2);
    if ($q < 0.5 || $q > 99 || abs($q * 2 - round($q * 2)) > 0.001) {
        throw new DcPedidoError('Revisa las cantidades de tu carrito: van de medio kilo en medio kilo.', 'invalid_qty', $it['id'] ?? null);
    }
    return $q;
}

function dc_cantidad_texto($q): string {
    return rtrim(rtrim(number_format((float)$q, 2, ',', ''), '0'), ',');
}

function dc_oferta_productos($json): array {
    $v = json_decode((string)$json, true);
    if (!is_array($v)) $v = preg_split('/[,;|]/', (string)$json) ?: [];
    return array_values(array_unique(array_filter(array_map('intval', $v))));
}

// Precio de un producto dentro de una oferta, o null si la oferta no tiene sentido
// (por ejemplo, un descuento mayor que el precio del producto).
function dc_oferta_precio(array $oferta, float $precio): ?array {
    $v = (float)$oferta['valor_descuento'];
    if ($oferta['tipo'] === 'bogo') return ['precio' => $precio, 'etiqueta' => '2x1', 'entrega' => 2];
    if ($oferta['tipo'] === 'percentage' && $v > 0 && $v < 100) {
        return ['precio' => round($precio * (1 - $v / 100)), 'etiqueta' => '-' . round($v) . '%', 'entrega' => 1];
    }
    if ($oferta['tipo'] === 'fixed' && $v > 0 && $v < $precio) {
        return ['precio' => $precio - $v, 'etiqueta' => '-$' . number_format($v, 0, ',', '.'), 'entrega' => 1];
    }
    return null;
}

const DC_SQL_OFERTA_VIGENTE = "estado = 'active' AND (fecha_inicio IS NULL OR fecha_inicio <= CURRENT_TIMESTAMP) AND (fecha_fin IS NULL OR fecha_fin >= CURRENT_TIMESTAMP)";

// Ofertas que se pueden comprar ahora mismo, una fila por producto.
function dc_ofertas_vigentes(PDO $db): array {
    $out = [];
    $st = $db->prepare('SELECT id_producto, nombre, descripcion, precio_venta, stock, imagen_producto FROM producto WHERE id_producto = ? AND stock > 0 AND (estado_vencido IS NULL OR estado_vencido = FALSE)');
    $porNombre = $db->prepare('SELECT id_producto FROM producto WHERE LOWER(nombre) = LOWER(?) LIMIT 1');
    foreach ($db->query('SELECT * FROM ofertas WHERE ' . DC_SQL_OFERTA_VIGENTE . ' ORDER BY created_at DESC')->fetchAll(PDO::FETCH_ASSOC) as $o) {
        $ids = dc_oferta_productos($o['productos_json']);
        if (!$ids && $o['tipo'] === 'bogo') {
            $porNombre->execute([$o['nombre']]);
            $ids = array_filter([(int)$porNombre->fetchColumn()]);
        }
        foreach ($ids as $pid) {
            $st->execute([$pid]);
            $p = $st->fetch(PDO::FETCH_ASSOC);
            if (!$p) continue;
            $c = dc_oferta_precio($o, (float)$p['precio_venta']);
            if ($c) $out[] = ['clave' => 'promo-' . $o['id'] . '-' . $pid, 'oferta' => $o, 'producto' => $p] + $c;
        }
    }
    return $out;
}

function dc_cupon(?string $codigo): ?array {
    $c = strtoupper(trim((string)$codigo));
    if (in_array($c, ['DC10', 'DISTRICARNES10', 'PROMO10'], true)) return ['codigo' => $c, 'porcentaje' => 10, 'envio_gratis' => false];
    if (in_array($c, ['ENVIOGRATIS', 'FREESHIP'], true)) return ['codigo' => $c, 'porcentaje' => 0, 'envio_gratis' => true];
    return null;
}

require_once __DIR__ . '/../../../config/negocio.php';
function dc_envio_gratis_desde(): float { return (float)DC_ENVIO_GRATIS_DESDE; }

/**
 * @return array lineas, subtotal, descuento, envio, total, envio_gratis_desde, cupon
 * @throws DcPedidoError si algo del carrito no se puede vender
 */
function dc_calcular_pedido(PDO $db, $items, string $delivery = 'domicilio', ?string $cupon = null): array {
    if (!is_array($items) || !$items) throw new DcPedidoError('No hay productos en tu carrito', 'empty_cart');
    $st = $db->prepare('SELECT id_producto, nombre, precio_venta, stock, imagen_producto, estado_vencido, fecha_caducidad FROM producto WHERE id_producto = ? LIMIT 1');
    $so = $db->prepare('SELECT * FROM ofertas WHERE id = ? AND ' . DC_SQL_OFERTA_VIGENTE);
    $lineas = []; $porProducto = []; $subtotal = 0.0; $kilos = 0.0;
    foreach ($items as $it) {
        $q = dc_cantidad($it);
        $ref = (string)($it['id'] ?? '');
        $oferta = null;
        if (preg_match('/^promo-(\d+)-(\d+)$/', $ref, $m)) {
            $so->execute([(int)$m[1]]);
            $oferta = $so->fetch(PDO::FETCH_ASSOC) ?: null;
            $pid = (int)$m[2];
        } else {
            $pid = ctype_digit($ref) ? (int)$ref : 0;
        }
        $titulo = trim((string)($it['title'] ?? ($it['name'] ?? 'Producto')));
        if ($pid <= 0) throw new DcPedidoError('"' . $titulo . '" ya no está disponible. Quítalo del carrito para continuar.', 'product_not_found', $ref);
        $st->execute([$pid]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
        if (!$p) throw new DcPedidoError('"' . $titulo . '" ya no está disponible. Quítalo del carrito para continuar.', 'product_not_found', $ref);
        $vencido = in_array($p['estado_vencido'], [true, 't', '1', 1], true)
            || ($p['fecha_caducidad'] && $p['fecha_caducidad'] < date('Y-m-d'));
        if ($vencido) throw new DcPedidoError('"' . $p['nombre'] . '" no está disponible para la venta. Quítalo del carrito para continuar.', 'product_expired', $ref);

        $precio = (float)$p['precio_venta']; $entrega = 1; $nombre = $p['nombre'];
        if ($ref !== (string)$pid) {
            $c = $oferta ? dc_oferta_precio($oferta, $precio) : null;
            $ids = $oferta ? dc_oferta_productos($oferta['productos_json']) : [];
            $valida = $c && ($ids ? in_array($pid, $ids, true) : ($oferta['tipo'] === 'bogo' && strcasecmp($oferta['nombre'], $p['nombre']) === 0));
            if (!$valida) throw new DcPedidoError('La oferta de "' . $p['nombre'] . '" ya terminó. Quítala del carrito para continuar.', 'offer_expired', $ref);
            $precio = $c['precio']; $entrega = $c['entrega']; $nombre .= ' (' . $c['etiqueta'] . ')';
        }
        // El inventario se lleva en unidades enteras: medio kilo descuenta una.
        $descontar = (int)ceil($q * $entrega);
        $porProducto[$pid] = ($porProducto[$pid] ?? 0) + $descontar;
        if ((int)$p['stock'] < $porProducto[$pid]) {
            throw new DcPedidoError('No hay suficiente "' . $p['nombre'] . '": quedan ' . (int)$p['stock'] . '.', 'insufficient_stock', $ref);
        }
        $lineas[] = ['id_producto' => $pid, 'titulo' => $nombre, 'precio' => $precio, 'cantidad' => $q, 'descontar' => $descontar, 'imagen' => $p['imagen_producto'] ?: ($it['image'] ?? null)];
        $subtotal += round($precio * $q); $kilos += $q;
    }
    $c = dc_cupon($cupon);
    $descuento = $c ? round($subtotal * $c['porcentaje'] / 100) : 0;
    $desde = dc_envio_gratis_desde();
    $gratis = $delivery === 'punto' || $subtotal >= $desde || ($c && $c['envio_gratis']);
    $envio = $gratis ? 0.0 : (float)(getenv('SHIPPING_BASE') ?: 7000) + max(0, ceil($kilos) - 1) * (float)(getenv('SHIPPING_PER_ITEM') ?: 1000);
    return ['lineas' => $lineas, 'subtotal' => $subtotal, 'descuento' => $descuento, 'envio' => $envio,
        'total' => $subtotal - $descuento + $envio, 'envio_gratis_desde' => $desde, 'cupon' => $c];
}

// Guarda las líneas y descuenta el inventario. Llamar dentro de una transacción.
function dc_guardar_lineas(PDO $db, int $orderId, array $calc): void {
    $ins = $db->prepare('INSERT INTO order_items_pg (order_id, title, price, qty, image) VALUES (?,?,?,?,?)');
    $upd = $db->prepare('UPDATE producto SET stock = stock - ? WHERE id_producto = ? AND stock >= ?');
    foreach ($calc['lineas'] as $l) {
        $ins->execute([$orderId, $l['titulo'], $l['precio'], $l['cantidad'], $l['imagen']]);
        $upd->execute([$l['descontar'], $l['id_producto'], $l['descontar']]);
        if ($upd->rowCount() < 1) throw new RuntimeException('Sin stock suficiente para el producto ' . $l['id_producto']);
    }
    if ($calc['descuento'] > 0) $ins->execute([$orderId, 'Descuento ' . $calc['cupon']['codigo'], -$calc['descuento'], 1, null]);
}
