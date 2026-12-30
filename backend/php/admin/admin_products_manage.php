<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/admin_auth.php';
require_once __DIR__ . '/../core/conexion.php';
require_once __DIR__ . '/../core/producto_lotes.php';
require_once __DIR__ . '/../core/cache_respuesta.php';
require_once __DIR__ . '/../core/subir_imagen.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  echo json_encode(['success' => false, 'message' => 'Método no permitido']);
  exit;
}

$action = $_POST['action'] ?? '';

// Utilidades de esquema
function getColumns(PDO $db, string $table): array {
  $cols = [];
  $stmt = $db->prepare("SELECT column_name FROM information_schema.columns WHERE table_name = ?");
  $stmt->execute([$table]);
  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $cols[] = $row['column_name'];
  }
  $stmt->closeCursor();
  return $cols;
}

function findIdColumn(array $cols): ?string {
  foreach (['id', 'id_producto', 'producto_id', 'idProduct'] as $c) {
    if (in_array($c, $cols, true)) return $c;
  }
  return null;
}

// Borra la foto anterior solo si ningún otro producto la usa
function dc_borrar_imagen(PDO $db, string $t, string $col, string $ruta, string $archivo, int $excepto = 0): void {
  $q = $db->prepare("SELECT COUNT(*) FROM \"$t\" WHERE \"$col\" = ? AND id_producto <> ?");
  $q->execute([$ruta, $excepto]);
  if ((int)$q->fetchColumn() === 0 && strpos($ruta, '..') === false && strpos($ruta, 'static/images/products/') !== false) @unlink($archivo);
}

$table = 'producto';
// Mínimo antes de avisar "stock bajo"
if (!in_array('stock_minimo', getColumns($conexion, $table), true)) {
  try { $conexion->exec('ALTER TABLE producto ADD COLUMN IF NOT EXISTS stock_minimo INT NOT NULL DEFAULT 10'); } catch (Throwable $e) { error_log('stock_minimo: ' . $e->getMessage()); }
}
$columns = getColumns($conexion, $table);
$idCol = findIdColumn($columns);
if (!$idCol) {
  echo json_encode(['success' => false, 'message' => 'No se encontró columna ID en producto']);
  exit;
}

