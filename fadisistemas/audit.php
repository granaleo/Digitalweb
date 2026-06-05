<?php
/**
 * Sistema de auditoría - Registro de operaciones
 * Registra quién hizo qué, cuándo y desde dónde
 */

require_once __DIR__ . '/includes/Database.php';

if (!function_exists('auditLog')) {
    /**
     * Registra una operación en el log de auditoría
     *
     * @param string $tipo_operacion alta|modificacion|baja|login|acceso
     * @param string $modulo fichaje|clubes|torneos|resultados|usuarios|accesos_delegados|fixture|descuentos|etc.
     * @param string|null $entidad Descripción breve: "Club X", "Torneo 2025", "Persona Juan Pérez"
     * @param string|null $detalle Datos adicionales, cambios realizados (opcional)
     */
    function auditLog($tipo_operacion, $modulo, $entidad = null, $detalle = null) {
        try {
            $db = Database::getInstance();
            $r = $db->query("SHOW TABLES LIKE 'audit_log'");
            if (!$r || $r->num_rows === 0) {
                return; // Tabla no existe aún
            }
        } catch (Exception $e) {
            return;
        }

        $usuario_tipo = 'usuario';
        $usuario_id = null;
        $usuario_nombre = 'Sistema';

        if (function_exists('esDelegado') && esDelegado()) {
            $usuario_tipo = isset($_SESSION['delegado_funcion']) && $_SESSION['delegado_funcion'] === 'representante' ? 'representante' : 'delegado';
            $usuario_nombre = isset($_SESSION['delegado_nombre']) ? $_SESSION['delegado_nombre'] : (ucfirst($usuario_tipo));
        } elseif (function_exists('esArbitro') && esArbitro()) {
            $usuario_tipo = 'arbitro';
            $usuario_nombre = isset($_SESSION['arbitro_nombre']) ? $_SESSION['arbitro_nombre'] : 'Árbitro';
        } elseif (function_exists('getUsuarioNombre') && isset($_SESSION['usuario_id'])) {
            $usuario_id = (int)$_SESSION['usuario_id'];
            $usuario_nombre = getUsuarioNombre();
        }
        $uid = ($usuario_id !== null && $usuario_id > 0) ? $usuario_id : 0;

        $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : null;
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr($_SERVER['HTTP_USER_AGENT'], 0, 500) : null;

        $stmt = $db->prepare("INSERT INTO audit_log (tipo_operacion, modulo, entidad, detalle, usuario_tipo, usuario_id, usuario_nombre, ip, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssisss",
            $tipo_operacion,
            $modulo,
            $entidad,
            $detalle,
            $usuario_tipo,
            $uid,
            $usuario_nombre,
            $ip,
            $ua
        );
        @$stmt->execute();
    }
}
