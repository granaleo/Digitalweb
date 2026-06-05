<?php
/**
 * Definición de permisos del sistema
 * Cada permiso corresponde a un cuadro del panel de administración
 */

/** Permisos exclusivos de admin: nadie más puede tenerlos ni asignarlos (usuarios sí es asignable por admin) */
function getPermisosSoloAdmin() {
    return ['torneos', 'fixture', 'plantillas_fixture', 'audit_log'];
}

function getPermisosDisponibles() {
    return [
        'torneos' => 'Torneos',
        'clubes' => 'Clubes',
        'fichaje' => 'Fichaje',
        'editar_fichajes' => 'Editar fichajes',
        'listas_buena_fe' => 'Listas de Buena Fe',
        'planillas' => 'Ver carnets y planillas',
        'resultados' => 'Cargar resultados',
        'tablas' => 'Tablas de posiciones',
        'descuentos' => 'Manejo de descuentos',
        'boletines' => 'Boletines informativos y tribunal',
        'descargas' => 'Descargas (reglamento, planillas, etc.)',
        'listados' => 'Listados',
        'listados_admin' => 'Listados admin (reportes avanzados)',
        'publicidad' => 'Publicidad',
        'informes' => 'Informes árbitros',
        'informes_delegados' => 'Informes delegados',
        'plantillas_fixture' => 'Plantillas de fixture',
        'fixture' => 'Cargar fixture',
        'estadisticas' => 'Estadísticas',
        'backup_restore' => 'Backup / Restore',
        'usuarios' => 'Manejo de usuarios',
        'accesos_delegados' => 'Accesos de delegados',
        'audit_log' => 'Registro de auditoría',
        'arbitros' => 'Manejo de árbitros',
        'asignacion_arbitros' => 'Asignación de árbitros a partidos',
    ];
}
