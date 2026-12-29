<?php
// Diagnóstico local (solo consola): php scripts/verificar_entorno.php
// No imprime contraseñas ni claves, y solo hace una consulta de lectura.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/database.php';

$fallo = false;
$linea = function (string $estado, string $texto) { echo str_pad("[$estado]", 9) . $texto . PHP_EOL; };

$linea(PHP_VERSION_ID >= 80000 ? 'OK' : 'ERROR', 'PHP ' . PHP_VERSION . ' (se requiere 8.0 o superior)');
if (PHP_VERSION_ID < 80000) $fallo = true;

foreach (['pdo_pgsql' => true, 'curl' => false, 'mbstring' => false, 'openssl' => false] as $ext => $obligatoria) {
    $ok = extension_loaded($ext);
    $linea($ok ? 'OK' : ($obligatoria ? 'ERROR' : 'AVISO'), "Extension $ext" . ($ok ? '' : ' desactivada en php.ini'));
    if (!$ok && $obligatoria) $fallo = true;
}

$raiz = dirname(__DIR__);
$archivos = array_filter(['.env', 'DISTRICARNES.env'], fn($f) => is_file("$raiz/$f"));
$linea($archivos ? 'OK' : 'ERROR', 'Archivo de variables: ' . ($archivos ? implode(', ', $archivos) : 'no existe .env ni DISTRICARNES.env'));

$db = dc_db_config();
$linea('INFO', 'Conexion elegida: ' . $db['nombre']);
$claves = $db['nombre'] === 'local'
    ? ['host' => 'DB_LOCAL_HOST', 'database' => 'DB_LOCAL_NAME', 'username' => 'DB_LOCAL_USER', 'password' => 'DB_LOCAL_PASSWORD']
    : ['host' => 'HOST', 'database' => 'DB_NAME', 'username' => 'DB_USER', 'password' => 'DB_PASSWORD'];
foreach ($claves as $campo => $v) {
    $ok = $db[$campo] !== '';
    $linea($ok ? 'OK' : 'ERROR', $v . ($ok ? ' definida' : ' FALTA'));
    if (!$ok) $fallo = true;
}
$opcionales = [
    'BREVO_API_KEY' => 'correos', 'GOOGLE_CLIENT_ID' => 'login con Google', 'GOOGLE_MAPS_API_KEY' => 'mapas',
    'OPENAI_API_KEY' => 'chatbot', 'TWILIO_AUTH_TOKEN' => 'WhatsApp',
    'PAYPAL_CLIENT_ID' => 'pagos PayPal', 'PAYPAL_SECRET' => 'pagos PayPal',
    'PAYU_MERCHANT_ID' => 'pagos PayU', 'PAYU_ACCOUNT_ID' => 'pagos PayU', 'PAYU_API_KEY' => 'pagos PayU',
];
foreach ($opcionales as $v => $uso) {
    $ok = (string)getenv($v) !== '';
    $linea($ok ? 'OK' : 'AVISO', $v . ($ok ? ' definida' : " falta ($uso no funcionara)"));
}

if (!$fallo) {
    try {
        $pdo = new PDO(dc_db_dsn($db), $db['username'], $db['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $n = $pdo->query('SELECT COUNT(*) FROM producto')->fetchColumn();
        $linea('OK', "Conexion a la base de datos: $n productos");
    } catch (Throwable $e) {
        $linea('ERROR', 'Base de datos: ' . $e->getMessage());
        echo $db['nombre'] === 'local'
            ? '  -> Ejecuta crear-base-local.bat' . PHP_EOL
            : '  -> Si el proyecto de Supabase esta pausado, reactivalo en su panel' . PHP_EOL;
        $fallo = true;
    }
}
exit($fallo ? 1 : 0);
