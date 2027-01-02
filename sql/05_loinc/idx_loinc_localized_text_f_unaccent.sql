-- Índice trigram accent-insensitive para la búsqueda LOINC en Browse.
-- Requiere la extensión unaccent y la función IMMUTABLE f_unaccent(text)
-- (definida en sql/04_pmo/06_pmo_unaccent.sql).
--
-- Nota: CONCURRENTLY no puede ejecutarse dentro de un bloque BEGIN/COMMIT.
CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_llt_value_f_unaccent_trgm
    ON public.loinc_localized_text USING gin (public.f_unaccent(value) gin_trgm_ops);
