<?php
/**
 * Opciones clave/valor del sitio público (portada, etc.).
 */
declare(strict_types=1);

const FADI_SITIO_OPT_INDEX_PROT_COPIA = 'index_proteccion_copia';

/**
 * @param object $db mysqli o wrapper con query(string), escape(string)
 */
function fadi_sitio_opciones_ensure_schema($db): void
{
    @$db->query("CREATE TABLE IF NOT EXISTS sitio_opciones (
        clave VARCHAR(64) NOT NULL,
        valor TEXT NULL,
        PRIMARY KEY (clave)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function fadi_sitio_opcion_get($db, string $clave, string $default = ''): string
{
    fadi_sitio_opciones_ensure_schema($db);
    $c = $db->escape($clave);
    $r = @$db->query("SELECT valor FROM sitio_opciones WHERE clave = '$c' LIMIT 1");
    if ($r && $r->num_rows > 0) {
        $row = $r->fetch_assoc();

        return (string) ($row['valor'] ?? $default);
    }

    return $default;
}

function fadi_sitio_opcion_set($db, string $clave, string $valor): bool
{
    fadi_sitio_opciones_ensure_schema($db);
    $c = $db->escape($clave);
    $v = $db->escape($valor);
    $sql = "INSERT INTO sitio_opciones (clave, valor) VALUES ('$c', '$v')
            ON DUPLICATE KEY UPDATE valor = VALUES(valor)";

    return (bool) @$db->query($sql);
}

/** @return array<string, string> valor => etiqueta */
function fadi_index_proteccion_copia_labels(): array
{
    return [
        'off' => 'Desactivado (copiar con normalidad)',
        'tabla_resultados' => 'Solo la tabla de resultados completos de la fecha',
        'pagina_completa' => 'Toda la página de inicio',
    ];
}

/** @return string off|tabla_resultados|pagina_completa */
function fadi_index_proteccion_copia_normalizar(string $raw): string
{
    $allowed = ['off', 'tabla_resultados', 'pagina_completa'];

    return in_array($raw, $allowed, true) ? $raw : 'off';
}

/** @return string off|tabla_resultados|pagina_completa */
function fadi_index_proteccion_copia_leer($db): string
{
    $v = fadi_sitio_opcion_get($db, FADI_SITIO_OPT_INDEX_PROT_COPIA, 'off');

    return fadi_index_proteccion_copia_normalizar($v);
}
