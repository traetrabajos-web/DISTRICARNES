<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/admin_auth.php';
require_once __DIR__ . '/../core/conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  echo json_encode(['success' => false, 'message' => 'Método no permitido']);
  exit;
}

$action = $_POST['action'] ?? '';

function getColumns(PDO $db, string $table): array {
  $cols = [];
  $stmt = $db->prepare("SELECT column_name FROM information_schema.columns WHERE table_name = ?");
  $stmt->execute([$table]);
  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) { $cols[] = $row['column_name']; }
  $stmt->closeCursor();
  return $cols;
}

function findIdColumn(array $cols): ?string {
  foreach (['id_usuario', 'id', 'usuario_id'] as $c) {
    if (in_array($c, $cols, true)) return $c;
  }
  return null;
}

function generatePassword($length = 10): string {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $password = '';
    for ($i = 0; $i < $length; $i++) {
        $password .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $password;
}

$table = 'usuario';
$columns = getColumns($conexion, $table);
$idCol = findIdColumn($columns);
if (!$idCol) {
  echo json_encode(['success' => false, 'message' => 'No se encontró columna ID en usuario']);
  exit;
}

$yo = (int)($_SESSION['user_id'] ?? 0);
$responder = function (bool $ok, string $msg) { echo json_encode(['success' => $ok, 'message' => $msg]); exit; };
// ¿Quedaría la tienda sin ningún administrador?
$esUltimoAdmin = function (int $id) use ($conexion): bool {
  $st = $conexion->prepare("SELECT (SELECT rol FROM usuario WHERE id_usuario = ?) = 'admin' AND (SELECT COUNT(*) FROM usuario WHERE rol = 'admin') = 1");
  $st->execute([$id]);
  return (bool)$st->fetchColumn();
};

if ($action === 'set_role') {
  $id = (int)($_POST['user_id'] ?? 0);
  require_once __DIR__ . '/../core/roles.php';
  $rol = ['user' => dc_rol_cliente($conexion), 'staff' => 'admin', 'empleado' => 'empleado'][$_POST['user_type'] ?? ''] ?? null;
  if ($id <= 0 || !$rol) $responder(false, 'Datos incompletos');
  if ($id === $yo && $rol !== 'admin') $responder(false, 'No puedes quitarte a ti mismo el acceso de administrador.');
  if ($rol !== 'admin' && $esUltimoAdmin($id)) $responder(false, 'Es el único administrador. Nombra otro antes de cambiarlo.');
  $st = $conexion->prepare('UPDATE usuario SET rol = ? WHERE id_usuario = ?');
  $st->execute([$rol, $id]);
  $responder($st->rowCount() > 0, $st->rowCount() > 0 ? 'Rol actualizado' : 'Usuario no encontrado');
}

if ($action === 'delete') {
  $id = (int)($_POST['user_id'] ?? 0);
  if ($id <= 0) $responder(false, 'ID faltante');
  if ($id === $yo) $responder(false, 'No puedes eliminar tu propia cuenta.');
  if ($esUltimoAdmin($id)) $responder(false, 'Es el único administrador y no se puede eliminar.');
  try {
    $conexion->beginTransaction();
    foreach (['password_resets' => 'user_id', 'notificacion' => 'id_usuario'] as $t => $c) {
      $conexion->prepare("DELETE FROM $t WHERE $c = ?")->execute([$id]);
    }
    $st = $conexion->prepare('DELETE FROM usuario WHERE id_usuario = ?');
    $st->execute([$id]);
    $conexion->commit();
    $responder($st->rowCount() > 0, $st->rowCount() > 0 ? 'Usuario eliminado' : 'Usuario no encontrado');
  } catch (PDOException $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    error_log('admin_users_manage.php (eliminar): ' . $e->getMessage());
    $responder(false, 'Este usuario tiene ventas registradas y no se puede eliminar.');
  }
}

if ($action === 'create' || $action === 'update') {
  $first = $_POST['first_name'] ?? '';
  $last = $_POST['last_name'] ?? '';
  $name = trim($first . ' ' . $last);
  $email = $_POST['email'] ?? '';
  $cedula = $_POST['cedula'] ?? '';
  $phone = $_POST['phone'] ?? '';
  $address = $_POST['address'] ?? '';
  $userType = $_POST['user_type'] ?? 'user';
  $password = $_POST['password'] ?? '';
  $generatedPassword = '';

  $email = trim($email);
  $revisarId = (int)($_POST['user_id'] ?? 0);
  if ($name === '') $responder(false, 'Escribe el nombre.');
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $responder(false, 'El correo no es válido.');
  if ($password !== '' && strlen($password) < 8) $responder(false, 'La contraseña debe tener al menos 8 caracteres.');
  foreach (['correo_electronico' => [$email, 'Ya existe un usuario con ese correo.'], 'cedula' => [trim($cedula), 'Ya existe un usuario con esa cédula.']] as $c => [$v, $msg]) {
    if ($v === '') continue;
    $st = $conexion->prepare("SELECT 1 FROM usuario WHERE LOWER($c) = LOWER(?) AND id_usuario <> ?");
    $st->execute([$v, $action === 'update' ? $revisarId : 0]);
    if ($st->fetch()) $responder(false, $msg);
  }
  if ($action === 'update' && $userType !== 'staff') {
    if ($revisarId === $yo) $responder(false, 'No puedes quitarte a ti mismo el acceso de administrador.');
    if ($esUltimoAdmin($revisarId)) $responder(false, 'Es el único administrador. Nombra otro antes de cambiarlo.');
  }

  // Auto-generar contraseña si no se proporciona (solo en creación)
  if ($action === 'create' && $password === '') {
      $generatedPassword = generatePassword();
      $password = $generatedPassword;
  }

  require_once __DIR__ . '/../core/roles.php';
  $role = dc_rol_cliente($conexion);
  if ($userType === 'staff') {
      $role = 'admin';
  } elseif ($userType === 'empleado') {
      $role = 'empleado';
  }

  // Mapear solo columnas existentes
  $data = [];
  if (in_array('nombres_completos', $columns, true)) $data['nombres_completos'] = $name;
  if (in_array('correo_electronico', $columns, true)) $data['correo_electronico'] = $email;
  if (in_array('cedula', $columns, true) && $cedula !== '') $data['cedula'] = $cedula;
  // Soportar ambos nombres de columna: 'telefono' o 'celular'
  if (in_array('telefono', $columns, true)) {
      $data['telefono'] = $phone;
  } elseif (in_array('celular', $columns, true)) {
      $data['celular'] = $phone;
  }
  if (in_array('direccion', $columns, true)) $data['direccion'] = $address;
  if (in_array('rol', $columns, true)) $data['rol'] = $role;
  if ($password !== '' && in_array('contrasena', $columns, true)) {
       // Hash password if not empty
       $data['contrasena'] = password_hash($password, PASSWORD_BCRYPT);
  }

    if ($action === 'create') {
    // Generar usuario automáticamente si no se proporciona
    if (in_array('usuario_usuario', $columns, true)) {
        $providedUsername = $_POST['usuario_usuario'] ?? '';
        if ($providedUsername !== '') {
            $data['usuario_usuario'] = $providedUsername;
        } else {
            // Generar a partir del nombre o email
            $emailParts = explode('@', $email);
            if (!empty($emailParts[0])) {
                $data['usuario_usuario'] = $emailParts[0];
            } elseif ($first !== '') {
                $base = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $first));
                $data['usuario_usuario'] = $base . time();
            } elseif ($cedula !== '') {
                $data['usuario_usuario'] = 'user' . $cedula;
            } else {
                $data['usuario_usuario'] = 'user' . time();
            }
        }
    }
    // Dos personas no pueden compartir nombre de acceso (ana@gmail y ana@hotmail)
    if (!empty($data['usuario_usuario'])) {
        $data['usuario_usuario'] = $raiz = substr($data['usuario_usuario'], 0, 44);
        $st = $conexion->prepare('SELECT 1 FROM usuario WHERE LOWER(TRIM(usuario_usuario)) = LOWER(?)');
        for ($n = 2; $n < 200; $n++) {
            $st->execute([$data['usuario_usuario']]);
            if (!$st->fetch()) break;
            $data['usuario_usuario'] = $raiz . $n;
        }
    }
    // Asegurar que nombres y apellidos se guarden en las columnas del sistema de ventas
    if (in_array('usuario_nombre', $columns, true)) $data['usuario_nombre'] = $first ?: 'Sin Nombre';
    if (in_array('usuario_apellido', $columns, true)) $data['usuario_apellido'] = $last ?: 'Sin Apellido';
    
    // Asignar caja por defecto (obligatorio para ventas)
    if (in_array('caja_id', $columns, true)) $data['caja_id'] = 1; 
    
    // Manejo de Cédula (Obligatorio en BD)
    if (in_array('cedula', $columns, true)) {
        if ($cedula !== '') {
            $data['cedula'] = $cedula;
        } else {
            // Generar cédula temporal si no viene en el POST
            $data['cedula'] = 'TEMP-' . time() . random_int(100, 999);
        }
    }

    // Establecer marca de tiempo de creación si aplica
    if (in_array('created_at', $columns, true)) {
        $data['created_at'] = date('Y-m-d H:i:s');
    }

    // Un administrador respalda esta cuenta: no necesita verificar el correo para comprar
    if (in_array('email_verified', $columns, true)) $data['email_verified'] = 'true';

    if (empty($data)) { echo json_encode(['success' => false, 'message' => 'No hay campos válidos']); exit; }
    
    // Construcción de la consulta INSERT
    $colsKeys = array_keys($data);
    $colsStr = implode(', ', array_map(function($k) { return "\"$k\""; }, $colsKeys));
    $placeholders = implode(', ', array_fill(0, count($data), '?'));
    
    $sql = "INSERT INTO \"$table\" ($colsStr) VALUES ($placeholders)";
    $stmt = $conexion->prepare($sql);
    $values = array_values($data);
    
    try {
        $ok = $stmt->execute($values);
        $stmt->closeCursor();
        $response = ['success' => true, 'message' => 'Usuario creado correctamente'];
        if ($generatedPassword !== '' && in_array('contrasena', $columns, true)) {
            $response['generated_credentials'] = [
                'password' => $generatedPassword,
                'usuario_usuario' => $data['usuario_usuario'] ?? ''
            ];
        }
        echo json_encode($response);
    } catch(PDOException $e) {
        error_log('admin_users_manage.php (crear): ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Error al crear el usuario']);
    }
    exit;
  } else {
    $userId = $_POST['user_id'] ?? null;
    if (!$userId) { echo json_encode(['success' => false, 'message' => 'ID faltante']); exit; }
    
    // Si se está actualizando, asegurarnos de actualizar los campos del sistema de ventas también
    if (in_array('usuario_nombre', $columns, true)) $data['usuario_nombre'] = $first;
    if (in_array('usuario_apellido', $columns, true)) $data['usuario_apellido'] = $last;

    if (empty($data)) { echo json_encode(['success' => false, 'message' => 'No hay campos válidos']); exit; }
    
    // Actualizar marca de tiempo de modificación si existe
    if (in_array('updated_at', $columns, true)) {
        $data['updated_at'] = date('Y-m-d H:i:s');
    }
    
    // Asegurar que nombres y apellidos se actualicen en las columnas del sistema de ventas
    if (in_array('usuario_nombre', $columns, true)) $data['usuario_nombre'] = $first ?: 'Sin Nombre';
    if (in_array('usuario_apellido', $columns, true)) $data['usuario_apellido'] = $last ?: 'Sin Apellido';
    // El nombre de acceso no cambia al editar: la persona seguiría entrando con el de siempre
    
    $setParts = [];
    foreach (array_keys($data) as $col) { $setParts[] = "\"$col\" = ?"; }
    $sql = "UPDATE \"$table\" SET " . implode(', ', $setParts) . " WHERE \"$idCol\" = ?";
    $stmt = $conexion->prepare($sql);
    $values = array_values($data);
    $values[] = $userId;
    
    try {
        $ok = $stmt->execute($values);
    } catch(PDOException $e) {
        error_log('admin_users_manage.php (actualizar): ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Error al actualizar el usuario']);
        exit;
    }
    $stmt->closeCursor();
    echo json_encode(['success' => $ok, 'message' => $ok ? 'Usuario actualizado' : 'No se pudo actualizar el usuario']);
    exit;
  }
}

echo json_encode(['success' => false, 'message' => 'Acción no soportada']);
// $conexion->close();
?>
