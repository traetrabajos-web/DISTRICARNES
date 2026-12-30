<?php
// Guarda una imagen subida. El tipo se comprueba por el contenido del archivo, no por su
// nombre: así nadie puede subir un programa disfrazado de foto.
function dc_subir_imagen(array $file, string $carpeta, string $prefijo): array {
    $err = fn($m) => ['ok' => false, 'path' => null, 'error' => $m];
    $codigo = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($codigo === UPLOAD_ERR_NO_FILE) return $err(null);
    if (in_array($codigo, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int)$file['size'] > 5 * 1024 * 1024) return $err('La imagen supera 5 MB');
    if ($codigo !== UPLOAD_ERR_OK || (int)$file['size'] <= 0) return $err('No se pudo recibir la imagen');
    $tipos = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
    $info = @getimagesize($file['tmp_name']);
    if (!$info || !isset($tipos[$info[2]])) return $err('El archivo no es una imagen válida. Usa JPG, PNG, WEBP o GIF.');
    $dir = dirname(__DIR__, 3) . '/static/images/' . $carpeta;
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $nombre = uniqid($prefijo, true) . '.' . $tipos[$info[2]];
    if (!@move_uploaded_file($file['tmp_name'], $dir . '/' . $nombre)) return $err('No se pudo guardar la imagen');
    return ['ok' => true, 'path' => '/static/images/' . $carpeta . '/' . $nombre, 'error' => null];
}
