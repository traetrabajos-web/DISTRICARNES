<?php
// =============================================
// config/database.php
// Las dos conexiones a PostgreSQL del proyecto. DB_CONNECTION elige cuál usar:
//   local       -> PostgreSQL de este computador (DB_LOCAL_*, archivo .env)
//   produccion  -> Supabase (HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD)
// Si no está definida se usa produccion, así Render funciona sin cambios.
// No hay salto automático de una a otra: evita escribir pedidos o usuarios
// en la base equivocada sin darse cuenta.
// =============================================
require_once __DIR__ . '/env.php';

if (!function_exists('dc_db_config')) {
    function dc_db_env(string $clave, string $defecto = ''): string
    {
        $v = getenv($clave);
        return ($v === false || $v === '') ? $defecto : $v;
    }

    function dc_db_conexion_activa(): string
    {
        $v = strtolower(trim(dc_db_env('DB_CONNECTION', 'produccion')));
        return $v === 'local' ? 'local' : 'produccion';
    }

    function dc_db_config(?string $nombre = null): array
    {
        $nombre = $nombre ?? dc_db_conexion_activa();
        if ($nombre === 'local') {
            return [
                'nombre'   => 'local',
                'host'     => dc_db_env('DB_LOCAL_HOST', '127.0.0.1'),
                'port'     => dc_db_env('DB_LOCAL_PORT', '5432'),
                'database' => dc_db_env('DB_LOCAL_NAME', 'districarnes'),
                'username' => dc_db_env('DB_LOCAL_USER', 'postgres'),
                'password' => dc_db_env('DB_LOCAL_PASSWORD'),
                'sslmode'  => 'prefer', // PostgreSQL local normalmente no tiene SSL
            ];
        }
        return [
            'nombre'   => 'produccion',
            'host'     => dc_db_env('HOST'),
            'port'     => dc_db_env('DB_PORT', '5432'),
            'database' => dc_db_env('DB_NAME'),
            'username' => dc_db_env('DB_USER'),
            'password' => dc_db_env('DB_PASSWORD'),
            'sslmode'  => 'require',
        ];
    }

    function dc_db_dsn(array $c): string
    {
        return "pgsql:host={$c['host']};port={$c['port']};dbname={$c['database']};sslmode={$c['sslmode']};connect_timeout=10";
    }
}