// Toggle activo/inactivo
if ($action === 'toggle') {
  $productId = $_POST['product_id'] ?? null;
  if (!$productId) {
    echo json_encode(['success' => false, 'message' => 'ID de producto faltante']);
    exit;
  }

  // Detectar columna de estado entre varias opciones comunes
  $statusCandidates = ['estado','activo','status','disponible','habilitado'];
  $statusCol = null;
  foreach ($statusCandidates as $c) {
    if (in_array($c, $columns, true)) { $statusCol = $c; break; }
  }
  // Si no existe ninguna, intentar crear la columna 'estado' como SMALLINT DEFAULT 1
  if (!$statusCol) {
    try {
        $conexion->exec("ALTER TABLE \"$table\" ADD COLUMN \"estado\" SMALLINT NOT NULL DEFAULT 1");
        // Recargar columnas y reintentar
        $columns = getColumns($conexion, $table);
        if (in_array('estado', $columns, true)) {
          $statusCol = 'estado';
        } else {
          throw new Exception("Columna no creada");
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Columna de estado no encontrada y no se pudo crear']);
        exit;
    }
  }

  $stmt = $conexion->prepare("SELECT \"$statusCol\" FROM \"$table\" WHERE \"$idCol\" = ? LIMIT 1");
  $stmt->execute([$productId]);
  $row = $stmt->fetch(PDO::FETCH_ASSOC);
  
  if (!$row) {
    echo json_encode(['success' => false, 'message' => 'Producto no encontrado']);
    $stmt->closeCursor();
    exit;
  }
  $current = $row[$statusCol];
  $stmt->closeCursor();

  // Determinar nuevo estado (verificando tipo de columna primero)
  try {
      $stmtType = $conexion->prepare("SELECT data_type FROM information_schema.columns WHERE table_name = ? AND column_name = ?");
      $stmtType->execute([$table, $statusCol]);
      $tRow = $stmtType->fetch(PDO::FETCH_ASSOC);
      $dataType = $tRow['data_type'] ?? '';
      $stmtType->closeCursor();
      
      if (stripos($dataType, 'bool') !== false) {
          // Determinar nuevo estado basado en el actual (Boolean)
          if ($current === true || $current === 't' || $current === 'true' || $current === '1' || $current === 1) {
              $new = 'false';
          } else {
              $new = 'true';
          }
      } else {
          // Si NO es booleano, mantener lógica string/numérica
          if (is_numeric($current)) {
              $new = ((int)$current) === 1 ? 0 : 1;
          } else {
              $lc = strtolower((string)$current);
              $new = ($lc === 'activo' || $lc === 'active') ? 'inactivo' : 'activo';
          }
      }
  } catch (Exception $e) {
      // Fallback
      $lc = strtolower((string)$current);
      $new = ($lc === 'activo' || $lc === 'active') ? 'inactivo' : 'activo';
  }

  $stmt2 = $conexion->prepare("UPDATE \"$table\" SET \"$statusCol\" = ? WHERE \"$idCol\" = ?");
  try {
      $ok = $stmt2->execute([$new, $productId]);
  } catch (PDOException $e) {
      error_log('admin_products_manage.php (estado): ' . $e->getMessage());
      echo json_encode(['success' => false, 'message' => 'Error al actualizar estado']);
      exit;
  }
  $stmt2->closeCursor();
  cache_respuesta_invalidar();

  echo json_encode(['success' => $ok, 'message' => $ok ? 'Estado actualizado' : 'No se pudo actualizar el estado']);
  // $conexion->close();
  exit;
}

// Cambiar solo el precio, desde la lista
if ($action === 'set_price') {
  $id = (int)($_POST['product_id'] ?? 0);
  $precio = $_POST['price'] ?? '';
  if ($id <= 0 || !is_numeric($precio) || $precio <= 0 || $precio > 99999999) {
    echo json_encode(['success' => false, 'message' => 'El precio debe ser mayor a 0.']);
    exit;
  }
  $st = $conexion->prepare('UPDATE producto SET precio_venta = ? WHERE id_producto = ?');
  $st->execute([round((float)$precio), $id]);
  cache_respuesta_invalidar();
  $ok = $st->rowCount() > 0;
  echo json_encode(['success' => $ok, 'message' => $ok ? 'Precio actualizado' : 'Producto no encontrado']);
  exit;
}

// Eliminar producto
if ($action === 'delete') {
  $productId = $_POST['product_id'] ?? null;
  if (!$productId) {
    echo json_encode(['success' => false, 'message' => 'ID de producto faltante']);
    exit;
  }

  // Intentar obtener columna de imagen para eliminar archivo físico
  $imageCol = null;
  foreach (['imagen','image','imagen_url','image_url','foto','imagen_producto','url_imagen'] as $c) {
    if (in_array($c, $columns, true)) { $imageCol = $c; break; }
  }
  $oldImage = null;
  if ($imageCol) {
    $stmtImg = $conexion->prepare("SELECT \"$imageCol\" FROM \"$table\" WHERE \"$idCol\" = ? LIMIT 1");
    $stmtImg->execute([$productId]);
    $rowImg = $stmtImg->fetch(PDO::FETCH_ASSOC);
    if ($rowImg) {
      $oldImage = $rowImg[$imageCol] ?? null;
    }
    $stmtImg->closeCursor();
  }

  $stmt = $conexion->prepare("DELETE FROM \"$table\" WHERE \"$idCol\" = ?");
  try {
    $stmt->execute([$productId]);
  } catch (PDOException $e) {
    error_log('admin_products_manage.php (eliminar): ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Este producto tiene ventas registradas y no se puede eliminar. Desactívalo para que no aparezca en la tienda.']);
    exit;
  }
  $ok = $stmt->rowCount() > 0;
  $stmt->closeCursor();
  if ($ok) { cache_respuesta_invalidar(); }

  // Si se eliminó el registro, intentar borrar el archivo de imagen
  if ($ok && $oldImage) {
    $rootDir = dirname(__DIR__, 3);
    // Convertir ruta web a ruta filesystem
    $fsPath = $rootDir . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $oldImage), DIRECTORY_SEPARATOR);
    dc_borrar_imagen($conexion, $table, $imageCol, $oldImage, $fsPath);
  }

  echo json_encode(['success' => $ok, 'message' => $ok ? 'Producto eliminado' : 'No se pudo eliminar el producto']);
  // $conexion->close();
  exit;
}

