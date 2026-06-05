<?php
/**
 * Bloques de publicidad y notas en index.php / index_ajax.php.
 * Publicidad (logo): logo con proporción ancha. Nota: imagen 1:1 / 1:2 / 1:3 a la izquierda y texto a la derecha.
 */

declare(strict_types=1);

/** @return array<string, string> slot_key => etiqueta admin */
function fadi_publicidad_slot_labels(): array
{
    return [
        'above_tabla_general' => 'Arriba — Tabla general',
        'below_tabla_general' => 'Abajo — Tabla general',
        'above_tabla_promocional' => 'Arriba — Tabla promocional',
        'below_tabla_promocional' => 'Abajo — Tabla promocional',
        'above_resultados_fecha' => 'Arriba — Resultados (categorías de la fecha)',
        'below_resultados_fecha' => 'Abajo — Resultados (categorías de la fecha)',
        'above_tabla_categoria' => 'Arriba — Tabla por categoría',
        'below_tabla_categoria' => 'Abajo — Tabla por categoría',
        'above_fixture_proxima' => 'Arriba — Fixture próxima fecha',
        'below_fixture_proxima' => 'Abajo — Fixture próxima fecha',
        'above_resultados_por_categoria' => 'Arriba — Resultados por categoría',
        'below_resultados_por_categoria' => 'Abajo — Resultados por categoría',
    ];
}

function fadi_publicidad_slot_keys(): array
{
    return array_keys(fadi_publicidad_slot_labels());
}

/**
 * @param object $db Database (mysqli wrapper con query/escape)
 */
