<?php

declare(strict_types=1);

/**
 * 15 casos de la prioridad 1 UVR multicatálogo.
 *
 * Se ejecuta sin PostgreSQL: valida invariantes de los artefactos y la lógica
 * PHP de elegibilidad/estados/filtros. Las comprobaciones contra la base
 * quedar documented en `verificacion_uvr_multicatalogo_prioridad1.sql`.
 *
 * Uso: php tests/uvr_multicatalog_cases.php
 */

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        return $value === false || $value === null ? $default : $value;
    }
}

require_once $root . '/portal/Admin/UvrGovernanceService.php';

use OrigenSalud\Portal\Admin\UvrGovernanceService;

$checks = 0;
$failures = [];
$check = static function (bool $ok, string $message) use (&$checks, &$failures): void {
    $checks++;
    if (!$ok) {
        $failures[] = $message;
    }
};

$migration = (string) file_get_contents($root . '/sql/08_arquitectura/uvr_multicatalogo_prioridad1.sql');
$eligibility = (string) file_get_contents($root . '/sql/08_arquitectura/uvr_elegibilidad_catalogos.sql');
$refRepo = (string) file_get_contents($root . '/portal/Repositories/CatalogReferenceRepository.php');
$uvrRepo = (string) file_get_contents($root . '/portal/Repositories/UvrRepository.php');
$governance = (string) file_get_contents($root . '/portal/Admin/UvrGovernanceService.php');
$publicRepo = (string) file_get_contents($root . '/portal/Repositories/UvrPublicRepository.php');
$browseView = (string) file_get_contents($root . '/portal/Views/partials/browse/detail/uvr.php');
$adminView = (string) file_get_contents($root . '/portal/Views/admin/uvr/index.php');
$controller = (string) file_get_contents($root . '/portal/Controllers/AdminUvrController.php');

// C1. Catálogos canónicos y precedencia declarada.
$check(
    str_contains($migration, "IN ('nn-pmo', 'dentar-pr', 'oftar-pr')")
        && str_contains($eligibility, "IN ('dentar-pr', 'nn-pmo', 'oftar-pr')"),
    'C1: nn-pmo, dentar-pr y oftar-pr quedan habilitados con precedencia explícita.'
);

// C2. Diagnósticos y no valorables no se habilitan por catálogo.
$check(
    !str_contains($migration, "'dentar-dx'")
        && !str_contains($migration, "'oftar-dx'")
        && !str_contains($migration, "'dentar-an'")
        && !str_contains($migration, "'oftar-an'")
        && !str_contains($migration, "'nbu'")
        && !str_contains($migration, "'imagenes-ar'"),
    'C2: diagnósticos, anatomía, insumos y complementos no se habilitan como catálogo UVR.'
);

// C3. Elegibilidad centralizada sin lista negra hardcodeada.
$check(
    str_contains($refRepo, 'uvrEligibleCatalogs()')
        && str_contains($refRepo, 'isUvrEligible(string $code): bool')
        && str_contains($refRepo, 'JOIN public.os_uvr_eligible_catalog')
        && !str_contains($refRepo, '$excluded = ['),
    'C3: la elegibilidad sigue centralizada en os_uvr_eligible_catalog.'
);

// C4. No se fusiona por similitud: solo vínculos gobernados.
$check(
    str_contains($migration, 'JOIN public.os_prestacion_codigo pc')
        && str_contains($migration, "pc.correspondence_type IN ('corresponding', 'equivalent')")
        && !preg_match('/\bILIKE\b|\bsimilarity\b|\bLOWER\s*\(/i', $migration),
    'C4: la vista de trabajo usa vínculos gobernados, no similitud textual.'
);

// C5. Estados: approved/deprecated participan; no confirmadas, no.
$check(
    str_contains($migration, "pc.review_status IN ('approved', 'deprecated')")
        && str_contains($migration, 'link_review_status')
        && str_contains($migration, 'valuation_review_status')
        && str_contains($migration, "p.prestation_type <> 'diagnostic_procedure'"),
    'C5: estados approved/deprecated participan, se exponen ambos estados y se excluyen diagnósticos.'
);

// C6. narrower/broader/related sin propagación automática.
$check(
    str_contains($migration, "pc.correspondence_type IN ('corresponding', 'equivalent')")
        && !str_contains($migration, "'narrower'")
        && !str_contains($migration, "'broader'")
        && !str_contains($migration, "'related'"),
    'C6: narrower/broader/related no propagan valoración automáticamente.'
);

// C7. Código original + catálogo + canónica conservados.
$check(
    str_contains($migration, 'i.permanent_code AS original_code')
        && str_contains($migration, 'cat.code AS catalog_code')
        && str_contains($migration, 'p.code AS prestacion_code'),
    'C7: la vista conserva catálogo, código original y prestación canónica.'
);

// C8. Valores derivados, no inventados ni almacenados.
$check(
    str_contains($migration, 'JOIN public.v_os_uvr_prestacion_total t')
        && str_contains($migration, 't.total_uvr')
        && !preg_match('/\bINSERT\s+INTO\s+public\.os_uvr_prestacion_component\b/i', $migration),
    'C8: los componentes/total se leen del motor UVR; la migración no carga valores.'
);

