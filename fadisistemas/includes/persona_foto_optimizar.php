<?php
/**
 * Guardado optimizado de foto de persona (misma lógica que optimizar_fotos_personas.php):
 * máx. 300 px, fondo blanco al redimensionar, WebP preferido o JPEG.
 */
declare(strict_types=1);

/**
 * @return string|null mensaje de error, o null si se guardó correctamente
 */
function persona_foto_guardar_optimizada(Database $db, int $persona_id, string $rawBinary): ?string
{
    if ($persona_id < 1) {
        return 'ID de persona no válido.';
    }
    if ($rawBinary === '') {
        return 'No se recibió imagen.';
    }
    $maxKb = 4096;
    if (strlen($rawBinary) > $maxKb * 1024) {
        return 'La imagen supera ' . $maxKb . ' KB.';
    }
    if (!function_exists('imagecreatefromstring')) {
        return 'El servidor no puede procesar imágenes (GD).';
    }

    $maxPx = 300;
    $quality = 82;
    $root = dirname(__DIR__);

    $img = @imagecreatefromstring($rawBinary);
    if (!$img) {
        return 'No se pudo procesar la imagen.';
    }
    $w = imagesx($img);
    $h = imagesy($img);
    if ($w < 1 || $h < 1) {
        imagedestroy($img);
        return 'Dimensiones de imagen no válidas.';
    }

    if ($w <= $maxPx && $h <= $maxPx) {
        $rw = $w;
        $rh = $h;
        $thumb = $img;
        $img = null;
    } else {
        $rw = $w > $h ? $maxPx : (int) round($w * $maxPx / $h);
        $rh = $h > $w ? $maxPx : (int) round($h * $maxPx / $w);
        $thumb = imagecreatetruecolor($rw, $rh);
        if (!$thumb) {
            imagedestroy($img);
            return 'Error al crear miniatura.';
        }
        $blanco = imagecolorallocate($thumb, 255, 255, 255);
        imagefilledrectangle($thumb, 0, 0, $rw, $rh, $blanco);
        if (!imagecopyresampled($thumb, $img, 0, 0, 0, 0, $rw, $rh, $w, $h)) {
            imagedestroy($img);
            imagedestroy($thumb);
            return 'Error al redimensionar.';
        }
        imagedestroy($img);
    }

    $dir = $root . '/uploads/personas';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $base = (string) $persona_id;
    $ruta = null;
    $path = null;
    if (function_exists('imagewebp')) {
        $path = $dir . '/' . $base . '.webp';
        $ruta = 'uploads/personas/' . $base . '.webp';
        if (!imagewebp($thumb, $path, $quality)) {
            $path = null;
            $ruta = null;
        }
    }
    if ($ruta === null) {
        $path = $dir . '/' . $base . '.jpg';
        $ruta = 'uploads/personas/' . $base . '.jpg';
        if (!imagejpeg($thumb, $path, $quality)) {
            imagedestroy($thumb);
            return 'No se pudo guardar la imagen.';
        }
    }
    imagedestroy($thumb);

    $r_old = $db->query('SELECT foto FROM personas WHERE id = ' . (int) $persona_id . ' LIMIT 1');
    if ($r_old && $r_old->num_rows > 0) {
        $foto_old = (string) ($r_old->fetch_assoc()['foto'] ?? '');
        if ($foto_old !== '' && $foto_old !== $ruta && is_file($root . '/' . $foto_old)) {
            @unlink($root . '/' . $foto_old);
        }
    }

    $stmt = $db->prepare('UPDATE personas SET foto = ? WHERE id = ?');
    if (!$stmt) {
        return 'Error al preparar guardado.';
    }
    $stmt->bind_param('si', $ruta, $persona_id);
    if (!$stmt->execute()) {
        return 'No se pudo actualizar la base de datos.';
    }

    return null;
}
