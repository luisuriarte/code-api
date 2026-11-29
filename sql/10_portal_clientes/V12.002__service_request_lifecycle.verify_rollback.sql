-- V12.002__service_request_lifecycle.verify_rollback.sql
-- Verificación posterior al down: tablas y columnas nuevas ausentes, solicitudes
-- conservadas. Solo lectura.

BEGIN READ ONLY;

DO $guard$
BEGIN
    IF current_database() NOT LIKE 'origen_codes_portal_clientes%' THEN
        RAISE EXCEPTION 'Verificación V12.002 requiere base aislada, no %', current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

-- Historial ausente (debe devolver 0).
SELECT count(*) AS historial_restante
FROM information_schema.tables
WHERE table_schema = 'os_customer' AND table_name = 'service_request_event';

-- Columnas aditivas eliminadas (debe devolver 0).
SELECT count(*) AS columnas_restantes
FROM information_schema.columns
WHERE table_schema = 'os_customer'
  AND table_name = 'service_request'
  AND column_name IN (
      'reference','information_request','information_answer',
      'information_requested_at','information_answered_at',
      'resolution_note','admin_actor_user_id'
  );

-- Solicitudes conservadas y con estado histórico (información).
SELECT status, count(*) AS total
FROM os_customer.service_request
GROUP BY status
ORDER BY status;

COMMIT;