// C9. Autoría, validación, versión y vigencia visibles en admin.
$check(
    str_contains($migration, 'calculated_by_user_id')
        && str_contains($migration, 'approved_by_user_id')
        && str_contains($migration, 'v.version_tag')
        && str_contains($migration, 'v.valid_from')
        && str_contains($migration, 'v.valid_to')
        && str_contains($adminView, 'col_validity'),
    'C9: admin muestra autoría, validación, versión y vigencia desde la vista gobernada.'
);

// C10. Sin N+1: una consulta para la lista y una para códigos originales.
$check(
    str_contains($uvrRepo, 'function multiCatalogWork(')
        && str_contains($uvrRepo, 'catalog_code IN (')
        && str_contains($uvrRepo, 'function originalCodesForValuations(')
        && str_contains($uvrRepo, 'valuation_id IN ('),
    'C10: la lista y los códigos originales se resuelven con consultas por lote.'
);

// C11. Filtros admin disponibles y aplicación real de la lógica.
$check(
    str_contains($adminView, 'name="catalog"')
        && str_contains($adminView, 'name="specialty"')
        && str_contains($adminView, 'name="review_status"')
        && str_contains($adminView, 'name="link_status"')
        && str_contains($adminView, 'name="version"')
        && str_contains($adminView, 'name="original_code"')
        && str_contains($adminView, 'name="canonical_code"')
        && str_contains($adminView, 'name="only_pending"')
        && str_contains($controller, 'UvrGovernanceService::filterValuations'),
    'C11: los ocho filtros admin están presentes y se aplican en el controlador.'
);

$rows = [
    [
        'valuation_id' => 1,
        'catalog_code' => 'nn-pmo',
        'original_codes_label' => 'nn-pmo:NN-420101',
        'scope' => 'medical',
        'review_status' => 'approved',
        'link_review_status' => 'approved',
        'version_tag' => '2026-v1',
        'profile_version' => '2026-v1',
        'original_code' => 'NN-420101',
        'prestacion_code' => 'NN-420101',
        'prestacion_name' => 'Consulta médica',
        'profile_code' => 'NN-PMO-2026-V1',
        'source_reference' => 'Nomenclador Nacional 2026',
        'published_at' => '',
    ],
    [
        'valuation_id' => 2,
        'catalog_code' => 'oftar-pr',
        'original_codes_label' => 'oftar-pr:305111',
        'scope' => 'diagnostic',
        'review_status' => 'published',
        'link_review_status' => 'deprecated',
        'version_tag' => '2026-v1',
        'profile_version' => '2026-v2',
        'original_code' => '305111',
        'prestacion_code' => 'OCT-305111',
        'prestacion_name' => 'Oct',
        'profile_code' => 'OFTAR-PR-2026-V1',
        'source_reference' => 'Acta U7',
        'published_at' => '2026-01-01 00:00:00+00',
    ],
];
$filtered = UvrGovernanceService::filterValuations($rows, [
    'catalog' => 'oftar-pr',
    'specialty' => 'diagnostic',
    'review_status' => 'published',
    'link_status' => 'deprecated',
    'version' => '2026-v2',
    'original_code' => '305111',
    'canonical_code' => 'OCT-305111',
    'q' => 'acta u7',
]);
$check(
    count($filtered) === 1 && (int) ($filtered[0]['valuation_id'] ?? 0) === 2,
    'C12: los filtros combinados devuelven solo la valoración coherente.'
);
$pending = UvrGovernanceService::filterValuations($rows, ['only_pending' => true]);
$check(
    count($pending) === 1 && (int) ($pending[0]['valuation_id'] ?? 0) === 1,
    'C13: el filtro de pendientes excluye valoraciones publicadas.'
);

// C14. Browse solo publicado + vigente y sin cambio de contrato HTTP.
$check(
    str_contains($publicRepo, 'published_at IS NOT NULL')
        && str_contains($publicRepo, '(valid_from IS NULL OR valid_from <= CURRENT_DATE)')
        && str_contains($publicRepo, '(valid_to IS NULL OR valid_to >= CURRENT_DATE)')
        && str_contains($publicRepo, 'DIAGNOSIS_CATALOGS')
        && str_contains($browseView, 'uvr_published_authority')
        && str_contains($browseView, 'uvr_published_state'),
    'C14: Browse exige publicado y vigente, excluye diagnósticos y muestra autoridad/estado.'
);

// C15. SQL aditivo, versionado y verificable.
$verify = (string) file_get_contents($root . '/sql/08_arquitectura/verificacion_uvr_multicatalogo_prioridad1.sql');
$migrationStatements = preg_replace('/^--.*$/m', '', $migration);
$check(
    str_contains($migration, 'BEGIN;') && str_contains($migration, 'COMMIT;')
        && !preg_match('/\bDROP\s+(TABLE|COLUMN)\b|\bTRUNCATE\b|\bDELETE\s+FROM\b/i', $migrationStatements)
        && !str_contains($migration, 'ALTER DEFAULT PRIVILEGES')
        && str_contains($migration, 'REVOKE ALL PRIVILEGES ON TABLE public.v_os_uvr_multicatalog_work FROM origen_admin')
        && str_contains($verify, 'BEGIN READ ONLY;')
        && str_contains($verify, 'ROLLBACK;'),
    'C15: la migración es transaccional/aditiva y existe verificador read-only.'
);

if ($failures !== []) {
    fwrite(STDERR, "FALLOS (" . count($failures) . " de $checks):\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, ' - ' . $failure . "\n");
    }
    exit(1);
}

echo "OK: $checks comprobaciones (15 casos UVR multicatálogo).\n";
