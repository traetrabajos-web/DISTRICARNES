<?php
header('Content-Type: application/json; charset=utf-8');
@ini_set('display_errors', '0');

require_once __DIR__ . '/../php/core/conexion.php';
require_once __DIR__ . '/../php/core/producto_caducidad.php';
require_once __DIR__ . '/../php/core/pedido.php';
require_once __DIR__ . '/../php/core/rate_limit.php';
require_once __DIR__ . '/../../config/negocio.php';

// Datos de la tienda para las respuestas rápidas y para el asistente
function chat_datos(PDO $db): array {
  $c = dc_config($db);
  $ofertas = [];
  try {
    foreach (dc_ofertas_vigentes($db) as $o) {
      $p = $o['producto'];
      $foto = trim((string)($p['imagen'] ?: $p['imagen_producto']));
      $ofertas[] = [
        'nombre' => $p['nombre'], 'precio' => $o['precio'], 'antes' => (float)$p['precio_venta'] * $o['entrega'],
        'nota' => $o['entrega'] > 1 ? 'y llevas 2 kg' : 'el kilo', 'imagen' => $foto === '' || preg_match('#^(https?:/)?/#', $foto) ? $foto : '',
        'url' => 'promociones.php',
      ];
    }
    usort($ofertas, fn($a, $b) => $b['antes'] / max(1, $b['precio']) <=> $a['antes'] / max(1, $a['precio']));
  } catch (Throwable $e) { error_log('chat.php ofertas: ' . $e->getMessage()); }
  return [
    'horario' => DC_HORARIO, 'direccion' => DC_DIRECCION, 'lat' => (float)$c['envio_lat'], 'lng' => (float)$c['envio_lng'], 'ofertas' => $ofertas,
    'envio' => ['base' => (float)$c['envio_base'], 'km' => (float)$c['envio_km_incluidos'], 'por_km' => (float)$c['envio_por_km'], 'por_kilo' => (float)$c['envio_por_kilo'], 'gratis' => (float)$c['envio_gratis_desde'], 'max' => (float)$c['envio_km_max']],
  ];
}
if (isset($_GET['datos'])) { echo json_encode(['ok' => true] + chat_datos($conexion), JSON_UNESCAPED_UNICODE); exit; }

// Asegurar columna de vencidos y refrescar estado antes de buscar productos
producto_caducidad_aplicar($conexion);

