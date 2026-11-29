-- V12.002__service_request_lifecycle.verify.sql
-- Verificación de solo lectura. Todas las consultas deben devolver lo indicado.

BEGIN READ ONLY;

DO $guard$
BEGIN
    IF current_database() NOT LIKE 'origen_codes_portal_clientes%' THEN
        RAISE EXCEPTION 'Verificación V12.002 requiere base aislada, no %', current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

-- 1. Historial presente (debe devolver 1).
SELECT count(*) AS historial_presente
FROM information_schema.tables
WHERE table_schema = 'os_customer' AND table_name = 'service_request_event';

-- 2. Campos de ciclo presentes (debe devolver 7).
SELECT column_name
FROM information_schema.columns
WHERE table_schema = 'os_customer'
  AND table_name = 'service_request'
  AND column_name IN (
      'reference','information_request','information_answer',
      'information_requested_at','information_answered_at',
      'resolution_note','admin_actor_user_id'
  )
ORDER BY column_name;

-- 3. Estados permitidos (seis canónicos más tres históricos de solo lectura).
SELECT pg_get_constraintdef(oid) AS definicion_estados
FROM pg_constraint
WHERE conrelid = 'os_customer.service_request'::regclass
  AND conname = 'service_request_status_check';

-- 4. Referencias legibles válidas (debe devolver 0).
SELECT count(*) AS referencias_invalidas
FROM os_customer.service_request
WHERE reference IS NOT NULL AND reference !~ '^SR-[A-Z0-9]{8}$';

-- 5. Visibilidad de notas (ninguna fila con nota interna visible al cliente).
SELECT count(*) AS notas_internas_visibles
FROM os_customer.service_request_event
WHERE visibility = 'client_visible' AND note ILIKE '%interna%';

COMMIT;
