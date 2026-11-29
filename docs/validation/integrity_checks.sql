\echo === OBJETOS V12.001/V12.002 ===
SELECT table_name, column_name, data_type, character_maximum_length
FROM information_schema.columns
WHERE table_schema = 'os_customer'
  AND ((table_name IN ('organization', 'service_request')
        AND column_name IN ('tax_id_normalized', 'tax_id_cuit', 'tax_id_kind',
                            'tax_id_cuit_verified_at', 'status', 'information_request',
                            'information_answer', 'information_requested_at',
                            'information_answered_at', 'resolution_note', 'admin_actor_user_id'))
       OR table_name IN ('invoice_ninja_client_link', 'invoice_ninja_link_event',
                         'invoice_ninja_duplicate_review', 'invoice_ninja_review_candidate',
                         'service_request_event', 'service_request_item'))
ORDER BY table_name, ordinal_position;

\echo === RESTRICCIONES CHECK REALES ===
SELECT conrelid::regclass AS tabla, conname, pg_get_constraintdef(oid) AS definicion
FROM pg_constraint
WHERE connamespace = 'os_customer'::regnamespace
  AND contype = 'c'
  AND conrelid::regclass::text IN (
      'os_customer.organization', 'os_customer.service_request',
      'os_customer.service_request_event', 'os_customer.invoice_ninja_client_link',
      'os_customer.invoice_ninja_duplicate_review')
ORDER BY 1, 2;

\echo === FOREIGN KEYS ===
SELECT conrelid::regclass AS tabla, conname, pg_get_constraintdef(oid) AS definicion
FROM pg_constraint
WHERE connamespace = 'os_customer'::regnamespace AND contype = 'f'
  AND (conrelid::regclass::text LIKE 'os_customer.service_request%'
       OR conrelid::regclass::text LIKE 'os_customer.invoice_ninja%')
ORDER BY 1, 2;

\echo === INDICES ===
SELECT tablename, indexname, indexdef
FROM pg_indexes
WHERE schemaname = 'os_customer'
  AND (tablename LIKE 'service_request%'
       OR tablename LIKE 'invoice_ninja%')
ORDER BY tablename, indexname;

\echo === FUNCIONES Y TRIGGERS ===
SELECT p.proname, pg_get_functiondef(p.oid) AS definicion
FROM pg_proc p
JOIN pg_namespace n ON n.oid = p.pronamespace
WHERE n.nspname = 'os_customer'
  AND p.proname IN ('tax_id_kind_for', 'set_updated_at', 'service_request_status_changed')
ORDER BY p.proname;

SELECT event_object_table AS tabla, trigger_name, action_statement
FROM information_schema.triggers
WHERE trigger_schema = 'os_customer'
ORDER BY 1, 2;

\echo === SEGURIDAD: FUNCIONES ===
SELECT p.proname, p.prosecdef AS security_definer
FROM pg_proc p
JOIN pg_namespace n ON n.oid = p.pronamespace
WHERE n.nspname = 'os_customer' AND p.proname IN ('tax_id_kind_for', 'set_updated_at');

\echo === ACL POR TABLA (origen_customer) ===
SELECT relname AS tabla, relacl AS acl_tabla
FROM pg_class c
JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'os_customer'
  AND relname IN ('organization', 'service_request', 'service_request_event',
                  'service_request_item', 'invoice_ninja_client_link',
                  'invoice_ninja_link_event', 'invoice_ninja_duplicate_review',
                  'invoice_ninja_review_candidate', 'audit_log')
ORDER BY relname;

\echo === ACL POR COLUMNA ===
SELECT c.relname AS tabla, a.attname AS columna, a.attacl::text AS acl_columna
FROM pg_class c
JOIN pg_namespace n ON n.oid = c.relnamespace
JOIN pg_attribute a ON a.attrelid = c.oid AND a.attnum > 0 AND NOT a.attisdropped
WHERE n.nspname = 'os_customer'
  AND a.attacl IS NOT NULL
  AND c.relname IN ('organization', 'service_request', 'invoice_ninja_client_link',
                    'invoice_ninja_duplicate_review')
ORDER BY c.relname, a.attnum;

\echo === PRIVILEGIOS EFECTIVOS ===
SELECT has_schema_privilege('origen_customer', 'os_customer', 'USAGE') AS schema_usage,
       has_schema_privilege('origen_customer', 'os_customer', 'CREATE') AS schema_create,
       has_table_privilege('origen_customer', 'os_customer.service_request', 'INSERT') AS sr_insert,
       has_table_privilege('origen_customer', 'os_customer.service_request', 'UPDATE') AS sr_update_tabla,
       has_table_privilege('origen_customer', 'os_customer.service_request', 'DELETE') AS sr_delete,
       has_sequence_privilege('origen_customer', 'os_customer.service_request_id_seq', 'USAGE') AS seq_usage;

SELECT sequence_name, has_sequence_privilege('origen_customer', 'os_customer.' || sequence_name, 'USAGE') AS usage
FROM information_schema.sequences
WHERE sequence_schema = 'os_customer'
  AND sequence_name IN ('service_request_event_id_seq', 'invoice_ninja_link_event_id_seq',
                        'invoice_ninja_review_candidate_id_seq')
ORDER BY sequence_name;

\echo === UNICIDAD Y LONGITUDES ===
SELECT count(*) AS columnas_ciclo_menores_a_30
FROM information_schema.columns
WHERE table_schema = 'os_customer'
  AND ((table_name = 'service_request' AND column_name = 'status')
       OR (table_name = 'service_request_event' AND column_name IN ('from_status', 'to_status')))
  AND character_maximum_length < 30;

-- Debe devolver 0: ninguna columna del ciclo V12.002 puede truncar
-- 'additional_information_required' (30 caracteres).

SELECT conname, pg_get_constraintdef(oid) AS definicion
FROM pg_constraint
WHERE connamespace = 'os_customer'::regnamespace AND contype = 'u'
  AND conrelid::regclass::text IN ('os_customer.invoice_ninja_client_link',
                                  'os_customer.organization')
ORDER BY 1;
