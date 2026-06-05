-- Jugadores excluidos de la planilla de juego (solo de esta planilla, no del fichaje).
-- Ejecutar después de planilla_juego_migracion.sql

CREATE TABLE IF NOT EXISTS planilla_excluidos (
  planilla_partido_id INT UNSIGNED NOT NULL,
  fichaje_id INT UNSIGNED NOT NULL COMMENT 'fichajes_torneo.id del jugador excluido',
  PRIMARY KEY (planilla_partido_id, fichaje_id),
  KEY fk_excluidos_planilla (planilla_partido_id),
  KEY fk_excluidos_fichaje (fichaje_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
