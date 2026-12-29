<?php
// =============================================
// router.php - SOLO para el servidor local de PHP:
//   php -S localhost:8080 router.php
// El servidor integrado no lee .htaccess, así que aquí se bloquean las
// mismas rutas sensibles. En Apache/Render este archivo no se usa.
// =============================================
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

$ruta = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$ruta = str_replace('\\', '/', $ruta);

$bloqueadas = [
    '#(^|/)\.#',                                                  // .env, .git, ..
    '#^/+(config|db|tests|src|scripts|node_modules|vendor)(/|$)#i', // carpetas internas
    '#\.(env|json|md|sql|log|txt|pem|key|yml|yaml|ts|bat|lock)[\s./]*$#i',
    '#[:\x00]|[\s.]+$#',                                          // trucos de nombres en Windows
    '#^/+router\.php#i',
];
foreach ($bloqueadas as $patron) {
    if ($ruta !== '/robots.txt' && preg_match($patron, $ruta)) {
        http_response_code(403);
        echo 'Acceso denegado.';
        return true;
    }
}

$destino = __DIR__ . $ruta;
if (is_dir($destino)) {
    if ($ruta !== '/' && substr($ruta, -1) !== '/') {
        header('Location: ' . $ruta . '/'); // para que funcionen las rutas relativas
        return true;
    }
    if (is_file(rtrim($destino, '/') . '/index.php') || is_file(rtrim($destino, '/') . '/index.html')) {
        return false;
    }
} elseif (is_file($destino)) {
    return false; // PHP ejecuta los .php y entrega los estáticos
}

http_response_code(404);
echo 'No encontrado: ' . htmlspecialchars($ruta, ENT_QUOTES, 'UTF-8');
return true;