// Crear / Actualizar producto
if ($action === 'create' || $action === 'update') {
  // Validar antes de guardar, con mensajes claros
  $num = fn($k) => isset($_POST[$k]) && $_POST[$k] !== '' ? $_POST[$k] : null;
  $error = null;
  if (trim((string)($_POST['productName'] ?? '')) === '') $error = 'Escribe el nombre del producto.';
  elseif (!is_numeric($num('productPrice')) || $num('productPrice') <= 0) $error = 'El precio debe ser mayor a 0.';
  // Al editar, el stock solo llega si se cambió: así no se pisan las ventas que entraron mientras tanto
  elseif (($action === 'create' || $num('productStock') !== null) && (!ctype_digit((string)$num('productStock')))) $error = 'El stock debe ser un número entero de 0 en adelante.';
  elseif ($num('purchasePrice') !== null && (!is_numeric($num('purchasePrice')) || $num('purchasePrice') < 0)) $error = 'El precio de compra no puede ser negativo.';
  elseif ($num('productExpiry') !== null && !DateTime::createFromFormat('!Y-m-d', $num('productExpiry'))) $error = 'La fecha de caducidad no es válida.';
  elseif ($num('productCategory') === null) $error = 'Elige una categoría.';
  if ($error) { echo json_encode(['success' => false, 'message' => $error]); exit; }

  $fields = [
    'nombre' => $_POST['productName'] ?? null,
    'precio' => isset($_POST['productPrice']) ? (float)$_POST['productPrice'] : null,
    'stock' => $num('productStock') !== null ? (int)$num('productStock') : null,
    'stock_minimo' => $num('stock_minimo') !== null ? max(0, (int)$num('stock_minimo')) : null,
    'fecha_vencimiento' => $num('productExpiry'),
    'lote' => ($_POST['batchNumber'] ?? '') ?: null,
    'precio_compra' => $num('purchasePrice') !== null ? (float)$num('purchasePrice') : ($action === 'create' ? 0.0 : null),
    'descripcion' => $_POST['productDescription'] ?? ($_POST['descripcion'] ?? null),
    'subcategoria' => $_POST['subcategoria'] ?? null,
    'codigo' => $_POST['productCode'] ?? null,
    'tipo_unidad' => $_POST['unitType'] ?? null,
    'marca' => $_POST['productBrand'] ?? null,
    'modelo' => $_POST['productModel'] ?? null,
    'estado' => $_POST['productStatus'] ?? 'Activo'
  ];

  // Corrección para PostgreSQL: Verificar si la columna 'estado' es de tipo BOOLEAN
  if (in_array('estado', $columns, true)) {
      try {
          $stmtType = $conexion->prepare("SELECT data_type FROM information_schema.columns WHERE table_name = ? AND column_name = 'estado'");
          $stmtType->execute([$table]);
          $tRow = $stmtType->fetch(PDO::FETCH_ASSOC);
          $dataType = $tRow['data_type'] ?? '';
          $stmtType->closeCursor();
          
          if (stripos($dataType, 'bool') !== false) {
              // Convertir 'Activo'/'Inactivo' a representación booleana aceptada por Postgres
              $rawStatus = $fields['estado'];
              $isTrue = ($rawStatus === 'Activo' || $rawStatus === 'Active' || $rawStatus == 1 || $rawStatus === 'true');
              $fields['estado'] = $isTrue ? 'true' : 'false';
          }
      } catch (Exception $e) {
          // Ignorar error de verificación de tipo
      }
  }

  // Mapear categoría enviada desde el formulario a la columna correcta
  $selectedCategory = $_POST['productCategory'] ?? null;
  $catIdCol = null;
  foreach (['categoria_id','id_categoria','category_id'] as $c) {
    if (in_array($c, $columns, true)) { $catIdCol = $c; break; }
  }
  $catTextCol = in_array('categoria', $columns, true) ? 'categoria' : null;
  if ($selectedCategory !== null) {
    if ($catIdCol) {
      // La tabla tiene dos columnas de categoría y la tienda lee id_categoria: se guardan las dos iguales
      foreach (['id_categoria','categoria_id','category_id'] as $c) {
        if (in_array($c, $columns, true)) $fields[$c] = $selectedCategory;
      }
    } elseif ($catTextCol) {
      // Usar el nombre de categoría en texto
      $fields[$catTextCol] = $selectedCategory;
    }
  } else {
    // Si no se envió categoría pero es requerida, poner 1
    if ($catIdCol && !isset($fields[$catIdCol])) {
        $fields[$catIdCol] = 1;
    }
  }

  // Mapear sinónimos de columnas si las originales no existen
  if (!in_array('precio', $columns, true) && in_array('precio_venta', $columns, true) && isset($fields['precio'])) {
    $fields['precio_venta'] = $fields['precio'];
    unset($fields['precio']);
  }
  if (!in_array('fecha_vencimiento', $columns, true) && in_array('fecha_caducidad', $columns, true) && isset($fields['fecha_vencimiento'])) {
    $fields['fecha_caducidad'] = $fields['fecha_vencimiento'];
    unset($fields['fecha_vencimiento']);
  }
  if (!in_array('lote', $columns, true) && in_array('numero_lote', $columns, true) && isset($fields['lote'])) {
    $fields['numero_lote'] = $fields['lote'];
    unset($fields['lote']);
  }
  if (!in_array('precio_compra', $columns, true) && in_array('precio_compra_lote', $columns, true) && isset($fields['precio_compra'])) {
    $fields['precio_compra_lote'] = $fields['precio_compra'];
    // Si existe precio_abastecimiento y no se envió, usar el mismo precio de compra
    if (in_array('precio_abastecimiento', $columns, true) && !isset($fields['precio_abastecimiento'])) {
        $fields['precio_abastecimiento'] = $fields['precio_compra'];
    }
    unset($fields['precio_compra']);
  }
  // Generar número de lote automáticamente si no se envió y existe alguna columna compatible
  $batchCandidates = ['lote','numero_lote','num_lote','lote_numero'];
  $existingBatchCol = null;
  foreach ($batchCandidates as $bc) {
    if (in_array($bc, $columns, true)) { $existingBatchCol = $bc; break; }
  }
  // Si no se envió lote en ningún alias, generarlo
  $hasBatchValue = false;
  foreach ($batchCandidates as $bc) {
    if (isset($fields[$bc]) && $fields[$bc] !== null && $fields[$bc] !== '') { $hasBatchValue = true; break; }
  }
  if ($action === 'create' && $existingBatchCol && !$hasBatchValue) {
    // Ej: L20241012-ABC123
    $rand = bin2hex(random_bytes(3));
    $autoBatch = 'L' . date('Ymd') . '-' . strtoupper(substr($rand, 0, 6));
    $fields[$existingBatchCol] = $autoBatch;
    // Remover otros alias vacíos si existían
    foreach ($batchCandidates as $bc) {
      if ($bc !== $existingBatchCol) { unset($fields[$bc]); }
    }
  }
  // Adicionales: num_lote/lote_numero, valor_compra/costo_compra, inscripcion, min_stock/stock_min
  if (!in_array('lote', $columns, true) && isset($fields['lote'])) {
    foreach (['num_lote','lote_numero'] as $alt) {
      if (in_array($alt, $columns, true)) { $fields[$alt] = $fields['lote']; unset($fields['lote']); break; }
    }
  }
  if (!in_array('precio_compra', $columns, true) && isset($fields['precio_compra'])) {
    foreach (['valor_compra','costo_compra','precio_lote_compra'] as $alt) {
      if (in_array($alt, $columns, true)) { $fields[$alt] = $fields['precio_compra']; unset($fields['precio_compra']); break; }
    }
  }
  if (!in_array('descripcion', $columns, true) && isset($fields['descripcion'])) {
    foreach (['inscripcion'] as $alt) {
      if (in_array($alt, $columns, true)) { $fields[$alt] = $fields['descripcion']; unset($fields['descripcion']); break; }
    }
  }
  if (!in_array('stock_minimo', $columns, true) && isset($fields['stock_minimo'])) {
    foreach (['min_stock','stock_min'] as $alt) {
      if (in_array($alt, $columns, true)) { $fields[$alt] = $fields['stock_minimo']; unset($fields['stock_minimo']); break; }
    }
  }

  // Manejo de imagen si la columna existe
  $imageCol = null;
  foreach (['imagen','image','imagen_url','image_url','foto','imagen_producto','url_imagen'] as $c) {
    if (in_array($c, $columns, true)) { $imageCol = $c; break; }
  }
  // Si no existe ninguna columna de imagen, crear `imagen`
  if (!$imageCol) {
      // Intentar ver si existe `imagen_producto`
      if (in_array('imagen_producto', $columns, true)) {
          $imageCol = 'imagen_producto';
      } else {
        @$conexion->query("ALTER TABLE \"$table\" ADD COLUMN \"imagen\" VARCHAR(500) NULL");
        $columns = getColumns($conexion, $table);
        if (in_array('imagen', $columns, true)) { $imageCol = 'imagen'; }
      }
  }

  // Asegurar mapeo de id_categoria si existe
  if (isset($fields['categoria_id']) && !in_array('categoria_id', $columns, true) && in_array('id_categoria', $columns, true)) {
      $fields['id_categoria'] = $fields['categoria_id'];
      unset($fields['categoria_id']);
  }
  
  // Asegurar mapeo de id_proveedor si es requerido y no enviado
  // En este caso, si id_proveedor es NOT NULL en DB, necesitamos enviarlo.
  // Podríamos poner un valor por defecto o NULL si la BD lo permite.
  // Asumiremos 1 si no se envía, o NULL.
  if ($action === 'create' && in_array('id_proveedor', $columns, true) && !isset($fields['id_proveedor'])) {
      $fields['id_proveedor'] = 1; // Default provider ID
  }

  // En creación: manejar nueva imagen directamente
  if ($action === 'create' && $imageCol && isset($_FILES['productImage']) && is_array($_FILES['productImage'])) {
    $up = dc_subir_imagen($_FILES['productImage'], 'products', 'prod_');
    if ($up['ok']) { $fields[$imageCol] = $up['path']; }
    elseif ($up['error']) { echo json_encode(['success' => false, 'message' => $up['error']]); exit; }
  }

  // Solo usar columnas existentes
  $filtered = [];
  foreach ($fields as $col => $val) {
    if ($val !== null && in_array($col, $columns, true)) {
      $filtered[$col] = $val;
    }
  }

  // Sincronizar estado de vencido según la fecha de caducidad guardada
  if (isset($filtered['fecha_caducidad']) && in_array('estado_vencido', $columns, true)) {
    $fd = strtotime((string)$filtered['fecha_caducidad']);
    $filtered['estado_vencido'] = ($fd !== false && $fd < strtotime(date('Y-m-d'))) ? 'true' : 'false';
  }

  if ($action === 'create') {
    if (empty($filtered)) {
      echo json_encode(['success' => false, 'message' => 'No hay campos válidos para crear']);
      exit;
    }
    
    try {
        $colsStr = '"' . implode('","', array_keys($filtered)) . '"';
        $placeholders = rtrim(str_repeat('?,', count($filtered)), ',');
        $stmt = $conexion->prepare("INSERT INTO \"$table\" ($colsStr) VALUES ($placeholders)");
        $values = array_values($filtered);
        $ok = $stmt->execute($values);
        $newId = $ok ? $conexion->lastInsertId() : null;
        $stmt->closeCursor();
        // Registrar el lote inicial (compra de creación)
        if ($ok && $newId) {
            $loteRegistrado = producto_lotes_registrar(
                $conexion,
                $newId,
                isset($filtered['stock']) ? $filtered['stock'] : 0,
                isset($filtered['fecha_caducidad']) ? $filtered['fecha_caducidad'] : null,
                isset($filtered['precio_compra_lote']) ? $filtered['precio_compra_lote'] : null,
                isset($filtered['numero_lote']) ? $filtered['numero_lote'] : null,
                'Lote inicial'
            );
        }
        if ($ok) { cache_respuesta_invalidar(); }
        echo json_encode(['success' => $ok, 'id' => $newId, 'message' => $ok ? 'Producto creado' : 'No se pudo crear el producto']);
    } catch (PDOException $e) {
        error_log('admin_products_manage.php (crear): ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Error de base de datos al crear el producto']);
    }
    exit;
  } else {
    $productId = $_POST['product_id'] ?? null;
    if (!$productId) {
      echo json_encode(['success' => false, 'message' => 'ID de producto faltante']);
      exit;
    }
    // En actualización: si hay nueva imagen, subirla y eliminar la anterior
    if ($imageCol && isset($_FILES['productImage']) && is_array($_FILES['productImage'])) {
      // Obtener imagen previa
      $prev = null;
      $stmtPrev = $conexion->prepare("SELECT \"$imageCol\" FROM \"$table\" WHERE \"$idCol\" = ? LIMIT 1");
      $stmtPrev->execute([$productId]);
      $rPrev = $stmtPrev->fetch(PDO::FETCH_ASSOC);
      if ($rPrev) {
        $prev = $rPrev[$imageCol] ?? null;
      }
      $stmtPrev->closeCursor();
      $rootDir = dirname(__DIR__, 3);
      $up = dc_subir_imagen($_FILES['productImage'], 'products', 'prod_');
      if ($up['ok']) {
        $newRel = $up['path'];
        $fields[$imageCol] = $newRel;
        $filtered[$imageCol] = $newRel;
        if ($prev) {
          $fsPrev = $rootDir . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $prev), DIRECTORY_SEPARATOR);
          dc_borrar_imagen($conexion, $table, $imageCol, $prev, $fsPrev, (int)$productId);
        }
      } elseif ($up['error'] && ($_FILES['productImage']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        echo json_encode(['success' => false, 'message' => $up['error']]); exit;
      }
    }
    // La fecha llegó vacía a propósito: se quita, y el producto deja de estar vencido
    if (isset($_POST['productExpiry']) && $_POST['productExpiry'] === '' && in_array('fecha_caducidad', $columns, true)) {
      $filtered['fecha_caducidad'] = null;
      if (in_array('estado_vencido', $columns, true)) $filtered['estado_vencido'] = 'false';
    }
    if (empty($filtered)) {
      echo json_encode(['success' => false, 'message' => 'No hay campos válidos para actualizar']);
      exit;
    }
    $setParts = [];
    foreach (array_keys($filtered) as $col) {
      $setParts[] = "\"$col\" = ?";
    }
    $sql = "UPDATE \"$table\" SET " . implode(', ', $setParts) . " WHERE \"$idCol\" = ?";
    $stmt = $conexion->prepare($sql);
    $values = array_values($filtered);
    $values[] = $productId;
    try {
      $ok = $stmt->execute($values);
    } catch (PDOException $e) {
      error_log('admin_products_manage.php (actualizar): ' . $e->getMessage());
      echo json_encode(['success' => false, 'message' => 'No se pudo guardar el producto. Revisa los datos.']);
      exit;
    }
    $stmt->closeCursor();
    if ($ok) { cache_respuesta_invalidar(); }
    echo json_encode(['success' => $ok, 'message' => $ok ? 'Producto actualizado' : 'No se pudo actualizar el producto']);
    // $conexion->close();
    exit;
  }
}

echo json_encode(['success' => false, 'message' => 'Acción no soportada']);
// $conexion->close();
?>