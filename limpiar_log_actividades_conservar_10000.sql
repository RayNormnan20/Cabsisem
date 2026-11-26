-- Mantiene los 10,000 registros con ID mas alto en log_actividades.
-- Antes de ejecutar, verifica que seleccionaste la base de datos correcta
-- y realiza una copia de seguridad.

START TRANSACTION;

-- Elimina todos los registros excepto los 10,000 mas recientes por ID.
DELETE FROM log_actividades
WHERE id NOT IN (
    SELECT id
    FROM (
        SELECT id
        FROM log_actividades
        ORDER BY id DESC
        LIMIT 10000
    ) AS ultimos_10000
);

-- Muestra cuantas filas se eliminaron y cuantas quedan.
SELECT ROW_COUNT() AS registros_eliminados;
SELECT COUNT(*) AS registros_restantes
FROM log_actividades;

COMMIT;
