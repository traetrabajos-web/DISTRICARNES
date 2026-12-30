<?php
// Busca una dirección y devuelve su punto aproximado; el cliente lo ajusta en el mapa.
header('Content-Type: application/json; charset=utf-8');
define('BYPASS_SECURITY', true);
require_once __DIR__ . '/../core/conexion.php';
require_once __DIR__ . '/../core/rate_limit.php';
require_once __DIR__ . '/../core/tienda.php';

$in = json_decode(file_get_contents('php://input'), true) ?: [];
$campo = fn($k) => mb_substr(trim((string)($in[$k] ?? '')), 0, 150);
[$calle, $ciudad, $depto] = [$campo('street'), $campo('city'), $campo('dept')];
$cfg = dc_config($conexion);
$tienda = ['lat' => (float)$cfg['envio_lat'], 'lng' => (float)$cfg['envio_lng']];
$salida = function (?array $p, bool $exacto = false) use ($tienda) {
    echo json_encode(['ok' => (bool)$p, 'exacto' => $exacto, 'tienda' => $tienda] + ($p ?: []));
    exit;
};
if ($ciudad === '') $salida(null);
if (!dc_rate_limit_consume('geo:' . dc_client_ip(), 30, 600)['allowed'] || !function_exists('curl_init')) $salida(null);

function dc_pedir_json(string $url): ?array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 6,
        CURLOPT_USERAGENT => 'DistriCarnes/1.0 (districarneshermanosnavarro@gmail.com)', CURLOPT_HTTPHEADER => ['Accept-Language: es']]);
    $r = curl_exec($ch); curl_close($ch);
    $j = is_string($r) ? json_decode($r, true) : null;
    return is_array($j) ? $j : null;
}

$completa = implode(', ', array_filter([$calle, $ciudad, $depto, 'Colombia']));
if ($clave = getenv('GOOGLE_MAPS_API_KEY')) {
    $j = dc_pedir_json('https://maps.googleapis.com/maps/api/geocode/json?' . http_build_query(['address' => $completa, 'region' => 'co', 'language' => 'es', 'key' => $clave]));
    if (!empty($j['results'][0]['geometry']['location'])) {
        $g = $j['results'][0]['geometry'];
        $salida(['lat' => $g['location']['lat'], 'lng' => $g['location']['lng']], ($g['location_type'] ?? '') !== 'APPROXIMATE');
    }
}
foreach ([[$completa, true], [implode(', ', array_filter([$ciudad, $depto, 'Colombia'])), false]] as [$q, $exacto]) {
    $j = dc_pedir_json('https://nominatim.openstreetmap.org/search?' . http_build_query(['q' => $q, 'format' => 'json', 'limit' => 1, 'countrycodes' => 'co']));
    if (!empty($j[0]['lat'])) $salida(['lat' => (float)$j[0]['lat'], 'lng' => (float)$j[0]['lon']], $exacto);
}
$salida(null);
