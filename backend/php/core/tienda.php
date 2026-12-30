<?php
// Configuración de la tienda (panel > Configuración) y costo de envío por distancia.
// Se guarda en la base de datos porque Render borra los archivos en cada publicación.
require_once __DIR__ . '/../../../config/negocio.php';

function dc_config_inicial(): array {
    return [
        'envio_lat' => DC_LAT, 'envio_lng' => DC_LNG,
        'envio_base' => 7000,          // incluye los primeros km y el primer kilo
        'envio_km_incluidos' => 2,
        'envio_por_km' => 1000,        // cada km adicional
        'envio_por_kilo' => 1000,      // cada kilo adicional
        'envio_gratis_desde' => 200000, // 0 = cobrar siempre
        'envio_km_max' => 30,          // más lejos no se entrega
        'pedidos_pausados' => false,
        'pausa_mensaje' => '',
        'paypal_tasa' => 0,            // pesos por dólar; 0 = TRM oficial del día
        // Datos que salen en la factura. Vacío = se usa el valor de siempre
        'fact_razon' => '', 'fact_nit' => '', 'fact_regimen' => '', 'fact_direccion' => '', 'fact_telefono' => '', 'fact_correo' => '', 'fact_nota' => '',
        'fact_res_numero' => '', 'fact_res_fecha' => '', 'fact_res_vence' => '', 'fact_res_prefijo' => '', 'fact_res_desde' => '', 'fact_res_hasta' => '',
    ];
}

function dc_config_tabla(PDO $db): void {
    static $lista = false;
    if ($lista) return;
    $db->exec('CREATE TABLE IF NOT EXISTS configuracion_tienda (id INT PRIMARY KEY, datos JSONB NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
    try { $db->exec('ALTER TABLE configuracion_tienda ENABLE ROW LEVEL SECURITY'); } catch (Throwable $e) { /* sin permiso: no afecta */ }
    $lista = true;
}

function dc_config(PDO $db): array {
    $datos = [];
    try {
        $r = $db->query('SELECT datos FROM configuracion_tienda WHERE id = 1');
        $datos = json_decode((string)$r->fetchColumn(), true) ?: [];
    } catch (Throwable $e) { /* todavía no se ha guardado nada */ }
    return array_merge(dc_config_inicial(), array_intersect_key($datos, dc_config_inicial()));
}

function dc_config_guardar(PDO $db, array $datos): void {
    dc_config_tabla($db);
    $db->prepare('INSERT INTO configuracion_tienda (id, datos) VALUES (1, ?::jsonb)
        ON CONFLICT (id) DO UPDATE SET datos = EXCLUDED.datos, updated_at = CURRENT_TIMESTAMP')
       ->execute([json_encode($datos, JSON_UNESCAPED_UNICODE)]);
}

/** Punto válido {lat,lng} o null. */
function dc_punto($d): ?array {
    if (!is_array($d) || !is_numeric($d['lat'] ?? null) || !is_numeric($d['lng'] ?? null)) return null;
    $lat = (float)$d['lat']; $lng = (float)$d['lng'];
    if (abs($lat) > 90 || abs($lng) > 180 || ($lat == 0.0 && $lng == 0.0)) return null;
    return ['lat' => $lat, 'lng' => $lng];
}

/** Km aproximados por calle: línea recta más un 30 %. */
function dc_distancia_km(array $a, array $b): float {
    $r = fn($g) => deg2rad((float)$g);
    $h = sin($r($b['lat'] - $a['lat']) / 2) ** 2
       + cos($r($a['lat'])) * cos($r($b['lat'])) * sin($r($b['lng'] - $a['lng']) / 2) ** 2;
    return round(2 * 6371 * asin(min(1, sqrt($h))) * 1.3, 1);
}

function dc_costo_envio(array $cfg, float $km, float $kilos): float {
    $costo = $cfg['envio_base']
        + max(0, $km - $cfg['envio_km_incluidos']) * $cfg['envio_por_km']
        + max(0, ceil($kilos) - 1) * $cfg['envio_por_kilo'];
    return (float)(ceil($costo / 100) * 100); // a la centena
}