$apiKey = getenv('OPENAI_API_KEY') ?: '';
if ($apiKey === '') {
  $keyFile = __DIR__ . '/../php/openai.key';
  if (is_readable($keyFile)) {
    $apiKey = trim((string)file_get_contents($keyFile));
  }
}
if ($apiKey === '') {
  echo json_encode(['error' => 'Asistente no configurado']); // el chat responde con el catálogo
  exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$userMessage = trim((string)($data['message'] ?? ''));
if ($userMessage === '' || mb_strlen($userMessage) > 300) {
  echo json_encode(['error' => 'Mensaje vacío o muy largo']);
  exit;
}
// Cada respuesta cuesta dinero en OpenAI: tope por visitante
if (!dc_rate_limit_consume('chat:' . dc_client_ip(), 20, 600)['allowed']) {
  echo json_encode(['error' => 'Demasiados mensajes seguidos']);
  exit;
}

// Extraer palabras clave (con tolerancia si mbstring o PCRE unicode no están disponibles)
$text = function_exists('mb_strtolower') ? mb_strtolower($userMessage, 'UTF-8') : strtolower($userMessage);
$pattern = '/[^\p{L}\p{N}]+/u';
if (@preg_match($pattern, 'a') === false) {
  $pattern = '/[^A-Za-z0-9áéíóúüñÁÉÍÓÚÜÑ]+/'; // fallback sin propiedades unicode
}
$tokens = preg_split($pattern, $text, -1, PREG_SPLIT_NO_EMPTY);
$stop = ['de','la','el','los','las','y','o','a','al','del','con','en','por','para','un','una','unos','unas','que','cual','cuál','cuales','cuáles','precio','precios','cuesta','vale','valen','costo','costos','oferta','ofertas','descuento','descuentos','hay','tienen','disponible','disponibles','stock','pesos'];
$words = array_values(array_filter($tokens, function($w) use ($stop){
  $len = function_exists('mb_strlen') ? mb_strlen($w, 'UTF-8') : strlen($w);
  return $len >= 3 && !in_array($w, $stop, true);
}));
$words = array_slice($words, 0, 4);

// Buscar coincidencias en producto
$facts = '';
if (!empty($words)) {
  $conds = [];
  $params = [];
  foreach ($words as $w) {
    $conds[] = 'LOWER(nombre) LIKE ?';
    $params[] = '%' . $w . '%';
  }
  $sql = 'SELECT id_producto, nombre, precio_venta, stock FROM producto WHERE estado IS NOT FALSE AND (estado_vencido IS NULL OR estado_vencido = FALSE) AND ' . implode(' AND ', $conds) . ' ORDER BY precio_venta ASC LIMIT 6';
  try {
    $stmt = $conexion->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($rows) {
      $lines = [];
      foreach ($rows as $r) {
        $nombre = trim((string)($r['nombre'] ?? ''));
        $precio = isset($r['precio_venta']) ? number_format((float)$r['precio_venta'], 0, ',', '.') : 'N/D';
        $stock = isset($r['stock']) ? (int)$r['stock'] : null;
        $stockTxt = ($stock !== null) ? ($stock > 0 ? ('En stock: ' . $stock) : 'Sin stock') : 'Stock N/D';
        $lines[] = '- ' . $nombre . ': $ ' . $precio . '. ' . $stockTxt . '.';
      }
      $facts = "Productos coincidentes en base de datos:\n" . implode("\n", $lines);
    }
  } catch (Throwable $e) {
    error_log('Chat DB search error: ' . $e->getMessage());
  }
}

$system = "Eres el asistente virtual de Districarnes Hermanos Navarro. Responde de forma breve, precisa y amable. ";
$system .= "Si el usuario pregunta por precios o disponibilidad y te doy un 'contexto de productos', usa EXCLUSIVAMENTE esos datos para responder (no inventes precios). ";
$system .= "Si no hay datos en el contexto que coincidan, dilo y sugiere visitar el catálogo.";

$d = chat_datos($conexion);
$system .= " Datos de la tienda: horario {$d['horario']}; dirección {$d['direccion']}; WhatsApp 301 521 0177. Envío desde $" . number_format($d['envio']['base'], 0, ',', '.') . ', según distancia y kilos' . ($d['envio']['gratis'] > 0 ? ', gratis desde $' . number_format($d['envio']['gratis'], 0, ',', '.') : '') . '. Ofertas de hoy: ' . ($d['ofertas'] ? implode('; ', array_map(fn($o) => $o['nombre'] . ' a $' . number_format($o['precio'], 0, ',', '.') . ' ' . $o['nota'], array_slice($d['ofertas'], 0, 8))) : 'ninguna') . '. Solo hablas de la carnicería y no inventas datos.';

$messages = [
  ['role' => 'system', 'content' => $system],
];
if ($facts !== '') {
  $messages[] = ['role' => 'system', 'content' => "Contexto de productos (fuente BD):\n" . $facts];
}
$messages[] = ['role' => 'user', 'content' => $userMessage];

$payload = [
  'model' => 'gpt-4o-mini',
  'temperature' => 0.3,
  'messages' => $messages,
  'max_tokens' => 400
];

$ch = curl_init('https://api.openai.com/v1/chat/completions');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
  'Content-Type: application/json',
  'Authorization: Bearer ' . $apiKey
]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
$timeout = 25;
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
// Permitir desarrollo local si el CA bundle no está disponible
$skipVerify = getenv('OPENAI_SKIP_SSL_VERIFY') === '1';
if (!$skipVerify) {
  $host = $_SERVER['HTTP_HOST'] ?? '';
  if (stripos($host, 'localhost') !== false || stripos($host, '127.0.0.1') !== false) {
    $skipVerify = true;
  }
}
if ($skipVerify) {
  curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
  curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
}
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err = curl_error($ch);
curl_close($ch);

if ($response === false || $httpCode >= 400) {
  error_log('OpenAI error: ' . ($err ?: $response ?: 'unknown'));
  echo json_encode(['error' => 'El asistente no está disponible']); // el chat responde con el catálogo
  exit;
}

$json = json_decode($response, true);
$reply = $json['choices'][0]['message']['content'] ?? null;
if (!$reply) { $reply = 'Lo siento, no pude generar una respuesta en este momento.'; }

echo json_encode([
  'reply' => $reply,
  'facts' => ($facts !== '' ? $facts : null)
]);
