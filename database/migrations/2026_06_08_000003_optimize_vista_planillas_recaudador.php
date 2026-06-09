<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE VIEW vista_planillas_recaudador AS
SELECT
    CONCAT(c.id_cliente, '-', cr.id_credito) AS id_unico,
    c.id_cliente,
    CONCAT(c.nombre, ' ', c.apellido) AS cliente_completo,
    c.celular AS telefono,
    cr.id_credito,
    cr.valor_credito,
    cr.saldo_actual,
    cr.numero_cuotas,
    cr.valor_cuota,
    cr.fecha_credito,
    cr.fecha_proximo_pago,
    cr.fecha_vencimiento,
    cr.id_ruta,
    cr.es_adicional,
    cr.porcentaje_interes,
    CASE
        WHEN cr.es_adicional = 1 THEN cr.porcentaje_interes
        ELSE cr.valor_cuota
    END AS cuota_real,
    ultimo_abono.ultima_fecha_pago,
    ultimo_abono.ultimo_monto_pagado,
    COALESCE(abonos_totales.total_abonos, 0) AS total_abonos,
    r.nombre AS ruta,
    recaudadores.recaudador,
    recaudadores.id_recaudador,
    CASE
        WHEN cr.saldo_actual <= 0 THEN 'PAGADO'
        WHEN cr.saldo_actual > 0 AND DATEDIFF(CURRENT_DATE, cr.fecha_vencimiento) > 0 THEN 'MOROSO'
        ELSE 'AL DÍA'
    END AS estado_credito,
    CASE
        WHEN cr.es_adicional = 1 THEN 'ADICIONAL'
        ELSE 'REGULAR'
    END AS tipo_credito,
    CASE
        WHEN cr.saldo_actual <= 0 THEN 0
        WHEN cr.fecha_vencimiento IS NULL THEN 0
        WHEN DATEDIFF(CURRENT_DATE, cr.fecha_vencimiento) > 0 THEN DATEDIFF(CURRENT_DATE, cr.fecha_vencimiento)
        ELSE 0
    END AS dias_atraso
FROM clientes c
JOIN creditos cr ON cr.id_cliente = c.id_cliente
JOIN ruta r ON r.id_ruta = cr.id_ruta
JOIN (
    SELECT
        ur.id_ruta,
        GROUP_CONCAT(DISTINCT u.name ORDER BY u.name SEPARATOR ', ') AS recaudador,
        MIN(u.id) AS id_recaudador
    FROM usuario_ruta ur
    JOIN users u ON u.id = ur.user_id
    GROUP BY ur.id_ruta
) recaudadores ON recaudadores.id_ruta = r.id_ruta
LEFT JOIN (
    SELECT
        a.id_credito,
        SUM(a.monto_abono) AS total_abonos
    FROM abonos a
    GROUP BY a.id_credito
) abonos_totales ON abonos_totales.id_credito = cr.id_credito
LEFT JOIN (
    SELECT
        a.id_credito,
        a.fecha_pago AS ultima_fecha_pago,
        a.monto_abono AS ultimo_monto_pagado
    FROM abonos a
    LEFT JOIN abonos a_next
        ON a_next.id_credito = a.id_credito
       AND (
            a_next.fecha_pago > a.fecha_pago
            OR (a_next.fecha_pago = a.fecha_pago AND a_next.id_abono > a.id_abono)
       )
    WHERE a_next.id_abono IS NULL
) ultimo_abono ON ultimo_abono.id_credito = cr.id_credito
ORDER BY r.nombre, c.nombre
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE VIEW vista_planillas_recaudador AS
SELECT
    CONCAT(c.id_cliente, '-', cr.id_credito) AS id_unico,
    c.id_cliente,
    CONCAT(c.nombre, ' ', c.apellido) AS cliente_completo,
    c.celular AS telefono,
    cr.id_credito,
    cr.valor_credito,
    cr.saldo_actual,
    cr.numero_cuotas,
    cr.valor_cuota,
    cr.fecha_credito,
    cr.fecha_proximo_pago,
    cr.fecha_vencimiento,
    cr.id_ruta,
    cr.es_adicional,
    cr.porcentaje_interes,
    CASE
        WHEN cr.es_adicional = 1 THEN cr.porcentaje_interes
        ELSE cr.valor_cuota
    END AS cuota_real,
    (
        SELECT a.fecha_pago
        FROM abonos a
        WHERE a.id_credito = cr.id_credito
        ORDER BY a.fecha_pago DESC
        LIMIT 1
    ) AS ultima_fecha_pago,
    (
        SELECT a.monto_abono
        FROM abonos a
        WHERE a.id_credito = cr.id_credito
        ORDER BY a.fecha_pago DESC
        LIMIT 1
    ) AS ultimo_monto_pagado,
    (
        SELECT IFNULL(SUM(a.monto_abono), 0)
        FROM abonos a
        WHERE a.id_credito = cr.id_credito
    ) AS total_abonos,
    r.nombre AS ruta,
    GROUP_CONCAT(DISTINCT u.name ORDER BY u.name SEPARATOR ', ') AS recaudador,
    MIN(u.id) AS id_recaudador,
    CASE
        WHEN cr.saldo_actual <= 0 THEN 'PAGADO'
        WHEN cr.saldo_actual > 0 AND DATEDIFF(CURRENT_DATE, cr.fecha_vencimiento) > 0 THEN 'MOROSO'
        ELSE 'AL DÍA'
    END AS estado_credito,
    CASE
        WHEN cr.es_adicional = 1 THEN 'ADICIONAL'
        ELSE 'REGULAR'
    END AS tipo_credito,
    CASE
        WHEN cr.saldo_actual <= 0 THEN 0
        WHEN cr.fecha_vencimiento IS NULL THEN 0
        WHEN DATEDIFF(CURRENT_DATE, cr.fecha_vencimiento) > 0 THEN DATEDIFF(CURRENT_DATE, cr.fecha_vencimiento)
        ELSE 0
    END AS dias_atraso
FROM clientes c
JOIN creditos cr ON cr.id_cliente = c.id_cliente
JOIN ruta r ON r.id_ruta = cr.id_ruta
JOIN usuario_ruta ur ON ur.id_ruta = r.id_ruta
JOIN users u ON u.id = ur.user_id
GROUP BY
    c.id_cliente, cr.id_credito, c.nombre, c.apellido, c.celular,
    cr.valor_credito, cr.saldo_actual, cr.numero_cuotas, cr.valor_cuota,
    cr.fecha_credito, cr.fecha_proximo_pago, cr.fecha_vencimiento,
    cr.id_ruta, cr.es_adicional, cr.porcentaje_interes, r.nombre
ORDER BY r.nombre, c.nombre
SQL);
    }
};