function fadi_publicidad_bloques_ensure_schema($db): void
{
    $db->query("CREATE TABLE IF NOT EXISTS publicidad_bloques (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        torneo_id INT UNSIGNED NULL,
        tipo ENUM('publi','nota') NOT NULL DEFAULT 'publi',
        imagen_ruta VARCHAR(500) NULL,
        titulo VARCHAR(300) NULL,
        subtitulo VARCHAR(300) NULL,
        descripcion TEXT NULL,
        texto_nota LONGTEXT NULL,
        pie_pagina VARCHAR(500) NULL,
        link_externo VARCHAR(500) NULL,
        link_instagram VARCHAR(500) NULL,
        link_facebook VARCHAR(500) NULL,
        link_tiktok VARCHAR(500) NULL,
        link_web VARCHAR(500) NULL,
        nota_imagen_ratio ENUM('1_1','1_2','1_3') NOT NULL DEFAULT '1_1',
        activo TINYINT(1) NOT NULL DEFAULT 1,
        visible_pc TINYINT(1) NOT NULL DEFAULT 1,
        visible_mobile TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_pub_bloq_torneo (torneo_id),
        KEY idx_pub_bloq_activo (activo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS publicidad_bloque_ubicaciones (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        bloque_id INT UNSIGNED NOT NULL,
        slot VARCHAR(64) NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        PRIMARY KEY (id),
        KEY idx_pub_ub_slot (slot),
        KEY idx_pub_ub_bloque (bloque_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $colsMigrar = [
        'link_instagram' => "ALTER TABLE publicidad_bloques ADD COLUMN link_instagram VARCHAR(500) NULL AFTER link_externo",
        'link_facebook' => "ALTER TABLE publicidad_bloques ADD COLUMN link_facebook VARCHAR(500) NULL AFTER link_instagram",
        'link_tiktok' => "ALTER TABLE publicidad_bloques ADD COLUMN link_tiktok VARCHAR(500) NULL AFTER link_facebook",
        'link_web' => "ALTER TABLE publicidad_bloques ADD COLUMN link_web VARCHAR(500) NULL AFTER link_tiktok",
        'nota_imagen_ratio' => "ALTER TABLE publicidad_bloques ADD COLUMN nota_imagen_ratio ENUM('1_1','1_2','1_3') NOT NULL DEFAULT '1_1' AFTER link_web",
        'nota_cuerpo_imagen_1' => 'ALTER TABLE publicidad_bloques ADD COLUMN nota_cuerpo_imagen_1 VARCHAR(500) NULL AFTER nota_imagen_ratio',
        'nota_cuerpo_imagen_2' => 'ALTER TABLE publicidad_bloques ADD COLUMN nota_cuerpo_imagen_2 VARCHAR(500) NULL AFTER nota_cuerpo_imagen_1',
        'nota_cuerpo_imagen_3' => 'ALTER TABLE publicidad_bloques ADD COLUMN nota_cuerpo_imagen_3 VARCHAR(500) NULL AFTER nota_cuerpo_imagen_2',
    ];
    foreach ($colsMigrar as $col => $alterSql) {
        $r = @$db->query("SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'publicidad_bloques' AND COLUMN_NAME = '" . $db->escape($col) . "'");
        if ($r && ($x = $r->fetch_assoc()) && (int) ($x['c'] ?? 0) === 0) {
            @$db->query($alterSql);
        }
    }
}

if (!defined('FADI_PUBLICIDAD_NOTA_CUERPO_IMG_MAX')) {
    /** Máximo lado de la imagen (px) al optimizar fotos extra del cuerpo de la nota (notaweb). */
    define('FADI_PUBLICIDAD_NOTA_CUERPO_IMG_MAX', 880);
    /** Calidad WebP / JPEG al guardar fotos extra de nota. */
    define('FADI_PUBLICIDAD_NOTA_CUERPO_WEBP', 76);
    define('FADI_PUBLICIDAD_NOTA_CUERPO_JPEG', 80);
    /** Tamaño máximo del archivo subido (KB) antes de intentar procesar. */
    define('FADI_PUBLICIDAD_NOTA_CUERPO_MAX_KB', 8192);
}

/**
 * Optimiza una imagen subida (misma idea que escudos/personas: redimensionar + WebP o JPEG).
 * @param string $tmpPath Ruta temporal (upload)
 * @param string $uploadDirAbs Ruta absoluta a uploads/publicidad_bloques (con slash final)
 * @param string $filenamePrefix Prefijo seguro (ej. nota_cuerpo_12_1_)
 * @return string|null Ruta relativa web (uploads/publicidad_bloques/…) o null
 */
function fadi_publicidad_guardar_imagen_nota_cuerpo(string $tmpPath, string $uploadDirAbs, string $filenamePrefix): ?string
{
    if (!function_exists('imagecreatefromstring')) {
        return null;
    }
    $fsize = @filesize($tmpPath);
    if ($fsize && $fsize > FADI_PUBLICIDAD_NOTA_CUERPO_MAX_KB * 1024) {
        return null;
    }
    $dat = @file_get_contents($tmpPath);
    if ($dat === false || $dat === '') {
        return null;
    }
    $img = @imagecreatefromstring($dat);
    if (!$img) {
        return null;
    }
    $w = imagesx($img);
    $h = imagesy($img);
    if ($w < 1 || $h < 1) {
        imagedestroy($img);

        return null;
    }
    $max = FADI_PUBLICIDAD_NOTA_CUERPO_IMG_MAX;
    if ($w <= $max && $h <= $max) {
        $rw = $w;
        $rh = $h;
    } else {
        $rw = $w > $h ? $max : (int) round($w * $max / $h);
        $rh = $h > $w ? $max : (int) round($h * $max / $w);
    }
    $thumb = imagecreatetruecolor($rw, $rh);
    if (!$thumb) {
        imagedestroy($img);

        return null;
    }
    imagealphablending($thumb, false);
    imagesavealpha($thumb, true);
    $trans = imagecolorallocatealpha($thumb, 0, 0, 0, 127);
    imagefill($thumb, 0, 0, $trans);
    if (!imagecopyresampled($thumb, $img, 0, 0, 0, 0, $rw, $rh, $w, $h)) {
        imagedestroy($img);
        imagedestroy($thumb);

        return null;
    }
    imagedestroy($img);

    $uniq = str_replace('.', '', uniqid('', true));
    $baseFile = preg_replace('/[^a-zA-Z0-9_-]/', '', $filenamePrefix) . $uniq;
    $ok = false;
    $rutaRel = null;
    if (function_exists('imagewebp')) {
        $fn = $uploadDirAbs . $baseFile . '.webp';
        if (imagewebp($thumb, $fn, FADI_PUBLICIDAD_NOTA_CUERPO_WEBP)) {
            $rutaRel = 'uploads/publicidad_bloques/' . $baseFile . '.webp';
            $ok = true;
        }
    }
    if (!$ok) {
        $fn = $uploadDirAbs . $baseFile . '.jpg';
        if (imagejpeg($thumb, $fn, FADI_PUBLICIDAD_NOTA_CUERPO_JPEG)) {
            $rutaRel = 'uploads/publicidad_bloques/' . $baseFile . '.jpg';
            $ok = true;
        }
    }
    imagedestroy($thumb);

    return $ok ? $rutaRel : null;
}

/**
 * Procesa eliminaciones y subidas de las 3 imágenes extra del cuerpo (solo notas).
 * @param array{0: ?string, 1: ?string, 2: ?string} $actual Tres rutas actuales (null si no hay)
 * @return array{0: ?string, 1: ?string, 2: ?string}
 */
function fadi_publicidad_merge_imagenes_cuerpo_nota(int $bloqueId, array $actual, array $post, array $files, string $rootAbs): array
{
    $uploadDirAbs = $rootAbs . '/uploads/publicidad_bloques/';
    if (!is_dir($uploadDirAbs)) {
        @mkdir($uploadDirAbs, 0755, true);
    }
    $out = [$actual[0] ?? null, $actual[1] ?? null, $actual[2] ?? null];

    for ($i = 1; $i <= 3; $i++) {
        $k = $i - 1;
        if (!empty($post['eliminar_nota_cuerpo_imagen_' . $i])) {
            if (!empty($out[$k]) && is_file($rootAbs . '/' . $out[$k])) {
                @unlink($rootAbs . '/' . $out[$k]);
            }
            $out[$k] = null;
        }
        $field = 'nota_cuerpo_imagen_' . $i;
        if (!empty($files[$field]['tmp_name']) && is_uploaded_file($files[$field]['tmp_name'])
            && (int) ($files[$field]['error'] ?? 0) === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo((string) $files[$field]['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
                continue;
            }
            $prefix = 'nota_cuerpo_' . max(0, $bloqueId) . '_' . $i . '_';
            $nueva = fadi_publicidad_guardar_imagen_nota_cuerpo($files[$field]['tmp_name'], $uploadDirAbs, $prefix);
            if ($nueva !== null) {
                if (!empty($out[$k]) && $out[$k] !== $nueva && is_file($rootAbs . '/' . $out[$k])) {
                    @unlink($rootAbs . '/' . $out[$k]);
                }
                $out[$k] = $nueva;
            }
        }
    }

    return $out;
}

/**
 * Parte el texto de la nota en N segmentos para intercalar imágenes (párrafos; si hay pocos, por caracteres).
 * @return list<string>
 */
function fadi_publicidad_nota_texto_en_partes(string $texto, int $partes): array
{
    $texto = trim($texto);
    if ($partes <= 1) {
        return [$texto];
    }
    if ($texto === '') {
        return array_fill(0, $partes, '');
    }

    $pars = preg_split('/\r?\n\s*\r?\n/', $texto, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($pars) || count($pars) === 0) {
        $pars = [$texto];
    }
    $n = count($pars);
    if ($n >= $partes) {
        $out = array_fill(0, $partes, []);
        foreach ($pars as $i => $p) {
            $bucket = (int) floor($i * $partes / $n);
            if ($bucket >= $partes) {
                $bucket = $partes - 1;
            }
            $out[$bucket][] = $p;
        }

        return array_map(static function (array $g): string {
            return trim(implode("\n\n", $g));
        }, $out);
    }

    $len = strlen($texto);
    $sizes = array_fill(0, $partes, intdiv($len, $partes));
    for ($r = 0; $r < $len % $partes; $r++) {
        $sizes[$r]++;
    }
    $parts = [];
    $off = 0;
    for ($i = 0; $i < $partes; $i++) {
        $parts[] = trim(substr($texto, $off, $sizes[$i]));
        $off += $sizes[$i];
    }

    return $parts;
}

/**
 * @return array<string, list<array<string,mixed>>>
 */
function fadi_publicidad_bloques_por_slot($db, int $torneoId): array
{
    fadi_publicidad_bloques_ensure_schema($db);
    $out = [];
    foreach (fadi_publicidad_slot_keys() as $k) {
        $out[$k] = [];
    }
    $tid = (int) $torneoId;
    $sql = "SELECT b.*, u.slot, u.sort_order AS slot_sort
            FROM publicidad_bloques b
            INNER JOIN publicidad_bloque_ubicaciones u ON u.bloque_id = b.id
            WHERE b.activo = 1 AND (b.torneo_id IS NULL OR b.torneo_id = $tid)
            ORDER BY u.slot ASC, u.sort_order ASC, b.id ASC";
    $r = @$db->query($sql);
    if (!$r) {
        return $out;
    }
    while ($row = $r->fetch_assoc()) {
        $slot = (string) ($row['slot'] ?? '');
        if (isset($out[$slot])) {
            $out[$slot][] = $row;
        }
    }
    return $out;
}

function fadi_publicidad_viewport_class(array $row): string
{
    $pc = !empty($row['visible_pc']);
    $mob = !empty($row['visible_mobile']);
    if ($pc && $mob) {
        return '';
    }
    if ($pc && !$mob) {
        return 'd-none d-lg-block';
    }
    if (!$pc && $mob) {
        return 'd-lg-none';
    }
    return 'd-none';
}

function fadi_publicidad_href(array $row): string
{
    return 'notaweb.php?id=' . (int) $row['id'];
}

/** @return '1_1'|'1_2'|'1_3' */
function fadi_publicidad_nota_ratio_key(array $row): string
{
    $v = (string) ($row['nota_imagen_ratio'] ?? '1_1');
    return in_array($v, ['1_1', '1_2', '1_3'], true) ? $v : '1_1';
}

/**
 * HTML de un slot (varios bloques seguidos).
 */
function fadi_publicidad_slot_html(array $porSlot, string $slotKey): string
{
    if (empty($porSlot[$slotKey]) || !is_array($porSlot[$slotKey])) {
        return '';
    }
    $parts = [];
    foreach ($porSlot[$slotKey] as $row) {
        $vc = fadi_publicidad_viewport_class($row);
        $hrefRaw = fadi_publicidad_href($row);
        $href = htmlspecialchars($hrefRaw, ENT_QUOTES, 'UTF-8');
        $esPubliLogo = ($row['tipo'] ?? '') === 'publi';
        $img = trim((string) ($row['imagen_ruta'] ?? ''));
        $imgOk = $img !== '' && is_file(__DIR__ . '/../' . $img);

        if ($esPubliLogo) {
            $alt = htmlspecialchars(trim((string) ($row['titulo'] ?? '')) ?: 'Publicidad', ENT_QUOTES, 'UTF-8');
            $imgTag = '';
            if ($imgOk) {
                $imgTag = '<img src="' . htmlspecialchars($img, ENT_QUOTES, 'UTF-8') . '" alt="' . $alt . '" class="fadi-pub-banner__img fadi-pub-banner__img--logo" loading="lazy">';
            }
            if ($imgTag === '') {
                continue;
            }
            $wrapClass = 'fadi-pub-banner mb-3 fadi-pub-banner--logo-only' . ($vc !== '' ? ' ' . $vc : '');
            $parts[] = '<a href="' . $href . '" class="' . trim($wrapClass) . '">' . $imgTag . '</a>';
            continue;
        }

        $alt = htmlspecialchars(trim((string) ($row['titulo'] ?? '')) ?: 'Nota', ENT_QUOTES, 'UTF-8');
        $ratioKey = fadi_publicidad_nota_ratio_key($row);
        $tit = trim((string) ($row['titulo'] ?? ''));
        $sub = trim((string) ($row['subtitulo'] ?? ''));
        $desc = trim((string) ($row['descripcion'] ?? ''));
        $bodyHtml = '';
        if ($tit !== '') {
            $bodyHtml .= '<div class="fadi-pub-nota__tit">' . htmlspecialchars($tit, ENT_QUOTES, 'UTF-8') . '</div>';
        }
        if ($sub !== '') {
            $bodyHtml .= '<div class="fadi-pub-nota__sub">' . htmlspecialchars($sub, ENT_QUOTES, 'UTF-8') . '</div>';
        }
        if ($desc !== '') {
            $bodyHtml .= '<div class="fadi-pub-nota__desc">' . htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') . '</div>';
        }
        if ($bodyHtml === '' && !$imgOk) {
            continue;
        }
        $mediaHtml = '';
        if ($imgOk) {
            $imgTag = '<img src="' . htmlspecialchars($img, ENT_QUOTES, 'UTF-8') . '" alt="' . $alt . '" class="fadi-pub-nota__img" loading="lazy">';
            $mediaHtml = '<div class="fadi-pub-nota__media">' . $imgTag . '</div>';
        }
        $bodyInner = $bodyHtml . '<span class="fadi-pub-nota__ver">Ver nota…</span>';
        $inner = $mediaHtml . '<div class="fadi-pub-nota__body">' . $bodyInner . '</div>';
        $wrapClass = 'fadi-pub-banner fadi-pub-banner--nota fadi-pub-nota--r' . $ratioKey . ' mb-3' . ($vc !== '' ? ' ' . $vc : '');
        $parts[] = '<a href="' . $href . '" class="' . trim($wrapClass) . '">' . $inner . '</a>';
    }
    return implode('', $parts);
}

/** Reglas CSS para incrustar dentro de un bloque <style> existente (p. ej. index.php). */
function fadi_publicidad_index_css(): void
{
    echo <<<'CSS'
        .fadi-pub-banner {
            display: block;
            width: 100%;
            max-width: 100%;
            border-radius: 0.375rem;
            text-decoration: none !important;
            color: inherit;
        }
        /* Misma lógica que .info-box-digitalweb.same-size en index: alto fijo 150px, logo contenido */
        .fadi-pub-banner--logo-only {
            aspect-ratio: unset;
            height: 150px;
            min-height: 150px;
            max-height: 150px;
            overflow: hidden;
            position: relative;
            max-width: 100%;
            background: #fff;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            border: 1px solid rgba(0,0,0,0.06);
        }
        .fadi-pub-banner__img {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .fadi-pub-banner--logo-only .fadi-pub-banner__img--logo {
            object-fit: contain;
            object-position: center;
            padding: 0;
            box-sizing: border-box;
        }
        .fadi-pub-banner--nota {
            display: flex;
            flex-direction: row;
            align-items: flex-start;
            gap: 0.65rem;
            padding: 0.5rem 0.65rem;
            background: #f8f9fa;
            border: 1px solid rgba(0,0,0,0.08);
            box-shadow: 0 1px 3px rgba(0,0,0,0.06);
            overflow: visible;
            position: relative;
        }
        .fadi-pub-nota__media {
            flex-shrink: 0;
            width: 38%;
            max-width: 150px;
            position: relative;
            border-radius: 0.3rem;
            overflow: hidden;
            background: #e9ecef;
            align-self: flex-start;
        }
        .fadi-pub-nota--r1_1 .fadi-pub-nota__media { aspect-ratio: 1 / 1; max-width: 140px; }
        .fadi-pub-nota--r1_2 .fadi-pub-nota__media { aspect-ratio: 1 / 2; max-width: 120px; }
        .fadi-pub-nota--r1_3 .fadi-pub-nota__media { aspect-ratio: 1 / 3; max-width: 100px; }
        .fadi-pub-nota__img {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .fadi-pub-nota__body {
            flex: 1;
            min-width: 0;
            text-align: left;
            color: #212529;
            display: flex;
            flex-direction: column;
            align-items: stretch;
            justify-content: flex-start;
        }
        .fadi-pub-nota__tit {
            font-weight: 800;
            font-size: 0.86rem;
            line-height: 1.2;
            margin: 0;
            padding: 0;
            color: #212529;
        }
        .fadi-pub-nota__sub {
            font-size: 0.76rem;
            font-weight: 600;
            color: #1e3a5f;
            line-height: 1.3;
            margin: 0.2rem 0 0 0;
            padding: 0;
            letter-spacing: 0.01em;
        }
        .fadi-pub-nota__desc {
            font-size: 0.64rem;
            font-weight: 400;
            color: #6c757d;
            line-height: 1.45;
            margin: 0.45rem 0 0 0;
            padding: 0.4rem 0 0 0;
            border-top: 1px solid #dee2e6;
            display: -webkit-box;
            -webkit-line-clamp: 5;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .fadi-pub-nota__ver {
            display: block;
            margin-top: 0.4rem;
            text-align: right;
            font-size: 0.69rem;
            font-weight: 600;
            color: #0d6efd;
            text-decoration: underline;
            text-underline-offset: 2px;
        }
        @media (max-width: 575.98px) {
            .fadi-pub-banner--nota { flex-direction: column; align-items: stretch; }
            .fadi-pub-nota__media { width: 100%; max-width: 200px; margin-left: auto; margin-right: auto; }
            .fadi-pub-nota--r1_1 .fadi-pub-nota__media,
            .fadi-pub-nota--r1_2 .fadi-pub-nota__media,
            .fadi-pub-nota--r1_3 .fadi-pub-nota__media { max-width: 160px; }
        }
        .fadi-pub-banner:hover { filter: brightness(1.02); }
CSS;
}
