-- Si una persona ya fichada como jugador en un club no te deja ficharla en OTRO club,
-- es porque la tabla tiene una clave única antigua. Ejecutá este script en tu base de datos.
-- Si da error "Can't DROP" es que ya tenés la clave correcta; si da "Duplicate key" al ADD, también.

USE liga_futbol_infantil;

-- Quitar clave única antigua (solo torneo + persona + función, sin club)
ALTER TABLE fichajes_torneo DROP INDEX unique_torneo_persona_funcion;

-- Agregar clave que permite mismo jugador en distintos clubes en el mismo torneo
ALTER TABLE fichajes_torneo ADD UNIQUE KEY unique_torneo_persona_funcion_club (torneo_id, persona_id, funcion, club_id);
