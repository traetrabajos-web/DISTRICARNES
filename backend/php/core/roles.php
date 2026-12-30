<?php
// Roles: 'admin', 'empleado' y 'cliente'. Antes los clientes se guardaban como 'trabajo'.
// Mientras la base no se haya actualizado (db/db/rol_cliente.sql) sigue aceptando solo 'trabajo',
// así que se pregunta antes de guardar para que los registros nunca fallen.
function dc_rol_cliente(PDO $db): string {
    static $rol = null;
    if ($rol !== null) return $rol;
    try {
        $def = implode(' ', $db->query("SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE contype = 'c' AND conrelid = 'usuario'::regclass")->fetchAll(PDO::FETCH_COLUMN));
        return $rol = strpos($def, "'trabajo'") !== false && strpos($def, "'cliente'") === false ? 'trabajo' : 'cliente';
    } catch (Throwable $e) { return $rol = 'cliente'; }
}
