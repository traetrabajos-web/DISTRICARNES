<?php
// Crea la base de datos LOCAL a partir de los SQL de db/db. Solo consola:
//   php scripts/crear_base_local.php
// Nunca toca producción y no borra nada: si la base local ya tiene productos, no importa.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/database.php';

function salir(string $msg): void { echo PHP_EOL . '[ERROR] ' . $msg . PHP_EOL; exit(1); }

$raiz = dirname(__DIR__);
$c = dc_db_config('local');
if (!in_array(strtolower($c['host']), ['127.0.0.1', 'localhost', '::1'], true)) {
    salir('DB_LOCAL_HOST debe ser este computador (127.0.0.1 o localhost).');
}
if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $c['database'])) {
    salir('DB_LOCAL_NAME solo puede tener letras, numeros y guion bajo.');
}
if (!extension_loaded('pdo_pgsql')) {
    salir('La extension pdo_pgsql de PHP no esta activa.');
}

$s = @fsockopen($c['host'], (int)$c['port'], $en, $es, 3);
if (!$s) {
    salir("PostgreSQL no responde en {$c['host']}:{$c['port']}." . PHP_EOL
        . '  1. Instalalo desde https://www.postgresql.org/download/windows/' . PHP_EOL
        . '     (puerto 5432; anota la contrasena que elijas para "postgres")' . PHP_EOL
        . '  2. Si ya esta instalado, inicia su servicio en services.msc' . PHP_EOL
        . '  3. Ejecuta de nuevo crear-base-local.bat');
}
fclose($s);

$opc = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
$admin = null;
for ($i = 0; $i < 4 && !$admin; $i++) {
    if ($i > 0 || $c['password'] === '') {
        echo "Contrasena del usuario \"{$c['username']}\" de PostgreSQL local: ";
        $leida = fgets(STDIN);
        if ($leida === false) break;
        $c['password'] = rtrim($leida, "\r\n");
    }
    try {
        $admin = new PDO(dc_db_dsn(['database' => 'postgres'] + $c), $c['username'], $c['password'], $opc);
    } catch (PDOException $e) {
        echo 'No se pudo entrar: ' . trim($e->getMessage()) . PHP_EOL;
    }
}
if (!$admin) salir('No fue posible iniciar sesion en PostgreSQL.');

$q = $admin->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
$q->execute([$c['database']]);
if (!$q->fetchColumn()) {
    $admin->exec("CREATE DATABASE \"{$c['database']}\" ENCODING 'UTF8' TEMPLATE template0");
    echo "Base \"{$c['database']}\" creada." . PHP_EOL;
}
$admin = null;

try {
    $db = new PDO(dc_db_dsn($c), $c['username'], $c['password'], $opc);
    $db->exec("SET NAMES 'UTF8'");
    $hay = $db->query("SELECT to_regclass('public.producto') IS NOT NULL")->fetchColumn()
        && (int)$db->query('SELECT COUNT(*) FROM producto')->fetchColumn() > 0;
    if ($hay) {
        echo 'La base local ya tiene datos: no se importa nada.' . PHP_EOL;
    } else {
        $archivos = array_merge(
            [$raiz . '/db/db/districarnes_navarro.sql'],
            glob($raiz . '/db/db/rese*.sql') ?: [],
            [$raiz . '/db/db/facturas_sql.txt']
        );
        $db->beginTransaction(); // todo o nada
        foreach ($archivos as $a) {
            $sql = @file_get_contents($a);
            if ($sql === false) throw new RuntimeException('No se pudo leer ' . basename($a));
            $db->exec(preg_replace('/^\xEF\xBB\xBF/', '', $sql));
            echo 'Importado: ' . basename($a) . PHP_EOL;
        }
        // Ajustes solo para la copia local
        $db->exec('ALTER TABLE usuario ADD COLUMN IF NOT EXISTS email_verified BOOLEAN NOT NULL DEFAULT FALSE');
        $db->exec('UPDATE usuario SET email_verified = TRUE'); // si no, el login pide confirmar el correo
        // Las fechas del SQL son de 2025 y la tienda oculta lo vencido
        $db->exec("UPDATE producto SET fecha_caducidad = CURRENT_DATE + 365 WHERE fecha_caducidad < CURRENT_DATE");
        $db->exec("UPDATE lotes SET fecha_caducidad = CURRENT_DATE + 365 WHERE fecha_caducidad < CURRENT_DATE");
        $db->commit();
    }
    foreach (['producto' => 'productos', 'usuario' => 'usuarios', 'orders_pg' => 'pedidos'] as $t => $n) {
        echo '  ' . $db->query("SELECT COUNT(*) FROM $t")->fetchColumn() . " $n" . PHP_EOL;
    }
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    salir('Importacion cancelada, no quedo nada a medias: ' . $e->getMessage());
}

// Guardar la conexión en .env conservando las demás líneas
$valores = [
    'DB_CONNECTION' => 'local', 'DB_LOCAL_HOST' => $c['host'], 'DB_LOCAL_PORT' => $c['port'],
    'DB_LOCAL_NAME' => $c['database'], 'DB_LOCAL_USER' => $c['username'], 'DB_LOCAL_PASSWORD' => $c['password'],
];
$env = $raiz . '/.env';
$lineas = is_file($env) ? file($env, FILE_IGNORE_NEW_LINES) : ['# Conexion de este computador: DB_CONNECTION=local o produccion'];
$lineas = array_filter($lineas, fn($l) => !preg_match('/^\s*(' . implode('|', array_keys($valores)) . ')\s*=/', $l));
foreach ($valores as $k => $v) {
    $lineas[] = $k . '="' . str_replace(['\\', '"'], ['\\\\', '\\"'], $v) . '"';
}
if (file_put_contents($env, implode(PHP_EOL, $lineas) . PHP_EOL) === false) salir('No se pudo escribir .env');
echo PHP_EOL . '[OK] Base local lista y guardada en .env. Ahora ejecuta iniciar-local.bat' . PHP_EOL;
