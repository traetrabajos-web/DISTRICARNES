<?php
// =============================================
// config/env.php
// Carga las variables de entorno en LOCAL desde un archivo.
//
// En Render las variables las inyecta el panel del servicio; en el
// computador no existen, por eso se leen de (en este orden):
//   1) .env               (conexion local, ver .env.example)
//   2) DISTRICARNES.env   (el archivo descargado de Render)
// Una variable que ya exista en el sistema NUNCA se sobrescribe, así que
// en producción este archivo no cambia nada.
// =============================================
if (!function_exists('dc_cargar_env')) {
    function dc_cargar_env(string $archivo): int
    {
        if (!is_file($archivo) || !is_readable($archivo)) {
            return 0;
        }
        $lineas = file($archivo, FILE_IGNORE_NEW_LINES);
        if ($lineas === false) {
            return 0;
        }
        $cargadas = 0;
        foreach ($lineas as $i => $linea) {
            if ($i === 0) {
                $linea = preg_replace('/^\xEF\xBB\xBF/', '', $linea); // BOM de Windows
            }
            $linea = trim($linea);
            if ($linea === '' || $linea[0] === '#') {
                continue;
            }
            if (!preg_match('/^(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/', $linea, $m)) {
                continue;
            }
            $clave = $m[1];
            $valor = $m[2];
            // Quitar comillas envolventes: "valor" o 'valor'
            if (preg_match('/^"(.*)"$/s', $valor, $q)) {
                $valor = preg_replace('/\\\\(["\\\\])/', '$1', $q[1]);
            } elseif (preg_match("/^'(.*)'$/s", $valor, $q)) {
                $valor = $q[1];
            }
            if (getenv($clave) !== false) {
                continue; // lo definido en el sistema/servidor manda
            }
            putenv($clave . '=' . $valor);
            $_ENV[$clave] = $valor;
            $cargadas++;
        }
        return $cargadas;
    }

    dc_cargar_env(dirname(__DIR__) . '/.env');
    dc_cargar_env(dirname(__DIR__) . '/DISTRICARNES.env');
}
