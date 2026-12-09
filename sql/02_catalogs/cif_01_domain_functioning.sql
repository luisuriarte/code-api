-- =============================================================================
-- CIF-AR · habilita domain_type = 'functioning' en os_catalog
-- =============================================================================
-- Estado: BORRADOR. No ejecutar sin aprobación explícita.
-- Norma: Disposición 648/2015 del ex Servicio Nacional de Rehabilitación
--        (anexo dictado 27/07/2015, publicado en el BO el 31/07/2015).
-- Requiere: sql/02_catalogs/origen_catalog_engine.sql ya aplicado.
-- Idempotente: se puede reejecutar.
--
-- Efecto: reemplaza el CHECK de domain_type por uno que agrega 'functioning'.
-- No inserta catálogos, releases ni ítems. No modifica datos existentes.
--
-- Contexto de diseño: docs/implementation/catalogo-cif-ar-modelo-y-pipeline.md
-- =============================================================================

BEGIN;

DO $$
DECLARE
    v_conname text;
BEGIN
    -- Elimina cualquier CHECK existente que mencione domain_type, sin depender
    -- del nombre autogenerado por PostgreSQL.
    FOR v_conname IN
        SELECT conname
          FROM pg_constraint
         WHERE conrelid = 'os_catalog'::regclass
           AND contype = 'c'
           AND pg_get_constraintdef(oid) LIKE '%domain_type%'
    LOOP
        EXECUTE format('ALTER TABLE os_catalog DROP CONSTRAINT %I', v_conname);
    END LOOP;

    ALTER TABLE os_catalog
        ADD CONSTRAINT os_catalog_domain_type_check
        CHECK (domain_type IN (
            'dental',
            'medical',
            'biochemical',
            'rehabilitation',
            'mental_health',
            'pharma',
            'terminology',
            'functioning'
        ));
END $$;

COMMIT;

-- =============================================================================
-- Verificación (post-commit)
-- =============================================================================

SELECT conname, pg_get_constraintdef(oid) AS definicion
  FROM pg_constraint
 WHERE conrelid = 'os_catalog'::regclass
   AND contype = 'c'
   AND pg_get_constraintdef(oid) LIKE '%domain_type%';
