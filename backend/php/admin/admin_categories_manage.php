<?php
// Crear, renombrar y eliminar categorías.
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../core/admin_auth.php';
require_once __DIR__ . '/../core/conexion.php';
require_once __DIR__ . '/../core/cache_respuesta.php';

function salir(bool $ok, string $msg): void { echo json_encode(['ok' => $ok, 'success' => $ok, 'message' => $msg]); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') salir(false, 'Método no permitido');

$accion = $_POST['action'] ?? '';
$id = (int)($_POST['id'] ?? 0);
$nombre = trim((string)($_POST['nombre'] ?? ''));

try {
    if ($accion === 'create' || $accion === 'update') {
        if ($nombre === '') salir(false, 'Escribe el nombre de la categoría');
        if (mb_strlen($nombre) > 50) salir(false, 'El nombre es muy largo (máximo 50 letras)');
        $st = $conexion->prepare('SELECT 1 FROM categorias WHERE LOWER(TRIM(nombre_categoria)) = LOWER(?) AND id_categoria <> ?');
        $st->execute([$nombre, $id]);
        if ($st->fetch()) salir(false, 'Ya existe una categoría con ese nombre');
        if ($accion === 'create') {
            $conexion->prepare('INSERT INTO categorias (nombre_categoria) VALUES (?)')->execute([$nombre]);
        } else {
            $st = $conexion->prepare('UPDATE categorias SET nombre_categoria = ? WHERE id_categoria = ?');
            $st->execute([$nombre, $id]);
            if ($st->rowCount() < 1) salir(false, 'La categoría ya no existe');
        }
        cache_respuesta_invalidar();
        salir(true, $accion === 'create' ? 'Categoría creada' : 'Categoría actualizada');
    }
    if ($accion === 'delete') {
        $st = $conexion->prepare('SELECT COUNT(*) FROM producto WHERE id_categoria = ?');
        $st->execute([$id]);
        $n = (int)$st->fetchColumn();
        if ($n > 0) salir(false, "Tiene $n producto" . ($n === 1 ? '' : 's') . '. Pásalos a otra categoría antes de eliminarla.');
        $st = $conexion->prepare('DELETE FROM categorias WHERE id_categoria = ?');
        $st->execute([$id]);
        cache_respuesta_invalidar();
        salir($st->rowCount() > 0, $st->rowCount() > 0 ? 'Categoría eliminada' : 'La categoría ya no existe');
    }
    salir(false, 'Acción no válida');
} catch (Throwable $e) {
    error_log('admin_categories_manage.php: ' . $e->getMessage());
    salir(false, 'No se pudo guardar el cambio');
}
