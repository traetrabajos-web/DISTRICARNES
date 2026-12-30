<?php
// Configuración de PayPal. Las credenciales SOLO se leen del entorno (Render o el archivo .env
// de tu computador): nunca se escriben aquí, porque este archivo se sube a GitHub.
//   PAYPAL_CLIENT_ID, PAYPAL_SECRET
//   PAYPAL_ENV         sandbox (pruebas) | live (cobros reales)
//   PAYPAL_WEBHOOK_ID  opcional, lo da PayPal al registrar el webhook
require_once __DIR__ . '/../../../config/env.php';

function dc_paypal_cfg(): array {
    $live = strtolower(trim((string)getenv('PAYPAL_ENV'))) === 'live';
    $base = $live ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
    // Solo para pruebas automáticas: un PayPal simulado en este mismo equipo
    $local = (string)getenv('PAYPAL_API_LOCAL');
    if (!$live && preg_match('#^http://127\.0\.0\.1:\d+$#', $local)) $base = $local;
    return [
        'id' => trim((string)getenv('PAYPAL_CLIENT_ID')), 'secreto' => trim((string)getenv('PAYPAL_SECRET')),
        'webhook' => trim((string)getenv('PAYPAL_WEBHOOK_ID')), 'live' => $live, 'base' => $base,
        // PayPal no cobra en pesos colombianos
        'moneda' => 'USD',
    ];
}

function dc_paypal_activo(): bool {
    $c = dc_paypal_cfg();
    return $c['id'] !== '' && $c['secreto'] !== '';
}

class DcPaypalError extends Exception {
    public $http; public $motivo;
    public function __construct(string $msg, int $http = 0, string $motivo = '') { parent::__construct($msg); $this->http = $http; $this->motivo = $motivo; }
}

/** Petición HTTP. Devuelve [código, cuerpo]; código 0 = no hubo respuesta. */
function dc_http(string $metodo, string $url, array $cabeceras = [], ?string $cuerpo = null, ?string $usuario = null, int $espera = 25): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $cabeceras,
        CURLOPT_CONNECTTIMEOUT => min(8, $espera), CURLOPT_TIMEOUT => $espera,
    ]);
    if ($cuerpo !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $cuerpo);
    if ($usuario !== null) curl_setopt($ch, CURLOPT_USERPWD, $usuario);
    // Windows/Laragon suele venir sin lista de certificados: se usa la del sistema
    if (PHP_OS_FAMILY === 'Windows' && !ini_get('curl.cainfo') && defined('CURLSSLOPT_NATIVE_CA')) curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
    $r = curl_exec($ch);
    $codigo = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($r === false) { error_log('dc_http ' . parse_url($url, PHP_URL_HOST) . ': ' . curl_error($ch)); $codigo = 0; }
    curl_close($ch);
    return [$codigo, (string)$r];
}

function dc_paypal_token(): string {
    static $token = null;
    if ($token !== null) return $token;
    $c = dc_paypal_cfg();
    if (!dc_paypal_activo()) throw new DcPaypalError('Faltan las credenciales de PayPal.', 0, 'SIN_CREDENCIALES');
    [$h, $r] = dc_http('POST', $c['base'] . '/v1/oauth2/token', ['Accept: application/json'], 'grant_type=client_credentials', $c['id'] . ':' . $c['secreto']);
    $t = json_decode($r, true)['access_token'] ?? '';
    if ($t === '') throw new DcPaypalError($h === 401 ? 'PayPal rechazó las credenciales.' : 'No hubo respuesta de PayPal.', $h, $h === 401 ? 'CREDENCIALES' : 'SIN_RESPUESTA');
    return $token = $t;
}

/** Llama a la API de PayPal. $idPeticion evita que un reintento cobre dos veces. */
function dc_paypal(string $metodo, string $ruta, ?array $cuerpo = null, string $idPeticion = ''): array {
    $cab = ['Content-Type: application/json', 'Authorization: Bearer ' . dc_paypal_token(), 'Prefer: return=representation'];
    if ($idPeticion !== '') $cab[] = 'PayPal-Request-Id: ' . $idPeticion;
    [$h, $r] = dc_http($metodo, dc_paypal_cfg()['base'] . $ruta, $cab, $metodo === 'POST' ? ($cuerpo === null ? '{}' : json_encode($cuerpo, JSON_UNESCAPED_UNICODE)) : null);
    $j = json_decode($r, true);
    if ($h >= 200 && $h < 300 && is_array($j)) return $j;
    $motivo = (string)($j['details'][0]['issue'] ?? ($j['name'] ?? 'SIN_RESPUESTA'));
    error_log("PayPal $metodo $ruta: HTTP $h $motivo " . ($j['debug_id'] ?? ''));
    throw new DcPaypalError('PayPal no aceptó la operación.', $h, $motivo);
}
