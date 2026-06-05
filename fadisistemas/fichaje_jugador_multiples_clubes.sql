-- Permitir que un jugador esté fichado en varios clubes en el mismo torneo.
-- Se reemplaza la clave única (torneo, persona, función) por (torneo, persona, función, club).
-- Así una persona puede ser jugador en Club A y jugador en Club B.

USE liga_futbol_infantil;

ALTER TABLE fichajes_torneo
  DROP INDEX unique_torneo_persona_funcion,
  ADD UNIQUE KEY unique_torneo_persona_funcion_club (torneo_id, persona_id, funcion, club_id);

-- Nota: para árbitros (club_id NULL), la aplicación debe evitar duplicados (una persona solo una vez como árbitro por torneo).
