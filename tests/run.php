<?php

declare(strict_types=1);

/**
 * Tests básicos sin dependencias externas (además del autoload de Symfony YAML,
 * ya presente en el proyecto).
 *
 * Uso: php tests/run.php
 */

use OrigenSalud\Api\Http\ApiException;
use OrigenSalud\Commercial\Cuit;
use OrigenSalud\Commercial\InvoiceNinjaClientProvisioner;
use OrigenSalud\Commercial\ServiceRequestLifecycle;
use OrigenSalud\CustomerPortal\Services\InvoiceNinja\MockInvoiceNinjaTransport;
use Symfony\Component\Yaml\Yaml;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
require_once $root . '/src/Commercial/Cuit.php';
require_once $root . '/src/Commercial/ServiceRequestLifecycle.php';
require_once $root . '/src/Commercial/InvoiceNinjaGateway.php';
require_once $root . '/src/Commercial/InvoiceNinjaClientProvisioner.php';
require_once $root . '/portal-clientes/Services/InvoiceNinja/InvoiceNinjaTransport.php';
require_once $root . '/portal-clientes/Services/InvoiceNinja/HttpInvoiceNinjaTransport.php';
require_once $root . '/portal-clientes/Services/InvoiceNinja/MockInvoiceNinjaTransport.php';
require_once $root . '/portal-clientes/Config.php';
require_once $root . '/portal-clientes/Services/Token.php';
require_once $root . '/portal-clientes/Services/SsoService.php';

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        return $value === false || $value === null ? $default : $value;
    }
}

$failures = [];
$checks = 0;

$check = static function (bool $condition, string $message) use (&$failures, &$checks): void {
    $checks++;
    if (!$condition) {
        $failures[] = $message;
    }
};

// 1. ApiException::internalError() existe y no expone mensajes internos.
$internal = ApiException::internalError();
$check($internal->status === 500, 'internalError() debe devolver HTTP 500.');
$check($internal->errorCode === 'internal_error', 'internalError() debe usar error_code internal_error.');
$check($internal->details === [], 'internalError() no debe incluir details.');
$check(
    !str_contains($internal->getMessage(), 'PDO') && !str_contains($internal->getMessage(), 'SQLSTATE'),
    'internalError() no debe filtrar mensajes de PDO/SQLSTATE.'
);

$serviceSource = (string) file_get_contents($root . '/api/services/TerminologySearchService.php');
$check(
    !str_contains($serviceSource, "internalError('Error al consultar el catálogo LOINC: '"),
    'La rama LOINC no debe concatenar $e->getMessage().'
);
$check(
    substr_count($serviceSource, 'ApiException::internalError()') === 7,
    'Deben existir siete ramas degradadas a internalError() sin argumentos.'
);

// 2. OpenAPI 3.1: YAML válido y todas las referencias internas resueltas.
$specPath = $root . '/docs/api/openapi-3.1.yaml';
$spec = Yaml::parseFile($specPath);
$check(($spec['openapi'] ?? null) === '3.1.0', 'La spec debe ser OpenAPI 3.1.0.');
$check(isset($spec['paths']['/health']), 'La spec debe documentar /health.');
$check(isset($spec['paths']['/v1/search']), 'La spec debe documentar /v1/search.');
$check(!isset($spec['paths']['/fhir/metadata']), 'La spec no debe documentar /fhir/* como implementado.');

$missingRefs = [];
$walk = static function ($node, string $path = '') use (&$walk, &$missingRefs, $spec): void {
    if (!is_array($node)) {
        return;
    }
    foreach ($node as $key => $value) {
        if ($key === '$ref' && is_string($value) && str_starts_with($value, '#/')) {
            $parts = array_slice(explode('/', $value), 1);
            $target = $spec;
            foreach ($parts as $part) {
                $part = str_replace('~1', '/', str_replace('~0', '~', $part));
                if (!is_array($target) || !array_key_exists($part, $target)) {
                    $missingRefs[] = $path . ' -> ' . $value;
                    continue 2;
                }
                $target = $target[$part];
            }
        }
        $walk($value, $path . '/' . $key);
    }
};
$walk($spec);
$check($missingRefs === [], 'Referencias OpenAPI sin resolver: ' . implode(', ', $missingRefs));

// 2b. Fase 2: los 17 desvíos del §13.2 quedan corregidos en la spec.
$specRaw = (string) file_get_contents($specPath);
$check(!str_contains($specRaw, 'format: uuid'), 'request_id no debe declararse UUID.');
$check(str_contains($specRaw, 'no es UUID'), 'La spec debe aclarar que request_id no es UUID.');
$check(!str_contains($specRaw, 'default: es-AR'), 'lang no debe usar es-AR como default; el real es es.');
$check(str_contains($specRaw, 'minLength: 2, maxLength: 80'), 'q debe declarar entre 2 y 80 caracteres.');
$check(str_contains($specRaw, '`OPTIONS` con `204`'), 'La spec debe documentar OPTIONS 204.');
$check(str_contains($specRaw, '`405` con `Allow'), 'La spec debe documentar 405 con Allow.');
$check(
    substr_count($specRaw, 'no se emite `404`') >= 3,
    'Las tres rutas de catálogos deben documentar 200 con data: [].'
);
$check(
    str_contains($specRaw, 'puede emitirse en cualquier operación'),
    'La spec debe documentar que 400 puede emitirse en más operaciones.'
);
$check(
    !str_contains($specRaw, 'enum: [troquel, alfabeta, kairos, gtin]'),
    'El sistema de identificador medicinal no debe restringirse a cuatro valores.'
);
$check(
    str_contains($specRaw, '^(?:[0-9]{2,6}|[0-9]{1,2}\\.[0-9]{1,2})$'),
    'La ruta PMO debe exigir al menos 2 dígitos cuando no lleva punto.'
);
$check(str_contains($specRaw, '^[A-Za-z][0-9]{2}'), 'CIE-10 debe admitir inicial en minúscula.');

$specSchemas = $spec['components']['schemas'] ?? [];
$specParams = $spec['components']['parameters'] ?? [];
$check(
    ($specParams['ConceptId']['name'] ?? null) === 'id',
    'El parámetro del alias /v1/concepts/{id} debe llamarse id, no sctid.'
);
$check(
    !isset($specSchemas['HealthEnvelope']['properties']['request_id']),
    'HealthEnvelope no debe incluir request_id en el body.'
);
$check(
    in_array('request_id', $specSchemas['ErrorEnvelope']['required'] ?? [], true),
    'ErrorEnvelope debe exigir request_id.'
);
$check(
    isset($specSchemas['Domain']['properties']['id'])
        && !isset($specSchemas['Domain']['properties']['code'])
        && !isset($specSchemas['Domain']['properties']['metadata']),
    'Domain debe usar id y label/description por idioma.'
);
$check(
    !isset($specSchemas['PaginationMeta']['properties']['total'])
        && isset($specSchemas['PaginationMeta']['properties']['page_counts']),
    'PaginationMeta no debe declarar total y sí page_counts.'
);
$check(
    !isset($specSchemas['SearchResult']['properties']['catalog'])
        && !isset($specSchemas['SearchResult']['properties']['effective_language'])
        && isset($specSchemas['SearchResult']['properties']['subtitle']),
    'SearchResult debe reflejar la salida real con domain/source/subtitle/kind.'
);
foreach ([
    'DomainQuery', 'AllFlag', 'Refset', 'Cie10Type', 'SnomedFilter', 'Cie10Filter',
    'Tipo', 'Alfabeta', 'Kairos', 'Gtin', 'Atc', 'Class', 'Status', 'System',
    'Capitulo', 'CoberturaCondicionada', 'Seccion',
] as $specParam) {
    $check(isset($specParams[$specParam]), 'Falta documentar el parámetro implementado ' . $specParam . '.');
}

// 2c. Segunda pasada de la Fase 2: parámetros por operación y textos derivados.
$check(
    !str_contains($specRaw, '`OPTIONS` con `204` y `Allow`'),
    'OPTIONS 204 no debe anunciar Allow: el código solo lo emite en 405.'
);
$check(
    ($specParams['Cie10Type']['schema']['enum'] ?? []) === ['diagnostico', 'procedimiento'],
    'cie10_type solo admite diagnostico o procedimiento.'
);
$operationParams = static function (string $path) use ($spec): array {
    $parameters = $spec['paths'][$path]['get']['parameters'] ?? [];
    $names = [];
    foreach ($parameters as $parameter) {
        if (is_array($parameter)) {
            $names[] = (string) ($parameter['$ref'] ?? $parameter['name'] ?? '');
        }
    }

    return $names;
};
foreach ([
    '/v1/pmo/practicas' => ['Q', 'Capitulo', 'CoberturaCondicionada', 'Limit', 'Offset'],
    '/v1/pmo/medicamentos' => ['Q', 'Atc', 'Limit', 'Offset'],
    '/v1/pmo/normativa' => ['Q', 'Seccion', 'Limit'],
    '/v1/concepts/search' => ['Refsets', 'Refset', 'Cie10Type'],
    '/v1/nomenclador' => ['Tipo'],
    '/v1/catalogs/{catalog_code}/items' => ['Offset'],
] as $operation => $requiredParams) {
    $presentParams = $operationParams($operation);
    foreach ($requiredParams as $requiredParam) {
        $check(
            in_array('#/components/parameters/' . $requiredParam, $presentParams, true)
                || in_array($requiredParam, $presentParams, true),
            'Falta documentar ' . $requiredParam . ' en ' . $operation . '.'
        );
    }
}
foreach (['es-AR', 'en', 'pt-BR'] as $locale) {
    $translationSource = (string) file_get_contents(
        $root . '/portal/translations/messages.' . $locale . '.yaml'
    );
    $deviationsStart = strpos($translationSource, 'divergences_title');
    $deviationsEnd = $deviationsStart === false
        ? false
        : strpos($translationSource, 'generate_title', $deviationsStart);
    $deviationsBlock = $deviationsStart !== false && $deviationsEnd !== false
        ? substr($translationSource, $deviationsStart, $deviationsEnd - $deviationsStart)
        : '';
    $check(
        $deviationsBlock !== ''
            && (str_contains($deviationsBlock, 'Fase 2') || str_contains($deviationsBlock, 'Phase 2'))
            && !str_contains($deviationsBlock, 'spec declara UUID')
            && !str_contains($deviationsBlock, 'spec declares UUID')
            && !str_contains($deviationsBlock, '200 caracteres')
            && !str_contains($deviationsBlock, '200 characters'),
        'Las traducciones de ' . $locale . ' deben reflejar los desvíos ya corregidos.'
    );
}

// 3. Artefactos SQL: sintaxis básica y prohibiciones del plan de migración.
$sqlDir = $root . '/sql/08_arquitectura';
$sqlFiles = array_values(array_filter(
    glob($sqlDir . '/*.sql') ?: [],
    static fn (string $f): bool => !str_contains(basename($f), 'verificacion_')
        && !str_contains(basename($f), 'correcion_')
        && !str_contains(basename($f), 'correccion_')
));
$check(
    count($sqlFiles) === 21,
    'Deben existir veintiún artefactos SQL propuestos (Fases 3, 5, 8, 10, 11, gestión UVR, elegibilidad UVR, multicatálogo UVR, gestión de catálogos, categorías clínicas, U7-B, publicación legacy, CRUD auditable de relaciones, catálogo kinesiología/fisioterapia y renombre KIN-PR).'
);
foreach ($sqlFiles as $file) {
    $sql = (string) file_get_contents($file);
    $name = basename($file);
    $check(str_starts_with(ltrim($sql), '--'), $name . ' debe comenzar con el aviso de no ejecución.');
    $check(str_contains($sql, 'BEGIN;') && str_contains($sql, 'COMMIT;'), $name . ' debe ser transaccional.');
    $check(!preg_match('/\bDROP\s+TABLE\b/i', $sql), $name . ' no debe DROP TABLE.');
    $check(!preg_match('/\bDROP\s+COLUMN\b/i', $sql), $name . ' no debe DROP COLUMN.');
    $check(!preg_match('/\bTRUNCATE\b/i', $sql), $name . ' no debe TRUNCATE.');
    $check(!preg_match('/\bDELETE\s+FROM\b/i', $sql), $name . ' no debe DELETE FROM.');
}

// 3a. U7-B/C/D: migración preparada, vista pública y panel sin catálogo fijo.
$u7Sql = (string) file_get_contents($sqlDir . '/uvr_transversal_prestaciones.sql');
foreach ([
    'os_prestacion',
    'os_prestacion_codigo',
    'os_uvr_profile',
    'os_uvr_profile_component',
    'os_uvr_prestacion_valuation',
    'os_uvr_prestacion_component',
] as $u7Table) {
    $check(
        str_contains($u7Sql, 'CREATE TABLE IF NOT EXISTS public.' . $u7Table),
        'U7-B debe crear ' . $u7Table . '.'
    );
}
$check(
    str_contains($u7Sql, 'CREATE OR REPLACE VIEW public.v_os_uvr_prestacion_public'),
    'U7-B debe crear la vista pública filtrada.'
);
$check(str_contains($u7Sql, 'importe_referencial'), 'U7-B debe derivar el importe referencial.');
$check(!str_contains($u7Sql, 'estimated_payment'), 'U7-B no debe exponer estimated_payment.');
$check(
    str_contains($u7Sql, "to_regprocedure('public.os_uvr_audit_trigger()')"),
    'U7-B debe verificar la función de auditoría con to_regprocedure.'
);
$check(
    !str_contains($u7Sql, "to_regclass('public.os_uvr_audit_trigger')"),
    'U7-B no debe tratar la función de auditoría como una relación.'
);
$check(str_contains($u7Sql, 'FROM PUBLIC'), 'U7-B debe revocar privilegios a PUBLIC.');
$check(str_contains($u7Sql, "to_regrole('origen_med')"), 'U7-B debe conceder solo la vista al portal.');
$check(!preg_match('/\bGRANT\s+ALL\b/i', $u7Sql), 'U7-B no debe usar GRANT ALL.');
$u7Verify = (string) file_get_contents($sqlDir . '/verificacion_uvr_transversal.sql');
$check(
    str_contains($u7Verify, 'BEGIN READ ONLY;') && str_contains($u7Verify, 'ROLLBACK;'),
    'U7-B debe verificarse solo con BEGIN READ ONLY / ROLLBACK.'
);
$check(
    !str_contains($u7Verify, 'ORDER BY tabla::text'),
    'El verificador U7 no debe ordenar por un alias dentro de una expresión.'
);
$check(
    str_contains($u7Verify, 'ORDER BY conrelid::regclass::text'),
    'El verificador U7 debe ordenar usando la expresión de la columna.'
);
$u7PublicRepository = (string) file_get_contents(
    $root . '/portal/Repositories/UvrPublicRepository.php'
);
$check(
    str_contains($u7PublicRepository, 'public.v_os_uvr_prestacion_public'),
    'U7-D solo debe leer la vista pública.'
);
$check(
    str_contains($u7PublicRepository, 'to_regclass(:name)')
        && str_contains($u7PublicRepository, 'private static function hasView(string $view): bool'),
    'U7-D debe detectar cada vista antes de consultarla.'
);
$check(!str_contains($u7PublicRepository, 'estimated_payment'), 'U7-D no debe exponer estimated_payment.');
$check(
    str_contains($u7PublicRepository, '?string $externalCode = null')
    && str_contains($u7PublicRepository, "'btrim(external_code) = ' . \$placeholder")
    && str_contains($u7PublicRepository, "':external' : ':alternate'")
    && str_contains($u7PublicRepository, 'external_code, prestacion_code'),
    'U7-D debe resolver UVR también por external_code para procedimientos.'
);
$check(
    str_contains($u7PublicRepository, "preg_match('/^[a-z0-9][a-z0-9-]{1,49}$/', \$catalog) !== 1"),
    'U7-D debe validar el catálogo con la comparación correcta.'
);
$check(
    str_contains($u7PublicRepository, "implode(' AND ', \$conditions)")
    && !str_contains($u7PublicRepository, "WHERE catalog_code = '"),
    'U7-D debe armar las condiciones con parámetros ligados, nunca con literales.'
);
$check(
    str_contains($u7PublicRepository, "catalog_code <> :excluded")
    && str_contains($u7PublicRepository, "'dentar-dx'"),
    'U7-D debe permitir el mismo external_code en otro catálogo sin incluir dentar-dx.'
);
$check(
    str_contains($u7PublicRepository, "private const DIAGNOSIS_CATALOGS = ['dentar-dx', 'oftar-dx']")
        && str_contains($u7PublicRepository, 'in_array($catalog, self::DIAGNOSIS_CATALOGS, true)')
        && str_contains($u7PublicRepository, "'oftar-dx'")
        && str_contains($u7PublicRepository, 'catalog_code <> :excluded_oftar'),
    'U7-D debe bloquear UVR también en oftar-dx, no solo en dentar-dx.'
);
$check(
    str_contains($u7PublicRepository, 'array $alternateCodes = []')
    && str_contains($u7PublicRepository, "':alternate' . \$index"),
    'U7-D debe resolver UVR por los identificadores del Ítem, no solo por su código principal.'
);
$browseServiceSource = (string) file_get_contents($root . '/portal/Services/BrowseService.php');
$check(
    str_contains($browseServiceSource, "\$item['official_code'] ?? \$item['code']")
    && str_contains($browseServiceSource, 'publishedForItem(')
    && str_contains($browseServiceSource, '$externalCode')
    && str_contains($browseServiceSource, '$alternateCodes'),
    'El browser debe pasar el código externo y los identificadores al resolver UVR.'
);
$uvrProcedureVerifier = (string) file_get_contents(
    $root . '/sql/08_arquitectura/verificacion_uvr_procedimientos.sql'
);
$check(
    str_contains($uvrProcedureVerifier, 'BEGIN READ ONLY;')
    && str_contains($uvrProcedureVerifier, 'ROLLBACK;')
    && str_contains($uvrProcedureVerifier, 'btrim(external_code)'),
    'El verificador de UVR en procedimientos debe ser solo lectura y cubrir external_code.'
);
$uvrBrowseVerifier = (string) file_get_contents(
    $root . '/sql/08_arquitectura/verificacion_uvr_browse.sql'
);
$check(
    str_contains($uvrBrowseVerifier, 'BEGIN READ ONLY;')
    && str_contains($uvrBrowseVerifier, 'ROLLBACK;')
    && str_contains($uvrBrowseVerifier, 'v_os_uvr_valuation_public')
    && str_contains($uvrBrowseVerifier, 'DNT-PR-000001'),
    'El diagnóstico de UVR en Browse debe ser solo lectura y cubrir la vista legacy y el código DENTAR.'
);
$u7Service = (string) file_get_contents($root . '/portal/Admin/UvrGovernanceService.php');
$check(!str_contains($u7Service, 'private const CATALOG_CODE'), 'U7-C no debe fijar un catálogo único.');
$check(str_contains($u7Service, 'LEGACY_CATALOG_CODE'), 'U7-C debe conservar el legado como fallback.');
$check(
    substr_count($u7Service, 'CatalogReferenceRepository::uvrCatalogs()') >= 2,
    'El selector y la validación de propuestas deben usar los catálogos UVR gobernados.'
);
$check(
    str_contains($u7Service, 'function isUvrCatalog('),
    'La validación legacy debe aceptar cualquier catálogo UVR gobernado.'
);
$u7ControllerSource = (string) file_get_contents($root . '/portal/Controllers/AdminUvrController.php');
$check(
    str_contains($u7ControllerSource, 'CatalogGovernanceRepository::catalogCodeForItem'),
    'El deep link histórico debe resolver el catálogo del código elegido.'
);
$u7CatalogRepo = (string) file_get_contents($root . '/portal/Repositories/CatalogReferenceRepository.php');
$check(
    str_contains($u7CatalogRepo, 'function uvrCatalogs()'),
    'Debe existir el listado gobernado de catálogos UVR.'
);
$uvrEligibilitySql = (string) file_get_contents($root . '/sql/08_arquitectura/uvr_elegibilidad_catalogos.sql');
$check(
    str_contains($u7CatalogRepo, 'JOIN public.os_uvr_eligible_catalog')
        && str_contains($u7CatalogRepo, 'product_role =')
        && !str_contains($uvrEligibilitySql, "'dentar-dx'"),
    'El selector UVR debe excluir diagnósticos y catálogos no prestacionales mediante os_uvr_eligible_catalog.'
);
$check(
    str_contains($u7CatalogRepo, 'JOIN public.os_uvr_eligible_catalog')
        && !str_contains($uvrEligibilitySql, "'oftar-dx'"),
    'El selector UVR debe excluir también oftar-dx por ser un catálogo de diagnósticos.'
);
$u7ProposalViewSource = (string) file_get_contents($root . '/portal/Views/admin/uvr/proposals.php');
foreach (['extracted_values', 'new_values', 'select_item'] as $u7Key) {
    $check(
        str_contains($u7ProposalViewSource, 'admin.uvr.' . $u7Key),
        'La vista UVR debe usar la clave ' . $u7Key . '.'
    );
}
$check(
    str_contains($u7ProposalViewSource, 'selectedVersions')
    && str_contains($u7ProposalViewSource, 'onchange="this.form.submit()"'),
    'El listado UVR debe cargar los valores extraídos en el card derecho.'
);
$check(
    str_contains($u7ProposalViewSource, "admin.uvr.edit_definition")
    && str_contains($u7ProposalViewSource, "'edit' => \$itemId")
    && str_contains($u7ProposalViewSource, "'catalog.edit_draft'"),
    'La propuesta UVR debe ofrecer la edición gobernada de la definición.'
);
$catalogDetailSource = (string) file_get_contents($root . '/portal/Repositories/CatalogRepository.php');
$check(
    str_contains($catalogDetailSource, 'private static function latestClinicalField(')
    && str_contains($catalogDetailSource, "'clinical_criteria'")
    && str_contains($catalogDetailSource, "'definition_review_status'"),
    'Browse debe mostrar definición y criterios clínicos publicados con su estado de revisión.'
);
$check(
    str_contains($catalogDetailSource, '$identifierPositions[$key]')
    && str_contains($catalogDetailSource, 'private static function dedupeRelations(')
    && str_contains($catalogDetailSource, 'private static function canonicalIdentifierSystem(')
    && str_contains($catalogDetailSource, "str_contains(\$slug, 'nomenclador')"),
    'Browse debe deduplicar identificadores y relaciones espejo del Nomenclador, unificando alias.'
);
$check(
    str_contains($catalogDetailSource, 'private static function dentarClinicalFields(')
    && str_contains($catalogDetailSource, 'dentar_concept_version')
    && str_contains($catalogDetailSource, "'review_status' => 'draft'"),
    'Browse debe mostrar criterios clínicos de la fuente DENTAR sin marcarlos como aprobados.'
);
$check(
    str_contains((string) file_get_contents($root . '/portal/Views/partials/browse/detail/concept.php'),
        'browse.definition_review_note'),
    'La ficha debe avisar cuando la definición editada aún no fue validada.'
);
foreach ([
    'index.php', 'compare.php', 'proposals.php', 'tasks.php', 'proposal.php',
] as $uvrCodeView) {
    $uvrCodeViewSource = (string) file_get_contents($root . '/portal/Views/admin/uvr/' . $uvrCodeView);
    $check(
        str_contains($uvrCodeViewSource, 'admin.uvr.col_code')
        && !str_contains($uvrCodeViewSource, 'ID interno:')
        && !str_contains($uvrCodeViewSource, 'text-ink-soft">#<?='),
        $uvrCodeView . ': la columna de código debe mostrar solo el código.'
    );
}
foreach (['es-AR', 'en', 'es', 'pt-BR'] as $cancelLocale) {
    $cancelMessages = (string) file_get_contents(
        $root . '/portal/translations/messages.' . $cancelLocale . '.yaml'
    );
    $check(
        preg_match('/^    cancel: /m', $cancelMessages) === 1,
        'La traducción ' . $cancelLocale . ' debe incluir la etiqueta admin.cancel.'
    );
}
foreach ([
    'catalogs/index.php', 'catalogs/item.php', 'catalogs/proposal.php',
    'uvr/proposals.php', 'uvr/proposal.php',
    'organizations.php', 'organization.php',
] as $cancelView) {
    $cancelViewSource = (string) file_get_contents($root . '/portal/Views/admin/' . $cancelView);
    $check(
        str_contains($cancelViewSource, "t('admin.cancel')")
        && str_contains($cancelViewSource, 'ui-btn-ghost'),
        $cancelView . ': todo formulario de alta o edición debe tener un botón Cancelar.'
    );
}
$u7Controller = (string) file_get_contents($root . '/portal/Controllers/AdminUvrController.php');
$check(
    str_contains($u7Controller, "'selectedVersions' => \$selectedVersions"),
    'El controlador UVR debe propagar las versiones del código elegido.'
);
foreach ([
    'prestacion_id', 'profile_id', 'proposalCatalog',
    'visibleCatalogCodes', 'requireAnyCatalog', 'anyVisible',
    'UvrRepository::prestaciones() !== []', 'UvrRepository::profiles() !== []',
] as $u7ServiceToken) {
    $check(str_contains($u7Service, $u7ServiceToken), 'U7-C debe gestionar ' . $u7ServiceToken . '.');
}
$u7ProposalView = (string) file_get_contents($root . '/portal/Views/admin/uvr/proposals.php');
foreach (['service_item_id', 'prestacion_id', 'profile_id'] as $u7FormField) {
    $check(
        str_contains($u7ProposalView, 'name="' . $u7FormField . '"'),
        'U7-C debe enviar ' . $u7FormField . ' en la propuesta.'
    );
}

$uvrSql = (string) file_get_contents($sqlDir . '/fase6_uvr.sql');
$check(str_contains($uvrSql, "component_type IN (\n        'work', 'practice_expense', 'professional_liability'\n    )"), 'UVR debe conservar los tres componentes.');
$check(str_contains($uvrSql, 'total_uvr') || str_contains($uvrSql, 'COALESCE(c_work.value, 0)'), 'UVR debe derivar el total de los componentes.');
$check(!preg_match('/INSERT\s+INTO\s+os_uvr_(valuation|component|conversion|geo_index)/i', $uvrSql), 'No se deben cargar valores UVR.');

// 3b. Fase 1 del §16: infraestructura compartida y verificación SELECT-only.
$fase1Sql = (string) file_get_contents($sqlDir . '/fase1_infraestructura.sql');
foreach (['os_domain_registry', 'os_relation_kind', 'os_relation_type', 'os_review_state'] as $fase1Table) {
    $check(
        str_contains($fase1Sql, 'CREATE TABLE IF NOT EXISTS ' . $fase1Table),
        'Fase 1 debe crear ' . $fase1Table . '.'
    );
}
$fase1Domains = [
    'snomed', 'cie10', 'anmat', 'laboratorio', 'vacunas', 'odontologia',
    'prestaciones', 'programas', 'imagenes', 'nomenclador', 'vademecum', 'loinc',
];
$terminologySource = (string) file_get_contents($root . '/api/services/TerminologySearchService.php');
foreach ($fase1Domains as $fase1Domain) {
    $check(
        str_contains($fase1Sql, "('" . $fase1Domain . "',"),
        'Fase 1 debe sembrar el dominio ' . $fase1Domain . '.'
    );
    $check(
        str_contains($terminologySource, 'DOMAIN_' . strtoupper($fase1Domain)),
        'TerminologySearchService debe definir el dominio ' . $fase1Domain . '.'
    );
}
$check(
    substr_count($fase1Sql, 'TerminologySearchService::DOMAINS/DOMAIN_CATALOG') === 12
        && str_contains($fase1Sql, "mode IN ('full', 'catalog')"),
    'Fase 1 debe sembrar los 12 dominios reales conservando los modos full/catalog.'
);
$check(
    str_contains($fase1Sql, 'is_publication_allowed')
        && str_contains($fase1Sql, "('approved',") && str_contains($fase1Sql, "('published',"),
    'Fase 1 debe fijar qué estados de revisión permiten publicación.'
);
$check(
    str_contains($fase1Sql, "to_regclass('public.os_catalog_relation')")
        && str_contains($fase1Sql, 'SELECT DISTINCT r.relation_type'),
    'Fase 1 debe derivar los tipos de relación de la tabla real, sin inventar códigos.'
);
$check(
    str_contains($fase1Sql, 'REVOKE ALL PRIVILEGES')
        && str_contains($fase1Sql, 'FROM PUBLIC')
        && str_contains($fase1Sql, "to_regrole('origen_admin')"),
    'Fase 1 debe revocar los privilegios heredados del DEFAULT ACL de public.'
);
$fase1FixPath = $sqlDir . '/fase1_correcion_privilegios.sql';
$check(is_file($fase1FixPath), 'Debe existir el correctivo de privilegios de Fase 1.');
if (is_file($fase1FixPath)) {
    $fase1Fix = (string) file_get_contents($fase1FixPath);
    $check(
        str_contains($fase1Fix, 'REVOKE ALL PRIVILEGES')
            && str_contains($fase1Fix, 'FROM PUBLIC')
            && str_contains($fase1Fix, 'origen_admin'),
        'El correctivo debe revocar privilegios a origen_admin y PUBLIC.'
    );
}
$fase1VerifyPath = $sqlDir . '/verificacion_fase1.sql';
$check(is_file($fase1VerifyPath), 'Debe existir la verificación SELECT-only de Fase 1.');
if (is_file($fase1VerifyPath)) {
    $fase1Verify = (string) file_get_contents($fase1VerifyPath);
    $check(
        str_contains($fase1Verify, 'BEGIN READ ONLY;') && str_contains($fase1Verify, 'ROLLBACK;'),
        'La verificación de Fase 1 debe ser de solo lectura.'
    );
    $check(
        str_contains($fase1Verify, 'os_domain_registry')
            && str_contains($fase1Verify, 'os_catalog_relation')
            && str_contains($fase1Verify, "grantee = 'origen_admin'"),
        'La verificación de Fase 1 debe comprobar dominios, invariante CDT y privilegios.'
    );
    $check(
        str_contains($fase1Verify, '603') && str_contains($fase1Verify, '333 CDT'),
        'La verificación de Fase 1 debe reflejar 603 relaciones (333 CDT + 270 Fase 9).'
    );
}

// 3c. Fase 3 del §16: D-31 y sembrado derivado de os_catalog_language.
$fase3Path = $sqlDir . '/fase3_i18n.sql';
$fase3VerifyPath = $sqlDir . '/verificacion_fase3.sql';
$check(is_file($fase3Path), 'Debe existir la migración de i18n de la Fase 3.');
$check(is_file($fase3VerifyPath), 'Debe existir la verificación de i18n de la Fase 3.');
if (is_file($fase3Path)) {
    $fase3Sql = (string) file_get_contents($fase3Path);
    $check(
        str_contains($fase3Sql, 'trg_ocm_invalidate_fr')
            && str_contains($fase3Sql, 'CREATE OR REPLACE TRIGGER')
            && str_contains($fase3Sql, 'approval_invalidated'),
        'Fase 3 debe instalar el trigger D-31 con el evento de invalidación.'
    );
    $check(
        str_contains($fase3Sql, 'INSERT INTO os_catalog_language')
            && str_contains($fase3Sql, 'ON CONFLICT (catalog_id, language_code) DO NOTHING')
            && str_contains($fase3Sql, 'coverage_status')
            && str_contains($fase3Sql, "'undetermined'"),
        'Fase 3 debe sembrar os_catalog_language de forma idempotente y sin inventar cobertura.'
    );
    $check(
        str_contains($fase3Sql, 'os_catalog_item_version')
            && str_contains($fase3Sql, 'NOT idi.is_source_only')
            && str_contains($fase3Sql, "COALESCE(d.language_code, 'es-AR')")
            && str_contains($fase3Sql, "WHEN 'es-AR' THEN 0"),
        'Fase 3 debe derivar idiomas seleccionables, priorizar es-AR en empates y usarla si no hay versiones.'
    );
    $check(
        !str_contains($fase3Sql, 'INSERT INTO os_language')
            && !str_contains($fase3Sql, 'INSERT INTO os_language_alias')
            && !preg_match('/\bSET\s+OS_IMPORT_MODE\b/i', $fase3Sql),
        'Fase 3 no debe reejecutar la siembra base ni cambiar OS_IMPORT_MODE.'
    );
    $check(
        !str_contains($fase3Sql, "'es-MX'") && !str_contains($fase3Sql, "'pt-BR'"),
        'Fase 3 no debe sembrar idiomas source-only ni del portal como default.'
    );
}
if (is_file($fase3VerifyPath)) {
    $fase3Verify = (string) file_get_contents($fase3VerifyPath);
    $check(
        str_contains($fase3Verify, 'BEGIN READ ONLY;') && str_contains($fase3Verify, 'ROLLBACK;'),
        'La verificación de Fase 3 debe ser de solo lectura.'
    );
    $check(
        str_contains($fase3Verify, 'trg_ocm_invalidate_fr')
            && str_contains($fase3Verify, 'is_default')
            && str_contains($fase3Verify, 'is_fallback')
            && str_contains($fase3Verify, 'is_source_only')
            && str_contains($fase3Verify, 'default_esperado'),
        'La verificación de Fase 3 debe comprobar D-31, cardinalidad D-13, idiomas activos y preferencia es-AR.'
    );
}
$fase3FixPath = $sqlDir . '/fase3_correcion_idioma_default.sql';
$check(is_file($fase3FixPath), 'Debe existir el correctivo de desempate de idioma de la Fase 3.');
if (is_file($fase3FixPath)) {
    $fase3Fix = (string) file_get_contents($fase3FixPath);
    $check(
        substr_count($fase3Fix, 'ON CONFLICT (catalog_id, language_code) DO UPDATE') === 4
            && str_contains($fase3Fix, 'BEGIN;') && str_contains($fase3Fix, 'COMMIT;'),
        'El correctivo debe aplicar cuatro intercambios ordenados de flags en una transacción.'
    );
    $check(
        str_contains($fase3Fix, 'dentar-an') && str_contains($fase3Fix, 'dentar-cl'),
        'El correctivo debe documentar los catálogos detectados en la ejecución del 2026-11-19.'
    );
}
$sqlReadme = (string) file_get_contents($sqlDir . '/README.md');
$check(str_contains($sqlReadme, 'verificacion_fase3.sql'), 'El README SQL debe documentar la Fase 3.');
$check(str_contains($sqlReadme, 'diferimiento M7'), 'El README SQL debe registrar el levantamiento del diferimiento M7.');
$check(str_contains($sqlReadme, 'fase3_correcion_idioma_default.sql'), 'El README SQL debe documentar el correctivo de desempate.');

// 3d. Fase 4 del §16: relaciones y mapeos generales (nombre histórico fase3).
$fase4Path = $sqlDir . '/fase3_relaciones_mapeos.sql';
$fase4VerifyPath = $sqlDir . '/verificacion_fase4.sql';
$check(is_file($fase4Path), 'Debe existir la migración de relaciones de la Fase 4.');
$check(is_file($fase4VerifyPath), 'Debe existir la verificación de relaciones de la Fase 4.');
if (is_file($fase4Path)) {
    $fase4Sql = (string) file_get_contents($fase4Path);
    $check(
        substr_count($fase4Sql, 'ADD COLUMN IF NOT EXISTS') === 13,
        'Fase 4 debe añadir 13 columnas aditivas a os_catalog_relation.'
    );
    $check(
        str_contains($fase4Sql, 'fk_ocr_source_catalog')
            && str_contains($fase4Sql, 'fk_ocr_relation_kind')
            && str_contains($fase4Sql, 'ck_ocr_validity')
            && str_contains($fase4Sql, 'idx_ocr_validity')
            && str_contains($fase4Sql, 'idx_ocr_kind'),
        'Fase 4 debe crear los constraints y los índices nuevos de forma idempotente.'
    );
    $check(
        str_contains($fase4Sql, 'CREATE TABLE IF NOT EXISTS os_mapping_metadata')
            && str_contains($fase4Sql, 'CREATE TABLE IF NOT EXISTS os_terminology_system_alias')
            && str_contains($fase4Sql, 'ON CONFLICT (alias_table, alias_system_code) DO NOTHING'),
        'Fase 4 debe crear las dos tablas de mapeos sin duplicar alias.'
    );
    $check(
        str_contains($fase4Sql, "ALTER TABLE os_concept_mapping\n    ALTER COLUMN review_status SET DEFAULT 'draft'"),
        'Fase 4 debe fijar el DEFAULT draft sin reescribir filas existentes.'
    );
    $check(
        str_contains($fase4Sql, 'REVOKE ALL PRIVILEGES ON TABLE')
            && str_contains($fase4Sql, 'FROM PUBLIC')
            && str_contains($fase4Sql, 'FROM origen_admin')
            && str_contains($fase4Sql, 'public.os_mapping_metadata')
            && str_contains($fase4Sql, 'public.os_terminology_system_alias'),
        'Fase 4 debe revocar el DEFAULT ACL sobre sus dos tablas nuevas.'
    );
    $check(
        str_contains($fase4Sql, 'RAISE EXCEPTION')
            && !str_contains($fase4Sql, 'DROP TABLE')
            && !str_contains($fase4Sql, 'DELETE FROM'),
        'Fase 4 debe validar sus prerrequisitos y no destruir objetos ni datos.'
    );
}
if (is_file($fase4VerifyPath)) {
    $fase4Verify = (string) file_get_contents($fase4VerifyPath);
    $check(
        str_contains($fase4Verify, 'BEGIN READ ONLY;') && str_contains($fase4Verify, 'ROLLBACK;'),
        'La verificación de Fase 4 debe ser de solo lectura.'
    );
    $check(
        str_contains($fase4Verify, '603 relaciones')
            && str_contains($fase4Verify, 'count(DISTINCT relation_type)')
            && str_contains($fase4Verify, 'relaciones_huerfanas')
            && str_contains($fase4Verify, "grantee IN ('origen_admin', 'PUBLIC')"),
        'La verificación de Fase 4 debe comprobar integridad, navegabilidad y privilegios.'
    );
}
$check(str_contains($sqlReadme, 'verificacion_fase4.sql'), 'El README SQL debe documentar la verificación de Fase 4.');
$check(str_contains($sqlReadme, 'Decisión 10'), 'El README SQL debe registrar la decisión 10 aprobada.');
$check(str_contains($sqlReadme, 'Fase 4 cerrada en base'), 'El README SQL debe registrar el cierre en base de la Fase 4.');
$architectureRaw = (string) file_get_contents($root . '/docs/architecture/propuesta-arquitectura-catalogos-sanitarios.md');
$check(
    str_contains($architectureRaw, 'Integración aprobada (Fase 4)')
        && str_contains($architectureRaw, 'Aprobada en Fase 4 (2026-11-19)'),
    'El documento de arquitectura debe registrar la decisión 10 como aprobada.'
);
$check(
    str_contains($architectureRaw, 'Fase 4 cerrada en base')
        && str_contains($architectureRaw, '603 de 603 relaciones resultaron')
        && str_contains($architectureRaw, 'navegables**, sin huérfanos'),
    'El documento de arquitectura debe registrar la ejecución y el cierre de Fase 4.'
);

// 3e. Fase 5 del §16: gestión, actores reales y auditoría append-only.
$fase5Path = $sqlDir . '/fase4_gobernanza.sql';
$fase5VerifyPath = $sqlDir . '/verificacion_fase5.sql';
$check(is_file($fase5Path), 'Debe existir la migración de gestión de la Fase 5.');
$check(is_file($fase5VerifyPath), 'Debe existir la verificación de gestión de la Fase 5.');
if (is_file($fase5Path)) {
    $fase5Sql = (string) file_get_contents($fase5Path);
    $check(
        str_contains($fase5Sql, 'CREATE TABLE IF NOT EXISTS os_governance_request')
            && str_contains($fase5Sql, 'CREATE TABLE IF NOT EXISTS os_governance_review')
            && str_contains($fase5Sql, 'CREATE TABLE IF NOT EXISTS os_governance_decision')
            && str_contains($fase5Sql, 'CREATE TABLE IF NOT EXISTS os_audit_log'),
        'Fase 5 debe crear las cuatro tablas de gestión sin sembrar datos.'
    );
    $check(
        substr_count($fase5Sql, 'BIGINT REFERENCES os_admin.app_user(id) ON DELETE SET NULL') === 4,
        'Fase 5 debe referenciar actores reales de os_admin.app_user en las cuatro tablas.'
    );
    $check(
        str_contains($fase5Sql, 'trg_os_audit_log_immutable')
            && str_contains($fase5Sql, 'BEFORE UPDATE OR DELETE ON os_audit_log')
            && str_contains($fase5Sql, 'RAISE EXCEPTION'),
        'Fase 5 debe hacer append-only la auditoría.'
    );
    $check(
        str_contains($fase5Sql, "NULLIF(current_setting('app.actor_id', TRUE), '')"),
        'Fase 5 debe tomar el actor real de app.actor_id, igual que D-31.'
    );
    $check(
        str_contains($fase5Sql, 'REVOKE ALL PRIVILEGES ON TABLE')
            && str_contains($fase5Sql, 'FROM PUBLIC')
            && str_contains($fase5Sql, 'FROM origen_admin')
            && substr_count($fase5Sql, 'public.os_governance_request') >= 2,
        'Fase 5 debe revocar el DEFAULT ACL sobre sus cuatro tablas nuevas.'
    );
    $check(
        str_contains($fase5Sql, 'evidence_reference TEXT NOT NULL')
            && str_contains($fase5Sql, "DEFAULT 'draft'")
            && str_contains($fase5Sql, "DEFAULT 'unreviewed'"),
        'Fase 5 debe exigir evidencia escrita y defaults editoriales seguros.'
    );
}
if (is_file($fase5VerifyPath)) {
    $fase5Verify = (string) file_get_contents($fase5VerifyPath);
    $check(
        str_contains($fase5Verify, 'BEGIN READ ONLY;') && str_contains($fase5Verify, 'ROLLBACK;'),
        'La verificación de Fase 5 debe ser de solo lectura.'
    );
    $check(
        str_contains($fase5Verify, "column_name = 'outcome'")
            && str_contains($fase5Verify, "column_name = 'review_status'"),
        'La verificación de Fase 5 debe comprobar review_status y outcome, no dos review_status.'
    );
    $check(
        str_contains($fase5Verify, 'confrelid = to_regclass(\'os_admin.app_user\')')
            && str_contains($fase5Verify, 'trg_os_audit_log_immutable')
            && str_contains($fase5Verify, "grantee IN ('origen_admin', 'PUBLIC')")
            && str_contains($fase5Verify, '(SELECT count(*) FROM os_catalog_relation)'),
        'La verificación de Fase 5 debe comprobar actores, auditoría, privilegios y regresión.'
    );
}
$check(str_contains($sqlReadme, 'verificacion_fase5.sql'), 'El README SQL debe documentar la verificación de Fase 5.');
$check(str_contains($sqlReadme, 'Fase 5 cerrada en base'), 'El README SQL debe registrar el cierre en base de la Fase 5.');
$check(
    str_contains($architectureRaw, 'Fase 5 cerrada en base')
        && str_contains($architectureRaw, '`os_audit_log` append-only')
        && str_contains($architectureRaw, '`REVOKE` por el `DEFAULT ACL`'),
    'El documento de arquitectura debe registrar la Fase 5 ejecutada y cerrada.'
);

// 3f. Fase 6 del §16: productos, presentaciones e identificadores (nombre histórico fase5).
$fase6Path = $sqlDir . '/fase5_productos.sql';
$fase6VerifyPath = $sqlDir . '/verificacion_fase6.sql';
$check(is_file($fase6Path), 'Debe existir la migración de productos de la Fase 6.');
$check(is_file($fase6VerifyPath), 'Debe existir la verificación de productos de la Fase 6.');
if (is_file($fase6Path)) {
    $fase6Sql = (string) file_get_contents($fase6Path);
    $check(
        str_contains($fase6Sql, 'CREATE TABLE IF NOT EXISTS os_concept')
            && str_contains($fase6Sql, 'CREATE TABLE IF NOT EXISTS os_product')
            && str_contains($fase6Sql, 'CREATE TABLE IF NOT EXISTS os_product_presentation')
            && str_contains($fase6Sql, 'CREATE TABLE IF NOT EXISTS os_product_identifiers')
            && str_contains($fase6Sql, 'CREATE TABLE IF NOT EXISTS os_regulatory_records'),
        'Fase 6 debe crear el modelo vacío de concepto, producto, presentación e identificadores.'
    );
    $check(
        str_contains($fase6Sql, "('GTIN',")
            && str_contains($fase6Sql, "('UDI',")
            && str_contains($fase6Sql, "('MANUFACTURER',")
            && str_contains($fase6Sql, "('fabricante',")
            && str_contains($fase6Sql, "('titular',")
            && str_contains($fase6Sql, "('importador',")
            && str_contains($fase6Sql, "('distribuidor',")
            && !preg_match('/INSERT\s+INTO\s+os_(concept|product|product_presentation|manufacturer)\b/i', $fase6Sql),
        'Fase 6 debe sembrar solo tipos y roles documentados, nunca productos ni fabricantes.'
    );
    $check(
        str_contains($fase6Sql, 'UNIQUE (presentation_id, identifier_type, identifier_value, valid_from)')
            && str_contains($fase6Sql, 'ck_os_product_identifier_validity'),
        'Fase 6 debe hacer la unicidad de identificadores por presentación y validar vigencia.'
    );
    $check(
        str_contains($fase6Sql, 'REVOKE ALL PRIVILEGES ON TABLE')
            && str_contains($fase6Sql, 'FROM PUBLIC')
            && str_contains($fase6Sql, 'FROM origen_admin'),
        'Fase 6 debe revocar el DEFAULT ACL sobre sus nueve tablas nuevas.'
    );
    $check(
        str_contains($fase6Sql, 'os_domain_registry')
            && str_contains($fase6Sql, 'os_review_state')
            && !str_contains($fase6Sql, 'DROP TABLE')
            && !str_contains($fase6Sql, 'DELETE FROM'),
        'Fase 6 debe ser aditiva y depender solo de la Fase 1.'
    );
}
if (is_file($fase6VerifyPath)) {
    $fase6Verify = (string) file_get_contents($fase6VerifyPath);
    $check(
        str_contains($fase6Verify, 'BEGIN READ ONLY;') && str_contains($fase6Verify, 'ROLLBACK;'),
        'La verificación de Fase 6 debe ser de solo lectura.'
    );
    $check(
        str_contains($fase6Verify, "'os_product_identifier_type'")
            && str_contains($fase6Verify, "'os_manufacturer_role'")
            && str_contains($fase6Verify, "grantee IN ('origen_admin', 'PUBLIC')")
            && str_contains($fase6Verify, '(SELECT count(*) FROM os_catalog_relation)'),
        'La verificación de Fase 6 debe comprobar semillas, privilegios y regresión.'
    );
}
$check(str_contains($sqlReadme, 'verificacion_fase6.sql'), 'El README SQL debe documentar la verificación de Fase 6.');
$check(str_contains($sqlReadme, 'Operación de Fase 6'), 'El README SQL debe documentar la operación de Fase 6.');
$check(str_contains($sqlReadme, 'Fase 6 cerrada en base'), 'El README SQL debe registrar el cierre en base de la Fase 6.');
$check(
    str_contains($architectureRaw, 'Fase 6 cerrada en base')
        && str_contains($architectureRaw, 'regresión 603/22/0'),
    'El documento de arquitectura debe registrar la ejecución y el cierre de Fase 6.'
);

// 3g. Fase 7 del §16: módulo UVR sin valores inventados (nombre histórico fase6).
$fase7Path = $sqlDir . '/fase6_uvr.sql';
$fase7VerifyPath = $sqlDir . '/verificacion_fase7.sql';
$check(is_file($fase7Path), 'Debe existir la migración UVR de la Fase 7.');
$check(is_file($fase7VerifyPath), 'Debe existir la verificación UVR de la Fase 7.');
if (is_file($fase7Path)) {
    $fase7Sql = (string) file_get_contents($fase7Path);
    $check(
        str_contains($fase7Sql, 'CREATE TABLE IF NOT EXISTS os_uvr_eligible_catalog')
            && str_contains($fase7Sql, 'CREATE TABLE IF NOT EXISTS os_uvr_valuation')
            && str_contains($fase7Sql, 'CREATE TABLE IF NOT EXISTS os_uvr_component')
            && str_contains($fase7Sql, 'CREATE TABLE IF NOT EXISTS os_uvr_conversion')
            && str_contains($fase7Sql, 'CREATE TABLE IF NOT EXISTS os_uvr_geo_index'),
        'Fase 7 debe crear las cinco tablas UVR sin valores cargados.'
    );
    $check(
        str_contains($fase7Sql, "WHERE c.code = 'dentar-pr'")
            && str_contains($fase7Sql, "catalog_code = 'dentar-dx'") === false
            && str_contains($fase7Sql, 'trg_os_uvr_valuation_eligible')
            && str_contains($fase7Sql, 'RAISE EXCEPTION'),
        'Fase 7 debe sembrar solo la elegibilidad real de dentar-pr y bloquear ítems no elegibles.'
    );
    $check(
        str_contains($fase7Sql, 'v_os_uvr_valuation_total')
            && str_contains($fase7Sql, 'AS total_uvr')
            && !preg_match('/\btotal_uvr\s+(?:NUMERIC|NUMERIC\(|\d)/i', $fase7Sql),
        'Fase 7 debe derivar total_uvr en la vista, nunca como columna almacenada.'
    );
    $check(
        str_contains($fase7Sql, 'REVOKE ALL PRIVILEGES ON TABLE')
            && str_contains($fase7Sql, 'FROM PUBLIC')
            && str_contains($fase7Sql, 'FROM origen_admin'),
        'Fase 7 debe revocar el DEFAULT ACL sobre sus cinco tablas nuevas.'
    );
    $check(
        str_contains($fase7Sql, 'os_review_state')
            && str_contains($fase7Sql, 'source_reference TEXT NOT NULL')
            && preg_match('/^\s*(?:DROP\s+TABLE|DELETE\s+FROM|TRUNCATE)\b/im', $fase7Sql) !== 1,
        'Fase 7 debe ser aditiva, exigir fuentes verificables y no destruir datos.'
    );
}
if (is_file($fase7VerifyPath)) {
    $fase7Verify = (string) file_get_contents($fase7VerifyPath);
    $check(
        str_contains($fase7Verify, 'BEGIN READ ONLY;') && str_contains($fase7Verify, 'ROLLBACK;'),
        'La verificación de Fase 7 debe ser de solo lectura.'
    );
    $check(
        str_contains($fase7Verify, "catalog_code = 'dentar-dx'")
            && str_contains($fase7Verify, "column_name = 'total_uvr'")
            && str_contains($fase7Verify, "grantee IN ('origen_admin', 'PUBLIC')")
            && str_contains($fase7Verify, '(SELECT count(*) FROM os_catalog_relation)'),
        'La verificación de Fase 7 debe comprobar elegibilidad, vista derivada, privilegios y regresión.'
    );
}
$check(str_contains($sqlReadme, 'verificacion_fase7.sql'), 'El README SQL debe documentar la verificación de Fase 7.');
$check(str_contains($sqlReadme, 'Operación de Fase 7'), 'El README SQL debe documentar la operación de Fase 7.');
$check(str_contains($sqlReadme, 'Fase 7 cerrada en base'), 'El README SQL debe registrar el cierre en base de la Fase 7.');
$check(
    str_contains($architectureRaw, 'Fase 7 cerrada en base')
        && str_contains($architectureRaw, '0 valores UVR'),
    'El documento de arquitectura debe registrar la ejecución y el cierre de Fase 7.'
);

// 3h. Fase 8 del §16: catálogos DENTAR reservados IN/PD/EQ (nombre histórico fase7).
$fase8Path = $sqlDir . '/fase7_catalogos_reservados.sql';
$fase8VerifyPath = $sqlDir . '/verificacion_fase8.sql';
$check(is_file($fase8Path), 'Debe existir la migración de catálogos reservados de la Fase 8.');
$check(is_file($fase8VerifyPath), 'Debe existir la verificación de catálogos reservados de la Fase 8.');
if (is_file($fase8Path)) {
    $fase8Sql = (string) file_get_contents($fase8Path);
    $check(
        str_contains($fase8Sql, 'CREATE TABLE IF NOT EXISTS os_catalog_reservation')
            && str_contains($fase8Sql, "('dentar-in',")
            && str_contains($fase8Sql, "('dentar-pd',")
            && str_contains($fase8Sql, "('dentar-eq',"),
        'Fase 8 debe reservar solo los tres códigos documentados IN/PD/EQ.'
    );
    $check(
        str_contains($fase8Sql, "DEFAULT 'unreviewed'")
            && str_contains($fase8Sql, 'source_reference TEXT NOT NULL')
            && str_contains($fase8Sql, 'catalog_id INT REFERENCES os_catalog(id) ON DELETE SET NULL'),
        'Fase 8 debe exigir gestión y dejar catalog_id nulo hasta la aprobación.'
    );
    $check(
        !preg_match('/INSERT\s+INTO\s+os_catalog\b/i', $fase8Sql)
            && !preg_match('/INSERT\s+INTO\s+os_catalog_item\b/i', $fase8Sql)
            && !preg_match('/INSERT\s+INTO\s+os_catalog_release\b/i', $fase8Sql)
            && !str_contains($fase8Sql, 'DNT-IN-'),
        'Fase 8 no debe crear catálogos reales, ítems ni códigos inventados.'
    );
    $check(
        str_contains($fase8Sql, 'trg_os_catalog_reservation_publication')
            && str_contains($fase8Sql, 'is_publication_allowed')
            && str_contains($fase8Sql, 'RAISE EXCEPTION'),
        'Fase 8 debe impedir vincular un catálogo sin aprobación editorial.'
    );
    $check(
        str_contains($fase8Sql, 'REVOKE ALL PRIVILEGES ON TABLE public.os_catalog_reservation FROM PUBLIC')
            && str_contains($fase8Sql, 'FROM origen_admin'),
        'Fase 8 debe revocar el DEFAULT ACL sobre la tabla nueva.'
    );
}
if (is_file($fase8VerifyPath)) {
    $fase8Verify = (string) file_get_contents($fase8VerifyPath);
    $check(
        str_contains($fase8Verify, 'BEGIN READ ONLY;') && str_contains($fase8Verify, 'ROLLBACK;'),
        'La verificación de Fase 8 debe ser de solo lectura.'
    );
    $check(
        str_contains($fase8Verify, 'catalog_id IS NOT NULL')
            && str_contains($fase8Verify, 'trg_os_catalog_reservation_publication')
            && str_contains($fase8Verify, "grantee IN ('origen_admin', 'PUBLIC')")
            && str_contains($fase8Verify, '(SELECT count(*) FROM os_catalog_relation)'),
        'La verificación de Fase 8 debe comprobar reservas, guardián, privilegios y regresión.'
    );
}
$check(str_contains($sqlReadme, 'verificacion_fase8.sql'), 'El README SQL debe documentar la verificación de Fase 8.');
$check(str_contains($sqlReadme, 'Operación de Fase 8'), 'El README SQL debe documentar la operación de Fase 8.');
$check(str_contains($sqlReadme, 'Fase 8 cerrada en base'), 'El README SQL debe registrar el cierre en base de la Fase 8.');
$check(
    str_contains($architectureRaw, 'Fase 8 cerrada en base')
        && str_contains($architectureRaw, '0 catálogos reales'),
    'El documento de arquitectura debe registrar la ejecución y el cierre de Fase 8.'
);

// 3i. Fase 10 del §16: catálogos generales OS-* con familia OS-PRODUCTS.
$fase10Path = $sqlDir . '/fase10_catalogos_os.sql';
$fase10VerifyPath = $sqlDir . '/verificacion_fase10.sql';
$check(is_file($fase10Path), 'Debe existir la migración OS-PRODUCTS de la Fase 10.');
$check(is_file($fase10VerifyPath), 'Debe existir la verificación OS-PRODUCTS de la Fase 10.');
if (is_file($fase10Path)) {
    $fase10Sql = (string) file_get_contents($fase10Path);
    $check(
        str_contains($fase10Sql, 'CREATE TABLE IF NOT EXISTS os_product_class')
            && str_contains($fase10Sql, 'CREATE TABLE IF NOT EXISTS os_product_family_reservation')
            && str_contains($fase10Sql, "('consumable'),")
            && str_contains($fase10Sql, "('medicine'),")
            && str_contains($fase10Sql, "('device'),")
            && str_contains($fase10Sql, "('equipment'),")
            && str_contains($fase10Sql, "('implant')"),
        'Fase 10 debe crear la familia OS-PRODUCTS con las cinco clases documentadas.'
    );
    $check(
        str_contains($fase10Sql, "('OS-PRODUCTS', 'family'")
            && str_contains($fase10Sql, "('OS-INS',")
            && str_contains($fase10Sql, "('OS-PROD',")
            && str_contains($fase10Sql, "('OS-MED',")
            && str_contains($fase10Sql, "('OS-DIS',")
            && str_contains($fase10Sql, "('OS-EQP',")
            && str_contains($fase10Sql, "('OS-IMPL',"),
        'Fase 10 debe registrar la familia y las seis etiquetas OS-* reservadas.'
    );
    $check(
        str_contains($fase10Sql, "DEFAULT 'unreviewed'")
            && str_contains($fase10Sql, 'source_reference TEXT NOT NULL')
            && str_contains($fase10Sql, 'catalog_id INT REFERENCES os_catalog(id) ON DELETE SET NULL')
            && str_contains($fase10Sql, 'trg_os_product_family_reservation_publication')
            && str_contains($fase10Sql, 'is_publication_allowed'),
        'Fase 10 debe exigir gestión e impedir catálogos sin aprobación.'
    );
    $check(
        !preg_match('/INSERT\s+INTO\s+os_catalog\b/i', $fase10Sql)
            && !preg_match('/INSERT\s+INTO\s+os_catalog_item\b/i', $fase10Sql)
            && !preg_match('/INSERT\s+INTO\s+os_catalog_release\b/i', $fase10Sql),
        'Fase 10 no debe crear catálogos reales, ítems ni releases.'
    );
    $check(
        str_contains($fase10Sql, 'REVOKE ALL PRIVILEGES ON TABLE')
            && str_contains($fase10Sql, 'public.os_product_class')
            && str_contains($fase10Sql, 'public.os_product_family_reservation')
            && str_contains($fase10Sql, 'FROM PUBLIC')
            && str_contains($fase10Sql, 'FROM origen_admin'),
        'Fase 10 debe revocar el DEFAULT ACL sobre sus dos tablas nuevas.'
    );
}
if (is_file($fase10VerifyPath)) {
    $fase10Verify = (string) file_get_contents($fase10VerifyPath);
    $check(
        str_contains($fase10Verify, 'BEGIN READ ONLY;') && str_contains($fase10Verify, 'ROLLBACK;'),
        'La verificación de Fase 10 debe ser de solo lectura.'
    );
    $check(
        str_contains($fase10Verify, 'os_catalog_reservation')
            && str_contains($fase10Verify, "c.code LIKE 'OS-%'")
            && str_contains($fase10Verify, "grantee IN ('origen_admin', 'PUBLIC')")
            && str_contains($fase10Verify, '(SELECT count(*) FROM os_catalog_relation)'),
        'La verificación de Fase 10 debe comprobar no duplicados, privilegios y regresión.'
    );
}
$check(str_contains($sqlReadme, 'verificacion_fase10.sql'), 'El README SQL debe documentar la verificación de Fase 10.');
$check(str_contains($sqlReadme, 'Operación de Fase 10'), 'El README SQL debe documentar la operación de Fase 10.');
$check(str_contains($sqlReadme, 'Fase 10 cerrada en base'), 'El README SQL debe registrar el cierre en base de la Fase 10.');
$check(
    str_contains($architectureRaw, 'Fase 10 cerrada en base')
        && str_contains($architectureRaw, '0 duplicados'),
    'El documento de arquitectura debe registrar la ejecución y el cierre de Fase 10.'
);

// 3j. Fase 11 del §16: integración farmacéutica sin cargar datos.
$fase11Path = $sqlDir . '/fase11_integracion_farmacia.sql';
$fase11VerifyPath = $sqlDir . '/verificacion_fase11.sql';
$check(is_file($fase11Path), 'Debe existir la migración de integración farmacéutica de la Fase 11.');
$check(is_file($fase11VerifyPath), 'Debe existir la verificación de integración farmacéutica de la Fase 11.');
if (is_file($fase11Path)) {
    $fase11Sql = (string) file_get_contents($fase11Path);
    $check(
        str_contains($fase11Sql, 'CREATE TABLE IF NOT EXISTS os_pharma_source')
            && str_contains($fase11Sql, 'CREATE TABLE IF NOT EXISTS os_pharma_import_batch')
            && str_contains($fase11Sql, 'CREATE TABLE IF NOT EXISTS os_pharma_import_row'),
        'Fase 11 debe crear fuentes, lotes y staging sin cargar datos.'
    );
    $check(
        !preg_match('/INSERT\s+INTO\s+(?:os_pharma_source|os_pharma_import_batch|os_pharma_import_row)\b/i', $fase11Sql)
            && !preg_match('/INSERT\s+INTO\s+(?:os_concept|os_product|os_product_presentation|os_regulatory_records)\b/i', $fase11Sql),
        'Fase 11 no debe sembrar fuentes ni migrar filas al modelo de la Fase 6.'
    );
    $check(
        str_contains($fase11Sql, 'source_reference TEXT NOT NULL')
            && str_contains($fase11Sql, "DEFAULT 'unreviewed'")
            && str_contains($fase11Sql, 'os_admin.app_user')
            && str_contains($fase11Sql, 'raw_payload JSONB NOT NULL')
            && str_contains($fase11Sql, 'target_entity VARCHAR(60) NOT NULL CHECK'),
        'Fase 11 debe exigir fuente, gestión, actores reales y staging tipificado.'
    );
    $check(
        str_contains($fase11Sql, 'trg_os_pharma_import_row_review')
            && str_contains($fase11Sql, 'v_review_allows IS DISTINCT FROM TRUE')
            && str_contains($fase11Sql, 'v_os_pharma_reconciliation'),
        'Fase 11 debe validar aprobaciones y exponer conciliación sin transferir datos.'
    );
    $check(
        str_contains($fase11Sql, 'REVOKE ALL PRIVILEGES ON TABLE')
            && str_contains($fase11Sql, 'public.os_pharma_source')
            && str_contains($fase11Sql, 'public.os_pharma_import_batch')
            && str_contains($fase11Sql, 'public.os_pharma_import_row')
            && str_contains($fase11Sql, 'FROM PUBLIC')
            && str_contains($fase11Sql, 'FROM origen_admin'),
        'Fase 11 debe revocar el DEFAULT ACL sobre sus tres tablas nuevas.'
    );
}
if (is_file($fase11VerifyPath)) {
    $fase11Verify = (string) file_get_contents($fase11VerifyPath);
    $check(
        str_contains($fase11Verify, 'BEGIN READ ONLY;') && str_contains($fase11Verify, 'ROLLBACK;'),
        'La verificación de Fase 11 debe ser de solo lectura.'
    );
    $check(
        !str_contains($fase11Verify, 'ORDER BY tabla::text'),
        'La verificación de Fase 11 no debe ordenar por un alias dentro de una expresión.'
    );
    $check(
        str_contains($fase11Verify, "FROM os_substance")
            && str_contains($fase11Verify, 'v_os_pharma_reconciliation')
            && str_contains($fase11Verify, "grantee IN ('origen_admin', 'PUBLIC')")
            && str_contains($fase11Verify, '(SELECT count(*) FROM os_catalog_relation)'),
        'La verificación de Fase 11 debe comprobar legado intacto, conciliación, privilegios y regresión.'
    );
}
$check(str_contains($sqlReadme, 'verificacion_fase11.sql'), 'El README SQL debe documentar la verificación de Fase 11.');
$check(str_contains($sqlReadme, 'Operación de Fase 11'), 'El README SQL debe documentar la operación de Fase 11.');
$check(str_contains($sqlReadme, 'Fase 11 cerrada en base'), 'El README SQL debe registrar el cierre en base de la Fase 11.');
$check(
    str_contains($architectureRaw, 'Fase 11 cerrada en base')
        && str_contains($architectureRaw, 'legado intacto'),
    'El documento de arquitectura debe registrar la ejecución y el cierre de Fase 11.'
);

// 3k. Fase 12 del §16: contrato FHIR documental, sin endpoints ni cambios en la guardia.
$fase12Path = $root . '/docs/architecture/fase12-fhir-contrato.md';
$check(is_file($fase12Path), 'Debe existir el contrato FHIR de la Fase 12.');
$fhirContract = is_file($fase12Path) ? (string) file_get_contents($fase12Path) : '';
$check(
    str_contains($fhirContract, 'Estado:** PREPARADA (contrato documental). **No implementada.**')
        && str_contains($fhirContract, 'No incluye:** DDL/DML'),
    'El contrato FHIR debe declarar su estado no implementado y sin cambios en base.'
);
$check(
    str_contains($fhirContract, '| `CodeSystem` |')
        && str_contains($fhirContract, '| `ConceptMap` |')
        && str_contains($fhirContract, '| `Medication` |')
        && str_contains($fhirContract, '| `Device` / `DeviceDefinition` |')
        && str_contains($fhirContract, '| `ChargeItem` / `ChargeItemDefinition` |'),
    'El contrato FHIR debe mapear los recursos del §14.2 desde el modelo interno.'
);
$check(
    str_contains($fhirContract, 'catalog_id = NULL')
        && str_contains($fhirContract, 'Fase 8')
        && str_contains($fhirContract, 'Fase 10')
        && str_contains($fhirContract, 'no se proyectan'),
    'El contrato FHIR debe excluir de la proyección las reservas DENTAR y OS.'
);
$check(
    str_contains($fhirContract, 'nunca un arancel oficial')
        && str_contains($fhirContract, 'importe estimado y derivado')
        && str_contains($fhirContract, 'total_uvr'),
    'El contrato FHIR debe declarar el importe UVR como estimado, nunca arancel oficial.'
);
$check(
    str_contains($fhirContract, 'no enrutada')
        && str_contains($fhirContract, 'no crea rutas ni modifica la guardia')
        && str_contains($fhirContract, '0 instancias'),
    'El contrato FHIR debe dejar las operaciones sin enrutar y el modelo vacío.'
);
$apiRouterSource = (string) file_get_contents($root . '/api/index.php');
$check(str_contains($apiRouterSource, '/fhir/'), 'El enrutador debe enrutar rutas /fhir/*.');
$check(
    str_contains($apiRouterSource, "str_starts_with(\$path, '/v1/') || str_starts_with(\$path, '/fhir/')"),
    'La guardia de autenticación debe cubrir tanto /v1/* como /fhir/*.'
);
$fhirReadmeContracto = (string) file_get_contents($root . '/README-FHIR.md');
$check(
    str_contains($fhirReadmeContracto, 'fase12-fhir-contrato.md')
        && str_contains($fhirReadmeContracto, 'OFTAR-PR')
        && str_contains($fhirReadmeContracto, 'oftar-procedures'),
    'README-FHIR debe referenciar el contrato y documentar OFTAR.'
);
$fhirServiceProbe = new ReflectionClass(\OrigenSalud\Api\Services\FhirTerminologyService::class);
$check(
    $fhirServiceProbe->hasMethod('capabilityStatement')
        && $fhirServiceProbe->hasMethod('lookup')
        && $fhirServiceProbe->hasMethod('expand')
        && $fhirServiceProbe->hasMethod('validateCode')
        && $fhirServiceProbe->hasMethod('translate')
        && isset(\OrigenSalud\Api\Services\FhirTerminologyService::SYSTEM_MAP['https://origen.ar/fhir/CodeSystem/oftar-procedures'])
        && isset(\OrigenSalud\Api\Services\FhirTerminologyService::SYSTEM_MAP['https://origen.ar/fhir/CodeSystem/oftar-diagnoses']),
    'FhirTerminologyService debe exponer las operaciones FHIR R4 e incluir OFTAR-PR y OFTAR-DX.'
);
$check(!isset($spec['paths']['/fhir/metadata']), 'La OpenAPI no debe declarar /fhir como implementado.');
$check(str_contains($architectureRaw, 'Preparada el 2026-11-20 como contrato'), 'El documento de arquitectura debe registrar la Fase 12 preparada.');

// 4. Relaciones CDT: cobertura de tipos en traducciones y en el repositorio.
$relationTypes = [
    'alternate_benefit', 'billed_in_conjunction_with', 'concurrent_to',
    'denied_as_integral', 'frequency_limitations', 'integral_to',
    'interchangeable_with', 'not_paid_separately', 'not_to_be_used_with',
    'paid_as_code', 'procedure_code_not_used_for', 'refer_to_details',
    'referencia_literal', 'shares_frequency_limitation_with',
    'used_in_combination_with',
];
foreach (['es-AR', 'en', 'pt-BR', 'es'] as $locale) {
    $messages = Yaml::parseFile($root . '/portal/translations/messages.' . $locale . '.yaml');
    $browse = $messages['browse'] ?? [];
    foreach ($relationTypes as $type) {
        $check(isset($browse['relation_' . $type]), $locale . ': falta relation_' . $type . '.');
    }
    $check(isset($browse['role_outgoing']), $locale . ': falta role_outgoing.');
    $check(isset($browse['role_incoming']), $locale . ': falta role_incoming.');
}

$repository = (string) file_get_contents($root . '/portal/Repositories/CatalogRepository.php');
$check(str_contains($repository, 'os_catalog_relation'), 'itemRelations() debe consultar os_catalog_relation.');
$check(str_contains($repository, "CASE WHEN r.source_item_id = ? THEN 'outgoing' ELSE 'incoming' END"), 'Debe distinguir relaciones salientes y entrantes.');
$check(
    str_contains($repository, 'item.permanent_code AS code'),
    'Los resultados DENTAR deben mostrar el código permanente DNT-PR/DNT-DX.'
);
$check(
    !str_contains($repository, 'coalesce(ident.value, item.permanent_code) AS code'),
    'El identificador externo (CIE-10/Nomenclador) no debe reemplazar al código DENTAR.'
);
$check(
    str_contains($repository, "'official_code', ident.value")
    && str_contains($repository, "'official_system', ident.system_name"),
    'El identificador externo debe conservarse como metadata secundaria.'
);
$resultsSource = (string) file_get_contents($root . '/portal/Views/partials/browse/results.php');
$check(
    str_contains($resultsSource, 'officialLabel')
    && str_contains($resultsSource, 'official_system'),
    'La fila debe mostrar el código DENTAR y, si existe, el identificador externo como badge.'
);

// 4b. Nomenclador Odontológico Nacional: catálogo propio + identificador secundario.
$nomencladorSqlPath = $root . '/sql/03_dentar/nomenclador_odontologico_nacional.sql';
$check(is_file($nomencladorSqlPath), 'Debe existir el artefacto del Nomenclador Odontológico Nacional.');
$nomencladorSql = is_file($nomencladorSqlPath) ? (string) file_get_contents($nomencladorSqlPath) : '';
$check(str_contains($nomencladorSql, 'nomenclador-odontologico-ar'), 'El artefacto debe registrar el catálogo propio.');
$check(str_contains($nomencladorSql, "'NOMENCLADOR_AR'"), 'DENTAR-PR debe conservar el identificador de origen.');
$syncSql = (string) file_get_contents($root . '/sql/03_dentar/sync_dentar_to_os.sql');
$check(
    str_contains($syncSql, "SELECT x.item_id, 'NOMENCLADOR_AR', x.external_code, FALSE"),
    'El sync no debe marcar el identificador del nomenclador como principal.'
);
$check(str_contains($nomencladorSql, 'referencia_literal'), 'El vínculo entre nomenclador y DENTAR-PR debe ser literal.');
$check(
    str_contains($nomencladorSql, 'sin juicio de equivalencia clínica'),
    'El artefacto no debe declarar equivalencias clínicas asumidas.'
);
$check(
    str_contains($nomencladorSql, "    ('01.01', 'Examen-Diagnóstico")
    && str_contains($nomencladorSql, "    ('11.02', 'Relleno óseo")
    && substr_count($nomencladorSql, "    ('") >= 135,
    'El artefacto debe conservar las 135 filas del dump MariaDB.'
);
$check(
    str_contains($repository, "'nomenclador-odontologico-ar'"),
    'El repositorio debe admitir el catálogo del nomenclador en la whitelist.'
);
$check(
    str_contains($repository, 'FROM os_catalog_identifier ki')
    && str_contains($repository, 'FROM os_catalog_identifier pi'),
    'La búsqueda debe consultar cualquier identificador real, no solo el principal.'
);
$check(
    str_contains($resultsSource, '$identifierSystemLabel($officialSystem)'),
    'El badge secundario debe usar la etiqueta pública del sistema de identificadores.'
);
$conceptSource = (string) file_get_contents($root . '/portal/Views/partials/browse/detail/concept.php');
$check(
    str_contains($conceptSource, "concept['source_attributes']")
    && str_contains($conceptSource, '$sourceAttributeLabel($attribute)'),
    'La ficha debe mostrar los campos literales del nomenclador cuando existan.'
);

// Resumen UVR visible en la ficha, sin inventar datos ni exponer estimated_payment.
$detailSource = (string) file_get_contents($root . '/portal/Views/partials/browse/detail.php');
$uvrTableSource = (string) file_get_contents($root . '/portal/Views/partials/browse/detail/uvr.php');
$check(
    !str_contains($detailSource, 'browse-dentar-banner')
    && !str_contains($detailSource, 'browse.dentar_detail_note')
    && !str_contains($detailSource, 'browse.dentar_back'),
    'Las fichas de códigos no deben mostrar el banner informativo de DENTAR.'
);
$contextSource = (string) file_get_contents($root . '/portal/Views/partials/browse/context.php');
$check(
    str_contains($detailSource, 'browse.uvr_published_title')
    && str_contains($detailSource, "['total_uvr']")
    && str_contains($detailSource, "['work_uvr']")
    && str_contains($detailSource, "['practice_expense_uvr']")
    && str_contains($detailSource, "['professional_liability_uvr']"),
    'La ficha debe mostrar componentes UVR y Total UVR en un bloque visible.'
);
$check(
    !str_contains($detailSource, 'estimated_payment')
    && !str_contains($uvrTableSource, 'estimated_payment'),
    'La ficha pública no debe exponer estimated_payment.'
);
$check(
    str_contains($contextSource, "sections['uvr']")
    && str_contains($contextSource, "\$tabs['values']"),
    'La pestaña Valores debe existir cuando hay UVR publicada aunque values esté vacío.'
);
foreach (['es-AR', 'en', 'pt-BR', 'es'] as $uvrLocale) {
    $uvrMessages = Yaml::parseFile($root . '/portal/translations/messages.' . $uvrLocale . '.yaml');
    $uvrBrowse = $uvrMessages['browse'] ?? [];
    foreach ([
        'uvr_published_title', 'uvr_published_note', 'uvr_work',
        'uvr_practice', 'uvr_liability', 'uvr_published_total',
        'uvr_published_importe',
    ] as $uvrKey) {
        $check(
            isset($uvrBrowse[$uvrKey]) && trim((string) $uvrBrowse[$uvrKey]) !== '',
            $uvrLocale . ': falta la clave UVR browse.' . $uvrKey . '.'
        );
    }
}
$nomencladorKeys = [
    'identifier_system_nomenclador', 'identifier_system_dentar_dx',
    'source_attributes', 'source_attributes_note',
    'source_attribute_agrupamiento', 'yes', 'no', 'tag_source',
];
foreach (['es-AR', 'en', 'pt-BR', 'es'] as $locale) {
    $messages = Yaml::parseFile($root . '/portal/translations/messages.' . $locale . '.yaml');
    $browse = $messages['browse'] ?? [];
    foreach ($nomencladorKeys as $key) {
        $check(isset($browse[$key]), $locale . ': falta browse.' . $key . '.');
    }
    $dentarMessages = $messages['dentar'] ?? [];
    $check(isset($dentarMessages['nomenclador_badge']), $locale . ': falta dentar.nomenclador_badge.');
}

// 4c. Code Browser rediseñado: barra full-width, filtros en línea y sin rail izquierdo.
$browseView = (string) file_get_contents($root . '/portal/Views/browse.php');
$check(
    str_contains($browseView, 'browse-filter-bar')
    && str_contains($browseView, 'name="family"')
    && str_contains($browseView, 'data-code-dropdown')
    && str_contains($browseView, 'data-code-trigger')
    && str_contains($browseView, 'data-code-panel')
    && str_contains($browseView, 'data-code-input')
    && str_contains($browseView, 'data-code-kind="domain"')
    && str_contains($browseView, 'data-code-kind="catalog"')
    && str_contains($browseView, 'name="domain[]"')
    && str_contains($browseView, 'name="catalog[]"')
    && str_contains($browseView, 'data-code-select-all')
    && str_contains($browseView, 'data-code-hidden-domain')
    && str_contains($browseView, 'data-code-hidden-catalog')
    && str_contains($browseView, 'nomenclador-odontologico-ar')
    && str_contains($browseView, 'nomenclador-oftalmologico-cao-ar')
    && str_contains($browseView, 'nomenclador-oftalmologico-regional-ar')
    && str_contains($browseView, 'name="type"')
    && str_contains($browseView, 'name="category"')
    && !str_contains($browseView, 'browse-filter-drawer')
    && !str_contains($browseView, 'popovertarget="browse-filters"'),
    'Los filtros deben ser una barra en línea con Familia, Código múltiple dependiente, Tipo y Categoría.'
);
$check(
    !str_contains($browseView, 'browse-rail')
    && !str_contains($browseView, 'browse-catalogs'),
    'El listado lateral de catálogos/códigos debe desaparecer del browser.'
);
$check(
    str_contains($browseView, 'data-pane="results"')
    && str_contains($browseView, 'data-pane="detail"')
    && str_contains($browseView, 'group-data-[mobile-view=detail]:hidden'),
    'Los resultados y la ficha deben conservar los hooks del explorador AJAX.'
);
$check(
    !str_contains($browseView, 'array_merge($reservedDentar, $reservedOs)')
    && !str_contains($browseView, 'browse-cat--proposed'),
    'La barra no debe mostrar etiquetas no consultables.'
);
$browseControllerSource = (string) file_get_contents($root . '/portal/Controllers/BrowseController.php');
$check(
    str_contains($browseControllerSource, 'private static function paramValues(string $key): array')
    && str_contains($browseControllerSource, 'Validator::text($value, 64)'),
    'Los parámetros catalog/domain deben admitir la lista completa (CAO + NOA no debe truncarse).'
);
$check(
    str_contains($browseControllerSource, 'private static function domainParam()')
    && str_contains($browseControllerSource, 'BrowseService::normalizeDomains($domain)'),
    'El parámetro domain debe aceptar una lista CSV de dominios seleccionados.'
);
$catalogRepoSource = (string) file_get_contents($root . '/portal/Repositories/CatalogRepository.php');
$check(
    str_contains($catalogRepoSource, 'public static function normalizeDomains(')
    && preg_match('/public static function search\(\s*string \$query,\s*array \$domains,/m', $catalogRepoSource) === 1
    && str_contains($catalogRepoSource, '$nativeAllowed = $filters === []')
    && str_contains($catalogRepoSource, '$osAllowed = $catalogs === []')
    && str_contains($catalogRepoSource, '$domains = $requestedDomains === []'),
    'El repositorio debe combinar dominios y catálogos sin crear dominios nuevos ni duplicar ramas.'
);
$check(
    str_contains($resultsSource, 'browse-results--explorer')
    && str_contains($resultsSource, 'sm:grid-cols-2')
    && str_contains($resultsSource, 'data-focus-url'),
    'Los resultados deben renderizarse como tarjetas responsive sin perder la navegación AJAX.'
);
$publicCssSource = (string) file_get_contents($root . '/resources/css/public.css');
$check(
    str_contains($publicCssSource, 'layer(legacy)')
    && str_contains($publicCssSource, '../../web/assets/css/app.css'),
    'El CSS público debe conservar la ficha histórica en una capa legacy.'
);
$publicCssBuilt = $root . '/web/assets/css/public.css';
$check(is_file($publicCssBuilt), 'Debe existir el build público de Tailwind.');
if (is_file($publicCssBuilt)) {
    $publicCss = (string) file_get_contents($publicCssBuilt);
    $check(str_contains($publicCss, ':popover-open'), 'El build debe incluir el estado open del Popover API.');
    $check(str_contains($publicCss, 'has(:checked)'), 'El build debe incluir el estado has-checked de los filtros.');
    $check(str_contains($publicCss, '@layer legacy') && str_contains($publicCss, '@layer utilities'), 'El build debe mantener el orden de capas.');
}
$layoutSource = (string) file_get_contents($root . '/portal/Views/layouts/main.php');
$check(
    str_contains($layoutSource, '/assets/css/public.css')
    && !str_contains($layoutSource, '/assets/css/app.css')
    && str_contains($layoutSource, 'legacy'),
    'Todas las páginas públicas deben cargar el build Tailwind; app.css queda en la capa legacy.'
);
$packageRaw = (string) file_get_contents($root . '/package.json');
$check(str_contains($packageRaw, 'build:css:public'), 'El build debe generar el CSS público.');
foreach (['es-AR', 'en', 'pt-BR', 'es'] as $locale) {
    $messages = Yaml::parseFile($root . '/portal/translations/messages.' . $locale . '.yaml');
    $browse = $messages['browse'] ?? [];
    foreach (['active_filters', 'close_filters', 'family_dentar'] as $key) {
        $check(isset($browse[$key]), $locale . ': falta browse.' . $key . '.');
    }
}

// "Todos" del browser debe incluir odontología; la API mantiene su default acotado.
$portalRepoSource = (string) file_get_contents($root . '/portal/Repositories/CatalogRepository.php');
require_once $root . '/portal/Repositories/CatalogRepository.php';
$portalDomains = \OrigenSalud\Portal\Repositories\CatalogRepository::DOMAINS;
$check(in_array('odontologia', $portalDomains, true), 'El browser debe publicar el dominio odontología.');
$check(
    str_contains($portalRepoSource, '$requestedDomains = self::normalizeDomains(implode(\',\', $domains));')
    && str_contains($portalRepoSource, '$domains = $requestedDomains !== [] ? $requestedDomains : self::DOMAINS;'),
    'Sin filtros, el browser debe consultar todas las fuentes, no solo las tres núcleo.'
);
$check(
    str_contains($serviceSource, 'return self::DEFAULT_DOMAINS;'),
    'La API debe conservar su default acotado por coste.'
);

// 5. Documentación alineada con el estado real.
$dentarReadme = (string) file_get_contents($root . '/docs/dentar/README.md');
foreach (['844', '223', '624', '218', 'origen_codes', 'DENTAR-IN'] as $needle) {
    $check(str_contains($dentarReadme, $needle), 'docs/dentar/README.md debe mencionar ' . $needle . '.');
}
$apiReadme = (string) file_get_contents($root . '/README-API.md');
$check(!str_contains($apiReadme, 'DNT-000007'), 'README-API.md no debe usar el código inventado DNT-000007.');
$check(str_contains($apiReadme, 'DNT-PR-NNNNNN'), 'README-API.md debe documentar DNT-PR-NNNNNN.');
$check(!str_contains($apiReadme, 'pendiente de aprobación'), 'README-API.md no debe declarar pendiente la corrección ya aplicada.');
$check(str_contains($apiReadme, 'Fase 2'), 'README-API.md debe registrar la reconciliación de la Fase 2.');
$check(str_contains($apiReadme, 'no es UUID'), 'README-API.md debe aclarar que request_id no es UUID.');
$check(!str_contains($apiReadme, '4_caracteres'), 'README-API.md no debe usar valores inventados en cie10_type.');
$check(str_contains($apiReadme, '`diagnostico` o `procedimiento`'), 'README-API.md debe documentar los valores reales de cie10_type.');
$check(!str_contains($apiReadme, '{identificador}'), 'README-API.md debe usar {code} en odontología.');
$check(!str_contains($apiReadme, 'items/{code}'), 'README-API.md debe usar {item} en el detalle de catálogos.');
foreach (['/v1/refsets', '/v1/catalogs/{catalog_code}/releases', '/v1/pricing-units'] as $documentedRoute) {
    $check(str_contains($apiReadme, $documentedRoute), 'README-API.md debe documentar ' . $documentedRoute . '.');
}
$mainReadme = (string) file_get_contents($root . '/README.md');
$check(!str_contains($mainReadme, 'aún no navegables'), 'README.md debe reflejar que las relaciones CDT son navegables.');
$check(str_contains($mainReadme, 'navegables desde Browse'), 'README.md debe afirmar la navegabilidad real de las relaciones CDT.');
$check(
    str_contains($mainReadme, 'OFTAR-AN')
    && str_contains($mainReadme, 'OFTAR-IN')
    && str_contains($mainReadme, 'OFTAR-DI'),
    'README.md debe mencionar los catálogos futuros de OFTAR.'
);
$check(
    str_contains($apiReadme, 'OFTAR-AN')
    && str_contains($apiReadme, 'DENTAR-CL')
    && str_contains($apiReadme, 'DENTAR-EQ'),
    'README-API.md debe mencionar los catálogos previstos y reservados de OFTAR y DENTAR.'
);
$oftarViewSource = (string) file_get_contents($root . '/portal/Views/oftar.php');
$dentarViewSource = (string) file_get_contents($root . '/portal/Views/dentar.php');
$check(
    str_contains($oftarViewSource, "oftar.catalogs_future")
    && str_contains($oftarViewSource, "oftar.roadmap_4_text")
    && str_contains($dentarViewSource, "dentar.catalogs_future"),
    'Las páginas OFTAR y DENTAR deben listar sus catálogos previstos o reservados.'
);
$legacyVerifier = (string) file_get_contents($root . '/tools/php/verificar_fase10.php');
$check(str_contains($legacyVerifier, 'INFORME LEGACY'), 'El verificador Fase 10 debe declararse como informe no vinculante.');
$check(str_contains($legacyVerifier, 'no bloquea'), 'El verificador Fase 10 no debe bloquear la entrega.');
$fhirReadme = (string) file_get_contents($root . '/README-FHIR.md');
$check(str_contains($fhirReadme, 'FhirController') && str_contains($fhirReadme, 'OFTAR-DX'), 'README-FHIR.md debe reflejar la implementación FHIR y OFTAR.');
$check(
    str_contains($fhirReadme, 'OFTAR-AN')
    && str_contains($fhirReadme, 'DENTAR-IN'),
    'README-FHIR.md debe aclarar que los catálogos futuros no se publican.'
);

// 6. Navegación: enlace /cart roto resuelto y sitemap real.
foreach (['header.php', 'footer.php', 'nav-links.php'] as $partial) {
    $source = (string) file_get_contents($root . '/portal/Views/partials/' . $partial);
    $check(!str_contains($source, "'/cart'"), $partial . ' no debe enlazar a /cart.');
}
$footerNavSource = (string) file_get_contents($root . '/portal/Views/partials/footer.php');
$check(str_contains($footerNavSource, '#plataforma'), 'footer.php debe enlazar Servicios a #plataforma.');
$topNavSource = (string) file_get_contents($root . '/portal/Views/partials/nav-links.php');
$check(
    str_contains($topNavSource, 'nav.services')
        && str_contains($topNavSource, '/solicitud')
        && str_contains($topNavSource, 'Config::serviceRequestLinkEnabled()'),
    'El menú principal debe incluir Servicios, apuntar a /solicitud y respetar el flag del servidor.'
);
$homeSource = (string) file_get_contents($root . '/portal/Views/home.php');
$check(!str_contains($homeSource, '/cart'), 'home.php no debe conservar la ruta rota /cart.');
$check(
    !str_contains($homeSource, '$accessMailto')
    && str_contains($homeSource, "href=\"<?= e(\$contactUrl) ?>\"><?= e(\$t('api.docs')) ?>"),
    'El botón Solicitar credenciales debe abrir el formulario de contacto, no un mailto.'
);

// 6b. Rediseño Tailwind de la home y del shell público.
foreach (['id="buscador"', 'id="plataforma"', 'id="api"', 'id="contacto"'] as $homeAnchor) {
    $check(str_contains($homeSource, $homeAnchor), 'La home debe conservar el ancla ' . $homeAnchor . '.');
}
foreach (['rounded-3xl', 'lg:grid-cols-4', 'shadow-panel', 'focus-visible:ring-4'] as $homeUtility) {
    $check(str_contains($homeSource, $homeUtility), 'La home debe usar utilidades Tailwind (' . $homeUtility . ').');
}
$check(
    str_contains($homeSource, 'max-h-[24rem]')
    && str_contains($homeSource, 'code-scroll')
    && str_contains($homeSource, 'min-h-0 flex-1 overflow-auto'),
    'El card de la respuesta API debe tener altura limitada y scroll interno.'
);
$check(
    str_contains((string) file_get_contents($root . '/resources/css/public.css'), '.code-scroll'),
    'El CSS público debe definir el scroll fino del card de la API.'
);
$headerSource = (string) file_get_contents($root . '/portal/Views/partials/header.php');
$check(
    str_contains($headerSource, 'sticky top-0')
    && str_contains($headerSource, 'backdrop-blur-xl')
    && str_contains($headerSource, 'lg:hidden'),
    'El header público debe ser sticky, translúcido y con menú móvil.'
);
$footerSource = (string) file_get_contents($root . '/portal/Views/partials/footer.php');
$check(
    str_contains($footerSource, "t('footer.rights'")
    && str_contains($footerSource, 'lg:grid-cols-[1.4fr_repeat(3,1fr)]'),
    'El footer debe conservar los derechos y usar la grid Tailwind de cuatro columnas.'
);
$navSource = (string) file_get_contents($root . '/portal/Views/partials/nav-links.php');
$check(
    str_contains($navSource, 'lg:rounded-full')
    && str_contains($navSource, 'aria-current="page"'),
    'La navegación debe adaptarse al menu móvil sin perder aria-current.'
);
foreach ([
    'portal/Views/partials/header.php',
    'portal/Views/partials/footer.php',
    'portal-clientes/Views/layouts/customer.php',
    'portal-clientes/Views/home.php',
    'portal-clientes/Views/auth/login.php',
    'portal-clientes/Views/auth/forgot.php',
    'portal-clientes/Views/auth/reset.php',
    'portal/Views/admin/login.php',
    'portal/Views/admin/invite.php',
    'web/search.php',
] as $logoView) {
    $logoViewSource = (string) file_get_contents($root . '/' . $logoView);
    $check(
        str_contains($logoViewSource, 'origen_salud_logo.svg'),
        $logoView . ' debe usar el logo horizontal real de Origen Salud.'
    );
}
foreach (['web/docs.php', 'web/uvr.php'] as $sharedChromeView) {
    $sharedChromeSource = (string) file_get_contents($root . '/' . $sharedChromeView);
    $check(
        str_contains($sharedChromeSource, 'partials/header.php')
        && str_contains($sharedChromeSource, 'partials/footer.php'),
        $sharedChromeView . ' debe reutilizar el header y footer compartidos con el logo real.'
    );
}
foreach ([
    'portal/Views/layouts/admin.php',
    'portal/Views/layouts/main.php',
    'portal-clientes/Views/layouts/customer.php',
    'web/docs.php',
    'web/uvr.php',
    'web/search.php',
] as $iconView) {
    $iconViewSource = (string) file_get_contents($root . '/' . $iconView);
    $check(
        str_contains($iconViewSource, 'origen_salud_logo-image.svg'),
        $iconView . ' debe usar el icono cuadrado real como favicon o marca.'
    );
}
$check(
    str_contains((string) file_get_contents($root . '/portal/Views/layouts/admin.php'), 'bg-white p-1'),
    'El icono de Origen Salud en el sidebar oscuro debe apoyarse en una base blanca.'
);
foreach ([
    'web/assets/css/public.css',
    'web/assets/css/admin.css',
] as $logoCss) {
    $check(
        str_contains((string) file_get_contents($root . '/' . $logoCss), '.w-auto{width:auto}'),
        $logoCss . ' debe incluir la utilidad w-auto para que el logo no se estire a su ancho intrínseco.'
    );
}
foreach ([
    'origen_salud_logo.svg',
    'origen_salud_logo.png',
    'origen_salud_logo-image.svg',
    'origen_salud_logo-image.png',
] as $logoFile) {
    $check(
        is_file($root . '/web/assets/logos/' . $logoFile),
        'Falta el logo servido ' . $logoFile . ' en el DocumentRoot.'
    );
}
foreach (['es-AR', 'en', 'pt-BR'] as $homeLocale) {
    $homeMessages = Yaml::parseFile($root . '/portal/translations/messages.' . $homeLocale . '.yaml');
    foreach ([
        ['hero', 'badge'], ['hero', 'title'], ['hero', 'lead'], ['hero', 'primary'],
        ['hero', 'secondary'], ['hero', 'note'], ['hero', 'card_title'],
        ['stats', 'label'], ['stats', 'concepts_value'], ['search', 'title'],
        ['search', 'lead'], ['search', 'query_label'], ['search', 'button'],
        ['services', 'eyebrow'], ['services', 'title'], ['api', 'endpoint_label'],
        ['api', 'example_query'], ['cta', 'title'], ['cta', 'button'],
    ] as [$homeSection, $homeKey]) {
        $check(
            isset($homeMessages[$homeSection][$homeKey])
            && is_string($homeMessages[$homeSection][$homeKey])
            && trim($homeMessages[$homeSection][$homeKey]) !== '',
            $homeLocale . ': falta la clave de home ' . $homeSection . '.' . $homeKey . '.'
        );
    }
}

$homeControllerSource = (string) file_get_contents($root . '/portal/Controllers/HomeController.php');
$check(
    str_contains($homeControllerSource, "'items' => [")
        && str_contains($homeControllerSource, "'provenance' => null")
        && str_contains($homeControllerSource, "'next_offset' => null"),
    'API-12: el ejemplo del hero debe reflejar la proyección real de /v1/concepts/search.'
);
$check(!str_contains($homeControllerSource, "'approval_state' => 'approved'"), 'API-12: el ejemplo no debe inventar aprobación editorial.');

$check(is_file($root . '/web/sitemap.php'), 'Debe existir web/sitemap.php para ^sitemap\\.xml$.');
// El sitemap depende de PORTAL_SERVICE_REQUEST_LINK_ENABLED. Se fija a false
// para que la prueba sea idéntica en local y en producción, donde .env lo
// habilita legítimamente y añade /solicitud a las rutas localizadas.
$sitemapLinkEnvPrevious = [
    'ENV' => $_ENV['PORTAL_SERVICE_REQUEST_LINK_ENABLED'] ?? null,
    'SERVER' => $_SERVER['PORTAL_SERVICE_REQUEST_LINK_ENABLED'] ?? null,
];
$_ENV['PORTAL_SERVICE_REQUEST_LINK_ENABLED'] = 'false';
$_SERVER['PORTAL_SERVICE_REQUEST_LINK_ENABLED'] = 'false';
ob_start();
require $root . '/web/sitemap.php';
$sitemapXml = (string) ob_get_clean();
foreach ($sitemapLinkEnvPrevious as $bag => $previousValue) {
    if ($previousValue === null) {
        unset(${'_' . $bag}['PORTAL_SERVICE_REQUEST_LINK_ENABLED']);
    } else {
        ${'_' . $bag}['PORTAL_SERVICE_REQUEST_LINK_ENABLED'] = $previousValue;
    }
}
$sitemapDoc = new DOMDocument();
$check($sitemapDoc->loadXML($sitemapXml), 'El sitemap generado debe ser XML válido.');
$check(
    $sitemapDoc->getElementsByTagName('url')->length === 30,
    'El sitemap debe tener 30 URLs (3 locales × 10 rutas con prefijo de idioma).'
);
$check(str_contains($sitemapXml, '/terminos') && str_contains($sitemapXml, '/privacidad'), 'El sitemap debe publicar las páginas legales.');
$check(
    str_contains($sitemapXml, '/es-AR/docs') && str_contains($sitemapXml, '/es-AR/uvr')
        && !str_contains($sitemapXml, '?lang='),
    'El sitemap debe publicar Docs/UVR con prefijo de idioma y sin ?lang=.'
);
$check(substr_count($sitemapXml, 'hreflang="x-default"') === 30, 'Cada URL del sitemap debe declarar x-default.');
$check(is_file($root . '/web/robots.txt'), 'Debe existir robots.txt versionado.');
$robotsSource = (string) file_get_contents($root . '/web/robots.txt');
$check(str_contains($robotsSource, 'Sitemap: https://med.origen.ar/sitemap.xml'), 'robots.txt debe anunciar el sitemap real.');
$check(str_contains((string) file_get_contents($root . '/web/.htaccess'), '^robots\\.txt$ - [L]'), 'robots.txt no debe caer en el front controller.');
foreach (['terms', 'privacy'] as $legalDocument) {
    $check(is_file($root . '/portal/Views/legal/' . $legalDocument . '.php'), 'Falta la vista legal ' . $legalDocument . '.');
}
$legalRouteSource = (string) file_get_contents($root . '/portal/Router.php');
$check(
    str_contains($legalRouteSource, "\$section === 'terminos'")
        && str_contains($legalRouteSource, "\$section === 'privacidad'"),
    'El router debe servir las páginas legales localizadas.'
);
$footerSource = (string) file_get_contents($root . '/portal/Views/partials/footer.php');
$check(
    str_contains($footerSource, "I18n::localizedPath(\$locale, '/terminos')")
        && str_contains($footerSource, "I18n::localizedPath(\$locale, '/privacidad')"),
    'El footer debe enlazar las páginas legales en el idioma activo.'
);
foreach (['es-AR', 'en', 'pt-BR'] as $legalLocale) {
    $legalMessages = Yaml::parseFile($root . '/portal/translations/messages.' . $legalLocale . '.yaml');
    $check(
        is_array($legalMessages['legal']['terms'] ?? null)
            && is_array($legalMessages['legal']['privacy'] ?? null)
            && trim((string) ($legalMessages['legal']['effective_date'] ?? '')) !== '',
        'LEG-01: faltan páginas legales o fecha de vigencia (' . $legalLocale . ').'
    );
    $serviceMessages = $legalMessages['service_request'] ?? [];
    foreach ([
        'catalog_limited', 'notification_partial', 'notification_failed',
        'billing_one_time', 'billing_recurring',
        'email_confirmation_subject', 'email_confirmation_text',
    ] as $commercialKey) {
        $check(
            isset($serviceMessages[$commercialKey]) && is_string($serviceMessages[$commercialKey])
                && trim($serviceMessages[$commercialKey]) !== '',
            'COM-01/02/03: falta la clave service_request.' . $commercialKey . ' (' . $legalLocale . ').'
        );
    }
}
$check(str_contains($sitemapXml, '/oftar'), 'El sitemap debe incluir la página de OFTAR.');
$check(!str_contains($sitemapXml, '/cart'), 'El sitemap no debe incluir /cart.');
$check(
    !str_contains($sitemapXml, 'dentar-an') && !str_contains($sitemapXml, 'dentar-cl'),
    'El sitemap no debe publicar AN/CL sin aprobación explícita.'
);
$check(
    !str_contains($sitemapXml, 'dentar-in') && !str_contains($sitemapXml, 'dentar-pd')
    && !str_contains($sitemapXml, 'dentar-eq'),
    'El sitemap no debe incluir catálogos reservados.'
);

// 7. Docs: página independiente, i18n equivalente y contrato real.
$docsSource = (string) file_get_contents($root . '/web/docs.php');
$check(
    str_contains($docsSource, 'I18n::localizedPath($locale, \'/docs\')')
        && str_contains($docsSource, "\$currentPath = I18n::localizedPath(\$locale, '/docs')"),
    'Docs debe canónizar con el prefijo de idioma /{locale}/docs.'
);
$check(str_contains($docsSource, 'data-lang-link'), 'Docs debe renderizar su propio selector de idioma.');
$check(!str_contains($docsSource, 'I18n::alternateLinks'), 'Docs no debe usar alternateLinks() sobre la ruta legacy.');
$check(!str_contains($docsSource, 'language-switcher.php'), 'Docs no debe reutilizar el selector que genera /{locale}/docs.');
$check(
    str_contains($docsSource, '/assets/css/public.css')
    && str_contains($docsSource, 'filemtime')
    && str_contains($docsSource, 'partials/header.php')
    && str_contains($docsSource, 'partials/footer.php')
    && str_contains($docsSource, "\$currentPath = I18n::localizedPath(\$locale, '/docs')")
    && str_contains($docsSource, "\$activeNav = 'docs'"),
    'Docs debe usar el build Tailwind con cache busting por mtime y el header/footer compartidos.'
);
$check(
    str_contains($headerSource, 'sticky top-0 z-40')
    && str_contains($headerSource, 'lg:hidden')
    && str_contains($headerSource, 'nav-links.php'),
    'El header compartido debe conservar el menú sticky de las páginas públicas.'
);
$check(str_contains($docsSource, 'docs-search-input'), 'Docs debe incluir búsqueda interna.');
$check(
    !str_contains($docsSource, 'docs-toc')
    && !str_contains($docsSource, 'docs-toc-list'),
    'Docs no debe mostrar el índice lateral derecho.'
);
$check(
    str_contains($docsSource, '"field_languages": {') && str_contains($docsSource, '"items": {')
        && str_contains($docsSource, '"effective_language": null'),
    'API-13: el quickstart debe mostrar el meta real del wrapper común.'
);
$check(!str_contains($docsSource, '"fallback_applied": true'), 'API-13: el quickstart no debe inventar fallback.');
$check(str_contains($docsSource, 'data-breadcrumb-article'), 'Docs debe incluir breadcrumbs dinámicos.');
$check(!str_contains($docsSource, '{identifier}'), 'Docs debe usar {code} como en la spec y en el enrutador.');
$check(str_contains($docsSource, 'nomenclador-odontologico-ar'), 'Docs debe documentar el Nomenclador Odontológico Nacional.');
$check(str_contains($docsSource, 'dentar-pr'), 'Docs debe usar el catálogo real dentar-pr en los ejemplos.');
$check(str_contains($docsSource, 'DNT-PR-000001'), 'Docs debe usar ejemplos de código DENTAR coherentes.');
$check(!str_contains($docsSource, 'DNT-XXXXXX'), 'Docs no debe conservar el formato inventado DNT-XXXXXX.');
$check(str_contains($docsSource, 'https://api.origen.ar/fhir'), 'Docs debe publicar el entorno FHIR disponible.');
$check(!str_contains($docsSource, 'tab-btn active'), 'Docs no debe conservar el estado roto de pestañas del bloque LOINC.');
foreach (['$lookup', '$expand', '$validate-code', '$translate'] as $fhirOperation) {
    $check(str_contains($docsSource, $fhirOperation), 'Docs debe documentar ' . $fhirOperation . ' como operación disponible.');
}
$check(
    str_contains($docsSource, 'id="fhir"')
    && str_contains($docsSource, "renderSubhead('fhir-base'")
    && str_contains($docsSource, "renderArticleNav('fhir')"),
    'Docs debe incluir el artículo FHIR completo con navegación.'
);
$check(substr_count($docsSource, '"request_id"') >= 4, 'Los envelopes de ejemplo deben incluir request_id.');

preg_match_all('/href="#([A-Za-z0-9_-]+)"/', $docsSource, $docsAnchors);
preg_match_all('/id="([A-Za-z0-9_-]+)"/', $docsSource, $docsIds);
preg_match_all("/renderSubhead\\('([A-Za-z0-9_-]+)'/", $docsSource, $docsSubheads);
$docsAvailableIds = array_merge($docsIds[1], $docsSubheads[1]);
foreach (array_unique($docsAnchors[1]) as $docsAnchor) {
    $check(in_array($docsAnchor, $docsAvailableIds, true), 'Docs: ancla rota #' . $docsAnchor . '.');
}

preg_match_all("/^\s+'(curl|php|python|java|javascript|csharp)' =>/m", $docsSource, $docsCodeLangs);
$docsExpectedLangs = ['csharp', 'curl', 'java', 'javascript', 'php', 'python'];
sort($docsExpectedLangs);
$docsActualLangs = array_values(array_unique($docsCodeLangs[1]));
sort($docsActualLangs);
$check($docsActualLangs === $docsExpectedLangs, 'Docs debe ofrecer exactamente los seis lenguajes de ejemplo acordados.');
$check(str_contains($docsSource, 'data-code-pane="'), 'Cada lenguaje de ejemplo debe tener un panel de código.');
$check(str_contains($docsSource, 'foreach ($snippets as $lang => $code)'), 'Los paneles de código deben derivarse del mismo conjunto de ejemplos.');

$docsFlat = [];
$docsKeySets = [];
foreach (['es-AR', 'en', 'pt-BR'] as $locale) {
    $messages = Yaml::parseFile($root . '/portal/translations/messages.' . $locale . '.yaml');
    $docsNode = $messages['docs'] ?? [];
    $flat = [];
    $flattenDocs = static function (array $node, string $prefix) use (&$flattenDocs, &$flat): void {
        foreach ($node as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;
            if (is_array($value)) {
                $flattenDocs($value, $path);
            } else {
                $flat[$path] = $value;
            }
        }
    };
    $flattenDocs(is_array($docsNode) ? $docsNode : [], '');
    $docsFlat[$locale] = $flat;
    $docsKeySets[$locale] = array_keys($flat);
    foreach ($flat as $key => $value) {
        $check(is_string($value) && trim($value) !== '', 'Docs ' . $locale . ': valor vacío en docs.' . $key . '.');
    }
}
$docsBaseKeys = $docsKeySets['es-AR'];
sort($docsBaseKeys);
foreach (['en', 'pt-BR'] as $locale) {
    $localeKeys = $docsKeySets[$locale];
    sort($localeKeys);
    $check($localeKeys === $docsBaseKeys, 'Docs: paridad de claves entre es-AR y ' . $locale . '.');
}

preg_match_all("/\\\$t\\('([^']+)'/", $docsSource, $docsUsedKeys);
$docsArticles = ['overview', 'auth', 'conventions', 'quickstart', 'search', 'catalogs', 'mappings', 'clinical', 'dental', 'fhir', 'pending', 'openapi', 'support'];
$docsDynamicKeys = [];
foreach ($docsArticles as $docsArticle) {
    foreach (['title', 'lead', 'keywords'] as $docsField) {
        $docsDynamicKeys[] = 'docs.article.' . $docsArticle . '.' . $docsField;
    }
}
foreach (['start', 'core', 'domain', 'operations'] as $docsGroup) {
    $docsDynamicKeys[] = 'docs.nav.groups.' . $docsGroup;
}
foreach (['es', 'en', 'pt'] as $docsLanguage) {
    $docsDynamicKeys[] = 'docs.lang.' . $docsLanguage;
}
foreach (array_unique(array_merge($docsUsedKeys[1], $docsDynamicKeys)) as $docsKey) {
    if (!str_starts_with($docsKey, 'docs.') || str_ends_with($docsKey, '.')) {
        continue;
    }
    $check(array_key_exists(substr($docsKey, 5), $docsFlat['es-AR']), 'Docs: falta la clave ' . $docsKey . '.');
}
$check(
    isset($docsFlat['es-AR']['fhir.base_text'], $docsFlat['es-AR']['fhir.lookup_text'], $docsFlat['es-AR']['fhir.expand_text'], $docsFlat['es-AR']['fhir.validate_text'], $docsFlat['es-AR']['fhir.translate_text'])
    && !isset($docsFlat['es-AR']['pending.fhir_text']),
    'Docs debe documentar FHIR como disponible y quitar la entrada de pendientes.'
);
$check(
    str_contains($docsFlat['es-AR']['dental.codes_text'], 'DNT-PR-NNNNNN')
    && str_contains($docsFlat['es-AR']['dental.codes_text'], 'DNT-DX-NNNNNN'),
    'Docs debe usar los formatos reales de códigos DENTAR-PR y DENTAR-DX.'
);
$check(
    str_contains($docsSource, "renderSubhead('catalogs-future'")
    && str_contains($docsSource, "renderSubhead('clinical-oftar'")
    && str_contains($docsSource, "renderSubhead('dental-future'"),
    'Docs debe incluir los catálogos DENTAR y OFTAR previstos.'
);
$check(
    str_contains($docsFlat['es-AR']['catalogs.future_dentar_status'] ?? '', 'DENTAR-AN')
    && str_contains($docsFlat['es-AR']['catalogs.future_oftar_status'] ?? '', 'OFTAR-AN')
    && str_contains($docsFlat['es-AR']['clinical.oftar_text'] ?? '', 'OFTAR-IN')
    && str_contains($docsFlat['es-AR']['dental.future_text'] ?? '', 'DENTAR-CL'),
    'Docs debe nombrar los códigos futuros de DENTAR y OFTAR.'
);

// 8. UVR: metodología propuesta, página independiente e i18n equivalente.
$uvrSource = (string) file_get_contents($root . '/web/uvr.php');
$check(
    str_contains($uvrSource, 'I18n::localizedPath($locale, \'/uvr\')')
        && str_contains($uvrSource, "\$currentPath = I18n::localizedPath(\$locale, '/uvr')"),
    'UVR debe canónizar con el prefijo de idioma /{locale}/uvr.'
);
$check(str_contains($uvrSource, 'data-lang-link'), 'UVR debe renderizar su propio selector de idioma.');
$check(!str_contains($uvrSource, 'language-switcher.php'), 'UVR no debe reutilizar el selector legacy.');
$check(!str_contains($uvrSource, 'I18n::alternateLinks'), 'UVR no debe usar alternateLinks() sobre la ruta legacy.');
$check(
    str_contains($uvrSource, '/assets/css/public.css')
    && str_contains($uvrSource, 'filemtime')
    && str_contains($uvrSource, 'partials/header.php')
    && str_contains($uvrSource, 'partials/footer.php')
    && str_contains($uvrSource, "\$currentPath = I18n::localizedPath(\$locale, '/uvr')")
    && str_contains($uvrSource, "\$activeNav = 'uvr'"),
    'UVR debe usar el build Tailwind con cache busting por mtime y el header/footer compartidos.'
);
$check(
    str_contains($uvrSource, 'salud-bienestar.svg'),
    'UVR debe incluir la marca de agua de salud y bienestar.'
);
$check(
    str_contains((string) file_get_contents($root . '/portal/Views/about.php'), 'salud-bienestar.svg'),
    'About debe incluir la marca de agua de salud y bienestar.'
);
$check(
    str_contains((string) file_get_contents($root . '/portal/Views/about.php'), 'about.kang_text')
    && str_contains((string) file_get_contents($root . '/portal/Views/about.php'), 'about.kang_title'),
    'About debe mostrar la leyenda del ideograma 康 (kāng) junto al CTA.'
);
foreach (['es-AR', 'en', 'pt-BR'] as $kangLocale) {
    $kangMessages = Yaml::parseFile($root . '/portal/translations/messages.' . $kangLocale . '.yaml');
    $check(
        trim((string) ($kangMessages['about']['kang_title'] ?? '')) !== ''
        && trim((string) ($kangMessages['about']['kang_text'] ?? '')) !== '',
        $kangLocale . ': faltan las claves about.kang_title o about.kang_text.'
    );
}
$check(
    str_contains((string) file_get_contents($root . '/portal/Views/contact.php'), 'salud-bienestar.svg'),
    'Contacto debe incluir la marca de agua debajo del card de correo directo.'
);
$check(
    str_contains((string) file_get_contents($root . '/portal/Views/legal/terms.php'), 'salud-bienestar.svg'),
    'Términos debe incluir la marca de agua de salud y bienestar.'
);
$check(
    str_contains((string) file_get_contents($root . '/portal/Views/legal/privacy.php'), 'salud-bienestar.svg'),
    'Privacidad debe incluir la marca de agua de salud y bienestar.'
);
$check(
    str_contains($headerSource, 'sticky top-0 z-40')
    && str_contains($headerSource, 'lg:hidden')
    && str_contains($headerSource, 'nav-links.php'),
    'El header compartido debe conservar el menú sticky de las páginas públicas.'
);
$check(str_contains($uvrSource, 'uvr-search-input'), 'UVR debe incluir búsqueda interna.');
$check(
    !str_contains($uvrSource, 'uvr-toc')
    && !str_contains($uvrSource, 'uvr-toc-list'),
    'UVR no debe mostrar el índice lateral derecho.'
);
$check(str_contains($uvrSource, 'data-breadcrumb-article'), 'UVR debe incluir breadcrumbs dinámicos.');
$check(str_contains($uvrSource, 'data-formula'), 'UVR debe permitir copiar fórmulas.');
$check(str_contains($uvrSource, 'README-UVR.md'), 'UVR debe declarar README-UVR.md como fuente.');
$check(!str_contains($uvrSource, '/v1/uvr'), 'UVR no debe presentar endpoints inexistentes.');
$check(!str_contains($uvrSource, 'professioniabial'), 'UVR no debe reproducir el error tipográfico del README.');
$check(
    str_contains($docsSource, "I18n::localizedPath(\$locale, '/uvr')"),
    'Docs debe enlazar a la metodología UVR en el idioma activo.'
);

preg_match_all('/href="#([A-Za-z0-9_-]+)"/', $uvrSource, $uvrAnchors);
preg_match_all('/id="([A-Za-z0-9_-]+)"/', $uvrSource, $uvrIds);
preg_match_all("/renderSubhead\\('([A-Za-z0-9_-]+)'/", $uvrSource, $uvrSubheads);
preg_match_all("/renderFormula\\('[^']+', '([A-Za-z0-9_-]+)'/", $uvrSource, $uvrFormulas);
$uvrAvailableIds = array_merge($uvrIds[1], $uvrSubheads[1], $uvrFormulas[1]);
foreach (array_unique($uvrAnchors[1]) as $uvrAnchor) {
    $check(in_array($uvrAnchor, $uvrAvailableIds, true), 'UVR: ancla rota #' . $uvrAnchor . '.');
}
$check(count($uvrFormulas[1]) === 7, 'UVR debe publicar siete fórmulas copiables.');
$check(substr_count($uvrSource, 'data-article="') === 16, 'UVR debe publicar 16 secciones.');

$uvrFlat = [];
$uvrKeySets = [];
foreach (['es-AR', 'en', 'pt-BR'] as $locale) {
    $messages = Yaml::parseFile($root . '/portal/translations/messages.' . $locale . '.yaml');
    $uvrNode = $messages['uvr'] ?? [];
    $flat = [];
    $flattenUvr = static function (array $node, string $prefix) use (&$flattenUvr, &$flat): void {
        foreach ($node as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;
            if (is_array($value)) {
                $flattenUvr($value, $path);
            } else {
                $flat[$path] = $value;
            }
        }
    };
    $flattenUvr(is_array($uvrNode) ? $uvrNode : [], '');
    $uvrFlat[$locale] = $flat;
    $uvrKeySets[$locale] = array_keys($flat);
    foreach ($flat as $key => $value) {
        $check(is_string($value) && trim($value) !== '', 'UVR ' . $locale . ': valor vacío en uvr.' . $key . '.');
    }
}
$uvrBaseKeys = $uvrKeySets['es-AR'];
sort($uvrBaseKeys);
foreach (['en', 'pt-BR'] as $locale) {
    $uvrLocaleKeys = $uvrKeySets[$locale];
    sort($uvrLocaleKeys);
    $check($uvrLocaleKeys === $uvrBaseKeys, 'UVR: paridad de claves entre es-AR y ' . $locale . '.');
}

preg_match_all("/'uvr\\.([A-Za-z0-9_.]+)'/", $uvrSource, $uvrUsedKeys);
$uvrSections = ['status', 'intro', 'concept', 'components', 'calculation', 'determination', 'scale', 'geographic', 'monetary', 'distinction', 'rvu', 'sources', 'traceability', 'governance', 'scope', 'roadmap'];
$uvrDynamicKeys = [];
foreach ($uvrSections as $uvrSection) {
    foreach (['title', 'lead', 'keywords'] as $uvrField) {
        $uvrDynamicKeys[] = 'article.' . $uvrSection . '.' . $uvrField;
    }
}
foreach (['foundation', 'model', 'operations'] as $uvrGroup) {
    $uvrDynamicKeys[] = 'nav.groups.' . $uvrGroup;
}
foreach (['es', 'en', 'pt'] as $uvrLanguage) {
    $uvrDynamicKeys[] = 'lang.' . $uvrLanguage;
}
foreach (array_unique(array_merge($uvrUsedKeys[1], $uvrDynamicKeys)) as $uvrKey) {
    if (str_ends_with($uvrKey, '.')) {
        continue;
    }
    $check(array_key_exists($uvrKey, $uvrFlat['es-AR']), 'UVR: falta la clave uvr.' . $uvrKey . '.');
}
$check(
    str_contains($uvrFlat['es-AR']['status.pending_text'], 'No hay endpoints públicos')
        && str_contains($uvrFlat['es-AR']['status.pending_text'], 'no un arancel'),
    'UVR debe declarar que no hay endpoints de valoración.'
);
$check(
    str_contains($uvrFlat['es-AR']['common.illustrative'], 'No representa un arancel'),
    'UVR debe marcar los ejemplos como ilustrativos.'
);
$check(
    str_contains($uvrFlat['es-AR']['rvu.warning'], 'no son equivalentes'),
    'UVR debe negar la equivalencia con RVU de Medicare.'
);
$check(
    str_contains($uvrFlat['es-AR']['geographic.gradual_warning'], 'No se deberán inventar'),
    'UVR debe prohibir índices geográficos inventados.'
);
$check(
    $uvrFlat['es-AR']['calculation.formula'] === 'total_uvr = work_uvr + practice_expense_uvr + professional_liability_uvr',
    'UVR debe conservar la fórmula básica literal.'
);
$check(
    $uvrFlat['es-AR']['geographic.formula_liability'] === 'adjusted_professional_liability_uvr = professional_liability_uvr × uvr_geo_professional_liability_index',
    'UVR debe corregir la fórmula geográfica del README.'
);

// 6. Fase 1 / M1 — identidad, RBAC y auditoría de acceso.
$adminClasses = [
    '/portal/Admin/PasswordHasher.php',
    '/portal/Admin/Token.php',
    '/portal/Admin/Rbac.php',
];
foreach ($adminClasses as $adminClass) {
    $check(is_file($root . $adminClass), 'Falta la clase ' . $adminClass . '.');
}
require_once $root . '/portal/Admin/PasswordHasher.php';
require_once $root . '/portal/Admin/Token.php';
require_once $root . '/portal/Admin/Rbac.php';

use OrigenSalud\Portal\Admin\PasswordHasher;
use OrigenSalud\Portal\Admin\Rbac;
use OrigenSalud\Portal\Admin\Token;

$hasher = new PasswordHasher('pepper-de-prueba');
$hash = $hasher->hash('clave-segura-de-prueba');
$check($hash !== 'clave-segura-de-prueba', 'El hash no debe ser la contraseña en claro.');
$check($hasher->verify('clave-segura-de-prueba', $hash), 'verify() debe aceptar la contraseña correcta.');
$check(!$hasher->verify('otra-clave-de-prueba', $hash), 'verify() debe rechazar una contraseña distinta.');
$check(
    str_starts_with($hash, defined('PASSWORD_ARGON2ID') ? '$argon2id$' : '$2y$'),
    'El hash debe usar Argon2id (o bcrypt como reserva).'
);

$tokenA = Token::random();
$tokenB = Token::random();
$check(strlen($tokenA) === 64 && $tokenA !== $tokenB, 'Los tokens deben ser aleatorios de 64 hexadecimales.');
$check(Token::hash($tokenA) === hash('sha256', $tokenA), 'El token almacenado debe ser su hash SHA-256.');
$check(Token::verify($tokenA, Token::hash($tokenA)), 'Token::verify() debe aceptar el token correcto.');
$check(!Token::verify($tokenB, Token::hash($tokenA)), 'Token::verify() debe rechazar otro token.');
$check(Token::isValidHex($tokenA) && !Token::isValidHex('no-hex'), 'isValidHex() debe validar el formato.');

$check(Rbac::hasPermission(['catalog.view'], 'catalog.view'), 'RBAC debe reconocer un permiso otorgado.');
$check(!Rbac::hasPermission(['catalog.view'], 'catalog.publish'), 'RBAC debe negar un permiso no otorgado.');
$check(Rbac::hasPermission(['*'], 'catalog.publish'), 'El comodín debe otorgar todos los permisos.');
$check(!Rbac::hasPermission(['catalog.view'], 'permission.inexistente'), 'RBAC debe negar códigos desconocidos.');
$grants = [
    ['catalog_code' => 'dentar-pr', 'operation' => 'propose', 'allowed' => true],
    ['catalog_code' => 'dentar-pr', 'operation' => 'publish', 'allowed' => false],
];
$check(Rbac::canAccessCatalog($grants, 'dentar-pr', 'propose'), 'El grant explícito debe permitir la operación.');
$check(!Rbac::canAccessCatalog($grants, 'dentar-pr', 'publish'), 'Una denegación explícita debe ganar.');
$check(!Rbac::canAccessCatalog($grants, 'snomed', 'propose'), 'Sin grant no se permite el acceso.');
$check(Rbac::canAccessCatalog([], 'snomed', 'propose', ['*']), 'El superadministrador accede a todo.');
$check(
    Rbac::canApprove('7', '8', ['catalog.approve']),
    'La separación de funciones permite aprobar una propuesta ajena.'
);
$check(
    !Rbac::canApprove('7', '7', ['catalog.approve']),
    'Nadie debe aprobar su propia propuesta.'
);

$m1SqlPath = $root . '/sql/09_admin/fase1_identidad.sql';
$check(is_file($m1SqlPath), 'Debe existir la migración propuesta de M1.');
$m1Sql = is_file($m1SqlPath) ? (string) file_get_contents($m1SqlPath) : '';
$check(str_starts_with(ltrim($m1Sql), '--'), 'La migración M1 debe comenzar con el aviso de no ejecución.');
$check(str_contains($m1Sql, 'BEGIN;') && str_contains($m1Sql, 'COMMIT;'), 'M1 debe ser transaccional.');
$check(str_contains($m1Sql, 'CREATE SCHEMA IF NOT EXISTS os_admin'), 'M1 debe crear el esquema os_admin.');
$check(str_contains($m1Sql, 'os_admin.audit_log') && str_contains($m1Sql, 'trg_audit_log_immutable'), 'M1 debe crear la auditoría append-only.');
$check(str_contains($m1Sql, 'origen_admin'), 'M1 debe crear el rol de aplicación aislado.');
$check(
    preg_match('/GRANT\s+SELECT,\s*INSERT\s+ON\s+os_admin\.membership\s+TO\s+origen_admin/i', $m1Sql) === 1,
    'M1 debe permitir INSERT en membership para el bootstrap de roles.'
);
$check(!preg_match('/\bDROP\s+TABLE\b|\bDROP\s+COLUMN\b|\bTRUNCATE\b|\bDELETE\s+FROM\b/i', $m1Sql), 'M1 debe ser aditiva.');
$check(!preg_match('/\bGRANT\s+[^\n]+\bTO\s+PUBLIC\b/i', $m1Sql), 'M1 no debe otorgar privilegios a PUBLIC.');
$check(!preg_match('/\b(?:INSERT|UPDATE)\s+(?:INTO\s+)?(?:public\.)?os_catalog/i', $m1Sql), 'M1 no debe modificar os_catalog_*.');
$check(is_file($root . '/sql/09_admin/README.md'), 'Debe existir el README de M1.');
$check(is_file($root . '/sql/09_admin/verificacion.sql'), 'Debe existir la verificación SELECT-only de M1.');

$m1Files = [
    '/portal/Repositories/AdminDatabase.php',
    '/portal/Repositories/AuditRepository.php',
    '/portal/Repositories/UserRepository.php',
    '/portal/Repositories/SessionRepository.php',
    '/portal/Repositories/RbacRepository.php',
    '/portal/Repositories/AuthThrottleRepository.php',
    '/portal/Repositories/PasswordResetRepository.php',
    '/portal/Admin/AuditLogger.php',
    '/portal/Admin/AuthService.php',
    '/portal/Admin/AdminGuard.php',
    '/portal/Controllers/AdminAuthController.php',
    '/portal/Controllers/AdminHomeController.php',
    '/portal/Views/layouts/admin.php',
    '/portal/Views/admin/login.php',
    '/portal/Views/admin/forgot.php',
    '/portal/Views/admin/reset.php',
    '/portal/Views/admin/home.php',
    '/portal/Views/admin/audit.php',
    '/portal/Views/admin/denied.php',
    '/tools/php/admin_bootstrap.php',
];
foreach ($m1Files as $m1File) {
    $check(is_file($root . $m1File), 'Falta el artefacto de Fase 1: ' . $m1File . '.');
}

$configSource = (string) file_get_contents($root . '/portal/Config.php');
$check(str_contains($configSource, 'function adminDatabase()'), 'Config debe exponer la conexión acotada a os_admin.');
$check(str_contains($configSource, 'function adminAuth()'), 'Config debe exponer los parámetros de autenticación.');
$envExample = (string) file_get_contents($root . '/.env.example');
$check(str_contains($envExample, 'PORTAL_ADMIN_DB_DSN='), '.env.example debe documentar la DSN administrativa.');
$check(str_contains($envExample, 'ADMIN_PASSWORD_PEPPER='), '.env.example debe documentar el pepper.');

$routerSource = (string) file_get_contents($root . '/portal/Router.php');
$check(str_contains($routerSource, "'/admin'"), 'El router debe registrar las rutas del panel.');
$check(str_contains($routerSource, 'AdminGuard::requireSecure()'), 'Todas las rutas del panel deben exigir HTTPS configurable.');
$adminLayout = (string) file_get_contents($root . '/portal/Views/layouts/admin.php');
$check(!str_contains($adminLayout, 'nav-links.php'), 'El panel no debe usar la navegación pública.');
$adminLoginSource = (string) file_get_contents($root . '/portal/Views/admin/login.php');
$check(
    str_contains($adminLoginSource, "I18n::localizedPath(\$locale, '/')")
    && str_contains($adminLoginSource, "e(\$t('admin.login.back_site'))"),
    'El login del panel debe ofrecer un enlace localizado de vuelta al sitio público.'
);
$authServiceSource = (string) file_get_contents($root . '/portal/Admin/AuthService.php');
$check(str_contains($authServiceSource, 'session_regenerate_id(true)'), 'El login debe regenerar el id de sesión.');
$check(str_contains($authServiceSource, 'AuthThrottleRepository::checkAndHit'), 'El login debe usar aceleración persistente.');
$check(!str_contains($authServiceSource, 'os_catalog'), 'AuthService no debe tocar tablas terminológicas.');

$adminKeys = [
    'admin/login/title', 'admin/login/lead', 'admin/login/submit', 'admin/login/back_site',
    'admin/forgot/title', 'admin/reset/title', 'admin/home/title',
    'admin/audit/title', 'admin/denied/title', 'admin/logout',
];
$adminKeySets = [];
foreach (['es-AR', 'en', 'pt-BR', 'es'] as $adminLocale) {
    $adminMessages = Yaml::parseFile($root . '/portal/translations/messages.' . $adminLocale . '.yaml');
    $adminFlat = [];
    $flattenAdmin = static function (array $node, string $prefix) use (&$flattenAdmin, &$adminFlat): void {
        foreach ($node as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . (string) $key;
            if (is_array($value)) {
                $flattenAdmin($value, $path);
                continue;
            }
            $adminFlat[$path] = $value;
        }
    };
    $flattenAdmin(is_array($adminMessages['admin'] ?? null) ? $adminMessages['admin'] : [], '');
    foreach ($adminKeys as $adminKey) {
        $check(array_key_exists(str_replace('/', '.', substr($adminKey, 6)), $adminFlat), $adminLocale . ': falta la clave ' . $adminKey . '.');
    }
    $adminKeySets[$adminLocale] = array_keys($adminFlat);
}
sort($adminKeySets['es-AR']);
foreach (['en', 'pt-BR', 'es'] as $adminLocale) {
    $otherKeys = $adminKeySets[$adminLocale];
    sort($otherKeys);
    $check($otherKeys === $adminKeySets['es-AR'], 'Fase 1: paridad de claves admin entre es-AR y ' . $adminLocale . '.');
}

require_once $root . '/portal/i18n/I18n.php';
$adminWelcome = \OrigenSalud\Web\I18n::trans(
    'admin.home.welcome',
    ['%name%' => 'Prueba'],
    'es-AR'
);
$check(
    str_contains($adminWelcome, 'Prueba') && !str_contains($adminWelcome, '%Prueba%'),
    'El saludo del panel debe interpolar %name% sin dejar los signos.'
);

// 7. Fase 2 / M2 — gestión: organizaciones, invitaciones y memberships.
$m2Files = [
    '/sql/09_admin/fase2_gobernanza.sql',
    '/sql/09_admin/verificacion_fase2.sql',
    '/docs/architecture/fase2-organizaciones-invitaciones.md',
    '/portal/Admin/GovernanceException.php',
    '/portal/Admin/GovernanceService.php',
    '/portal/Repositories/OrganizationRepository.php',
    '/portal/Repositories/MembershipRepository.php',
    '/portal/Repositories/InvitationRepository.php',
    '/portal/Repositories/CatalogGrantRepository.php',
    '/portal/Repositories/CatalogReferenceRepository.php',
    '/portal/Controllers/AdminForm.php',
    '/portal/Controllers/AdminOrganizationController.php',
    '/portal/Controllers/AdminInvitationController.php',
    '/portal/Controllers/AdminMembershipController.php',
    '/portal/Controllers/AdminContextController.php',
    '/portal/Views/admin/organizations.php',
    '/portal/Views/admin/organization.php',
    '/portal/Views/admin/invitations.php',
    '/portal/Views/admin/invite.php',
    '/portal/Views/admin/_flash.php',
    '/portal/Views/admin/_grant_choices.php',
];
foreach ($m2Files as $m2File) {
    $check(is_file($root . $m2File), 'Falta el artefacto M2 ' . $m2File . '.');
}

$m2Sql = (string) file_get_contents($root . '/sql/09_admin/fase2_gobernanza.sql');
$check(str_starts_with(ltrim($m2Sql), '--'), 'La migración M2 debe comenzar con el aviso de no ejecución.');
$check(
    str_contains($m2Sql, 'BEGIN;') && str_contains($m2Sql, 'COMMIT;'),
    'La migración M2 debe ser transaccional.'
);
$m2SqlSinComentarios = (string) preg_replace('/^\s*--.*$/m', '', $m2Sql);
foreach (['DROP TABLE', 'DROP COLUMN', 'DROP SCHEMA', 'TRUNCATE', 'DELETE FROM'] as $forbiddenSql) {
    $check(
        !preg_match('/\b' . str_replace(' ', '\s+', $forbiddenSql) . '\b/i', $m2SqlSinComentarios),
        'La migración M2 no debe contener ' . $forbiddenSql . '.'
    );
}
foreach (['os_admin.invitation', 'os_admin.invitation_grant', 'token_hash', 'membership_id'] as $sqlPiece) {
    $check(str_contains($m2Sql, $sqlPiece), 'La migración M2 debe incluir ' . $sqlPiece . '.');
}
$check(
    str_contains($m2Sql, 'uq_catalog_grant_global') && str_contains($m2Sql, 'uq_catalog_grant_membership'),
    'M2 debe separar los grants globales de los grants por membership con índices parciales.'
);
$check(
    str_contains($m2Sql, 'trg_catalog_grant_membership_user'),
    'M2 debe impedir grants de membership de otro usuario.'
);
foreach (['admin.orgs.manage', 'admin.invites.manage', 'admin.memberships.manage', 'admin.grants.manage'] as $newPermission) {
    $check(str_contains($m2Sql, $newPermission), 'La migración M2 debe crear el permiso ' . $newPermission . '.');
    $check(array_key_exists($newPermission, \OrigenSalud\Portal\Admin\Rbac::PERMISSIONS), 'RBAC debe exponer ' . $newPermission . '.');
}
$m2Verify = (string) file_get_contents($root . '/sql/09_admin/verificacion_fase2.sql');
$check(str_contains($m2Verify, 'BEGIN READ ONLY'), 'La verificación M2 debe usar BEGIN READ ONLY.');
$check(str_contains($m2Verify, 'ROLLBACK'), 'La verificación M2 debe finalizar con ROLLBACK.');

// Regresión: M2 no agregó updated_by_user_id a membership (solo a organization).
// El repositorio debe usar exactamente el esquema aplicado; de lo contrario la
// asignación de miembros falla con "El servicio no está disponible".
$membershipRepoSource = (string) file_get_contents($root . '/portal/Repositories/MembershipRepository.php');
$check(
    !str_contains($membershipRepoSource, 'updated_by_user_id'),
    'membership no tiene la columna updated_by_user_id; el repositorio no debe referenciarla.'
);
$check(
    str_contains($membershipRepoSource, 'created_by_user_id')
        && str_contains($membershipRepoSource, 'updated_at = now()'),
    'membership debe conservar creador y fecha de actualización usando columnas existentes.'
);

$check(
    \OrigenSalud\Portal\Admin\Rbac::canGrantRole(['*'], ['superadmin'], 'superadmin'),
    'El superadministrador puede otorgar cualquier rol.'
);
$check(
    !\OrigenSalud\Portal\Admin\Rbac::canGrantRole(['admin.view'], ['editor'], 'superadmin'),
    'Nadie sin comodín puede otorgar superadmin.'
);
$check(
    !\OrigenSalud\Portal\Admin\Rbac::canGrantRole(['admin.view'], ['editor'], 'reviewer'),
    'El techo de permisos impide otorgar un rol con permisos ausentes.'
);
$check(
    !\OrigenSalud\Portal\Admin\Rbac::canGrantRole(['*'], ['superadmin'], 'rol_inexistente'),
    'No se pueden otorgar roles inexistentes.'
);
$check(\OrigenSalud\Portal\Admin\Rbac::isValidOrganizationType('health_center'), 'health_center debe ser un tipo válido.');
$check(!\OrigenSalud\Portal\Admin\Rbac::isValidOrganizationType('otro'), 'Un tipo arbitrario debe ser rechazado.');
$check(\OrigenSalud\Portal\Admin\Rbac::isValidOperation('propose'), 'propose debe ser una operación válida.');
$check(!\OrigenSalud\Portal\Admin\Rbac::isValidOperation('drop'), 'La operación drop debe ser rechazada.');

$configSource = (string) file_get_contents($root . '/portal/Config.php');
$check(str_contains($configSource, 'function adminBaseUrl()'), 'Config debe exponer la URL base del panel.');
$check(str_contains($configSource, "'invite_ttl'"), 'Config debe exponer el TTL de invitaciones.');
$check(str_contains($configSource, "'invite_max_ttl'"), 'Config debe exponer el tope de TTL de invitaciones.');
$envSource = (string) file_get_contents($root . '/.env.example');
foreach (['ADMIN_BASE_URL=', 'ADMIN_INVITE_TTL=', 'ADMIN_INVITE_MAX_TTL=', 'ADMIN_INVITE_RESEND_MIN='] as $envKey) {
    $check(str_contains($envSource, $envKey), '.env.example debe documentar ' . $envKey . '.');
}
$check(
    str_contains($envSource, 'WEB_BASE_URL=https://med.origen.ar')
        && str_contains($envSource, 'ADMIN_BASE_URL=https://med.origen.ar'),
    '.env.example debe apuntar el panel al host web, no al host de la API.'
);
$check(str_contains($envSource, 'SMTP_FROM='), '.env.example debe documentar SMTP_FROM.');

$routerSource = (string) file_get_contents($root . '/portal/Router.php');
foreach (['organizations', 'invitations', 'invite', 'memberships', 'context'] as $m2Route) {
    $check(
        str_contains($routerSource, "'" . $m2Route . "'"),
        'El router debe registrar el segmento ' . $m2Route . ' bajo /admin.'
    );
}
$m2Layout = (string) file_get_contents($root . '/portal/Views/layouts/admin.php');
$check(str_contains($m2Layout, "action=\"/admin/context\""), 'El panel debe ofrecer el selector de contexto activo.');
$check(str_contains($m2Layout, "Rbac::hasPermission"), 'La navegación debe ocultarse según permisos.');

$governanceSource = (string) file_get_contents($root . '/portal/Admin/GovernanceService.php');
foreach ([
    'organization_created', 'invitation_created', 'invitation_resent', 'invitation_revoked',
    'invitation_accepted', 'invitation_accept_failed', 'membership_created', 'membership_suspended',
    'membership_revoked', 'catalog_grant_updated', 'organization_context_switched',
] as $auditEvent) {
    $check(
        str_contains($governanceSource . $routerSource . (string) file_get_contents($root . '/portal/Admin/AuthService.php'), $auditEvent),
        'M2 debe auditar el evento ' . $auditEvent . '.'
    );
}
$check(
    !str_contains($governanceSource, 'AuditLogger::record($token'),
    'El token de invitación nunca debe enviarse a la auditoría.'
);
$smtpMailerSource = (string) file_get_contents($root . '/portal/Services/SmtpMailer.php');
$check(
    str_contains($smtpMailerSource, "return self::fail('smtp_rcpt_failed', \$rcpt);")
        && str_contains($smtpMailerSource, "private static function fail(string \$error, string \$detail = '')")
        && str_contains($smtpMailerSource, 'mb_substr($detail, 0, 300)'),
    'El cliente SMTP debe capturar y acotar la respuesta del servidor en cada fallo.'
);
$check(
    str_contains($governanceSource, "isset(\$mail['detail'])")
        && str_contains($governanceSource, "\$reason .= ' | ' . \$detail;")
        && str_contains($governanceSource, "'reason' => mb_substr(\$reason, 0, 500)"),
    'El fallo de mail debe auditar el motivo detallado del servidor SMTP.'
);
$portalConfigSource = (string) file_get_contents($root . '/portal/Config.php');
$check(
    str_contains($portalConfigSource, "env('SMTP_FROM'")
        && str_contains($portalConfigSource, "env('SMTP_USER'")
        && str_contains($portalConfigSource, "'from' => \$from"),
    'El remitente SMTP debe alinearse con el usuario autenticado, con SMTP_FROM como override.'
);
$check(
    str_contains($smtpMailerSource, "'MAIL FROM:<' . \$config['from'] . '>'")
        && str_contains($smtpMailerSource, "'From: ' . \$from"),
    'El sobre y la cabecera From deben usar el mismo remitente configurado.'
);
$i18nSource = (string) file_get_contents($root . '/portal/i18n/I18n.php');
$check(
    str_contains($i18nSource, 'public const DEFAULT_LOCALE = \'es-AR\'')
        && str_contains($i18nSource, 'self::$resolvedFrom = \'config\'')
        && str_contains($i18nSource, 'self::$resolvedFrom !== \'header\''),
    'es-AR debe ser el default efectivo y no persistirse una preferencia del navegador.'
);
$adminFormSource = (string) file_get_contents($root . '/portal/Controllers/AdminForm.php');
$inviteControllerSource = (string) file_get_contents($root . '/portal/Controllers/AdminInvitationController.php');
$loginViewSource = (string) file_get_contents($root . '/portal/Views/admin/login.php');
$check(
    str_contains($adminFormSource, 'public static function success(string $redirect, string $key, array $values = [])')
        && str_contains($adminFormSource, '\'email\' => is_string($values[\'email\'] ?? null)'),
    'El flash de éxito debe poder transportar el correo para precargar el login.'
);
$check(
    str_contains($inviteControllerSource, '\'email\' => (string) ($accepted[\'email\'] ?? \'\')')
        && str_contains($governanceSource, 'return [\'ok\' => true, \'user_id\' => $userId, \'email\' => $email]'),
    'Tras aceptar la invitación se debe devolver el correo al redirect de login.'
);
$check(
    str_contains($loginViewSource, 'value="<?= e($email) ?>"')
        && preg_match('/name="password"[^>]*\bvalue=/s', $loginViewSource) !== 1,
    'El login debe precargar el correo y nunca la contraseña.'
);
$check(
    str_contains($governanceSource, 'Token::hash($token)'),
    'Solo el hash del token debe persistirse.'
);
$check(
    str_contains($governanceSource, 'countActiveGlobalSuperadmins') && str_contains($governanceSource, 'last_superadmin'),
    'M2 debe proteger al último superadministrador global.'
);
$check(
    str_contains($governanceSource, 'CatalogReferenceRepository::exists') && !str_contains($m2Sql, 'REFERENCES public.os_catalog'),
    'El código de catálogo se valida con la conexión pública, sin FK desde os_admin.'
);

$m2I18nKeys = [
    'admin.orgs.title', 'admin.invites.title', 'admin.members.title', 'admin.context.label',
    'admin.invite.title', 'admin.grants.hint', 'admin.messages.invite_accepted',
    'admin.errors.last_superadmin', 'admin.errors.grant_required',
    'admin.grants.title', 'admin.grants.allow', 'admin.grants.deny',
    'admin.grants.deny_title', 'admin.grants.deny_help', 'admin.grants.member_title',
    'admin.grants.role_auto', 'admin.grants.all', 'admin.grants.none',
    'admin.grants.catalog_toggle_title',
    'admin.grants.ops.view', 'admin.grants.ops.propose', 'admin.grants.ops.edit_draft',
    'admin.grants.ops.review', 'admin.grants.ops.approve', 'admin.grants.ops.publish',
    'admin.roles.org_type.health_center',
];

// Los grants se eligen con casillas: sin campos de texto libres para catalog_code.
$grantChoicesView = (string) file_get_contents($root . '/portal/Views/admin/_grant_choices.php');
$check(str_contains($grantChoicesView, "'grant_allow'"), 'El selector debe ofrecer casillas de permiso.');
$check(str_contains($grantChoicesView, "'grant_deny'"), 'El selector debe ofrecer casillas de denegación.');
$check(
    str_contains($grantChoicesView, 'Rbac::CATALOG_OPERATIONS')
        && str_contains($grantChoicesView, '<details class="admin-grants-deny">'),
    'El selector debe usar operaciones válidas y mantener las denegaciones plegadas.'
);
$check(
    !str_contains($grantChoicesView, 'admin-grant-grid') && !str_contains($grantChoicesView, 'aria-hidden'),
    'El selector no debe usar la grilla densa ni símbolos duplicados por casilla.'
);
$check(
    str_contains($grantChoicesView, 'data-grant-toggle-op')
        && str_contains($grantChoicesView, 'data-label-all')
        && str_contains($grantChoicesView, 'data-label-none')
        && str_contains($grantChoicesView, 'admin.grants.all')
        && str_contains($grantChoicesView, 'admin.grants.none'),
    'El selector debe ofrecer Todo/Ninguno por operación.'
);
$check(
    str_contains($grantChoicesView, 'data-grant-toggle-catalog')
        && str_contains($grantChoicesView, "field === 'grant_allow'")
        && str_contains($grantChoicesView, 'admin.grants.catalog_toggle_title'),
    'Cada catálogo debe tener su propio Todo/Ninguno junto a Publicar.'
);
foreach (['/portal/Views/admin/organization.php', '/portal/Views/admin/invitations.php'] as $m2GrantView) {
    $grantViewSource = (string) file_get_contents($root . $m2GrantView);
    $check(
        str_contains($grantViewSource, "_grant_choices.php") && !str_contains($grantViewSource, 'name="grants"'),
        $m2GrantView . ' debe usar el selector de casillas en lugar del campo de texto de grants.'
    );
}
$rbacSource = (string) file_get_contents($root . '/portal/Admin/Rbac.php');
$check(
    str_contains($rbacSource, 'function catalogOperationsForRole')
        && str_contains($rbacSource, "in_array('catalog.' . \$operation, \$permissions, true)")
        && str_contains($rbacSource, 'return self::CATALOG_OPERATIONS'),
    'Las operaciones de catálogo por rol deben derivarse de ROLE_PERMISSIONS, con superadmin completas.'
);
$grantRoleDefaultsScript = (string) file_get_contents($root . '/portal/Views/admin/_grant_role_defaults.php');
$check(
    str_contains($grantRoleDefaultsScript, 'select[data-grants-role]')
        && str_contains($grantRoleDefaultsScript, 'grant_allow[]')
        && str_contains($grantRoleDefaultsScript, 'grant_deny[]')
        && str_contains($grantRoleDefaultsScript, 'dataset.catalogOps')
        && str_contains($grantRoleDefaultsScript, 'data-grant-toggle-op')
        && str_contains($grantRoleDefaultsScript, 'data-grant-toggle-catalog')
        && str_contains($grantRoleDefaultsScript, 'function boxesForCatalog')
        && str_contains($grantRoleDefaultsScript, 'function syncAll')
        && str_contains($grantRoleDefaultsScript, 'dataset.labelNone'),
    'Los controles de grants deben preseleccionar por rol y alternar Todo/Ninguno por operación y por catálogo.'
);
foreach (['/portal/Views/admin/organization.php', '/portal/Views/admin/invitations.php'] as $roleGrantView) {
    $roleGrantSource = (string) file_get_contents($root . $roleGrantView);
    $check(
        str_contains($roleGrantSource, 'data-grants-role')
            && str_contains($roleGrantSource, 'data-catalog-ops')
            && str_contains($roleGrantSource, 'Rbac::catalogOperationsForRole')
            && str_contains($roleGrantSource, "_grant_role_defaults.php")
            && str_contains($roleGrantSource, "admin.grants.role_auto"),
        $roleGrantView . ' debe preseleccionar los grants según el rol elegido.'
    );
}
$catalogRepoSource = (string) file_get_contents($root . '/portal/Repositories/CatalogReferenceRepository.php');
$check(
    str_contains($catalogRepoSource, 'public.os_catalog')
        && str_contains($catalogRepoSource, 'is_active = true')
        && str_contains($catalogRepoSource, 'function all()'),
    'El listado de catálogos debe ser de solo lectura y limitarse a los activos.'
);
$check(
    str_contains($governanceSource, 'grantsFromSelection')
        && str_contains($governanceSource, "'grant_allow'")
        && str_contains($governanceSource, "'grant_deny'")
        && str_contains($governanceSource, 'grant_required'),
    'El servicio debe validar los grants elegidos con casillas.'
);
foreach (['es-AR', 'en', 'pt-BR', 'es'] as $m2Locale) {
    $m2Messages = Yaml::parseFile($root . '/portal/translations/messages.' . $m2Locale . '.yaml');
    $m2Flat = [];
    $flattenM2 = static function (array $node, string $prefix) use (&$flattenM2, &$m2Flat): void {
        foreach ($node as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . (string) $key;
            if (is_array($value)) {
                $flattenM2($value, $path);
            } else {
                $m2Flat[$path] = $value;
            }
        }
    };
    $flattenM2(is_array($m2Messages['admin'] ?? null) ? $m2Messages['admin'] : [], '');
    foreach ($m2I18nKeys as $m2Key) {
        $m2Relative = substr($m2Key, strlen('admin.'));
        $check(array_key_exists($m2Relative, $m2Flat), $m2Locale . ': falta la clave ' . $m2Key . '.');
    }
}

// Gestión UVR (Acta U0 y plan U0–U6).
$uvrArtifacts = [
    '/docs/architecture/gobernanza-uvr-acta-u0.md',
    '/docs/architecture/gobernanza-uvr-acta-verificacion.md',
    '/docs/architecture/gobernanza-uvr-cierre.md',
    '/sql/08_arquitectura/uvr_gobernanza_datos.sql',
    '/sql/08_arquitectura/verificacion_uvr_gobernanza.sql',
    '/portal/Admin/UvrGovernanceService.php',
    '/portal/Admin/UvrGovernanceException.php',
    '/portal/Admin/UvrImporteService.php',
    '/portal/Repositories/UvrRepository.php',
    '/portal/Controllers/AdminUvrController.php',
    '/portal/Views/admin/uvr/_nav.php',
    '/portal/Views/admin/uvr/index.php',
    '/portal/Views/admin/uvr/catalogs.php',
    '/portal/Views/admin/uvr/proposals.php',
    '/portal/Views/admin/uvr/proposal.php',
    '/portal/Views/admin/uvr/tasks.php',
    '/portal/Views/admin/uvr/compare.php',
    '/portal/Views/admin/uvr/methodologies.php',
    '/portal/Views/admin/uvr/monetary.php',
];
foreach ($uvrArtifacts as $uvrArtifact) {
    $check(is_file($root . $uvrArtifact), 'Falta el artefacto UVR ' . $uvrArtifact . '.');
}

$uvrActa = (string) file_get_contents($root . '/docs/architecture/gobernanza-uvr-acta-u0.md');
for ($uvrConflict = 1; $uvrConflict <= 12; $uvrConflict++) {
    $check(str_contains($uvrActa, 'C' . $uvrConflict), 'El acta U0 debe cerrar C' . $uvrConflict . '.');
}
$check(str_contains($uvrActa, 'APROBADA') && str_contains($uvrActa, 'importe_referencial'), 'El acta U0 debe aprobar el nombre del importe.');
$uvrActaU7 = (string) file_get_contents($root . '/docs/architecture/gobernanza-uvr-acta-u7.md');
foreach ([
    'APROBADA',
    'Sistema de Gobernanza y Valoración de Prestaciones Sanitarias',
    'os_prestacion',
    'os_uvr_profile',
    'equivalencia económica',
    'U7-B',
] as $uvrU7Piece) {
    $check(str_contains($uvrActaU7, $uvrU7Piece), 'El acta U7 debe registrar ' . $uvrU7Piece . '.');
}
$uvrSqlReadme = (string) file_get_contents($root . '/sql/08_arquitectura/README.md');
$check(
    str_contains($uvrSqlReadme, 'gobernanza-uvr-acta-u7.md') && str_contains($uvrSqlReadme, 'U7-B'),
    'El README SQL debe referenciar U7 sin autorizar su migración.'
);
$uvrActaVerificacion = (string) file_get_contents($root . '/docs/architecture/gobernanza-uvr-acta-verificacion.md');
foreach (['COMMIT', 'ROLLBACK', '603 | 22 | 0 | 0 | 9 | 10 | 10 | 40', 'U1 cerrado en base', '0 grantees `PUBLIC`'] as $uvrEvidencia) {
    $check(str_contains($uvrActaVerificacion, $uvrEvidencia), 'El acta de verificación debe registrar ' . $uvrEvidencia . '.');
}
$check(
    str_contains($uvrActaVerificacion, 'No ejecutada.') || str_contains($uvrActaVerificacion, '**No ejecutada.**'),
    'El acta de verificación debe dejar la opción de mínimo privilegio como no ejecutada.'
);
$uvrReadme = (string) file_get_contents($root . '/README-UVR.md');
$check(
    str_contains($uvrReadme, 'Glosario de equivalencias')
        && str_contains($uvrReadme, 'malpractice_uvr')
        && str_contains($uvrReadme, 'Responsabilidad profesional'),
    'README-UVR debe publicar el glosario de equivalencias sin renombrar el legado.'
);

$uvrMigration = (string) file_get_contents($root . '/sql/08_arquitectura/uvr_gobernanza_datos.sql');
$uvrMigrationSinComentarios = (string) preg_replace('/^\s*--.*$/m', '', $uvrMigration);
$check(str_contains($uvrMigration, 'BEGIN;') && str_contains($uvrMigration, 'COMMIT;'), 'La migración UVR debe ser transaccional.');
foreach (['DROP TABLE', 'DROP COLUMN', 'DROP SCHEMA', 'TRUNCATE', 'DELETE FROM'] as $uvrForbidden) {
    $check(
        !preg_match('/\b' . str_replace(' ', '\s+', $uvrForbidden) . '\b/i', $uvrMigrationSinComentarios),
        'La migración UVR no debe contener ' . $uvrForbidden . '.'
    );
}
$check(!str_contains($uvrMigration, 'ALTER DEFAULT PRIVILEGES'), 'La migración UVR no debe modificar el DEFAULT ACL global.');
foreach (['REVOKE ALL PRIVILEGES', 'ADD COLUMN IF NOT EXISTS', 'calculated_by_user_id', 'approved_by_user_id', 'is_not_applicable', 'negative_adjustment_evidence', 'os_uvr_assert_publication_ready', 'os_uvr_audit_trigger'] as $uvrSqlPiece) {
    $check(str_contains($uvrMigration, $uvrSqlPiece), 'La migración UVR debe incluir ' . $uvrSqlPiece . '.');
}
$check(
    str_contains($uvrMigrationSinComentarios, 'GRANT USAGE, SELECT ON SEQUENCE')
        && str_contains($uvrMigrationSinComentarios, 'public.os_governance_request_id_seq')
        && str_contains($uvrMigrationSinComentarios, 'public.os_uvr_valuation_id_seq')
        && str_contains($uvrMigrationSinComentarios, 'public.os_uvr_component_id_seq')
        && str_contains($uvrMigrationSinComentarios, 'public.os_governance_review_id_seq')
        && str_contains($uvrMigrationSinComentarios, 'public.os_governance_decision_id_seq')
        && str_contains($uvrMigrationSinComentarios, 'public.os_uvr_conversion_id_seq')
        && str_contains($uvrMigrationSinComentarios, 'public.os_uvr_geo_index_id_seq')
        && str_contains($uvrMigrationSinComentarios, 'public.os_audit_log_id_seq')
        && str_contains($uvrMigrationSinComentarios, 'GRANT SELECT, INSERT ON TABLE public.os_audit_log'),
    'La migración UVR debe conceder USAGE sobre las secuencias y INSERT en os_audit_log.'
);
$check(
    !preg_match('/ADD\s+COLUMN[^\n]*total_uvr/i', $uvrMigration),
    'total_uvr no debe almacenarse como columna.'
);
$check(
    str_contains($uvrMigration, 'is_publication_allowed'),
    'El guardián debe comprobar os_review_state.is_publication_allowed.'
);
$uvrVerify = (string) file_get_contents($root . '/sql/08_arquitectura/verificacion_uvr_gobernanza.sql');
$check(str_contains($uvrVerify, 'BEGIN READ ONLY;'), 'La verificación UVR debe ser de solo lectura.');
$check(str_contains($uvrVerify, 'ROLLBACK;'), 'La verificación UVR debe finalizar con ROLLBACK.');
$uvrProposalVerify = (string) file_get_contents(
    $root . '/sql/08_arquitectura/verificacion_propuesta_uvr.sql'
);
$check(
    str_contains($uvrProposalVerify, 'BEGIN READ ONLY;')
    && str_contains($uvrProposalVerify, 'ROLLBACK;')
    && str_contains($uvrProposalVerify, "has_table_privilege('origen_admin'")
    && str_contains($uvrProposalVerify, "has_sequence_privilege('origen_admin'")
    && str_contains($uvrProposalVerify, 'public.os_audit_log')
    && str_contains($uvrProposalVerify, 'public.os_audit_log_id_seq')
    && str_contains($uvrProposalVerify, 'prosecdef')
    && str_contains($uvrProposalVerify, 'os_uvr_assert_eligible_service')
    && !preg_match('/^\s*(INSERT|UPDATE|DELETE|TRUNCATE)\b/im', $uvrProposalVerify),
    'El diagnosticador de propuestas UVR debe ser solo lectura y revisar permisos de origen_admin.'
);
$uvrSequenceFix = (string) file_get_contents(
    $root . '/sql/08_arquitectura/uvr_correccion_secuencias_panel.sql'
);
$check(
    str_contains($uvrSequenceFix, 'BEGIN;')
    && str_contains($uvrSequenceFix, 'COMMIT;')
    && str_contains($uvrSequenceFix, 'REVOKE ALL PRIVILEGES ON SEQUENCE')
    && str_contains($uvrSequenceFix, 'FROM PUBLIC;')
    && str_contains($uvrSequenceFix, "to_regrole('origen_admin')")
    && str_contains($uvrSequenceFix, 'GRANT USAGE, SELECT ON SEQUENCE')
    && str_contains($uvrSequenceFix, 'GRANT SELECT, INSERT ON TABLE public.os_audit_log')
    && str_contains($uvrSequenceFix, 'public.os_audit_log_id_seq')
    && !str_contains($uvrSequenceFix, 'ALTER DEFAULT PRIVILEGES')
    && !preg_match('/^\s*(INSERT|UPDATE|DELETE|TRUNCATE)\b/im', $uvrSequenceFix),
    'El corrector de secuencias UVR debe usar REVOKE/GRANT por secuencia, sin DEFAULT ACL global ni SQL de datos.'
);
foreach ([
    'os_governance_request_id_seq',
    'os_governance_review_id_seq',
    'os_governance_decision_id_seq',
    'os_uvr_valuation_id_seq',
    'os_uvr_component_id_seq',
    'os_uvr_conversion_id_seq',
    'os_uvr_geo_index_id_seq',
    'os_audit_log_id_seq',
] as $sequence) {
    $check(
        str_contains($uvrProposalVerify, $sequence) && str_contains($uvrSequenceFix, $sequence),
        'La secuencia ' . $sequence . ' debe aparecer en el diagnóstico y en el corrector UVR.'
    );
}
$uvrTriggerFix = (string) file_get_contents(
    $root . '/sql/08_arquitectura/uvr_correccion_trigger_elegibilidad.sql'
);
$check(
    str_contains($uvrTriggerFix, 'SECURITY DEFINER')
    && str_contains($uvrTriggerFix, 'SET search_path = public, pg_temp')
    && str_contains($uvrTriggerFix, 'public.os_catalog_item')
    && str_contains($uvrTriggerFix, 'REVOKE ALL PRIVILEGES ON FUNCTION')
    && str_contains($uvrTriggerFix, 'GRANT EXECUTE ON FUNCTION')
    && !preg_match('/GRANT\s+(SELECT|ALL)[^;]*os_catalog/i', $uvrTriggerFix)
    && !preg_match('/^\s*(INSERT|UPDATE|DELETE|TRUNCATE)\b/im', $uvrTriggerFix),
    'El corrector de triggers UVR debe usar SECURITY DEFINER sin conceder privilegios sobre catálogos.'
);
foreach ([
    'fase6_uvr.sql' => 'os_uvr_assert_eligible_service',
    'uvr_gobernanza_datos.sql' => 'os_uvr_assert_publication_ready',
] as $uvrMigrationName => $uvrFunction) {
    $uvrMigrationSource = (string) file_get_contents($root . '/sql/08_arquitectura/' . $uvrMigrationName);
    $check(
        str_contains($uvrMigrationSource, 'SECURITY DEFINER')
            && str_contains($uvrMigrationSource, $uvrFunction),
        $uvrMigrationName . ' debe definir ' . $uvrFunction . ' como SECURITY DEFINER.'
    );
}
$check(
    str_contains($uvrVerify, 'FROM information_schema.role_table_grants')
        && str_contains($uvrVerify, 'table_name AS objeto')
        && !str_contains($uvrVerify, 'relname AS objeto'),
    'La verificación UVR debe usar table_name en information_schema.role_table_grants.'
);
$check(str_contains($uvrVerify, '\pset pager off'), 'La verificación UVR debe desactivar el paginador de psql.');

$uvrServiceSource = (string) file_get_contents($root . '/portal/Admin/UvrGovernanceService.php');
$uvrControllerSource = (string) file_get_contents($root . '/portal/Controllers/AdminUvrController.php');
$uvrRepoSource = (string) file_get_contents($root . '/portal/Repositories/UvrRepository.php');
$rbacPermissionKeys = array_keys(\OrigenSalud\Portal\Admin\Rbac::PERMISSIONS);
$nonCommercialPermissions = array_values(array_filter(
    $rbacPermissionKeys,
    static fn (string $key): bool => !str_starts_with($key, 'commercial.')
));
$check(
    count($nonCommercialPermissions) === 14 && count($rbacPermissionKeys) === 17,
    'La gestión UVR no debe crear permisos nuevos; solo se añaden los tres permisos comerciales.'
);
$check(str_contains($uvrServiceSource, 'Rbac::canApprove('), 'La decisión debe usar Rbac::canApprove() en servicio.');
$check(str_contains($uvrServiceSource, 'UvrImporteService::calcular'), 'El importe debe derivarse en servicio.');
$check(str_contains($uvrServiceSource, 'clinical') && str_contains($uvrServiceSource, 'economic'), 'Debe haber dos revisiones independientes.');
$check(str_contains($uvrRepoSource, "set_config('app.actor_id'"), 'La auditoría debe tomar el actor de la sesión.');
$check(
    str_contains($uvrRepoSource, 'function beginWrite()')
        && str_contains($uvrRepoSource, 'function commitWrite()')
        && str_contains($uvrRepoSource, 'function rollBackWrite()')
        && str_contains($uvrServiceSource, 'UvrRepository::beginWrite()')
        && str_contains($uvrServiceSource, 'UvrRepository::commitWrite()')
        && str_contains($uvrServiceSource, 'UvrRepository::rollBackWrite()')
        && str_contains($uvrServiceSource, 'catch (\Throwable $exception)'),
    'La propuesta UVR debe ser atómica: todas las escrituras en una transacción con rollback.'
);
$check(
    substr_count($uvrRepoSource, "'t' : 'f'") === 2
        && !str_contains($uvrRepoSource, "':not_applicable' => (bool)"),
    'Los componentes UVR deben enlazar is_not_applicable como t/f para evitar boolean vacío.'
);
$check(str_contains($uvrControllerSource, 'AdminGuard::require'), 'Las vistas UVR deben pasar por AdminGuard.');
$check(substr_count($uvrControllerSource, 'AdminForm::validCsrf()') >= 4, 'Los formularios UVR deben validar CSRF.');
$check(
    !str_contains($uvrControllerSource, '/v1/uvr') && !str_contains($uvrControllerSource, '/fhir/'),
    'El panel no debe anunciar rutas de API inexistentes.'
);
$uvrProposalViewSource = (string) file_get_contents($root . '/portal/Views/admin/uvr/proposals.php');
foreach ([
    'name="catalog"',
    'name="q"',
    'name="service_item_id"',
    'admin.catalogs.select_title',
    'admin.catalogs.search_title',
] as $uvrFlowPiece) {
    $check(str_contains($uvrProposalViewSource, $uvrFlowPiece), 'La propuesta UVR debe incluir ' . $uvrFlowPiece . '.');
}
$check(
    str_contains($uvrServiceSource, 'proposalCatalogs(') && str_contains($uvrServiceSource, 'catalog_item_not_found'),
    'El servicio debe exponer los catálogos elegibles y validar el código propuesto.'
);
$check(
    str_contains($uvrControllerSource, 'proposalCatalogs(') && str_contains($uvrControllerSource, 'new CatalogGovernanceService()'),
    'El controlador debe resolver catálogo y código antes de proponer.'
);

$uvrImporte = \OrigenSalud\Portal\Admin\UvrImporteService::calcular(
    ['work_uvr' => 2.5, 'practice_expense_uvr' => 1.2, 'professional_liability_uvr' => 0.3],
    ['uvr_value' => 100, 'currency' => 'ARS', 'review_status' => 'approved']
);
$check(is_array($uvrImporte), 'Una conversión aprobada debe producir importe derivado.');
$check(($uvrImporte['importe_referencial'] ?? null) === '400.00', 'El importe referencial debe redondearse a dos decimales.');
$check(($uvrImporte['total_uvr'] ?? null) === '4.00', 'El total UVR presentado debe redondearse a dos decimales.');
$check(($uvrImporte['estimated_payment'] ?? null) === ($uvrImporte['importe_referencial'] ?? null), 'estimated_payment es el alias interno del importe referencial.');
$check(
    \OrigenSalud\Portal\Admin\UvrImporteService::calcular(
        ['work_uvr' => 1],
        ['uvr_value' => 10, 'currency' => 'ARS', 'review_status' => 'draft']
    ) === null,
    'Sin conversión aprobada no debe mostrarse importe.'
);
$check(
    \OrigenSalud\Portal\Admin\UvrImporteService::calcular(['work_uvr' => 1], null) === null,
    'Sin conversión no debe inventarse importe.'
);

$uvrDecimal = static fn (mixed $raw): ?float => \OrigenSalud\Portal\Admin\UvrImporteService::decimal($raw);
foreach ([
    ['1.5', 1.5],
    ['1,5', 1.5],
    ['12.75', 12.75],
    ['12,75', 12.75],
    ['1.234,56', 1234.56],
    ['1,234.56', 1234.56],
    ['1 234,56', 1234.56],
    ["1\u{00A0}234,56", 1234.56],
    ['1.234.567', 1234567.0],
    ['1,234,567', 1234567.0],
    ['-1,5', -1.5],
    ['0', 0.0],
    [7, 7.0],
] as $uvrDecimalCase) {
    $check(
        abs(($uvrDecimal($uvrDecimalCase[0]) ?? NAN) - $uvrDecimalCase[1]) < 0.000001,
        'UVR debe interpretar el decimal ' . var_export($uvrDecimalCase[0], true) . ' como ' . $uvrDecimalCase[1] . '.'
    );
}
foreach (['', 'abc', '1,2,3x', '1.2.3,4,5', '1e999'] as $badDecimal) {
    $check(
        $uvrDecimal($badDecimal) === null,
        'UVR debe rechazar el decimal inválido ' . var_export($badDecimal, true) . '.'
    );
}
$check(
    str_contains($uvrServiceSource, 'UvrImporteService::decimal('),
    'La propuesta UVR debe normalizar los decimales con punto o coma.'
);
$check(
    str_contains($uvrProposalViewSource, 'type="text" inputmode="decimal"')
        && str_contains($uvrProposalViewSource, 'admin.uvr.decimal_hint'),
    'El formulario UVR debe permitir escribir coma decimal y mostrar la ayuda.'
);

foreach (['es-AR', 'en', 'pt-BR', 'es'] as $uvrLocale) {
    $uvrMessages = Yaml::parseFile($root . '/portal/translations/messages.' . $uvrLocale . '.yaml');
    $uvrNode = is_array($uvrMessages['admin']['uvr'] ?? null) ? $uvrMessages['admin']['uvr'] : [];
    foreach (['title', 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'derived_note', 'col_importe', 'decimal_hint'] as $uvrKey) {
        $check(is_string($uvrNode[$uvrKey] ?? null) && trim($uvrNode[$uvrKey]) !== '', $uvrLocale . ': falta admin.uvr.' . $uvrKey . '.');
    }
    foreach (['uvr_proposed', 'uvr_reviewed', 'uvr_decided', 'uvr_published', 'uvr_self_approval_denied'] as $uvrMessageKey) {
        $check(is_string($uvrMessages['admin']['messages'][$uvrMessageKey] ?? null) || is_string($uvrMessages['admin']['errors'][$uvrMessageKey] ?? null), $uvrLocale . ': falta la clave UVR ' . $uvrMessageKey . '.');
    }
}

// Gestión de catálogos y códigos (C0–C6).
$catalogArtifacts = [
    '/sql/08_arquitectura/catalogos_gestion_gobernada.sql',
    '/sql/08_arquitectura/verificacion_catalogos_gestion.sql',
    '/portal/Admin/CatalogGovernanceService.php',
    '/portal/Repositories/CatalogGovernanceRepository.php',
    '/portal/Controllers/AdminCatalogController.php',
    '/portal/Views/admin/catalogs/_nav.php',
    '/portal/Views/admin/catalogs/index.php',
    '/portal/Views/admin/catalogs/item.php',
    '/portal/Views/admin/catalogs/proposals.php',
    '/portal/Views/admin/catalogs/proposal.php',
    '/docs/architecture/gestion-catalogos-codigos.md',
];
foreach ($catalogArtifacts as $catalogArtifact) {
    $check(is_file($root . $catalogArtifact), 'Falta el artefacto de gestión de catálogos ' . $catalogArtifact . '.');
}

$catalogRepoSource = (string) file_get_contents($root . '/portal/Repositories/CatalogGovernanceRepository.php');
$check(
    str_contains($catalogRepoSource, 'COALESCE(v.preferred_term'),
    'El buscador de códigos debe encontrar también por término preferido.'
);
$check(
    str_contains($catalogRepoSource, 'JOIN LATERAL'),
    'El término preferido debe resolverse con la versión canónica del ítem.'
);
$check(
    str_contains($portalRepoSource, 'ORDER BY c.name ASC, c.code ASC')
    && str_contains($portalRepoSource, "if (!isset(\$categoryOptions[\$label]))")
    && str_contains($portalRepoSource, 'catcat.name = ('),
    'Las categorías del browser deben agruparse por nombre de capítulo y filtrar por ese nombre.'
);

$catalogMigration = (string) file_get_contents($root . '/sql/08_arquitectura/catalogos_gestion_gobernada.sql');
$catalogVerify = (string) file_get_contents($root . '/sql/08_arquitectura/verificacion_catalogos_gestion.sql');
$check(str_contains($catalogMigration, 'BEGIN;') && str_contains($catalogMigration, 'COMMIT;'), 'La migración de catálogos debe ser transaccional.');
$check(str_contains($catalogMigration, 'SECURITY DEFINER'), 'El aplicador de cambios debe ser SECURITY DEFINER.');
$check(str_contains($catalogMigration, 'REVOKE ALL PRIVILEGES ON FUNCTION'), 'El aplicador debe revocar PUBLIC de forma explícita.');
$check(!str_contains($catalogMigration, 'ALTER DEFAULT PRIVILEGES'), 'La migración de catálogos no debe modificar el DEFAULT ACL global.');
$check(
    !preg_match('/\bGRANT\s+(SELECT\s*,\s*)?(INSERT|UPDATE|DELETE)\b/i', (string) preg_replace('/^\s*--.*$/m', '', $catalogMigration)),
    'No se deben conceder escrituras directas sobre catálogos.'
);
$check(str_contains($catalogVerify, 'BEGIN READ ONLY;') && str_contains($catalogVerify, 'ROLLBACK;'), 'La verificación de catálogos debe ser de solo lectura.');
$check(str_contains($catalogVerify, 'routine_privileges') && str_contains($catalogVerify, 'role_table_grants'), 'La verificación debe comprobar privilegios de función y tabla.');

$catalogServiceSource = (string) file_get_contents($root . '/portal/Admin/CatalogGovernanceService.php');
$catalogControllerSource = (string) file_get_contents($root . '/portal/Controllers/AdminCatalogController.php');
$catalogRouterSource = (string) file_get_contents($root . '/portal/Router.php');
$catalogHeaderSource = (string) file_get_contents($root . '/portal/Views/partials/header.php');
$catalogUvrViewSource = (string) file_get_contents($root . '/portal/Views/admin/uvr/proposals.php');
$check(str_contains($catalogServiceSource, 'Rbac::canApprove('), 'La decisión de catálogo debe usar Rbac::canApprove().');
$check(str_contains($catalogServiceSource, 'os_catalog_apply_governed_change') === false, 'El servicio no debe nombrar SQL interno de la función.');
$check(str_contains($catalogControllerSource, 'AdminGuard::require'), 'Las vistas de catálogos deben pasar por AdminGuard.');
$check(substr_count($catalogControllerSource, 'AdminForm::validCsrf()') >= 4, 'Los formularios de catálogos deben validar CSRF.');
$check(
    !str_contains($catalogControllerSource, '/v1/') && !str_contains($catalogControllerSource, '/fhir/'),
    'El panel de catálogos no debe anunciar rutas de API inexistentes.'
);
$check(str_contains($catalogRouterSource, 'private function catalogs('), 'El router debe exponer las rutas de gestión de catálogos.');
$check(
    str_contains($catalogRouterSource, '$itemId = ctype_digit($fourth)'),
    'El router debe tomar el id del detalle de código desde el cuarto segmento.'
);
$check(str_contains($catalogHeaderSource, 'nav.management') && str_contains($catalogHeaderSource, 'href="/admin/login"'), 'El header público debe ofrecer el acceso Management.');
foreach (['/web/docs.php', '/web/uvr.php'] as $catalogHeaderFile) {
    $catalogStandaloneHeader = (string) file_get_contents($root . $catalogHeaderFile);
    $check(
        str_contains($catalogStandaloneHeader, 'partials/header.php'),
        $catalogHeaderFile . ': debe usar el header compartido con acceso Management.'
    );
}
$catalogStandaloneHeader = (string) file_get_contents($root . '/web/search.php');
$check(
    str_contains($catalogStandaloneHeader, 'nav.management') && str_contains($catalogStandaloneHeader, 'href="/admin/login"'),
    '/web/search.php: falta el botón Management en el header.'
);
$check(str_contains($catalogUvrViewSource, 'service_item_id'), 'El botón UVR debe precargar el código elegido en la propuesta UVR.');

foreach (['es-AR', 'en', 'pt-BR', 'es'] as $catalogLocale) {
    $catalogMessages = \Symfony\Component\Yaml\Yaml::parseFile($root . '/portal/translations/messages.' . $catalogLocale . '.yaml');
    $check(is_string($catalogMessages['nav']['management'] ?? null) && trim($catalogMessages['nav']['management']) !== '', $catalogLocale . ': falta nav.management.');
    $catalogNode = is_array($catalogMessages['admin']['catalogs'] ?? null) ? $catalogMessages['admin']['catalogs'] : [];
    foreach (['title', 'lead', 'tab_codes', 'tab_requests', 'col_code', 'uvr_button', 'propose_submit'] as $catalogKey) {
        $check(is_string($catalogNode[$catalogKey] ?? null) && trim($catalogNode[$catalogKey]) !== '', $catalogLocale . ': falta admin.catalogs.' . $catalogKey . '.');
    }
    foreach (['catalog_proposed', 'catalog_published'] as $catalogMessageKey) {
        $check(is_string($catalogMessages['admin']['messages'][$catalogMessageKey] ?? null), $catalogLocale . ': falta el mensaje ' . $catalogMessageKey . '.');
    }
    foreach (['catalog_permission_denied', 'catalog_grant_denied', 'catalog_evidence_required'] as $catalogErrorKey) {
        $check(is_string($catalogMessages['admin']['errors'][$catalogErrorKey] ?? null), $catalogLocale . ': falta el error ' . $catalogErrorKey . '.');
    }
}

// 17. Calendarios del panel: inputs nativos con estilo Tailwind reutilizable.
$adminDateInputs = [
    '/portal/Views/admin/catalogs/item.php' => ['catalog-item-valid-from', 'catalog-item-valid-to'],
    '/portal/Views/admin/catalogs/index.php' => ['edit-valid-from', 'edit-valid-to', 'catalog-valid-from'],
    '/portal/Views/admin/uvr/proposals.php' => ['uvr-evaluated', 'uvr-valid-from', 'uvr-valid-to'],
];
$adminDateCount = 0;
foreach ($adminDateInputs as $adminDateFile => $adminDateIds) {
    $adminDateSource = (string) file_get_contents($root . $adminDateFile);
    $check(substr_count($adminDateSource, 'type="date"') === count($adminDateIds), $adminDateFile . ': cambió la cantidad de campos de fecha.');
    foreach ($adminDateIds as $adminDateId) {
        $adminDatePosition = strpos($adminDateSource, 'id="' . $adminDateId . '"');
        $adminDateTag = $adminDatePosition === false ? '' : substr($adminDateSource, $adminDatePosition, 320);
        $adminDateCount += (int) str_contains($adminDateTag, 'type="date"');
        $check(
            str_contains($adminDateTag, 'ui-date') && !str_contains($adminDateTag, 'class="ui-input"'),
            $adminDateFile . ': ' . $adminDateId . ' debe usar la utilidad ui-date.'
        );
    }
}
$check($adminDateCount === 8, 'Los 8 calendarios del panel deben conservar el calendario nativo.');

$adminCssSource = (string) file_get_contents($root . '/resources/css/admin.css');
$check(str_contains($adminCssSource, '@utility ui-date'), 'Debe existir la utilidad ui-date en el CSS de administración.');
$check(
    str_contains($adminCssSource, '::-webkit-calendar-picker-indicator')
    && str_contains($adminCssSource, 'scheme-light'),
    'La utilidad ui-date debe estilizar el indicador y fijar el esquema claro.'
);
$adminCssBuilt = $root . '/web/assets/css/admin.css';
$check(is_file($adminCssBuilt), 'Debe existir el build compilado del CSS de administración.');
if (is_file($adminCssBuilt)) {
    $adminCssCompiled = (string) file_get_contents($adminCssBuilt);
    $check(str_contains($adminCssCompiled, '.ui-date'), 'El build admin debe incluir la utilidad ui-date.');
    $check(str_contains($adminCssCompiled, '.ui-date::-webkit-calendar-picker-indicator'), 'El build admin debe incluir el ícono de calendario clicable.');
}

// 18. LOINC: la rama pública resuelve capas por idioma desde la tabla editable.
require_once $root . '/portal/Repositories/CatalogRepository.php';
$loincReflection = new ReflectionClass(OrigenSalud\Portal\Repositories\CatalogRepository::class);
$loincChainMethod = $loincReflection->getMethod('loincLanguageChain');
$loincBranchMethod = $loincReflection->getMethod('loincBranch');
// Desde PHP 8.1 ReflectionMethod::invoke() accede a métodos privados sin setAccessible().
foreach ([
    'es-AR' => ['es-AR', 'es-MX', 'en'],
    'es' => ['es-AR', 'es-MX', 'en'],
    'en' => ['en', 'es-AR', 'es-MX'],
    'pt-BR' => ['es-AR', 'es-MX', 'en'],
] as $loincRequested => $loincExpectedChain) {
    $check(
        $loincChainMethod->invoke(null, $loincRequested) === $loincExpectedChain,
        'LOINC: cadena de idiomas incorrecta para ' . $loincRequested . '.'
    );
}
foreach ([['infarto', 'es-AR'], ['infarction', 'en']] as $loincCase) {
    [$loincSql, $loincParams] = $loincBranchMethod->invoke(null, 'p0', $loincCase[0], $loincCase[1], false, null);
    $check(str_contains($loincSql, 'loinc_localized_text'), 'LOINC: la rama debe resolver desde loinc_localized_text.');
    $check(!str_contains($loincSql, "'es' AS language"), 'LOINC: no debe fijar el idioma a es.');
    $check(str_contains($loincSql, 'AS language'), 'LOINC: debe devolver el idioma resuelto.');
    $check(str_contains($loincSql, 'source_priority DESC'), 'LOINC: debe aplicar la prioridad D-33.');
    $check(
        !str_starts_with(ltrim($loincSql), 'WITH'),
        'LOINC: la rama no debe empezar con WITH; al ir después de UNION ALL rompe la consulta completa.'
    );
    $loincUnion = "SELECT 1 AS domain UNION ALL\n" . $loincSql;
    $check(
        !preg_match('/UNION ALL\s+WITH\b/i', $loincUnion),
        'LOINC: ninguna WITH puede quedar como operando de UNION ALL.'
    );
    foreach (['_l1', '_l2', '_l3'] as $loincSuffix) {
        $check(isset($loincParams[':p0' . $loincSuffix]), 'LOINC: falta el parámetro :p0' . $loincSuffix . '.');
    }
    $check(
        !str_contains($loincSql, 'SELECT t.loinc FROM loinc t'),
        'LOINC: un término de texto no debe recorrer loinc buscando códigos.'
    );
}
[$loincCodeSql] = $loincBranchMethod->invoke(null, 'p0', '58258-5', 'es-AR', false, null);
$check(
    str_contains($loincCodeSql, 'SELECT t.loinc FROM loinc t'),
    'LOINC: una búsqueda con dígitos sí debe incluir la rama por código.'
);

// UVR publicado sobre códigos de catálogo también debe llegar a Browse Codes.
$legacyPublicSqlPath = $root . '/sql/08_arquitectura/uvr_publicacion_legacy_browse.sql';
$check(is_file($legacyPublicSqlPath), 'Debe existir el SQL que publica UVR legacy hacia Browse Codes.');
$legacyPublicSql = is_file($legacyPublicSqlPath) ? (string) file_get_contents($legacyPublicSqlPath) : '';
$check(
    str_contains($legacyPublicSql, 'CREATE OR REPLACE VIEW public.v_os_uvr_valuation_public')
        && str_contains($legacyPublicSql, "g.review_status = 'published'")
        && str_contains($legacyPublicSql, 'i.permanent_code AS external_code')
        && str_contains($legacyPublicSql, 'money.importe_referencial')
        && !str_contains($legacyPublicSql, 'estimated_payment')
        && !str_contains($legacyPublicSql, 'ALTER DEFAULT PRIVILEGES')
        && str_contains($legacyPublicSql, "c.code <> 'dentar-dx'"),
    'La vista legacy debe exponer solo publicadas, código e importe referencial, sin estimated_payment.'
);
$check(
    str_contains($legacyPublicSql, 'GRANT SELECT ON TABLE public.v_os_uvr_valuation_public TO origen_med')
        && str_contains($legacyPublicSql, 'REVOKE ALL PRIVILEGES ON TABLE public.v_os_uvr_valuation_public FROM PUBLIC'),
    'La vista legacy debe revocar a PUBLIC y conceder solo SELECT a origen_med.'
);
$uvrPublicSource = (string) file_get_contents($root . '/portal/Repositories/UvrPublicRepository.php');
$check(
    str_contains($uvrPublicSource, "private const VIEW_PRESTACION = 'public.v_os_uvr_prestacion_public'")
        && str_contains($uvrPublicSource, "private const VIEW_LEGACY = 'public.v_os_uvr_valuation_public'")
        && str_contains($uvrPublicSource, 'foreach ([self::VIEW_PRESTACION, self::VIEW_LEGACY] as $view)'),
    'Browse debe consultar tanto la vista transversal como la legacy.'
);
$uvrServiceSource = (string) file_get_contents($root . '/portal/Admin/UvrGovernanceService.php');
$check(
    str_contains($uvrServiceSource, 'private function withSubjectCodes(array $rows, string $idField = \'subject_id\')')
        && str_contains($uvrServiceSource, 'CatalogGovernanceRepository::permanentCodes(')
        && str_contains($uvrServiceSource, "return \$this->withSubjectCodes(\$rows, 'valuation_id')"),
    'Los listados y detalles UVR deben resolver el código permanente del asunto.'
);
foreach (['proposals.php', 'proposal.php', 'tasks.php', 'index.php', 'compare.php'] as $uvrView) {
    $check(
        str_contains((string) file_get_contents($root . '/portal/Views/admin/uvr/' . $uvrView), 'subject_code'),
        'La vista del panel ' . $uvrView . ' debe mostrar el código visible.'
    );
}
$check(
    str_contains(
        (string) file_get_contents($root . '/portal/Views/partials/browse/detail/uvr.php'),
        "trim((string) (\$valuation['external_code'] ?? ''))"
    ),
    'La ficha pública debe mostrar el código permanente cuando no hay perfil.'
);

// OFTAR: identidad externa, importación CIE-10 de diagnósticos y verificación.
$oftarIdentityPath = $root . '/sql/03_oftar/oftar_external_identity.sql';
$oftarImportPath = $root . '/tools/sources/oftalmologico/oftar/importar_cie10_dx.sql';
$oftarCie10VerifyPath = $root . '/sql/03_oftar/verificacion_oftar_cie10.sql';
$check(
    is_file($oftarIdentityPath) && is_file($oftarImportPath) && is_file($oftarCie10VerifyPath),
    'Deben existir la identidad externa OFTAR, el importador CIE-10 y su verificación.'
);
$oftarIdentitySql = is_file($oftarIdentityPath) ? (string) file_get_contents($oftarIdentityPath) : '';
$check(
    str_contains($oftarIdentitySql, 'BEGIN;') && str_contains($oftarIdentitySql, 'COMMIT;')
        && !str_contains($oftarIdentitySql, 'DROP TABLE')
        && !preg_match('/\bDELETE\s+FROM\b/i', $oftarIdentitySql)
        && !str_contains($oftarIdentitySql, 'ALTER DEFAULT PRIVILEGES'),
    'La identidad externa OFTAR debe ser aditiva, transaccional y sin cambios de ACL por defecto.'
);
$check(
    str_contains($oftarIdentitySql, 'CONSTRAINT uq_oftar_external_identity UNIQUE (system_code, code_normalized)')
        && str_contains($oftarIdentitySql, "regexp_replace(btrim(p_code), '[\\s.\\-]+', '', 'g')")
        && str_contains($oftarIdentitySql, 'code_normalized VARCHAR(200)')
        && str_contains($oftarIdentitySql, 'GENERATED ALWAYS AS (public.oftar_normalize_external_code(code_raw)) STORED'),
    'La identidad OFTAR debe normalizar el código y hacer único (sistema, código normalizado).'
);
$check(
    str_contains($oftarIdentitySql, "NEW.system_code = 'CIE-10'")
        && str_contains($oftarIdentitySql, "v_parent_owner <> 'oftar-dx'")
        && str_contains($oftarIdentitySql, "v_owner := 'oftar-dx'")
        && str_contains($oftarIdentitySql, "'NOMENCLADOR-AR', 'ICD-10-PCS', 'CPT', 'LOINC'")
        && str_contains($oftarIdentitySql, "'SNOMED-CT'")
        && str_contains($oftarIdentitySql, 'trg_oftar_concept_mapping_identity')
        && str_contains($oftarIdentitySql, 'trg_oftar_diagnosis_mapping_identity'),
    'Los mapeos OFTAR deben fijar un dueño por sistema y compartir SNOMED-CT.'
);
$check(
    str_contains($oftarIdentitySql, 'REVOKE ALL PRIVILEGES ON TABLE public.oftar_external_identity FROM PUBLIC')
        && str_contains($oftarIdentitySql, 'GRANT SELECT ON TABLE public.oftar_external_identity TO origen_med')
        && str_contains($oftarIdentitySql, 'uq_oftar_diagnosis_term_preferred'),
    'La identidad OFTAR debe revocar a PUBLIC, conceder solo SELECT y prohibir términos preferidos duplicados.'
);
$oftarImportSql = is_file($oftarImportPath) ? (string) file_get_contents($oftarImportPath) : '';
$check(
    str_contains($oftarImportSql, 'BEGIN;') && str_contains($oftarImportSql, 'COMMIT;')
        && str_contains($oftarImportSql, 'DISTINCT ON (')
        && str_contains($oftarImportSql, "'^H(0[0-9]|[1-5][0-9])'")
        && str_contains($oftarImportSql, "c.tipo = 'diagnostico'"),
    'El importador CIE-10 debe deduplicar con DISTINCT ON y traer solo diagnósticos H00-H59.'
);
$check(
    !str_contains($oftarImportSql, 'INSERT INTO public.oftar_concept')
        && !str_contains($oftarImportSql, "'ICD-10-PCS'")
        && str_contains($oftarImportSql, "e.system_code = 'CIE-10'")
        && str_contains($oftarImportSql, "'draft'")
        && !str_contains($oftarImportSql, 'os_uvr_')
        && !str_contains($oftarImportSql, 'total_uvr')
        && !str_contains($oftarImportSql, 'work_uvr'),
    'El importador no debe crear procedimientos ni UVR: solo diagnósticos en estado borrador.'
);
$oftarCie10VerifySql = is_file($oftarCie10VerifyPath) ? (string) file_get_contents($oftarCie10VerifyPath) : '';
$check(
    str_contains($oftarCie10VerifySql, 'BEGIN READ ONLY;')
        && str_contains($oftarCie10VerifySql, 'ROLLBACK;')
        && str_contains($oftarCie10VerifySql, 'v_cie10_en_pr')
        && str_contains($oftarCie10VerifySql, 'v_sin_identidad')
        && str_contains($oftarCie10VerifySql, 'v_duplicados'),
    'La verificación CIE-10 de OFTAR debe ser solo lectura y comprobar dueño, identidad y duplicados.'
);
$check(
    str_contains($oftarCie10VerifySql, 'huecos_no_documentados')
        && str_contains($oftarCie10VerifySql, "'H01.8', 'H01.81'")
        && str_contains($oftarCie10VerifySql, 'H40.849'),
    'Los 18 huecos idiomáticos documentados deben formar parte de la aserción de cobertura.'
);

$oftarSyncPath = $root . '/sql/03_oftar/sync_oftar_dx_to_os.sql';
$oftarSyncVerifyPath = $root . '/sql/03_oftar/verificacion_sync_oftar_dx.sql';
$check(
    is_file($oftarSyncPath) && is_file($oftarSyncVerifyPath),
    'Deben existir la sincronización OFTAR-DX a os_* y su verificación.'
);
$oftarSyncSql = is_file($oftarSyncPath) ? (string) file_get_contents($oftarSyncPath) : '';
$check(
    str_contains($oftarSyncSql, 'BEGIN;') && str_contains($oftarSyncSql, 'COMMIT;')
        && !str_contains($oftarSyncSql, 'DROP TABLE')
        && !preg_match('/\bDELETE\s+FROM\b/i', $oftarSyncSql)
        && str_contains($oftarSyncSql, "r.version_tag = '2026-v1'"),
    'La sincronización OFTAR-DX debe ser aditiva y usar el release 2026-v1.'
);
$check(
    str_contains($oftarSyncSql, 'INSERT INTO public.os_catalog_item')
        && str_contains($oftarSyncSql, 'INSERT INTO public.os_catalog_item_version')
        && str_contains($oftarSyncSql, 'INSERT INTO public.os_catalog_identifier')
        && str_contains($oftarSyncSql, 'INSERT INTO public.os_concept_mapping')
        && str_contains($oftarSyncSql, 'INSERT INTO public.os_field_review'),
    'La sincronización debe poblar ítems, versiones, identificadores, mapeos y revisiones.'
);
$check(
    str_contains($oftarSyncSql, "'unknown'")
        && str_contains($oftarSyncSql, "'draft'")
        && !str_contains($oftarSyncSql, "'approved'")
        && str_contains($oftarSyncSql, "review_status = 'unknown'"),
    'La sincronización no debe aprobar contenido: todo queda en unknown/draft.'
);
$check(
    !str_contains($oftarSyncSql, 'os_uvr_')
        && !str_contains($oftarSyncSql, 'total_uvr')
        && !str_contains($oftarSyncSql, 'work_uvr'),
    'La sincronización de diagnósticos no debe crear ni tocar UVR.'
);
$oftarSyncVerifySql = is_file($oftarSyncVerifyPath) ? (string) file_get_contents($oftarSyncVerifyPath) : '';
$check(
    str_contains($oftarSyncVerifySql, 'BEGIN READ ONLY;')
        && str_contains($oftarSyncVerifySql, 'ROLLBACK;')
        && str_contains($oftarSyncVerifySql, 'v_aprobadas')
        && str_contains($oftarSyncVerifySql, 'v_pendientes')
        && str_contains($oftarSyncVerifySql, 'v_invalidos')
        && str_contains($oftarSyncVerifySql, 'v_versiones_esperadas'),
    'La verificación de la sincronización debe ser solo lectura y comprobar aprobación, pendientes e invalidez.'
);

$oftarApprovalPath = $root . '/sql/03_oftar/aprobar_preferred_term_oftar_dx.sql';
$oftarApprovalVerifyPath = $root . '/sql/03_oftar/verificacion_aprobacion_oftar_dx.sql';
$check(
    is_file($oftarApprovalPath) && is_file($oftarApprovalVerifyPath),
    'Deben existir la aprobación gobernada de preferred_term y su verificación.'
);
$oftarApprovalSql = is_file($oftarApprovalPath) ? (string) file_get_contents($oftarApprovalPath) : '';
$check(
    str_contains($oftarApprovalSql, 'BEGIN;') && str_contains($oftarApprovalSql, 'COMMIT;')
        && str_contains($oftarApprovalSql, "SET LOCAL app.actor_id")
        && str_contains($oftarApprovalSql, "SET LOCAL app.actor_type")
        && !str_contains($oftarApprovalSql, 'INSERT INTO public.os_translation_review'),
    'La aprobación debe fijar el actor en sesión y dejar la auditoría al trigger, sin inserts manuales.'
);
$check(
    str_contains($oftarApprovalSql, "f.field_name = 'preferred_term'")
        && str_contains($oftarApprovalSql, "f.review_status = 'unknown'")
        && str_contains($oftarApprovalSql, "f.provenance = 'imported_cie10'")
        && str_contains($oftarApprovalSql, "AND c.code = 'oftar-dx'"),
    'La aprobación debe alcanzar solo preferred_term de oftar-dx pendiente e importado.'
);
$check(
    str_contains($oftarApprovalSql, 'v_hash_desactualizado')
        && str_contains($oftarApprovalSql, 'IS DISTINCT FROM hash_esperado')
        && str_contains($oftarApprovalSql, "UPDATE public.os_field_review f\n   SET review_status = 'approved'")
        && str_contains($oftarApprovalSql, 'f.scope_release_id IS NOT DISTINCT FROM a.scope_release_id')
        && !str_contains($oftarApprovalSql, 'f.id'),
    'La aprobación debe verificar el hash y usar la clave natural de os_field_review, que no tiene id.'
);
$check(
    str_contains($oftarApprovalSql, "f.review_status = 'approved'")
        && str_contains($oftarApprovalSql, "iv.review_status = 'approved'")
        && str_contains($oftarApprovalSql, "f.field_name = 'definition'"),
    'La aprobación debe marcar la revisión y la versión como aprobadas, manteniendo el control de definition.'
);
$oftarApprovalVerifySql = is_file($oftarApprovalVerifyPath) ? (string) file_get_contents($oftarApprovalVerifyPath) : '';
$check(
    str_contains($oftarApprovalVerifySql, 'BEGIN READ ONLY;')
        && str_contains($oftarApprovalVerifySql, 'ROLLBACK;')
        && str_contains($oftarApprovalVerifySql, 'v_hashes_invalidos')
        && str_contains($oftarApprovalVerifySql, 'v_no_debian_aprobarse')
        && str_contains($oftarApprovalVerifySql, "target_table = 'os_field_review'"),
    'La verificación de aprobación debe ser solo lectura, validar hashes y contar solo la auditoría de campo.'
);

// Dominio OFTAR: un solo dominio para los dos catálogos de la familia.
$check(
    str_contains($terminologySource, "public const DOMAIN_OFTAR = 'oftar';")
        && preg_match('/self::DOMAIN_LOINC,\s*self::DOMAIN_OFTAR,/', $terminologySource) === 1
        && str_contains($terminologySource, 'self::DOMAIN_OFTAR => [')
        && str_contains($terminologySource, "'table' => 'v_oftar_search_catalog'"),
    'La API debe exponer oftar en constantes, DOMAINS, DOMAIN_CATALOG y CATALOG_SOURCES.'
);
$check(
    preg_match(
        '/public const DEFAULT_DOMAINS = \[\s*self::DOMAIN_SNOMED,\s*self::DOMAIN_CIE10,\s*self::DOMAIN_ANMAT,\s*\];/',
        $terminologySource
    ) === 1,
    'DEFAULT_DOMAINS de la API debe seguir acotado a snomed, cie10 y anmat.'
);
$check(in_array('oftar', $portalDomains, true), 'El browser debe publicar el dominio oftar.');
$check(
    str_contains($portalRepoSource, "public const OFTAR_CATALOGS = [")
        && str_contains($portalRepoSource, "'oftar-pr', 'oftar-dx',")
        && str_contains($portalRepoSource, "'nomenclador-oftalmologico-cao-ar'")
        && str_contains($portalRepoSource, "'nomenclador-oftalmologico-regional-ar'")
        && str_contains($portalRepoSource, 'count(self::PUBLISHED_CATALOGS)')
        && str_contains($portalRepoSource, "cat.family_code = 'oftar'")
        && str_contains($portalRepoSource, "in_array(\$domain, ['odontologia', 'oftar'], true)")
        && str_contains($portalRepoSource, 'in_array($catalogCode, self::OFTAR_CATALOGS, true)'),
    'El browser debe mapear oftar a os_catalog por familia y resolver su clave sin mezclar prestaciones.'
);
$browseContextSource = (string) file_get_contents($root . '/portal/Views/partials/browse/context.php');
$browseJsSource = (string) file_get_contents($root . '/web/assets/js/browse-explorer.js');
$webSearchSource = (string) file_get_contents($root . '/web/search.php');
$check(
    str_contains($browseView, "'code' => 'oftar-pr'")
        && str_contains($browseView, "'code' => 'oftar-dx'")
        && str_contains($browseView, "t('browse.family_oftar')"),
    'El Browser debe ofrecer los dos catálogos OFTAR y la etiqueta de familia.'
);
$check(
    str_contains($browseContextSource, "'OFTAR-DX' => 'browse.identifier_system_oftar_dx'")
        && str_contains($browseContextSource, "['odontologia', 'oftar'], true"),
    'El contexto del Browser debe conservar el catálogo al cambiar a oftar y etiquetar sus identificadores.'
);
$check(
    str_contains($browseJsSource, 'function codeInputMatches(input, family)')
    && str_contains($browseJsSource, 'oftar-pr,oftar-dx'),
    'Los hooks JS y el fallback de catálogos deben incluir oftar.'
);
$check(
    str_contains($webSearchSource, "'loinc', 'oftar',"),
    'La página de búsqueda debe aceptar oftar sin cambiar su default propio.'
);
foreach (['es-AR', 'en', 'pt-BR', 'es'] as $oftarLocale) {
    $oftarMessages = Yaml::parseFile($root . '/portal/translations/messages.' . $oftarLocale . '.yaml');
    $oftarBrowse = $oftarMessages['browse'] ?? [];
    $oftarNamespace = $oftarMessages['oftar'] ?? [];
    $check(
        isset($oftarBrowse['family_oftar'], $oftarBrowse['identifier_system_oftar_pr'],
              $oftarBrowse['identifier_system_oftar_dx'])
            && isset($oftarNamespace['pr_badge'], $oftarNamespace['dx_badge'])
            && trim((string) $oftarNamespace['pr_badge']) !== '',
        $oftarLocale . ': faltan las claves i18n del dominio oftar.'
    );
    if ($oftarLocale !== 'es') {
        $check(
            str_contains((string) ($oftarMessages['docs']['search']['domains_text'] ?? ''), 'oftar'),
            $oftarLocale . ': docs.domains_text debe mencionar oftar.'
        );
    }
}
// Página de primer nivel de OFTAR: espejo de DENTAR, sin modificar DENTAR.
$oftarControllerPath = $root . '/portal/Controllers/OftarController.php';
$oftarViewPath = $root . '/portal/Views/oftar.php';
$check(is_file($oftarControllerPath), 'Debe existir el controlador de la página OFTAR.');
$check(is_file($oftarViewPath), 'Debe existir la vista de la página OFTAR.');
$oftarController = is_file($oftarControllerPath) ? (string) file_get_contents($oftarControllerPath) : '';
$oftarView = is_file($oftarViewPath) ? (string) file_get_contents($oftarViewPath) : '';
$check(
    str_contains($oftarController, "View::render('oftar'")
        && str_contains($oftarController, "'bodyClass' => 'page-oftar'")
        && str_contains($oftarController, '?domain=oftar&catalog=oftar-pr')
        && str_contains($oftarController, '?domain=oftar&catalog=oftar-dx')
        && !str_contains($oftarController, '/v1/')
        && !str_contains($oftarController, '/fhir/'),
    'El controlador OFTAR debe usar el explorador compartido sin rutas de API inexistentes.'
);
$check(
    str_contains($oftarView, 'oftar-logo0.png')
        && str_contains($oftarView, 'oftar-logo1.png')
        && !str_contains($oftarView, 'oftar-logo0.svg')
        && !str_contains($oftarView, 'oftar-logo1.svg')
        && str_contains($oftarView, 'name="domain" value="oftar"')
        && str_contains($oftarView, 'value="oftar-pr"')
        && str_contains($oftarView, 'value="oftar-dx"')
        && str_contains($oftarView, "t('oftar.value_work_title')")
        && !str_contains($oftarView, 'ID interno')
        && !str_contains($oftarView, 'OFTAR-PR-NNNNNN'),
    'La vista OFTAR debe usar sus logos, el dominio único y los prefijos OFT-PR/OFT-DX.'
);
$oftarRouter = (string) file_get_contents($root . '/portal/Router.php');
$check(
    str_contains($oftarRouter, 'use OrigenSalud\Portal\Controllers\OftarController;')
        && str_contains($oftarRouter, "if (\$section === 'oftar')")
        && str_contains($oftarRouter, 'OftarController::index($locale, $currentPath)'),
    'El router debe exponer /{locale}/oftar.'
);
$check(
    str_contains((string) file_get_contents($root . '/portal/Views/partials/nav-links.php'), "'class' => 'nav-oftar'")
        && str_contains((string) file_get_contents($root . '/portal/Views/partials/footer.php'), "t('footer.product_oftar')")
        && str_contains((string) file_get_contents($root . '/web/assets/css/app.css'), '.site-nav a.nav-oftar'),
    'OFTAR debe tener entrada en el menú, el pie y el CSS de navegación.'
);
foreach (['oftar-logo0.png', 'oftar-logo1.png'] as $oftarLogo) {
    $check(is_file($root . '/web/assets/logos/' . $oftarLogo), 'Falta el logo ' . $oftarLogo . ' en el DocumentRoot.');
}

$oftarPageKeys = [
    'meta_title', 'meta_description', 'hero_eyebrow', 'hero_title', 'hero_subtitle', 'hero_lead',
    'hero_primary', 'hero_secondary', 'hero_docs', 'hero_note', 'hero_card_title', 'hero_card_label',
    'hero_card_pr', 'hero_card_dx', 'hero_card_foot', 'problem_eyebrow', 'problem_title', 'problem_lead',
    'problem_1_title', 'problem_1_text', 'problem_2_title', 'problem_2_text',
    'problem_3_title', 'problem_3_text', 'problem_4_title', 'problem_4_text',
    'problem_5_title', 'problem_5_text', 'problem_6_title', 'problem_6_text',
    'catalogs_eyebrow', 'catalogs_title', 'catalogs_lead', 'pr_badge', 'pr_title', 'pr_text',
    'pr_prefix', 'pr_action', 'dx_badge', 'dx_title', 'dx_text', 'dx_prefix', 'dx_action',
    'fields_label', 'field_code', 'field_status', 'field_term', 'field_category', 'field_laterality',
    'field_language', 'field_criteria', 'field_uvr', 'field_source', 'field_validity', 'no_uvr',
    'catalogs_note', 'search_eyebrow', 'search_title', 'search_lead', 'search_all_link',
    'search_label', 'search_placeholder', 'search_catalog_label', 'search_option_pr',
    'search_option_dx', 'search_button', 'detail_eyebrow', 'detail_title', 'detail_lead',
    'detail_pr_title', 'detail_pr_text', 'detail_dx_title', 'detail_dx_text', 'detail_note',
    'interop_eyebrow', 'interop_title', 'interop_lead', 'interop_pr_title', 'interop_dx_title',
    'interop_legend_title', 'interop_internal', 'interop_external', 'interop_pending', 'interop_note',
    'system_nomenclature', 'system_snomed', 'system_cie10', 'system_oftar_pr', 'system_oftar_dx',
    'value_eyebrow', 'value_title', 'value_lead', 'value_work_title', 'value_work_text',
    'value_total_title', 'value_total_text', 'value_amount_title', 'value_amount_text', 'value_note',
    'ecosystem_eyebrow', 'ecosystem_title', 'ecosystem_lead', 'ecosystem_snomed', 'ecosystem_cie10',
    'ecosystem_loinc', 'ecosystem_anmat', 'ecosystem_nomencladores', 'ecosystem_prestaciones',
    'roadmap_eyebrow', 'roadmap_title', 'roadmap_lead', 'roadmap_1_title', 'roadmap_1_text',
    'roadmap_2_title', 'roadmap_2_text', 'roadmap_3_title', 'roadmap_3_text', 'roadmap_note',
    'cta_title', 'cta_text', 'cta_primary', 'cta_secondary', 'cta_contact',
];
$oftarKeySets = [];
foreach (['es-AR', 'en', 'pt-BR', 'es'] as $oftarPageLocale) {
    $oftarPageMessages = Yaml::parseFile($root . '/portal/translations/messages.' . $oftarPageLocale . '.yaml');
    $oftarNamespace = $oftarPageMessages['oftar'] ?? [];
    $oftarKeySets[$oftarPageLocale] = array_keys($oftarNamespace);
    $missing = [];
    foreach ($oftarPageKeys as $oftarPageKey) {
        if (!isset($oftarNamespace[$oftarPageKey]) || trim((string) $oftarNamespace[$oftarPageKey]) === '') {
            $missing[] = $oftarPageKey;
        }
    }
    $check($missing === [], $oftarPageLocale . ': faltan claves de la página OFTAR (' . implode(', ', $missing) . ').');
    $check(
        isset($oftarPageMessages['nav']['oftar'], $oftarPageMessages['footer']['product_oftar']),
        $oftarPageLocale . ': faltan nav.oftar o footer.product_oftar.'
    );
}
$check(
    $oftarKeySets['en'] === $oftarKeySets['es-AR']
        && $oftarKeySets['pt-BR'] === $oftarKeySets['es-AR']
        && $oftarKeySets['es'] === $oftarKeySets['es-AR'],
    'Los cuatro idiomas deben tener el mismo conjunto de claves de la página OFTAR.'
);

$oftarPreflightPath = $root . '/sql/03_oftar/preflight_oftar_pr.sql';
$oftarPreflight = is_file($oftarPreflightPath) ? (string) file_get_contents($oftarPreflightPath) : '';
$check(
    str_contains($oftarPreflight, 'BEGIN READ ONLY;')
        && str_contains($oftarPreflight, 'ROLLBACK;')
        && str_contains($oftarPreflight, 'oftar_nomenclador_source')
        && str_contains($oftarPreflight, 'oftar_category_version')
        && !str_contains($oftarPreflight, 'SELECT code, name FROM public.oftar_category'),
    'El preflight debe ser solo lectura, conocer la fuente acotada y no consultar columnas inexistentes.'
);

$oftarDomainSqlPath = $root . '/sql/03_oftar/oftar_domain_search.sql';
$check(is_file($oftarDomainSqlPath), 'Debe existir el SQL de registro del dominio OFTAR.');
$oftarDomainSql = is_file($oftarDomainSqlPath) ? (string) file_get_contents($oftarDomainSqlPath) : '';
$check(
    str_contains($oftarDomainSql, "('oftar', 'OFTAR (Oftalmología)'")
        && str_contains($oftarDomainSql, 'CREATE OR REPLACE VIEW public.v_oftar_search_catalog')
        && str_contains($oftarDomainSql, "cat.family_code = 'oftar'")
        && str_contains($oftarDomainSql, "ver.review_status = 'approved'")
        && str_contains($oftarDomainSql, "GRANT SELECT ON TABLE public.v_oftar_search_catalog TO origen_api")
        && str_contains($oftarDomainSql, 'REVOKE ALL PRIVILEGES ON TABLE public.v_oftar_search_catalog FROM PUBLIC')
        && preg_match('/^\s*ALTER\s+DEFAULT\s+PRIVILEGES/mi', $oftarDomainSql) !== 1
        && !str_contains($oftarDomainSql, '/v1/uvr')
        && !str_contains($oftarDomainSql, '/fhir'),
    'El SQL de OFTAR debe registrar el dominio, publicar solo contenido aprobado y revocar por objeto.'
);

// Carga de NOMENCLADOR-AR en oftar-pr y ejemplo UVR (archivos completos para VPS).
$oftarPrSourcePath = $root . '/sql/03_oftar/fuente_nomenclador_oftar_pr.sql';
$oftarPrSource = is_file($oftarPrSourcePath) ? (string) file_get_contents($oftarPrSourcePath) : '';
$check(is_file($oftarPrSourcePath), 'Debe existir la fuente acotada de NOMENCLADOR para oftar-pr.');
$check(
    substr_count($oftarPrSource, ", 'OFTALMOLOGIA'),") + substr_count($oftarPrSource, ", 'OFTALMOLOGIA')\n") >= 150
        && str_contains($oftarPrSource, "('305111', 'Oct(tomografía de coherencia optica)'")
        && str_contains($oftarPrSource, 'CREATE TABLE IF NOT EXISTS public.oftar_nomenclador_source')
        && str_contains($oftarPrSource, 'ON CONFLICT (codigo) DO UPDATE'),
    'La fuente acotada debe contener la sección oftalmológica completa e idempotente.'
);
$oftarPrSourceCode = implode("\n", array_values(array_filter(
    explode("\n", $oftarPrSource),
    static fn (string $line): bool => !str_starts_with(ltrim($line), '--')
)));
$check(
    !preg_match('/DROP\s+TABLE/i', $oftarPrSourceCode)
        && !str_contains($oftarPrSourceCode, 'CASCADE')
        && str_contains($oftarPrSourceCode, 'REVOKE ALL PRIVILEGES ON TABLE public.oftar_nomenclador_source FROM PUBLIC')
        && preg_match('/^\s*ALTER\s+DEFAULT\s+PRIVILEGES/mi', $oftarPrSource) !== 1
        && !str_contains($oftarPrSource, '/v1/uvr')
        && !str_contains($oftarPrSource, '/fhir'),
    'La fuente acotada no debe hacer DROP CASCADE, alterar ACL global ni crear rutas nuevas.'
);

$oftarPrImportPath = $root . '/sql/03_oftar/importar_nomenclador_oftar_pr.sql';
$oftarPrImport = is_file($oftarPrImportPath) ? (string) file_get_contents($oftarPrImportPath) : '';
$check(is_file($oftarPrImportPath), 'Debe existir el importador completo de oftar-pr.');
$check(
    str_contains($oftarPrImport, 'public.oftar_nomenclador_source')
        && str_contains($oftarPrImport, "WHERE categoria = 'OFTALMOLOGIA'")
        && str_contains($oftarPrImport, "'OFT-PR-' || lpad(row_number()")
        && str_contains($oftarPrImport, "'NOMENCLADOR-AR'")
        && str_contains($oftarPrImport, "'ATTR-LATERALITY'")
        && str_contains($oftarPrImport, "'OD'")
        && str_contains($oftarPrImport, "'OI'")
        && str_contains($oftarPrImport, "'AO'")
        && str_contains($oftarPrImport, "'NA'"),
    'El importador debe cubrir toda OFTALMOLOGIA con códigos permanentes, mapeo y lateralidad.'
);
$check(
    str_contains($oftarPrImport, "       definition           = NULL,\n")
        && str_contains($oftarPrImport, "'SIN DEFINICIÓN EDITORIAL APROBADA · PENDIENTE'")
        && str_contains($oftarPrImport, "f.field_name = 'preferred_term'")
        && str_contains($oftarPrImport, 'hash_esperado'),
    'El importador debe aprobar solo preferred_term con guarda de hash y dejar definition pendiente.'
);
$check(
    !str_contains($oftarPrImport, '/v1/uvr')
        && !str_contains($oftarPrImport, '/fhir')
        && preg_match('/^\s*ALTER\s+DEFAULT\s+PRIVILEGES/mi', $oftarPrImport) !== 1
        && !str_contains($oftarPrImport, 'tools/sources/nn/Nomenclador_Nacional_2025.sql\';')
        && !str_contains($oftarPrImport, 'INSERT INTO public.nomenclador_2025'),
    'El importador no debe crear rutas, alterar ACL global ni modificar la fuente original.'
);

// Nomencladores oftalmológicos de origen: CAO y referencia regional (NOA).
$oftarMapPath = $root . '/sql/03_oftar/nomencladores_oftar_mapping.sql';
$oftarMap = is_file($oftarMapPath) ? (string) file_get_contents($oftarMapPath) : '';
$check(is_file($oftarMapPath), 'Debe existir el SQL de la tabla gobernada de mapeo OFTAR.');
$check(
    str_contains($oftarMap, 'CREATE TABLE IF NOT EXISTS public.os_oftar_nomenclador_match')
        && str_contains($oftarMap, "review_status IN ('proposed', 'approved', 'rejected')")
        && str_contains($oftarMap, "DEFAULT 'proposed'")
        && str_contains($oftarMap, 'REVOKE ALL PRIVILEGES ON TABLE public.os_oftar_nomenclador_match FROM PUBLIC')
        && preg_match('/^\s*ALTER\s+DEFAULT\s+PRIVILEGES/mi', $oftarMap) !== 1,
    'La tabla de mapeo debe ser gobernada, revocar por objeto y no publicar enlaces por defecto.'
);

$oftarNomenclators = [
    'cao' => [
        'file' => $root . '/sql/03_oftar/nomenclador_oftalmologico_cao.sql',
        'catalog' => 'nomenclador-oftalmologico-cao-ar',
        'source_table' => 'os_source_oftar_cao',
        'system' => 'NOMENCLADOR_CAO_AR',
        'expected_rows' => 143,
        'expected_matches' => 91,
    ],
    'regional' => [
        'file' => $root . '/sql/03_oftar/nomenclador_oftalmologico_regional.sql',
        'catalog' => 'nomenclador-oftalmologico-regional-ar',
        'source_table' => 'os_source_oftar_regional',
        'system' => 'NOMENCLADOR_OFTAL_REG_AR',
        'expected_rows' => 136,
        'expected_matches' => 0,
    ],
];
foreach ($oftarNomenclators as $name => $spec) {
    $check(is_file($spec['file']), "Debe existir el artefacto SQL del nomenclador $name.");
    $sql = is_file($spec['file']) ? (string) file_get_contents($spec['file']) : '';
    $code = implode("\n", array_values(array_filter(
        explode("\n", $sql),
        static fn (string $line): bool => !str_starts_with(ltrim($line), '--')
    )));
    $check(
        str_contains($sql, $spec['catalog'])
            && str_contains($sql, $spec['source_table'])
            && str_contains($sql, "'medical', 'oftar', 'catalog'")
            && str_contains($sql, 'categoria VARCHAR(150)')
            && str_contains($sql, "'unknown'")
            && ($spec['expected_matches'] === 0 || str_contains($sql, "'proposed'")),
        "El artefacto $name debe registrar el catálogo de origen y dejar textos y mapeos sin publicar."
    );
    $check(
        !preg_match('/\b(valor|honorario_medico|gasto|valor_total)\s+(NUMERIC|DECIMAL|BIGINT|INT)/i', $code)
            && !str_contains($code, 'DROP TABLE')
            && !str_contains($code, 'CASCADE')
            && !str_contains($code, 'OFT-PR-')
            && preg_match('/^\s*ALTER\s+DEFAULT\s+PRIVILEGES/mi', $sql) !== 1,
        "El artefacto $name no debe guardar precios, renumerar OFT-PR ni alterar ACL globales."
    );
    $check(
        ($spec['expected_matches'] === 0
            ? !str_contains($code, 'INSERT INTO public.os_oftar_nomenclador_match')
            : str_contains($code, 'INSERT INTO public.os_oftar_nomenclador_match'))
            && !str_contains($code, 'os_catalog_identifier')
            && !str_contains($code, 'os_catalog_relation')
            && substr_count($sql, "'texto_identico_normalizado'") === $spec['expected_matches'],
        "El artefacto $name debe sembrar exactamente {$spec['expected_matches']} propuestas de mapeo."
    );
}

$generatorPath = $root . '/tools/generate_nomencladores_oftalmologicos_sql.py';
$generator = is_file($generatorPath) ? (string) file_get_contents($generatorPath) : '';
$check(
    str_contains($generator, 'cao.csv')
        && str_contains($generator, 'oftal2.csv')
        && str_contains($generator, 'nomenclador-oftalmologico-cao-ar')
        && str_contains($generator, 'nomenclador-oftalmologico-regional-ar')
        && !str_contains($generator, "row['valor_total']")
        && !str_contains($generator, 'row["valor_total"]')
        && str_contains($generator, 'hashlib'),
    'El generador debe leer ambos CSV, descartar precios y producir códigos de categoría únicos.'
);

$approvalPath = $root . '/sql/03_oftar/aprobar_mapeo_nomencladores_oftar.sql';
$approval = is_file($approvalPath) ? (string) file_get_contents($approvalPath) : '';
$oftarNomVerifyPath = $root . '/sql/03_oftar/verificacion_nomencladores_oftar.sql';
$oftarNomVerify = is_file($oftarNomVerifyPath) ? (string) file_get_contents($oftarNomVerifyPath) : '';
$check(
    str_contains($oftarNomVerify, 'BEGIN READ ONLY;')
        && str_contains($oftarNomVerify, 'ROLLBACK;')
        && str_contains($oftarNomVerify, 'os_source_oftar_cao')
        && str_contains($oftarNomVerify, 'os_source_oftar_regional')
        && str_contains($oftarNomVerify, 'os_oftar_nomenclador_match')
        && str_contains($oftarNomVerify, 'v_os_uvr_prestacion_public'),
    'Debe existir una verificación de solo lectura de los nomencladores y su exclusión UVR.'
);

$oftarNomPostVerifyPath = $root . '/sql/03_oftar/verificacion_post_aprobacion_nomencladores_oftar.sql';
$oftarNomPostVerify = is_file($oftarNomPostVerifyPath)
    ? (string) file_get_contents($oftarNomPostVerifyPath)
    : '';
$check(
    str_contains($oftarNomPostVerify, 'BEGIN READ ONLY;')
        && str_contains($oftarNomPostVerify, 'ROLLBACK;')
        && str_contains($oftarNomPostVerify, 'v_oftar_search_catalog')
        && str_contains($oftarNomPostVerify, 'os_field_review')
        && str_contains($oftarNomPostVerify, 'os_oftar_nomenclador_match')
        && str_contains($oftarNomPostVerify, 'os_catalog_relation'),
    'Debe existir la verificación posterior a la aprobación de los nomencladores OFTAR.'
);

$oftarPairReviewPath = $root . '/sql/03_oftar/revision_pares_nomencladores_oftar.sql';
$oftarPairReview = is_file($oftarPairReviewPath)
    ? (string) file_get_contents($oftarPairReviewPath)
    : '';
$check(
    str_contains($oftarPairReview, 'BEGIN READ ONLY;')
        && str_contains($oftarPairReview, 'ROLLBACK;')
        && str_contains($oftarPairReview, 'difiere_literalmente')
        && str_contains($oftarPairReview, "m.review_status = 'proposed'")
        && str_contains($oftarPairReview, 'nomenclador-oftalmologico-cao-ar'),
    'Debe existir la lista de solo lectura de los pares CAO pendientes de revisión.'
);

$check(
    str_contains($approval, "f.review_status = 'unknown'")
        && str_contains($approval, 'hash_esperado')
        && str_contains($approval, "'imported_oftar_cao', 'imported_oftar_regional'")
        && str_contains($approval, "WHERE review_status = 'approved'")
        && str_contains($approval, "'referencia_literal'")
        && str_contains($approval, 'NOMENCLADOR-CAO-AR')
        && str_contains($approval, 'NOMENCLADOR-OFTAL-REG-AR')
        && str_contains($approval, 'sin juicio de equivalencia clínica'),
    'La aprobación debe ser gobernada, publicar solo pares aprobados y declarar referencia literal.'
);

$check(
    str_contains($repository, "'nomenclador-oftalmologico-cao-ar'")
        && str_contains($repository, "'nomenclador-oftalmologico-regional-ar'"),
    'El repositorio debe admitir ambos nomencladores en la whitelist.'
);
$catalogRefSource = (string) file_get_contents($root . '/portal/Repositories/CatalogReferenceRepository.php');
$uvrEligibilityMigration = (string) file_get_contents($root . '/sql/08_arquitectura/uvr_elegibilidad_catalogos.sql');
$check(
    str_contains($catalogRefSource, 'JOIN public.os_uvr_eligible_catalog')
        && !str_contains($uvrEligibilityMigration, "'nomenclador-oftalmologico-cao-ar'")
        && !str_contains($uvrEligibilityMigration, "'nomenclador-oftalmologico-regional-ar'")
        && !str_contains($uvrEligibilityMigration, "'nomenclador-odontologico-ar'"),
    'Los nomencladores de origen deben quedar fuera del selector UVR.'
);
$browseSource = (string) file_get_contents($root . '/portal/Views/browse.php');
$check(
    str_contains($browseSource, '$t(\'oftar.cao_badge\')')
        && str_contains($browseSource, '$t(\'oftar.regional_badge\')')
        && str_contains($browseSource, "nomenclador-oftalmologico-cao-ar")
        && str_contains($browseSource, "nomenclador-oftalmologico-regional-ar"),
    'El Browse debe ofrecer ambos nomencladores como catálogos fuente.'
);
$docsSource = (string) file_get_contents($root . '/web/docs.php');
$check(
    str_contains($docsSource, 'docs.catalogs.code_cao')
        && str_contains($docsSource, 'docs.catalogs.code_regional'),
    'Docs debe documentar los dos catálogos de origen.'
);

$octUvrPath = $root . '/sql/03_oftar/uvr_ejemplo_oct_oftar_pr_u7b.sql';
$octUvr = is_file($octUvrPath) ? (string) file_get_contents($octUvrPath) : '';
$check(is_file($octUvrPath), 'Debe existir el SQL completo del ejemplo OCT con UVR.');
$check(
    str_contains($octUvr, "'OCT-305111'")
        && str_contains($octUvr, '33.000000::numeric')
        && str_contains($octUvr, "'oftar-pr'")
        && str_contains($octUvr, 'v_os_uvr_prestacion_public')
        && str_contains($octUvr, 'ON CONFLICT (prestacion_id, profile_id, version_tag) DO NOTHING'),
    'El ejemplo debe cargar 33,00 UVR para OCT 305111 con el modelo U7-B e inmutabilidad.'
);
$octUvrCode = implode("\n", array_values(array_filter(
    explode("\n", $octUvr),
    static fn (string $line): bool => !str_starts_with(ltrim($line), '--')
)));
$check(
    !str_contains($octUvrCode, 'estimated_payment')
        && !str_contains($octUvrCode, 'total_uvr NUMERIC')
        && !preg_match('/INSERT[^\n]*total_uvr/i', $octUvrCode)
        && !str_contains($octUvrCode, '/v1/uvr')
        && !str_contains($octUvrCode, '/fhir')
        && preg_match('/^\s*ALTER\s+DEFAULT\s+PRIVILEGES/mi', $octUvrCode) !== 1,
    'El ejemplo no debe almacenar total_uvr, exponer estimated_payment ni crear rutas/ACL globales.'
);

$oftarPrVerifyPath = $root . '/sql/03_oftar/verificacion_oftar_pr_carga.sql';
$oftarPrVerify = is_file($oftarPrVerifyPath) ? (string) file_get_contents($oftarPrVerifyPath) : '';
$check(
    str_contains($oftarPrVerify, 'BEGIN READ ONLY;')
        && str_contains($oftarPrVerify, 'ROLLBACK;')
        && str_contains($oftarPrVerify, 'textos_con_definicion')
        && str_contains($oftarPrVerify, 'v_os_uvr_prestacion_public')
        && str_contains($oftarPrVerify, "WHERE catalog_code = 'oftar-dx'"),
    'La verificación de carga debe ser solo lectura y comprobar cobertura, definiciones y exclusión UVR de oftar-dx.'
);

// Prefijos de código alineados con DENTAR (DNT-PR / DNT-DX => OFT-PR / OFT-DX).
$oftarFamilySql = (string) file_get_contents($root . '/sql/03_oftar/oftar_family.sql');
$check(
    str_contains($oftarFamilySql, "     'OFT-PR', 'procedure',")
        && str_contains($oftarFamilySql, "     'OFT-DX', 'diagnosis',")
        && str_contains($oftarFamilySql, 'USING HINT = \'OFTAR-PR usa OFT-PR-NNNNNN; OFTAR-DX usa OFT-DX-NNNNNN.\';'),
    'Los prefijos canónicos de oftar_catalog deben ser OFT-PR y OFT-DX.'
);
$renameSqlPath = $root . '/sql/03_oftar/renombrar_codigos_oftar.sql';
$renameSql = is_file($renameSqlPath) ? (string) file_get_contents($renameSqlPath) : '';
$check(is_file($renameSqlPath), 'Debe existir el SQL de renombrado de códigos OFTAR.');
$check(
    str_contains($renameSql, "'OFT-PR-' || substring(permanent_code FROM 10)")
        && str_contains($renameSql, "'OFT-DX-' || substring(permanent_code FROM 10)")
        && str_contains($renameSql, 'UPDATE public.oftar_catalog')
        && str_starts_with(ltrim($renameSql), '--'),
    'El renombrado debe cubrir PR y DX y actualizar los prefijos antes que los códigos.'
);
$renameCode = implode("\n", array_values(array_filter(
    explode("\n", $renameSql),
    static fn (string $line): bool => !str_starts_with(ltrim($line), '--')
)));
$check(
    str_contains($renameCode, "permanent_code ~ '^OFTAR-PR-[0-9]{6}\$'")
        && str_contains($renameCode, "code ~ '^OFTAR-DX-[0-9]{6}\$'")
        && str_contains($renameCode, 'SET LOCAL app.actor_id')
        && !str_contains($renameCode, 'NOMENCLADOR-AR')
        && !str_contains($renameCode, "LIKE 'OFTAR-PR-[0-9]")
        && !str_contains($renameCode, "LIKE 'OFTAR-DX-[0-9]")
        && !preg_match('/^\s*ALTER\s+DEFAULT\s+PRIVILEGES/mi', $renameCode),
    'El renombrado debe ser acotado a 6 dígitos, auditable y no tocar identificadores externos.'
);
$dxImportSql = (string) file_get_contents($root . '/tools/sources/oftalmologico/oftar/importar_cie10_dx.sql');
$dxVerifySql = (string) file_get_contents($root . '/sql/03_oftar/verificacion_oftar_cie10.sql');
$check(
    str_contains($dxImportSql, "'OFT-DX-' || lpad(")
        && str_contains($dxImportSql, "'^OFT-DX-[0-9]{6}\$'")
        && !str_contains($dxImportSql, 'OFTAR-DX-')
        && str_contains($dxVerifySql, "'^OFT-DX-[0-9]{6}\$'"),
    'El importador y la verificación de OFTAR-DX deben usar el prefijo OFT-DX para no duplicar códigos.'
);

$grantApiPath = $root . '/sql/03_oftar/grant_oftar_search_api.sql';
$grantApi = is_file($grantApiPath) ? (string) file_get_contents($grantApiPath) : '';
$check(
    str_contains($grantApi, 'REVOKE ALL PRIVILEGES ON TABLE public.v_oftar_search_catalog FROM PUBLIC')
        && str_contains($grantApi, 'GRANT SELECT ON TABLE public.v_oftar_search_catalog TO origen_api')
        && str_contains($grantApi, 'has_table_privilege')
        && preg_match('/^\s*ALTER\s+DEFAULT\s+PRIVILEGES/mi', $grantApi) !== 1,
    'El grant de la vista OFTAR a la API debe ser por objeto y verificable.'
);
$diagApiPath = $root . '/sql/03_oftar/diagnostico_api_oftar.sql';
$diagApi = is_file($diagApiPath) ? (string) file_get_contents($diagApiPath) : '';
$check(
    str_contains($diagApi, 'BEGIN READ ONLY;')
        && str_contains($diagApi, 'ROLLBACK;')
        && str_contains($diagApi, 'has_table_privilege')
        && str_contains($diagApi, 'information_schema.columns'),
    'El diagnóstico del 500 debe ser solo lectura y revisar privilegios y columnas.'
);

// Etapa 7 del portal de clientes: servicios y habilitaciones administradas.
$s7UpPath = $root . '/sql/10_portal_clientes/V7.001__services_entitlements.up.sql';
$s7DownPath = $root . '/sql/10_portal_clientes/V7.001__services_entitlements.down.sql';
$s7VerifyPath = $root . '/sql/10_portal_clientes/V7.001__services_entitlements.verify.sql';
$s7RollbackPath = $root . '/sql/10_portal_clientes/V7.001__services_entitlements.verify_rollback.sql';
$nginxActaPath = $root . '/docs/portal-clientes/acta-acceso-sitio-publico.md';
$frontControllerPath = $root . '/web/portal-clientes/index.php';
$s7Paths = [$s7UpPath, $s7DownPath, $s7VerifyPath, $s7RollbackPath];
foreach ($s7Paths as $s7Path) {
    $check(is_file($s7Path), 'Etapa 7: debe existir ' . basename((string) $s7Path));
}
$s7Up = is_file($s7UpPath) ? (string) file_get_contents($s7UpPath) : '';
$s7Down = is_file($s7DownPath) ? (string) file_get_contents($s7DownPath) : '';
$s7Verify = is_file($s7VerifyPath) ? (string) file_get_contents($s7VerifyPath) : '';
$s7Rollback = is_file($s7RollbackPath) ? (string) file_get_contents($s7RollbackPath) : '';
$nginxActa = is_file($nginxActaPath)
    ? (string) file_get_contents($nginxActaPath)
    : '';
$frontController = is_file($frontControllerPath)
    ? (string) file_get_contents($frontControllerPath)
    : '';

$check(
    str_contains($nginxActa, 'map $uri $portal_customer_frame_options')
        && str_contains($nginxActa, 'add_header X-Frame-Options $portal_customer_frame_options always;'),
    'Etapa 7: el acta documenta el map de nginx que evita el SAMEORIGIN heredado por PHP-FPM.'
);
$check(
    !str_contains($frontController, "header('X-Frame-Options:"),
    'Etapa 7: el front controller no duplica X-Frame-Options; nginx es la fuente única.'
);
$check(
    !str_contains($frontController, "header('X-Content-Type-Options:"),
    'SEG-10: el front controller no duplica X-Content-Type-Options; nginx es la fuente única.'
);

foreach ([$s7Up, $s7Down, $s7Verify, $s7Rollback] as $s7Sql) {
    $check(
        str_contains($s7Sql, "current_database() NOT LIKE 'origen_codes_portal_clientes%'"),
        'Etapa 7: todo SQL debe rechazar bases que no sean de prueba aislada.'
    );
}

foreach ([
    'service', 'service_item', 'service_request', 'service_request_item',
    'contract', 'entitlement', 'operator',
] as $s7Table) {
    $check(
        str_contains($s7Up, 'CREATE TABLE IF NOT EXISTS os_customer.' . $s7Table . ' ('),
        'Etapa 7: la migración debe crear ' . $s7Table
    );
    $check(
        str_contains($s7Down, 'DROP TABLE IF EXISTS os_customer.' . $s7Table),
        'Etapa 7: el rollback debe eliminar ' . $s7Table
    );
}
$check(
    str_contains($s7Up, 'entitlement_one_active_per_service')
        && str_contains($s7Up, 'contract_requires_verification')
        && str_contains($s7Up, 'trg_entitlement_verified_payment')
        && str_contains($s7Down, 'DROP FUNCTION IF EXISTS os_customer.require_verified_payment_for_active_entitlement')
        && str_contains($s7Up, "'payment_confirmed'"),
    'Etapa 7: una habilitación activa y pago confirmado verificado son obligatorios.'
);
$check(
    preg_match('/^\\s*ALTER\\s+DEFAULT\\s+PRIVILEGES/mi', $s7Up) !== 1
        && !str_contains($s7Up, 'GRANT ALL'),
    'Etapa 7: los privilegios deben ser por objeto, sin ALTER DEFAULT PRIVILEGES ni GRANT ALL.'
);
$check(
    str_contains($s7Up, "'/health'")
        && str_contains($s7Up, "'/v1/search'")
        && str_contains($s7Up, "'/v1/catalogs'")
        && str_contains($s7Up, 'verified_source')
        && !str_contains($s7Up, "'/v1/uvr'")
        && !str_contains($s7Up, "'/v1/cdt'")
        && !str_contains($s7Up, "'/fhir/"),
    'Etapa 7: el catálogo inicial solo puede contener rutas GET verificadas.'
);
$check(
    str_contains($s7Verify, 'BEGIN READ ONLY;')
        && str_contains($s7Verify, 'ROLLBACK;')
        && str_contains($s7Verify, 'columnas_prohibidas')
        && str_contains($s7Verify, 'capacidades_inexistentes')
        && str_contains($s7Verify, 'catalogo_solo_lectura')
        && str_contains($s7Verify, 'trigger_pago_verificado'),
    'Etapa 7: la verificación debe ser solo lectura y comprobar catálogo sin datos comerciales.'
);
$check(
    str_contains($s7Rollback, 'BEGIN READ ONLY;')
        && str_contains($s7Rollback, 'tablas_v7_restantes')
        && str_contains($s7Rollback, 'funcion_pago_v7_restante')
        && str_contains($s7Rollback, 'audit_log'),
    'Etapa 7: la verificación del rollback debe conservar la auditoría de V5.'
);
$check(
    !str_contains($s7Down, 'DROP TABLE IF EXISTS os_customer.audit_log')
        && !str_contains($s7Down, 'DROP SCHEMA'),
    'Etapa 7: el rollback no debe borrar auditoría ni el esquema.'
);

$s7Controller = (string) file_get_contents($root . '/portal-clientes/Controllers/ServiceController.php');
$s7Service = (string) file_get_contents($root . '/portal-clientes/Services/EntitlementService.php');
$s7Router = (string) file_get_contents($root . '/portal-clientes/Router.php');
$s7View = (string) file_get_contents($root . '/portal-clientes/Views/services.php');
$check(
    str_contains($s7Controller, '$_POST')
        && str_contains($s7Controller, "'service_ids'")
        && str_contains($s7Service, 'OperatorRepository::isSuperAdmin')
        && str_contains($s7Service, 'ContractRepository::paymentVerified')
        && str_contains($s7Service, 'createPending'),
    'Etapa 7: la solicitud y la habilitación deben validar entradas, superadmin y pago.'
);
$check(
    str_contains($s7Service, "trim(\$note ?? '')")
        && str_contains($s7Service, "trim(\$reason ?? '')"),
    'Etapa 7: nota y motivo deben normalizarse a string antes de mb_strlen().'
);
foreach (['servicios', 'servicios/request', 'servicios/contrato', 'servicios/entitlement', 'servicios/payment', 'servicios/activate', 'servicios/status'] as $s7Route) {
    $check(str_contains($s7Router, "'" . $s7Route . "'"), 'Etapa 7: debe existir la ruta ' . $s7Route);
}
$check(
    str_contains($s7View, "e(\$t('customer.service.title'))")
        && !str_contains($s7View, 'Invoice Ninja'),
    'Etapa 7: la vista debe usar i18n y no copiar textos comerciales.'
);
foreach (['es-AR', 'en', 'pt-BR'] as $s7Locale) {
    $s7Messages = (string) file_get_contents($root . '/portal-clientes/translations/messages.' . $s7Locale . '.yaml');
    foreach (['customer.nav.services', 'customer.service.title', 'customer.service.payment_required', 'customer.service.status.active', 'customer.service.suspend', 'customer.service.revoke'] as $s7Key) {
        $check(str_contains($s7Messages, $s7Key . ':'), "Etapa 7: falta $s7Key en $s7Locale");
    }
}
$s7Repo = (string) file_get_contents($root . '/portal-clientes/Repositories/EntitlementRepository.php');
$s7Session = (string) file_get_contents($root . '/portal-clientes/Services/CustomerSession.php');
$check(
    str_contains($s7Session, "setcookie(session_name(), '', [")
        && str_contains($s7Session, "'expires' => time() - 42000")
        && !str_contains($s7Session, "setcookie(session_name(), '', time() - 42000, ["),
    'Etapa 7: el cierre de sesión debe pasar las opciones de setcookie como tercer argumento.'
);
$check(
    str_contains($s7View, 'servicios/status')
        && str_contains($s7View, 'value="suspend"')
        && str_contains($s7View, 'value="revoke"')
        && !str_contains($s7View, 'value="suspended"')
        && !str_contains($s7View, 'value="revoked"')
        && str_contains($s7Service, "['suspend', 'revoke', 'expire']"),
    'Etapa 7: el panel de operador debe enviar suspend/revoke, igual que el servicio.'
);
$check(
    str_contains($s7Repo, 'public static function findForOperator()'),
    'Etapa 7: el repositorio debe listar habilitaciones para el operador.'
);
foreach (['organizations', 'members', 'services'] as $s7HomeView) {
    $s7HomeSource = (string) file_get_contents($root . '/portal-clientes/Views/' . $s7HomeView . '.php');
    $check(
        str_contains($s7HomeSource, 'btn-secondary')
            && str_contains($s7HomeSource, "e(\$t('customer.nav.home'))"),
        'Etapa 7: la vista ' . $s7HomeView . ' debe ofrecer el botón Inicio.'
    );
}
$s7CustomerLayout = (string) file_get_contents($root . '/portal-clientes/Views/layouts/customer.php');
$s7CustomerCss = (string) file_get_contents($root . '/resources/css/public.css');
$s7CustomerCssBuilt = (string) file_get_contents($root . '/web/assets/css/public.css');
$check(
    str_contains($s7CustomerLayout, '/assets/css/public.css')
        && !str_contains($s7CustomerLayout, '<style>'),
    'Etapa 7: el portal de clientes debe usar el CSS público compilado, sin estilos inline.'
);
$check(
    str_contains($s7CustomerCss, '@source "../../portal-clientes/Views/**/*.php"')
        && str_contains($s7CustomerCss, '.btn-primary')
        && str_contains($s7CustomerCssBuilt, '.btn-primary'),
    'Etapa 7: Tailwind debe escanear y compilar los componentes del portal de clientes.'
);
$s7CustomerViewFiles = glob($root . '/portal-clientes/Views/*.php');
$s7CustomerViewFiles = array_merge(
    is_array($s7CustomerViewFiles) ? $s7CustomerViewFiles : [],
    glob($root . '/portal-clientes/Views/*/*.php') ?: []
);
$s7CustomerLegacyClasses = false;
foreach ($s7CustomerViewFiles as $s7CustomerViewFile) {
    $s7CustomerViewSource = (string) file_get_contents($s7CustomerViewFile);
    if (str_contains($s7CustomerViewSource, 'class="card"') || str_contains($s7CustomerViewSource, 'class="button"')) {
        $s7CustomerLegacyClasses = true;
    }
}
$check(
    !$s7CustomerLegacyClasses,
    'Etapa 7: las vistas del portal de clientes no deben conservar clases del diseño anterior.'
);
$s7CustomerKeySets = [];
foreach (['es-AR', 'en', 'pt-BR'] as $s7Locale) {
    $s7CustomerMessages = \Symfony\Component\Yaml\Yaml::parseFile(
        $root . '/portal-clientes/translations/messages.' . $s7Locale . '.yaml'
    );
    $s7CustomerFlat = [];
    foreach (is_array($s7CustomerMessages) ? $s7CustomerMessages : [] as $s7Key => $s7Value) {
        $s7CustomerFlat[$s7Key] = is_scalar($s7Value) || $s7Value === null;
    }
    $s7CustomerKeySets[$s7Locale] = array_keys($s7CustomerFlat);
}
$check(
    $s7CustomerKeySets['es-AR'] === $s7CustomerKeySets['en']
        && $s7CustomerKeySets['es-AR'] === $s7CustomerKeySets['pt-BR'],
    'Etapa 7: las claves i18n del rediseño deben estar iguales en los tres idiomas.'
);
$s7NinjaService = (string) file_get_contents($root . '/portal-clientes/Services/InvoiceNinjaService.php');
$check(
    preg_match("/^\\s*'(ok|needs_review|approved|rejected|discarded)',\\s*$/m", $s7NinjaService) !== 1,
    'Etapa 7: los resultados de auditoría de Invoice Ninja deben ser success/denied/failure.'
);

// Etapa 8 del portal de clientes: credenciales de la API propia de code-api.
$s8UpPath = $root . '/sql/10_portal_clientes/V8.001__api_credentials.up.sql';
$s8DownPath = $root . '/sql/10_portal_clientes/V8.001__api_credentials.down.sql';
$s8VerifyPath = $root . '/sql/10_portal_clientes/V8.001__api_credentials.verify.sql';
$s8RollbackPath = $root . '/sql/10_portal_clientes/V8.001__api_credentials.verify_rollback.sql';
$s8Paths = [$s8UpPath, $s8DownPath, $s8VerifyPath, $s8RollbackPath];
foreach ($s8Paths as $s8Path) {
    $check(is_file($s8Path), 'Etapa 8: debe existir ' . basename((string) $s8Path));
}
$s8Up = is_file($s8UpPath) ? (string) file_get_contents($s8UpPath) : '';
$s8Down = is_file($s8DownPath) ? (string) file_get_contents($s8DownPath) : '';
$s8Verify = is_file($s8VerifyPath) ? (string) file_get_contents($s8VerifyPath) : '';
$s8Rollback = is_file($s8RollbackPath) ? (string) file_get_contents($s8RollbackPath) : '';

foreach ([$s8Up, $s8Down, $s8Verify, $s8Rollback] as $s8Sql) {
    $check(
        str_contains($s8Sql, "current_database() NOT LIKE 'origen_codes_portal_clientes%'"),
        'Etapa 8: todo SQL debe rechazar bases que no sean de prueba aislada.'
    );
}
$check(
    str_contains($s8Up, 'CREATE TABLE IF NOT EXISTS os_customer.api_credential (')
        && str_contains($s8Down, 'DROP TABLE IF EXISTS os_customer.api_credential'),
    'Etapa 8: la migración debe crear y revertir os_customer.api_credential.'
);
$check(
    str_contains($s8Up, 'trg_api_credential_immutable_revocation')
        && str_contains($s8Down, 'DROP FUNCTION IF EXISTS os_customer.api_credential_immutable_revocation()'),
    'Etapa 8: una revocación no puede deshacerse desde la base.'
);
$check(
    preg_match('/^\s*ALTER\s+DEFAULT\s+PRIVILEGES/mi', $s8Up) !== 1
        && !str_contains($s8Up, 'GRANT ALL'),
    'Etapa 8: los privilegios deben ser por objeto, sin ALTER DEFAULT PRIVILEGES ni GRANT ALL.'
);
$check(
    str_contains($s8Up, 'GRANT SELECT, INSERT, UPDATE ON TABLE os_customer.api_credential TO origen_customer')
        && str_contains($s8Up, 'GRANT USAGE, SELECT ON SEQUENCE os_customer.api_credential_id_seq TO origen_customer'),
    'Etapa 8: grants por objeto al rol origen_customer, sin rol nuevo de escritura.'
);
$check(
    !str_contains($s8Up, 'ALTER TABLE public.api_clients')
        && !str_contains($s8Up, 'ALTER TABLE api_clients')
        && !str_contains($s8Up, 'CREATE TABLE api_clients'),
    'Etapa 8: no se modifica el esquema de public.api_clients.'
);
$check(
    str_contains($s8Verify, 'BEGIN READ ONLY;')
        && str_contains($s8Verify, 'ROLLBACK;')
        && str_contains($s8Verify, 'columnas_prohibidas')
        && str_contains($s8Verify, 'capacidades_inexistentes')
        && str_contains($s8Verify, 'columnas_api_clients'),
    'Etapa 8: la verificación debe ser solo lectura y comprobar que no se guardan secretos.'
);
$check(
    str_contains($s8Rollback, 'BEGIN READ ONLY;')
        && str_contains($s8Rollback, 'tablas_v8_restantes')
        && str_contains($s8Rollback, 'funcion_revocacion_v8_restante')
        && str_contains($s8Rollback, 'audit_log'),
    'Etapa 8: el rollback debe conservar auditoría y no dejar objetos V8.'
);

$s8Service = (string) file_get_contents($root . '/portal-clientes/Services/ApiCredentialService.php');
$s8Repository = (string) file_get_contents($root . '/portal-clientes/Repositories/ApiCredentialRepository.php');
$s8Controller = (string) file_get_contents($root . '/portal-clientes/Controllers/CredentialController.php');
$s8Router = (string) file_get_contents($root . '/portal-clientes/Router.php');
$s8Config = (string) file_get_contents($root . '/portal-clientes/Config.php');
$s8Database = (string) file_get_contents($root . '/portal-clientes/Services/CredentialDatabase.php');
$s8View = (string) file_get_contents($root . '/portal-clientes/Views/credentials.php');
$s8Layout = (string) file_get_contents($root . '/portal-clientes/Views/layouts/customer.php');
$s8Probe = (string) file_get_contents($root . '/portal-clientes/bin/api-credential-probe.php');
$s8Acta = (string) file_get_contents($root . '/docs/portal-clientes/acta-autorizacion-etapa-8.md');
$s8SqlReadme = (string) file_get_contents($root . '/sql/10_portal_clientes/README.md');

$check(
    str_contains($s8Service, 'bin2hex(random_bytes(self::KEY_BYTES))')
        && str_contains($s8Service, 'INSERT INTO public.api_clients')
        && str_contains($s8Service, 'UPDATE public.api_clients')
        && str_contains($s8Service, 'SET api_key = :api_key')
        && str_contains($s8Service, 'SET is_active = FALSE')
        && str_contains($s8Service, 'CredentialDatabase::connection()'),
    'Etapa 8: la clave se genera en servidor y solo se escribe en public.api_clients.'
);
$check(
    str_contains($s8Service, 'ApiCredentialRepository::findOwned')
        && str_contains($s8Service, "'credential.created'")
        && str_contains($s8Service, "'credential.rotated'")
        && str_contains($s8Service, "'credential.revoked'")
        && str_contains($s8Service, "'success'")
        && str_contains($s8Service, "'denied'")
        && str_contains($s8Service, "'failure'"),
    'Etapa 8: creación, rotación y revocación filtran por organización y auditan el resultado.'
);
$check(
    !str_contains($s8Repository, 'api_key')
        && !str_contains($s8Repository, 'secret')
        && str_contains($s8Repository, 'WHERE id = :id AND organization_id = :organization_id')
        && str_contains($s8Repository, "status = \\'active\\'"),
    'Etapa 8: los metadatos nunca guardan la clave y exigen pertenencia a la organización.'
);
$check(
    str_contains($s8Controller, "requirePermission('credential.read')")
        && str_contains($s8Controller, "requireWithAudit('credential.create'")
        && str_contains($s8Controller, "requireWithAudit('credential.rotate'")
        && str_contains($s8Controller, "requireWithAudit('credential.revoke'")
        && str_contains($s8Controller, 'assertPost()')
        && str_contains($s8Controller, 'assertSubmit()')
        && str_contains($s8Controller, 'hash_equals('),
    'Etapa 8: cada operación exige permiso credential.*, CSRF y nonce de un solo uso.'
);
$check(
    str_contains($s8Controller, "self::render(\$context, isset(\$result['secret'])")
        && !str_contains($s8Controller, "'flash', ['key' => \$secret"),
    'Etapa 8: el secreto se entrega en la respuesta, no se guarda en la sesión.'
);
foreach (['credentials', 'credentials/create', 'credentials/rotate', 'credentials/revoke'] as $s8Route) {
    $check(str_contains($s8Router, "'" . $s8Route . "'"), 'Etapa 8: debe existir la ruta ' . $s8Route);
}
$check(
    str_contains($s8Config, 'PORTAL_CUSTOMER_CREDENTIAL_DB_DSN')
        && str_contains($s8Config, "env('PORTAL_CUSTOMER_CREDENTIAL_DB_PASS', '')")
        && str_contains($s8Database, 'customer_credential_database_not_configured'),
    'Etapa 8: la conexión operativa se configura solo por entorno y está deshabilitada por defecto.'
);
$check(
    str_contains($s8View, "e(\$t('customer.credential.title'))")
        && str_contains($s8View, "e(\$t('customer.nav.home'))")
        && str_contains($s8View, 'btn-primary')
        && str_contains($s8View, 'surface-card')
        && str_contains($s8View, 'submit_nonce')
        && !str_contains($s8View, 'Invoice Ninja'),
    'Etapa 8: la vista usa Tailwind, i18n y ofrece el botón Inicio.'
);
$check(
    str_contains($s8Layout, 'customer.nav.credentials'),
    'Etapa 8: la navegación del portal debe incluir Credenciales API.'
);
$check(
    str_contains($s8Probe, 'CURLOPT_HTTPGET => true')
        && str_contains($s8Probe, "'/health'")
        && str_contains($s8Probe, "'/v1/domains'")
        && str_contains($s8Probe, "\$paths = \$expect === '401' ? ['/v1/domains'] : ['/health', '/v1/domains']")
        && str_contains($s8Probe, 'https://api.origen.ar')
        && !str_contains($s8Probe, 'CURLOPT_POST')
        && !str_contains($s8Probe, 'CURLOPT_CUSTOMREQUEST')
        && !str_contains($s8Probe, 'curl_close(')
        && !str_contains($s8Probe, 'echo $key'),
    'Etapa 8: la prueba real es solo GET, contra api.origen.ar y sin imprimir la clave.'
);
$check(
    str_contains($s8Acta, 'AUTORIZADA')
        && str_contains($s8Acta, 'Opción A')
        && str_contains($s8Acta, 'self-service')
        && str_contains($s8Acta, 'https://api.origen.ar'),
    'Etapa 8: el acta debe registrar Opción A, self-service y la prueba real acotada.'
);
$check(
    str_contains($s8SqlReadme, 'V8.001__api_credentials.up.sql')
        && str_contains($s8SqlReadme, 'V8.001__api_credentials.verify_rollback.sql'),
    'Etapa 8: el README de migraciones debe documentar V8.'
);
foreach (['es-AR', 'en', 'pt-BR'] as $s8Locale) {
    $s8Messages = (string) file_get_contents($root . '/portal-clientes/translations/messages.' . $s8Locale . '.yaml');
    foreach ([
        'customer.nav.credentials', 'customer.credential.title', 'customer.credential.secret_once',
        'customer.credential.status.active', 'customer.credential.revoked', 'customer.credential.limits',
    ] as $s8Key) {
        $check(str_contains($s8Messages, $s8Key . ':'), "Etapa 8: falta $s8Key en $s8Locale");
    }
}

// Etapa 9 del portal de clientes: interfaz sin medición de consumo ni precios propios.
$s9Controllers = ['ApiController.php', 'DocumentationController.php', 'SupportController.php', 'BillingController.php'];
foreach ($s9Controllers as $s9Controller) {
    $check(
        is_file($root . '/portal-clientes/Controllers/' . $s9Controller),
        'Etapa 9: debe existir el controlador ' . $s9Controller
    );
}
$s9Views = ['api.php', 'documentation.php', 'support.php', 'billing.php'];
foreach ($s9Views as $s9View) {
    $check(
        is_file($root . '/portal-clientes/Views/' . $s9View),
        'Etapa 9: debe existir la vista ' . $s9View
    );
}
$s9Router = (string) file_get_contents($root . '/portal-clientes/Router.php');
foreach (['api', 'documentation', 'support', 'billing'] as $s9Route) {
    $check(str_contains($s9Router, "'" . $s9Route . "'"), 'Etapa 9: debe existir la ruta ' . $s9Route);
}
$check(
    !str_contains($s9Router, "'consumption'") && !str_contains($s9Router, "'usage'"),
    'Etapa 9: no se publica una sección de consumo sin medición real.'
);
$s9Layout = (string) file_get_contents($root . '/portal-clientes/Views/layouts/customer.php');
foreach (['customer.nav.api', 'customer.nav.documentation', 'customer.nav.support', 'customer.nav.billing'] as $s9NavKey) {
    $check(str_contains($s9Layout, $s9NavKey), 'Etapa 9: falta la navegación ' . $s9NavKey);
}
$check(
    !str_contains($s9Layout, 'customer.nav.consumption') && !str_contains($s9Layout, 'customer.nav.usage'),
    'Etapa 9: la navegación no debe incluir consumo.'
);
$s9Config = (string) file_get_contents($root . '/portal-clientes/Config.php');
$check(
    str_contains($s9Config, 'PORTAL_CUSTOMER_BILLING_URL')
        && str_contains($s9Config, 'PORTAL_CUSTOMER_SUPPORT_URL')
        && str_contains($s9Config, 'PORTAL_CUSTOMER_SUPPORT_END_USER_PORTAL')
        && str_contains($s9Config, 'function billingPortalUrl')
        && str_contains($s9Config, 'function supportPortalUrl')
        && str_contains($s9Config, 'function supportEndUserPortalEnabled')
        && str_contains($s9Config, 'function publicUrl'),
    'Etapa 9: Config debe exponer las URLs externas de facturación y soporte, más la URL pública validada.'
);
$s9BillingView = (string) file_get_contents($root . '/portal-clientes/Views/billing.php');
$s9BillingController = (string) file_get_contents($root . '/portal-clientes/Controllers/BillingController.php');
$check(
    str_contains($s9BillingView, 'target="_blank"') && str_contains($s9BillingView, 'rel="noopener noreferrer"'),
    'Etapa 9: el enlace de facturación debe abrir en pestaña nueva y sin referrer.'
);
$check(
    str_contains($s9BillingView, 'customer.billing.password_required')
        && str_contains($s9BillingController, 'clientPortalAccess')
        && str_contains($s9BillingController, 'billing_requires_password'),
    'Facturación: el portal debe avisar cuando el acceso requiere usuario y contraseña.'
);
$commercialGatewayForPortal = (string) file_get_contents($root . '/src/Commercial/InvoiceNinjaGateway.php');
$check(
    str_contains($commercialGatewayForPortal, 'clientPortalPasswordRequired')
        && str_contains($commercialGatewayForPortal, 'enable_client_portal_password'),
    'Facturación: la puerta debe detectar la política de contraseña del portal externo.'
);
$check(
    !str_contains($s9BillingView, 'gestion.uriarte') && !str_contains($s9BillingView, 'Invoice Ninja'),
    'Etapa 9: la vista de facturación no debe fijar hosts ni marcas en el código.'
);
$s9SupportView = (string) file_get_contents($root . '/portal-clientes/Views/support.php');
$s9SupportController = (string) file_get_contents($root . '/portal-clientes/Controllers/SupportController.php');
$check(
    str_contains($s9SupportView, 'support_end_user_portal')
        && str_contains($s9SupportView, 'customer.support.portal_unavailable')
        && str_contains($s9SupportView, 'target="_blank"')
        && str_contains($s9SupportView, 'rel="noopener noreferrer"')
        && str_contains($s9SupportController, 'Config::supportEndUserPortalEnabled()'),
    'El centro de soporte solo se publica cuando el módulo End-User Portal está habilitado explícitamente.'
);
$s9ServicesView = (string) file_get_contents($root . '/portal-clientes/Views/services.php');
foreach ([
    'customer.service.modalities_title',
    'customer.service.modality_public',
    'customer.service.modality_from',
    'customer.service.modality_quote',
    'customer.service.pricing_note',
    'customer.service.usage_note',
] as $s9ServiceKey) {
    $check(str_contains($s9ServicesView, $s9ServiceKey), 'Etapa 9: falta la modalidad ' . $s9ServiceKey);
}
$check(
    preg_match('/(?:ARS|USD|\$\s?\d)/', $s9ServicesView) === 0,
    'Etapa 9: las modalidades comerciales no deben incluir importes en el código.'
);
$s9CustomerViewFiles = array_merge(
    glob($root . '/portal-clientes/Views/*.php') ?: [],
    glob($root . '/portal-clientes/Views/*/*.php') ?: []
);
$s9LegacyClasses = false;
foreach ($s9CustomerViewFiles as $s9CustomerViewFile) {
    $s9Source = (string) file_get_contents($s9CustomerViewFile);
    if (str_contains($s9Source, 'class="card"') || str_contains($s9Source, 'class="button"')) {
        $s9LegacyClasses = true;
    }
}
$check(!$s9LegacyClasses, 'Etapa 9: las vistas nuevas no deben usar clases del diseño anterior.');
$s9Keys = [
    'customer.nav.api', 'customer.nav.documentation', 'customer.nav.support', 'customer.nav.billing',
    'customer.home.quick_links',
    'customer.service.modalities_title', 'customer.service.modality_public',
    'customer.service.modality_public_hint', 'customer.service.modality_from',
    'customer.service.modality_from_hint', 'customer.service.modality_quote',
    'customer.service.modality_quote_hint', 'customer.service.pricing_note',
    'customer.service.usage_note',
    'customer.api.title', 'customer.api.intro', 'customer.api.empty', 'customer.api.route',
    'customer.api.method', 'customer.api.status', 'customer.api.credentials_link',
    'customer.api.docs_link', 'customer.api.consumption_unavailable',
    'customer.docs.title', 'customer.docs.intro', 'customer.docs.api_reference',
    'customer.docs.api_reference_hint', 'customer.docs.credentials', 'customer.docs.credentials_hint',
    'customer.support.title', 'customer.support.intro', 'customer.support.contact_link',
    'customer.support.contact_hint', 'customer.support.portal_link', 'customer.support.portal_hint',
    'customer.support.portal_unavailable', 'customer.support.steps_title',
    'customer.support.step_1_title', 'customer.support.step_1_text',
    'customer.support.step_2_title', 'customer.support.step_2_text',
    'customer.support.step_3_title', 'customer.support.step_3_text',
    'customer.support.step_4_title', 'customer.support.step_4_text',
    'customer.support.topics_title', 'customer.support.topic_auth',
    'customer.support.topic_keys', 'customer.support.topic_errors',
    'customer.support.topic_limits', 'customer.support.topic_catalogs',
    'customer.support.topic_integration', 'customer.support.followup_title',
    'customer.support.followup_email', 'customer.support.followup_portal',
    'customer.support.warning',
    'customer.billing.title', 'customer.billing.intro', 'customer.billing.open_portal',
    'customer.billing.open_portal_hint', 'customer.billing.unavailable',
    'customer.billing.password_required', 'customer.billing.no_prices',
];
$check(count($s9Keys) === 63, 'Etapa 9: el bloque i18n debe tener 63 claves nuevas.');
foreach (['es-AR', 'en', 'pt-BR'] as $s9Locale) {
    $s9Messages = \Symfony\Component\Yaml\Yaml::parseFile(
        $root . '/portal-clientes/translations/messages.' . $s9Locale . '.yaml'
    );
    foreach ($s9Keys as $s9Key) {
        $check(
            is_array($s9Messages) && array_key_exists($s9Key, $s9Messages),
            'Etapa 9: falta ' . $s9Key . ' en ' . $s9Locale
        );
    }
}
$s9EnvExample = (string) file_get_contents($root . '/.env.example');
$check(
    str_contains($s9EnvExample, 'PORTAL_CUSTOMER_BILLING_URL=')
        && str_contains($s9EnvExample, 'PORTAL_CUSTOMER_SUPPORT_URL=')
        && str_contains($s9EnvExample, 'PORTAL_CUSTOMER_SUPPORT_END_USER_PORTAL=false'),
    'Etapa 9: .env.example debe documentar las URLs externas y el módulo de soporte, sin valores reales.'
);
$check(
    str_contains($s9Layout, '/billing/open')
        && str_contains($s9Layout, 'Config::supportPortalUrl()')
        && str_contains($s9Layout, 'target="_blank" rel="noopener noreferrer"'),
    'El menú del cliente debe abrir facturación por la ruta de acceso directo y soporte externo en pestaña nueva.'
);
$check(
    str_contains($s9Router, "'billing/open'")
        && str_contains($s9BillingController, 'function open')
        && str_contains($s9BillingController, "'direct'")
        && str_contains($s9BillingController, "locale() . '/billing'"),
    'Facturación: el acceso directo debe redirigir solo con un enlace utilizable y caer en la página interna.'
);
$s9Readme = (string) file_get_contents($root . '/portal-clientes/README.md');
$check(
    str_contains($s9Readme, 'Etapa 9 — Interfaz del portal'),
    'Etapa 9: el README debe documentar la etapa.'
);
$check(
    is_file($root . '/docs/portal-clientes/acta-autorizacion-etapa-9.md'),
    'Etapa 9: debe existir el acta de autorización.'
);

// Adenda autorizada: DENTAR y OFTAR en el catálogo técnico (V7.002).
$s9AddendaFiles = [
    'up.sql' => $root . '/sql/10_portal_clientes/V7.002__dentar_oftar_services.up.sql',
    'down.sql' => $root . '/sql/10_portal_clientes/V7.002__dentar_oftar_services.down.sql',
    'verify.sql' => $root . '/sql/10_portal_clientes/V7.002__dentar_oftar_services.verify.sql',
    'verify_rollback.sql' => $root . '/sql/10_portal_clientes/V7.002__dentar_oftar_services.verify_rollback.sql',
];
$s9AddendaSql = [];
foreach ($s9AddendaFiles as $s9AddendaName => $s9AddendaPath) {
    $check(is_file($s9AddendaPath), 'Etapa 9 adenda: debe existir V7.002 ' . $s9AddendaName);
    $s9AddendaSql[$s9AddendaName] = is_file($s9AddendaPath) ? (string) file_get_contents($s9AddendaPath) : '';
}
foreach ($s9AddendaSql as $s9AddendaName => $s9AddendaContent) {
    $check(
        str_contains($s9AddendaContent, "current_database() NOT LIKE 'origen_codes_portal_clientes%'"),
        'Etapa 9 adenda: V7.002 ' . $s9AddendaName . ' debe rechazar bases que no sean de prueba.'
    );
}
$s9AddendaUp = $s9AddendaSql['up.sql'] ?? '';
$check(
    str_contains($s9AddendaUp, "'api.dentar'")
        && str_contains($s9AddendaUp, "'api.oftar'")
        && str_contains($s9AddendaUp, "'/v1/odontologia/diagnosticos'")
        && str_contains($s9AddendaUp, "'/v1/catalogs/{catalog_code}/items'"),
    'Etapa 9 adenda: V7.002 debe insertar DENTAR y OFTAR con rutas verificadas.'
);
$check(
    str_contains($s9AddendaUp, 'ON CONFLICT (code) DO NOTHING')
        && !preg_match('/\b(price|amount|invoice_number|payment)\b/i', $s9AddendaUp),
    'Etapa 9 adenda: V7.002 debe ser idempotente y no duplicar datos comerciales.'
);
$check(
    str_contains($s9AddendaSql['down.sql'] ?? '', 'DELETE FROM os_customer.service')
        && !str_contains($s9AddendaSql['down.sql'] ?? '', 'CASCADE'),
    'Etapa 9 adenda: el rollback debe borrar solo las dos filas, sin cascada.'
);
$check(
    str_contains($s9AddendaSql['verify.sql'] ?? '', 'servicios_dentar_oftar')
        && str_contains($s9AddendaSql['verify.sql'] ?? '', 'columnas_prohibidas'),
    'Etapa 9 adenda: la verificación debe comprobar las dos filas y la ausencia de precios.'
);
$check(
    str_contains($s9AddendaSql['verify_rollback.sql'] ?? '', 'servicios_dentar_oftar_restantes'),
    'Etapa 9 adenda: la verificación del rollback debe comprobar que no quedan filas.'
);
$s9SqlReadme = (string) file_get_contents($root . '/sql/10_portal_clientes/README.md');
$s9Acta = (string) file_get_contents($root . '/docs/portal-clientes/acta-autorizacion-etapa-9.md');
$check(
    str_contains($s9SqlReadme, 'V7.002__dentar_oftar_services.up.sql')
        && str_contains($s9SqlReadme, 'servicios_dentar_oftar = 2'),
    'Etapa 9 adenda: el README de SQL debe documentar V7.002 y su verificación.'
);
$check(
    str_contains($s9Acta, 'Adenda — DENTAR y OFTAR'),
    'Etapa 9 adenda: el acta debe registrar la autorización de DENTAR y OFTAR.'
);

// Adenda aditiva V7.003: catálogos publicados en «Catálogo verificado» y «Solicitar servicios».
$s9CatalogFiles = [
    'up.sql' => $root . '/sql/10_portal_clientes/V7.003__published_catalogs_services.up.sql',
    'down.sql' => $root . '/sql/10_portal_clientes/V7.003__published_catalogs_services.down.sql',
    'verify.sql' => $root . '/sql/10_portal_clientes/V7.003__published_catalogs_services.verify.sql',
    'verify_rollback.sql' => $root . '/sql/10_portal_clientes/V7.003__published_catalogs_services.verify_rollback.sql',
];
$s9CatalogSql = [];
foreach ($s9CatalogFiles as $s9CatalogName => $s9CatalogPath) {
    $check(is_file($s9CatalogPath), 'Catálogos publicados: debe existir V7.003 ' . $s9CatalogName);
    $s9CatalogSql[$s9CatalogName] = is_file($s9CatalogPath) ? (string) file_get_contents($s9CatalogPath) : '';
}
foreach ($s9CatalogSql as $s9CatalogName => $s9CatalogContent) {
    $check(
        str_contains($s9CatalogContent, "current_database() NOT LIKE 'origen_codes_portal_clientes%'"),
        'Catálogos publicados: V7.003 ' . $s9CatalogName . ' debe rechazar bases que no sean de prueba.'
    );
}
$s9CatalogUp = $s9CatalogSql['up.sql'] ?? '';
$check(
    str_contains($s9CatalogUp, "'api.kinesiologia'")
        && str_contains($s9CatalogUp, "'/v1/catalogs/kinesiologia/items'")
        && str_contains($s9CatalogUp, "'/v1/catalogs/dentar-pr/items'")
        && str_contains($s9CatalogUp, "'/v1/catalogs/oftar-pr/items'")
        && str_contains($s9CatalogUp, "'api.dentar_dx'")
        && str_contains($s9CatalogUp, "'api.oftar_dx'")
        && str_contains($s9CatalogUp, "'api.catalog_releases'")
        && str_contains($s9CatalogUp, "'api.catalog_item'")
        && str_contains($s9CatalogUp, 'ON CONFLICT (code) DO NOTHING'),
    'Catálogos publicados: V7.003 debe alinear odontología, oftalmología, kinesiología y nomencladores con rutas GET verificadas.'
);
$check(
    str_contains($s9CatalogSql['down.sql'] ?? '', 'DELETE FROM os_customer.service')
        && !str_contains($s9CatalogSql['down.sql'] ?? '', 'CASCADE')
        && str_contains($s9CatalogSql['down.sql'] ?? '', "'/v1/odontologia/diagnosticos'")
        && str_contains($s9CatalogSql['down.sql'] ?? '', "'/v1/catalogs/{catalog_code}/items'"),
    'Catálogos publicados: el rollback de V7.003 debe restaurar V7.002 sin cascada.'
);
$check(
    str_contains($s9CatalogSql['verify.sql'] ?? '', 'servicios_catalogos_v7303')
        && str_contains($s9CatalogSql['verify.sql'] ?? '', 'servicios_kinesiologia')
        && str_contains($s9CatalogSql['verify.sql'] ?? '', 'capacidades_inexistentes')
        && str_contains($s9CatalogSql['verify_rollback.sql'] ?? '', 'servicios_catalogos_v7303_restantes'),
    'Catálogos publicados: V7.003 debe verificar las filas nuevas y el rollback.'
);
$s9CatalogVerifier = (string) file_get_contents($root . '/portal-clientes/bin/verificar_endpoints_catalogos.php');
$check(
    str_contains($s9CatalogVerifier, 'api/index.php')
        && str_contains($s9CatalogVerifier, '--http')
        && str_contains($s9CatalogVerifier, '--error-code')
        && str_contains($s9CatalogVerifier, 'Retry-After')
        && str_contains($s9CatalogVerifier, 'https://api.origen.ar')
        && !str_contains($s9CatalogVerifier, 'CURLOPT_POST'),
    'Catálogos publicados: el verificador de endpoints debe ser GET-only y comprobar rutas reales.'
);
$s9ServicesView = (string) file_get_contents($root . '/portal-clientes/Views/services.php');
$check(
    str_contains($s9ServicesView, "e(\$t('customer.service.domain'))")
        && str_contains($s9ServicesView, "e((string) \$service['description'])")
        && str_contains($s9ServicesView, "e((string) \$service['code'])"),
    'Catálogos publicados: la vista del portal de clientes debe mostrar dominio, descripción y código.'
);
$check(
    str_contains($s9SqlReadme, 'V7.003__published_catalogs_services.up.sql')
        && str_contains((string) file_get_contents($root . '/docs/portal-clientes/acta-autorizacion-catalogos-publicados.md'), 'APROBADA por el responsable'),
    'Catálogos publicados: el README SQL y el acta pendiente deben documentar V7.003.'
);
require_once $root . '/src/Commercial/ServiceRequestService.php';
$check(
    \OrigenSalud\Commercial\ServiceRequestService::MAX_SERVICES_PER_REQUEST >= 27,
    'Catálogos publicados: el tope de servicios por solicitud debe cubrir el catálogo ampliado (27).'
);

// Etapa 10 — Solicitud de Servicios (sin «cart» ni «carrito»).
$s10Files = [
    'controller' => $root . '/portal/Controllers/ServiceRequestController.php',
    'service' => $root . '/portal/Services/ServiceRequestService.php',
    'catalog' => $root . '/portal/Services/InvoiceNinjaCatalogService.php',
    'repository' => $root . '/portal/Repositories/PublicServiceRequestRepository.php',
    'serviceDatabase' => $root . '/portal/Repositories/ServiceRequestDatabase.php',
    'view' => $root . '/portal/Views/service-request.php',
];
foreach ($s10Files as $s10Name => $s10Path) {
    $check(is_file($s10Path), 'Etapa 10: debe existir el archivo ' . $s10Name . ' de la Solicitud de Servicios.');
}
$s10SqlFiles = [];
foreach (['up', 'down', 'verify', 'verify_rollback'] as $s10Step) {
    $s10Path = $root . '/sql/10_portal_clientes/V10.001__public_service_requests.' . $s10Step . '.sql';
    $check(is_file($s10Path), 'Etapa 10: debe existir V10.001 ' . $s10Step . '.');
    $s10SqlFiles[$s10Step] = is_file($s10Path) ? (string) file_get_contents($s10Path) : '';
}
$s10ActaPath = $root . '/docs/portal-clientes/acta-autorizacion-etapa-10.md';
$check(is_file($s10ActaPath), 'Etapa 10: debe existir el acta de autorización.');

$s10Sources = [];
foreach ($s10Files as $s10Path) {
    $s10Sources[] = is_file($s10Path) ? (string) file_get_contents($s10Path) : '';
}
foreach ($s10SqlFiles as $s10Sql) {
    $s10Sources[] = $s10Sql;
}
foreach ($s10Sources as $s10Source) {
    $check(
        preg_match('/\b(cart|carrito)\b/i', $s10Source) !== 1,
        'Etapa 10: ni el código ni el SQL pueden usar «cart» ni «carrito».'
    );
}

$s10Router = (string) file_get_contents($root . '/portal/Router.php');
foreach (['solicitud', 'solicitud/agregar', 'solicitud/quitar', 'solicitud/restar', 'solicitud/enviar'] as $s10Route) {
    $check(str_contains($s10Router, "'" . $s10Route . "'"), 'Etapa 10: debe existir la ruta ' . $s10Route . '.');
}
$s10HeaderSource = (string) file_get_contents($root . '/portal/Views/partials/header.php');
$check(
    !str_contains($s10HeaderSource, '/solicitud'),
    'Etapa 10: header.php no debe exponer la Solicitud de Servicios.'
);
foreach (['footer.php', 'nav-links.php'] as $s10Partial) {
    $s10PartialSource = (string) file_get_contents($root . '/portal/Views/partials/' . $s10Partial);
    $check(
        str_contains($s10PartialSource, 'Config::serviceRequestLinkEnabled()')
            && str_contains($s10PartialSource, '/solicitud'),
        'Etapa 10: ' . $s10Partial . ' solo debe exponer la Solicitud de Servicios tras opt-in del servidor.'
    );
}
$s10HomeSource = (string) file_get_contents($root . '/portal/Views/home.php');
$check(
    str_contains($s10HomeSource, 'Config::serviceRequestLinkEnabled()')
        && str_contains($s10HomeSource, '/solicitud'),
    'Etapa 10: la home solo debe exponer la Solicitud de Servicios tras opt-in del servidor.'
);

$s10Config = (string) file_get_contents($root . '/portal/Config.php');
$s10Env = (string) file_get_contents($root . '/.env.example');
$check(
    str_contains($s10Config, "'request' => (int) env('RATE_REQUEST', '5')")
        && !str_contains($s10Config, "'cart' =>"),
    'Etapa 10: el límite debe llamarse request y no cart.'
);
$check(
    str_contains($s10Env, 'RATE_REQUEST=5') && preg_match('/^RATE_CART=/m', $s10Env) !== 1,
    'Etapa 10: .env.example debe documentar RATE_REQUEST sin RATE_CART activo.'
);
$check(
    str_contains($s10Env, 'INVOICE_NINJA_ALLOW_TEST_CALLS=false')
        && str_contains($s10Env, 'INVOICE_NINJA_API_PREFIX=/api/v1'),
    'Etapa 10: .env.example debe documentar el token de prueba y el prefijo de API.'
);

$s10Catalog = (string) file_get_contents($s10Files['catalog']);
$check(
    str_contains($s10Catalog, "HttpClient::request(")
        && str_contains($s10Catalog, "'GET'")
        && preg_match('/\b(POST|PUT|PATCH|DELETE)\b/', $s10Catalog) !== 1,
    'Etapa 10: Invoice Ninja debe consultarse solo con GET.'
);
$check(
    str_contains($s10Catalog, "'X-Api-Token: '")
        && str_contains($s10Catalog, "'/products'")
        && str_contains($s10Catalog, "'/clients'"),
    'Etapa 10: el token viaja en cabecera y solo se consultan productos y clientes.'
);
$s10Repository = (string) file_get_contents($s10Files['repository']);
$check(
    str_contains($s10Repository, 'INSERT INTO os_customer.public_service_request')
        && str_contains($s10Repository, 'INSERT INTO os_customer.public_service_request_item')
        && preg_match('/\b(UPDATE|DELETE\s+FROM)\b/i', $s10Repository) !== 1,
    'Etapa 10: el repositorio solo inserta y consulta solicitudes.'
);
$s10ServiceDatabase = (string) file_get_contents($s10Files['serviceDatabase']);
$check(
    str_contains($s10ServiceDatabase, 'Config::serviceRequestDatabase()')
        && str_contains($s10ServiceDatabase, 'new PDO'),
    'Etapa 10: debe existir una conexión dedicada para la Solicitud de Servicios.'
);
$check(
    str_contains($s10Repository, 'ServiceRequestDatabase::available()')
        && str_contains($s10Repository, 'ServiceRequestDatabase::connection()')
        && !str_contains($s10Repository, 'PortalDatabase::connection()'),
    'Etapa 10: el repositorio debe usar el DSN dedicado, no el DSN público.'
);
$check(
    str_contains($s10Config, "env('SERVICE_REQUEST_DB_DSN', '')")
        && str_contains($s10Env, 'SERVICE_REQUEST_DB_DSN=')
        && !str_contains($s10Env, 'SERVICE_REQUEST_DB_DSN=pgsql:'),
    'Etapa 10: el DSN dedicado se documenta vacío y se configura solo en el servidor.'
);
$s10Service = (string) file_get_contents($s10Files['service']);
$check(
    str_contains($s10Service, "RateLimiter::hit('request'")
        && str_contains($s10Service, "hash('sha256'")
        && str_contains($s10Service, 'Csrf::rotate()'),
    'Etapa 10: el envío usa rate limiting, deduplicación y rotación de CSRF.'
);
$check(
    preg_match('/findRecent\([^;]+;\s*}\s*catch \(RepositoryException\)/s', $s10Service) === 1,
    'Etapa 10: un fallo de BD al buscar duplicados debe responder localizado, sin 500.'
);
$check(
    str_contains($s10Service, '$id = (string) $id;')
        && str_contains($s10Service, '$current + $quantity'),
    'Etapa 10: la selección conserva IDs numéricos y «Agregar» acumula cantidades.'
);
$check(
    str_contains($s10Service, 'removeOneFromSelection')
        && str_contains((string) file_get_contents($s10Files['view']), 'service_request.remove_one'),
    'Etapa 10: debe poder quitarse una unidad sin borrar el servicio completo.'
);
$s10Controller = (string) file_get_contents($s10Files['controller']);
$check(
    str_contains($s10Controller, 'FILTER_VALIDATE_INT'),
    'Etapa 10: la cantidad enviada por el navegador se valida como entero.'
);
$s10View = (string) file_get_contents($s10Files['view']);
$check(
    str_contains($s10View, "e(\$t('service_request.title'))")
        && str_contains($s10View, 'Csrf::FIELD')
        && !str_contains($s10View, '/cart'),
    'Etapa 10: la vista usa i18n, CSRF y ninguna ruta retirada.'
);
$s10PublicCss = (string) file_get_contents($root . '/web/assets/css/public.css');
$check(
    str_contains($s10View, 'bg-gradient-to-b')
        && str_contains($s10View, 'blur-3xl')
        && str_contains($s10View, 'hover:-translate-y-0.5')
        && str_contains($s10View, 'aria-labelledby=')
        && str_contains($s10PublicCss, 'group-hover'),
    'Etapa 13: la Solicitud de Servicios debe usar el mismo lenguaje visual Tailwind que la home, con CSS recompilado.'
);

$s10Locales = ['es-AR', 'en', 'pt-BR'];
$s10KeySets = [];
foreach ($s10Locales as $s10Locale) {
    $s10Messages = Yaml::parseFile($root . '/portal/translations/messages.' . $s10Locale . '.yaml');
    $s10Section = is_array($s10Messages['service_request'] ?? null) ? $s10Messages['service_request'] : [];
    $s10KeySets[$s10Locale] = array_keys($s10Section);
    $check(count($s10KeySets[$s10Locale]) >= 50, 'Etapa 10: ' . $s10Locale . ' debe incluir las claves de la Solicitud de Servicios.');
}
foreach (['en', 'pt-BR'] as $s10Locale) {
    $check(
        $s10KeySets[$s10Locale] === $s10KeySets['es-AR'],
        'Etapa 10: paridad de claves service_request entre es-AR y ' . $s10Locale . '.'
    );
}

foreach ($s10SqlFiles as $s10Step => $s10Sql) {
    $check(
        str_contains($s10Sql, "current_database() NOT LIKE 'origen_codes_portal_clientes%'"),
        'Etapa 10: V10.001 ' . $s10Step . ' debe rechazar bases que no sean de prueba.'
    );
}
$s10Up = $s10SqlFiles['up'] ?? '';
$check(
    str_contains($s10Up, 'CREATE TABLE os_customer.public_service_request')
        && str_contains($s10Up, 'CREATE TABLE os_customer.public_service_request_item'),
    'Etapa 10: V10.001 debe crear solo las dos tablas de la solicitud.'
);
$check(
    str_contains($s10Up, 'GRANT SELECT, INSERT ON TABLE os_customer.public_service_request TO origen_med')
        && !str_contains($s10Up, 'ALTER DEFAULT PRIVILEGES'),
    'Etapa 10: los privilegios son por objeto y no predeterminados.'
);
$check(
    !preg_match('/\b(price|amount|total|invoice_number|payment|currency)\b/i', $s10Up),
    'Etapa 10: V10.001 no puede duplicar importes ni datos comerciales.'
);
$check(
    str_contains($s10SqlFiles['down'] ?? '', 'DROP TABLE IF EXISTS')
        && !str_contains($s10SqlFiles['down'] ?? '', 'CASCADE'),
    'Etapa 10: el rollback elimina las tablas sin cascada.'
);
$check(
    str_contains($s10SqlFiles['verify'] ?? '', 'columnas_prohibidas')
        && str_contains($s10SqlFiles['verify'] ?? '', 'sin_insert_en_habilitaciones'),
    'Etapa 10: la verificación comprueba ausencia de precios y de privilegios extra.'
);
$check(
    str_contains($s10SqlFiles['verify_rollback'] ?? '', 'tablas_v10_restantes'),
    'Etapa 10: la verificación del rollback comprueba que no quedan tablas.'
);

$s10RoleSqlFiles = [];
foreach (['up', 'down', 'verify', 'verify_rollback'] as $s10Step) {
    $s10Path = $root . '/sql/10_portal_clientes/V10.002__origen_med_no_superuser.' . $s10Step . '.sql';
    $check(is_file($s10Path), 'Etapa 10: debe existir V10.002 ' . $s10Step . '.');
    $s10RoleSqlFiles[$s10Step] = is_file($s10Path) ? (string) file_get_contents($s10Path) : '';
}
foreach ($s10RoleSqlFiles as $s10Step => $s10Sql) {
    $check(
        str_contains($s10Sql, "current_database() NOT LIKE 'origen_codes_portal_clientes%'"),
        'Etapa 10: V10.002 ' . $s10Step . ' debe rechazar bases que no sean de prueba.'
    );
}
$check(
    str_contains($s10RoleSqlFiles['up'] ?? '', 'ALTER ROLE origen_med NOSUPERUSER')
        && str_contains($s10RoleSqlFiles['up'] ?? '', 'CLUSTER-WIDE'),
    'Etapa 10: V10.002 debe quitar SUPERUSER y advertir el alcance cluster-wide.'
);
$check(
    str_contains($s10RoleSqlFiles['down'] ?? '', 'ALTER ROLE origen_med SUPERUSER'),
    'Etapa 10: el rollback de V10.002 debe restaurar SUPERUSER.'
);
$check(
    str_contains($s10RoleSqlFiles['verify'] ?? '', 'sin_superuser')
        && str_contains($s10RoleSqlFiles['verify'] ?? '', 'sin_insert_en_habilitaciones'),
    'Etapa 10: la verificación de V10.002 debe comprobar el rol y los ACL efectivos.'
);
$check(
    str_contains($s10RoleSqlFiles['verify_rollback'] ?? '', 'superuser_restorado'),
    'Etapa 10: la verificación de rollback de V10.002 debe comprobar SUPERUSER.'
);

$s10Acta = is_file($s10ActaPath) ? (string) file_get_contents($s10ActaPath) : '';
$s10Plan = (string) file_get_contents($root . '/docs/portal-clientes/plan-implementacion-portal-clientes.md');
$s10SqlReadme = (string) file_get_contents($root . '/sql/10_portal_clientes/README.md');
$check(
    str_contains($s10Acta, 'Solicitud de Servicios')
        && str_contains($s10Acta, 'token de prueba')
        && str_contains($s10Acta, 'Sin** enlaces en nav')
        && str_contains($s10Acta, 'ALTER ROLE origen_med NOSUPERUSER'),
    'Etapa 10: el acta debe registrar nombre, token de prueba, sin navegación y el cambio de rol.'
);
$check(
    str_contains($s10Plan, 'Solicitud de Servicios sin exigir cuenta.'),
    'Etapa 10: el plan debe usar el nombre aprobado.'
);
$check(
    str_contains($s10SqlReadme, 'V10.001__public_service_requests.up.sql')
        && str_contains($s10SqlReadme, 'tablas_v10 = 2')
        && str_contains($s10SqlReadme, 'V10.002__origen_med_no_superuser.up.sql')
        && str_contains($s10SqlReadme, 'sin_superuser = t'),
    'Etapa 10: el README de SQL debe documentar V10.001, V10.002 y sus verificaciones.'
);

// Etapa 11 — Pruebas (autorizadas, sin despliegue).
$s11ActaPath = $root . '/docs/portal-clientes/acta-autorizacion-etapa-11.md';
$s11VerifierPath = $root . '/tools/php/verificar_etapa11_portal_clientes.php';
$s11SqlPath = $root . '/sql/10_portal_clientes/ETAPA11__verificacion_solicitudes.sql';
$check(is_file($s11ActaPath), 'Etapa 11: debe existir el acta de autorización.');
$check(is_file($s11VerifierPath), 'Etapa 11: debe existir el verificador de la etapa.');
$check(is_file($s11SqlPath), 'Etapa 11: debe existir la verificación SQL SELECT-only.');

$s11Acta = is_file($s11ActaPath) ? (string) file_get_contents($s11ActaPath) : '';
$s11Plan = (string) file_get_contents($root . '/docs/portal-clientes/plan-pruebas-portal-clientes.md');
$s11Implementation = (string) file_get_contents($root . '/docs/portal-clientes/plan-implementacion-portal-clientes.md');
$s11Verifier = is_file($s11VerifierPath) ? (string) file_get_contents($s11VerifierPath) : '';
$s11Sql = is_file($s11SqlPath) ? (string) file_get_contents($s11SqlPath) : '';
$check(
    str_contains($s11Acta, 'Etapa 11') && str_contains($s11Acta, 'No incluye despliegue')
        && str_contains($s11Acta, 'T-09') && str_contains($s11Acta, 'No aplica'),
    'Etapa 11: el acta debe excluir despliegue y declarar T-09 no aplicable.'
);
$check(
    str_contains($s11Plan, 'autorizado para ejecución en entorno de prueba')
        && str_contains($s11Plan, 'Solicitud de Servicios')
        && !preg_match('/\bcarrito\b/i', $s11Plan),
    'Etapa 11: el plan debe estar autorizado y usar el nombre aprobado.'
);
$check(
    str_contains($s11Implementation, 'acta-autorizacion-etapa-11.md')
        && str_contains($s11Implementation, 'T-10 pertenece a la Etapa 12'),
    'Etapa 11: el plan de implementación debe reflejar la autorización y el límite de T-10.'
);
$check(
    str_contains($s11Verifier, 'HttpClient::request')
        && str_contains($s11Verifier, 'Solicitud de Servicios')
        && str_contains($s11Verifier, '--post'),
    'Etapa 11: el verificador debe incluir HTTP de solo lectura y CSRF opt-in.'
);
$check(
    str_contains($s11Sql, 'BEGIN READ ONLY')
        && str_contains($s11Sql, "current_database() NOT LIKE 'origen_codes_portal_clientes%'")
        && !preg_match('/\b(contact_email|tax_id_normalized)\b/', $s11Sql),
    'Etapa 11: el SQL debe ser SELECT-only, acotado y sin datos personales.'
);

// Etapa 12 — Despliegue (autorizado, ejecutado por el responsable).
$s12Paths = [
    'acta' => $root . '/docs/portal-clientes/acta-autorizacion-etapa-12.md',
    'plan' => $root . '/docs/portal-clientes/plan-despliegue-etapa-12.md',
    'manifiesto' => $root . '/docs/portal-clientes/manifiesto-despliegue-etapa-12.md',
    'informe' => $root . '/docs/portal-clientes/informe-ejecucion-etapa-12.md',
    'verificador' => $root . '/tools/php/verificar_etapa12_despliegue.php',
];
foreach ($s12Paths as $s12Name => $s12Path) {
    $check(is_file($s12Path), 'Etapa 12: debe existir ' . $s12Name . '.');
}
$s12Acta = is_file($s12Paths['acta']) ? (string) file_get_contents($s12Paths['acta']) : '';
$s12Plan = is_file($s12Paths['plan']) ? (string) file_get_contents($s12Paths['plan']) : '';
$s12Manifiesto = is_file($s12Paths['manifiesto']) ? (string) file_get_contents($s12Paths['manifiesto']) : '';
$s12Informe = is_file($s12Paths['informe']) ? (string) file_get_contents($s12Paths['informe']) : '';
$s12Verifier = is_file($s12Paths['verificador']) ? (string) file_get_contents($s12Paths['verificador']) : '';
$s12Documents = $s12Acta . $s12Plan . $s12Manifiesto . $s12Informe;
$check(
    str_contains($s12Acta, 'Estado:** AUTORIZADA')
        && str_contains($s12Acta, 'no hace commit, push ni deploy')
        && str_contains($s12Acta, 'no recibe cambios de esquema ni datos'),
    'Etapa 12: el acta debe autorizar el despliegue sin commit/deploy del asistente ni cambios en producción.'
);
$check(
    str_contains($s12Plan, 'Backup previo')
        && str_contains($s12Plan, 'Rollback')
        && str_contains($s12Plan, 'No se ejecuta ninguna migración `V*` contra `origen_codes`'),
    'Etapa 12: el plan debe cubrir backup, rollback y prohibición de migraciones en producción.'
);
$check(
    str_contains($s12Manifiesto, '21940dd')
        && str_contains($s12Manifiesto, 'No ejecutar ninguno contra `origen_codes`'),
    'Etapa 12: el manifiesto debe fijar el commit y excluir SQL de producción.'
);
$check(
    (str_contains($s12Informe, '> **Estado:** **cerrada**')
        || str_contains($s12Informe, '> **Estado:** en ejecución'))
        && str_contains($s12Informe, '## 6. Rollback'),
    'Etapa 12: el informe debe registrar estado y sección de rollback.'
);
$check(
    !preg_match('/\bcarrito\b/i', $s12Documents) && !str_contains($s12Documents, '/cart'),
    'Etapa 12: la documentación no debe usar «cart» ni «carrito».'
);
$check(
    str_contains($s12Verifier, 'HttpClient::request')
        && str_contains($s12Verifier, '--post')
        && str_contains($s12Verifier, 'OK: '),
    'Etapa 12: el verificador debe incluir HTTP de solo lectura y CSRF opt-in.'
);
$check(
    str_contains($s12Verifier, "'/docs?lang=es-AR'")
        && str_contains($s12Verifier, "'/es-AR/docs'"),
    'Etapa 12: el verificador debe usar la URL canónica de Docs y comprobar el alias localizado.'
);
$check(
    str_contains($s12Verifier, '.env.bak.*'),
    'Etapa 12: el verificador debe rechazar copias de .env dentro del web root.'
);

// Etapa 13 — Producción real (autorizada, ejecutada por el responsable).
$s13Paths = [
    'acta' => $root . '/docs/portal-clientes/acta-autorizacion-etapa-13.md',
    'plan' => $root . '/docs/portal-clientes/plan-etapa-13-produccion.md',
    'manifiesto' => $root . '/docs/portal-clientes/manifiesto-etapa-13-produccion.md',
    'informe' => $root . '/docs/portal-clientes/informe-ejecucion-etapa-13.md',
    'preflight' => $root . '/sql/10_portal_clientes/ETAPA13__preflight.sql',
    'verificacion' => $root . '/sql/10_portal_clientes/ETAPA13__verificacion_produccion.sql',
    'verificador' => $root . '/tools/php/verificar_etapa13_produccion.php',
];
foreach ($s13Paths as $s13Name => $s13Path) {
    $check(is_file($s13Path), 'Etapa 13: debe existir ' . $s13Name . '.');
}
$s13Acta = is_file($s13Paths['acta']) ? (string) file_get_contents($s13Paths['acta']) : '';
$s13Plan = is_file($s13Paths['plan']) ? (string) file_get_contents($s13Paths['plan']) : '';
$s13Manifiesto = is_file($s13Paths['manifiesto']) ? (string) file_get_contents($s13Paths['manifiesto']) : '';
$s13Preflight = is_file($s13Paths['preflight']) ? (string) file_get_contents($s13Paths['preflight']) : '';
$s13Verifier = is_file($s13Paths['verificador']) ? (string) file_get_contents($s13Paths['verificador']) : '';
$check(
    str_contains($s13Acta, '> **Estado:** AUTORIZADA')
        && str_contains($s13Acta, 'Token real de Invoice Ninja prohibido')
        && str_contains($s13Acta, '**No recibe cambios de esquema ni datos.**'),
    'Etapa 13: el acta debe autorizar token real y enlaces, y prohibir cambios en origen_codes.'
);
$check(
    str_contains($s13Plan, 'origen_codes_portal_clientes')
        && str_contains($s13Plan, 'No ejecutar `V10.002`')
        && str_contains($s13Plan, '## 9. Rollback'),
    'Etapa 13: el plan debe cubrir base nueva, V10.002 y rollback.'
);
$check(
    str_contains($s13Manifiesto, 'INVOICE_NINJA_ALLOW_LIVE_CALLS=true')
        && str_contains($s13Manifiesto, 'PORTAL_SERVICE_REQUEST_LINK_ENABLED=false'),
    'Etapa 13: el manifiesto debe documentar ambos flags.'
);
$check(
    str_contains($s13Preflight, "current_database() <> 'origen_codes_portal_clientes'")
        && str_contains((string) file_get_contents($s13Paths['verificacion']), "current_database() <> 'origen_codes_portal_clientes'"),
    'Etapa 13: el SQL debe exigir la base operativa exacta.'
);
$check(
    str_contains($s10Config, "env('INVOICE_NINJA_ALLOW_LIVE_CALLS', false)")
        && str_contains($s10Config, 'invoiceNinjaLiveEnabled')
        && str_contains($s10Config, "env('PORTAL_SERVICE_REQUEST_LINK_ENABLED', false)"),
    'Etapa 13: la configuración debe soportar modo producción y enlaces por flag.'
);
$check(
    preg_match('/(PORTAL_CUSTOMER_DB_PASS|PORTAL_CUSTOMER_CREDENTIAL_DB_PASS|INVOICE_NINJA_API_TOKEN)=[^\s\#]+/', $s10Env) !== 1,
    'Etapa 13: .env.example no debe contener secretos.'
);
$check(
    str_contains($s12Verifier, '.env.bak.*')
        && str_contains($s13Verifier, '--links-enabled'),
    'Etapa 13: los verificadores deben cubrir secretos y activación de enlaces.'
);

// Auditoría de lanzamiento: regresiones de seguridad y flujo comercial.
$auditRead = static function (string $relative) use ($root): string {
    $path = $root . '/' . $relative;

    return is_file($path) ? (string) file_get_contents($path) : '';
};

$authServiceSource = $auditRead('portal-clientes/Services/AuthService.php');
$authControllerSource = $auditRead('portal-clientes/Controllers/AuthController.php');
$memberControllerSource = $auditRead('portal-clientes/Controllers/MemberController.php');
$customerNotificationSource = $auditRead('portal-clientes/Services/CustomerNotification.php');
$customerConfigSource = $auditRead('portal-clientes/Config.php');
$customerSessionSource = $auditRead('portal-clientes/Services/CustomerSession.php');
$portalEntrySource = $auditRead('web/portal-clientes/index.php');
$apiKeyHashSource = $auditRead('api/http/ApiKeyHash.php');
$apiKeyAuthSource = $auditRead('api/http/ApiKeyAuthenticator.php');
$apiCredentialSource = $auditRead('portal-clientes/Services/ApiCredentialService.php');
$apiRateSource = $auditRead('api/http/ApiRateLimiter.php');
$apiIndexSource = $auditRead('api/index.php');
$apiExceptionSource = $auditRead('api/http/ApiException.php');
$corsSource = $auditRead('api/http/Cors.php');
$adminAuthSource = $auditRead('portal/Controllers/AdminAuthController.php');
$roleRepositorySource = $auditRead('portal-clientes/Repositories/RoleRepository.php');
$ninjaConfigSource = $auditRead('portal/Config.php');
$ninjaCatalogSource = $auditRead('portal/Services/InvoiceNinjaCatalogService.php');
$serviceRequestSource = $auditRead('portal/Services/ServiceRequestService.php');
$serviceRequestControllerSource = $auditRead('portal/Controllers/ServiceRequestController.php');
$serviceRequestViewSource = $auditRead('portal/Views/service-request.php');
$envExample = $auditRead('.env.example');

// SEG-01: el token de recuperación nunca se devuelve al navegador.
$check(
    str_contains($authServiceSource, 'CustomerNotification::passwordReset')
        && !str_contains($authServiceSource, 'TestNotification::prepare'),
    'SEG-01: el reset debe usar SMTP real y no el notificador de prueba.'
);
$check(
    !str_contains($authControllerSource, "\$result['link']")
        && str_contains($authControllerSource, "'params' => []"),
    'SEG-01: el flash del reset no debe contener el enlace.'
);
$check(
    str_contains($memberControllerSource, 'CustomerNotification::invitation')
        && !str_contains($memberControllerSource, 'TestNotification::prepare'),
    'SEG-01: las invitaciones deben enviarse por correo sin mostrar el enlace.'
);
$check(
    str_contains($customerNotificationSource, 'SmtpMailer::send')
        && str_contains($customerNotificationSource, 'error_log'),
    'SEG-01: CustomerNotification debe usar SMTP y registrar solo el fallo.'
);
foreach (['es-AR', 'en', 'pt-BR'] as $auditLocale) {
    $catalogSource = $auditRead('portal-clientes/translations/messages.' . $auditLocale . '.yaml');
    $check(
        str_contains($catalogSource, 'customer.forgot.sent:')
            && !preg_match('/customer\.forgot\.sent:.*%link%/', $catalogSource),
        'SEG-01: el texto de "correo enviado" no debe incluir %link% (' . $auditLocale . ').'
    );
    $check(
        !preg_match('/(link de teste|link de recuperação de teste|test recovery|Nenhum e-mail real)/i', $catalogSource),
        'SEG-01: no deben quedar textos de notificaciones de prueba (' . $auditLocale . ').'
    );
}

// SEG-04 / SEG-05: regeneración de sesión y guardia HTTPS con proxy de confianza.
$check(
    str_contains($authServiceSource, 'session_regenerate_id(true)'),
    'SEG-04: el login debe regenerar el identificador de sesión.'
);
$check(
    str_contains($customerConfigSource, 'function isSecureRequest')
        && str_contains($customerConfigSource, 'PORTAL_CUSTOMER_TRUSTED_PROXY_IPS'),
    'SEG-05: la detección de TLS debe exigir proxy de confianza.'
);
$check(
    str_contains($customerSessionSource, 'Config::isSecureRequest()')
        && str_contains($portalEntrySource, "Config::auth()['require_https']"),
    'SEG-05: la cookie y la guardia deben respetar require_https.'
);
$check(
    str_contains($envExample, 'PORTAL_CUSTOMER_REQUIRE_HTTPS')
        && str_contains($envExample, 'PORTAL_CUSTOMER_TRUSTED_PROXY_IPS'),
    'SEG-05: .env.example debe documentar HTTPS y proxies.'
);

// SEG-02: API keys con pepper, doble lectura y migración preparada.
$check(
    $apiKeyHashSource !== ''
        && str_contains($apiKeyHashSource, "hash('sha256'")
        && str_contains($apiKeyHashSource, 'information_schema.columns'),
    'SEG-02: debe existir el hash con pepper y detección de columnas.'
);
$check(
    str_contains($apiKeyAuthSource, 'key_hash = :hash')
        && str_contains($apiKeyAuthSource, 'api_key = :api_key'),
    'SEG-02: la autenticación debe hacer doble lectura (hash y legacy).'
);
$check(
    str_contains($apiCredentialSource, 'ApiKeyHash::of')
        && str_contains($apiCredentialSource, 'api_key = NULL'),
    'SEG-02: la creación/rotación debe persistir solo hash cuando sea posible.'
);
$check(
    is_file($root . '/sql/10_portal_clientes/V11.001__api_key_hash.up.sql')
        && is_file($root . '/sql/10_portal_clientes/V11.001__api_key_hash.down.sql')
        && str_contains($auditRead('sql/10_portal_clientes/V11.001__api_key_hash.up.sql'), 'key_hash VARCHAR(64)'),
    'SEG-02: la migración V11.001 debe estar preparada sin ejecutarse.'
);
$check(
    str_contains($envExample, 'API_KEY_PEPPER='),
    'SEG-02: .env.example debe documentar API_KEY_PEPPER sin valor real.'
);

// SEG-03: limitador real con 429 y Retry-After.
$check(
    $apiRateSource !== ''
        && str_contains($apiRateSource, 'flock(')
        && str_contains($apiIndexSource, 'ApiRateLimiter::hit'),
    'SEG-03: el limitador debe estar cableado en /v1 y usar bloqueo de archivo.'
);
$check(
    str_contains($apiExceptionSource, 'function tooManyRequests')
        && str_contains($apiIndexSource, "header('Retry-After:"),
    'SEG-03: deben existir el 429 y la cabecera Retry-After.'
);
$tooMany = ApiException::tooManyRequests(3);
$check($tooMany->status === 429, 'SEG-03: tooManyRequests() debe devolver 429.');
$check($tooMany->errorCode === 'rate_limit_exceeded', 'SEG-03: error_code debe ser rate_limit_exceeded.');
$check(($tooMany->details['retry_after'] ?? null) === 3, 'SEG-03: details debe incluir retry_after.');
$check(
    !preg_match('!in_array\(\'\*\', \$configured, true\)!', $corsSource)
        && str_contains($corsSource, "\$value !== '*'"),
    'SEG-05: CORS no debe admitir el comodín *.'
);

// SEG-06 / SEG-12: logout con CSRF y roles asignables restringidos.
$check(
    preg_match('/public static function logout\(\): void\s*\{[^}]*Csrf::valid/s', $adminAuthSource) === 1,
    'SEG-06: /admin/logout debe validar CSRF.'
);
$check(
    str_contains($roleRepositorySource, 'private const CUSTOMER_ASSIGNABLE')
        && !str_contains($roleRepositorySource, "'origen_superadmin'"),
    'SEG-12: el superadministrador no debe ser asignable.'
);

// COM-01 a COM-04 y SQL-08: datos reales, revisión humana y fallo visible.
$check(
    str_contains($ninjaConfigSource, 'INVOICE_NINJA_CLIENT_MATCHING'),
    'SQL-08: el matching automático debe ser opt-in.'
);
$check(
    str_contains($envExample, 'INVOICE_NINJA_CLIENT_MATCHING=false'),
    'SQL-08: .env.example debe documentar el matching desactivado por defecto.'
);
$check(
    str_contains($ninjaCatalogSource, "'status' => 'not_checked'")
        && str_contains($serviceRequestSource, "\$ninjaStatus !== 'exact'"),
    'SQL-08: sin matching validado, toda solicitud debe ir a revisión.'
);
$check(
    preg_match('/Session::set\(self::SELECTION_KEY, \$selection\);\s*\n\s*Session::set\(self::SELECTION_KEY, \$selection\);/', $serviceRequestSource) !== 1,
    'COM-04: no debe repetirse la escritura de selección.'
);
$check(
    str_contains($serviceRequestSource, 'self::priceDetail')
        || str_contains($ninjaCatalogSource, 'private static function priceDetail'),
    'COM-01: solo se pueden mostrar atributos reales de Invoice Ninja.'
);
$check(
    str_contains($ninjaCatalogSource, 'function catalogTruncated')
        && str_contains($serviceRequestControllerSource, "'catalogTruncated' =>")
        && str_contains($serviceRequestViewSource, 'service_request.catalog_limited'),
    'COM-03: el límite del catálogo debe avisarse en la vista.'
);
$check(
    str_contains($serviceRequestSource, "return 'sent';")
        && str_contains($serviceRequestSource, ": 'failed';")
        && str_contains($serviceRequestSource, "trans('service_request.email_confirmation_text'"),
    'COM-02: el resultado SMTP debe propagarse y confirmarse al solicitante.'
);
$check(
    str_contains($serviceRequestViewSource, "service_request.notification_' . \$notification"),
    'COM-02: la vista debe reflejar el estado real de la notificación.'
);
$check(
    str_contains($serviceRequestViewSource, "require __DIR__ . '/partials/format.php'")
        && !str_contains($serviceRequestViewSource, "number_format("),
    'I18-05: la Solicitud de Servicios debe usar el formateador numérico por idioma.'
);

// Browse Code y categoría del concepto (cambios aditivos posteriores a la auditoría).
$clinicalSql = $auditRead('sql/08_arquitectura/categorias_clinicas.sql');
$clinicalCodes = ['CLIN-DIAG', 'CLIN-PROC', 'CLIN-PREST', 'CLIN-MED', 'CLIN-EST', 'CLIN-OBS',
    'CLIN-SINT', 'CLIN-DISP', 'CLIN-ANAT', 'CLIN-MICRO', 'CLIN-ALERG', 'CLIN-HALLAZGO'];
$clinicalCodesPresent = true;
foreach ($clinicalCodes as $clinicalCode) {
    $clinicalCodesPresent = $clinicalCodesPresent && str_contains($clinicalSql, "'" . $clinicalCode . "'");
}
$check(
    $clinicalCodesPresent
        && str_contains($clinicalSql, 'CREATE TABLE IF NOT EXISTS public.os_clinical_category')
        && str_contains($clinicalSql, 'CREATE TABLE IF NOT EXISTS public.os_catalog_item_clinical_category')
        && str_contains($clinicalSql, 'GRANT SELECT ON TABLE')
        && !preg_match('/\b(DROP|TRUNCATE|DELETE\s+FROM)\b/i', $clinicalSql),
    'Las doce categorías clínicas deben incorporarse de forma aditiva y con lectura pública.'
);
$check(
    str_contains($auditRead('sql/08_arquitectura/catalogos_gestion_gobernada.sql'), "v_change #>> '{clinical_category,code}'")
        && str_contains($auditRead('sql/08_arquitectura/catalogos_gestion_gobernada.sql'), 'public.os_catalog_item_clinical_category'),
    'La publicación gobernada debe grabar la categoría del concepto solo en la tabla transversal.'
);
$check(
    str_contains($auditRead('portal/Admin/CatalogGovernanceService.php'), "'clinical_category_code'")
        && str_contains($auditRead('portal/Admin/CatalogGovernanceService.php'), "\$change['clinical_category']")
        && str_contains($auditRead('portal/Controllers/AdminCatalogController.php'), "'clinical_category_code'"),
    'La administración solo debe proponer la categoría del concepto desde una lista permitida.'
);
$check(
    str_contains($auditRead('portal/Repositories/CatalogGovernanceRepository.php'), 'function clinicalCategories(')
        && str_contains($auditRead('portal/Repositories/CatalogGovernanceRepository.php'), 'os_catalog_item_clinical_category')
        && str_contains($auditRead('portal/Views/admin/catalogs/index.php'), 'admin.catalogs.col_clinical_category')
        && str_contains($auditRead('portal/Views/admin/catalogs/item.php'), 'admin.catalogs.col_clinical_category'),
    'El listado y la ficha admin deben distinguir categoría del concepto y catálogo.'
);
$check(
    str_contains($auditRead('portal/Repositories/CatalogRepository.php'), 'SELECT cc.code, cc.name, cc.sort_order')
        && str_contains($auditRead('portal/Repositories/CatalogRepository.php'), 'os_catalog_category_clinical_map')
        && str_contains($auditRead('portal/Repositories/CatalogRepository.php'), 'str_starts_with($categoryCode, \'CLIN-\')'),
    'El facet de categoría debe usar la taxonomía global con compatibilidad del facet histórico.'
);
$check(
    str_contains($auditRead('sql/portal/03_origen_med_permisos_restricted_selects.sql'), "'loinc_localized_text'")
        && str_contains($auditRead('sql/portal/03_origen_med_permisos_restricted_selects.sql'), 'has_table_privilege'),
    'El rol de solo lectura debe tener SELECT sobre loinc_localized_text para que «Todos» no falle.'
);
$relationGrantSql = $auditRead('sql/portal/03_origen_med_permisos_restricted_selects.sql');
$relationDetailRepo = $auditRead('portal/Repositories/CatalogGovernanceRepository.php');
$check(
    str_contains($relationGrantSql, "'os_catalog_relation'")
        && str_contains($relationDetailRepo, 'Relaciones internas del detalle')
        && preg_match(
            '/public static function relations\(int \$itemId\): array\s*\{.*?catch \(RepositoryException\) \{\s*return \[\];\s*\}/s',
            $relationDetailRepo
        ) === 1,
    'El detalle de catálogos no debe caer por falta de SELECT en os_catalog_relation; la sección es opcional y el GRANT debe estar documentado.'
);
$relationAdminRepoSource = $auditRead('portal/Repositories/RelationAdminRepository.php');
$relationAdminViewSource = $auditRead('portal/Views/admin/relations/index.php');
$check(
    str_contains($relationAdminRepoSource, 'sc.name AS source_catalog_name')
        && str_contains($relationAdminRepoSource, 'tc.name AS target_catalog_name')
        && str_contains($relationAdminRepoSource, 'sys.name AS system_name')
        && str_contains($relationAdminViewSource, 'source_catalog_name\', \'source_code')
        && str_contains($relationAdminViewSource, 'system_name\', \'system_code'),
    'El panel de relaciones debe mostrar el nombre de la fuente, no solo el código.'
);
$proposalGrantSql = $auditRead('sql/portal/04_permisos_propuesta_catalogo.sql');
$check(
    str_contains($proposalGrantSql, 'GRANT USAGE, SELECT ON SEQUENCE public.os_governance_request_id_seq TO origen_admin')
        && str_contains($proposalGrantSql, 'GRANT SELECT, INSERT ON TABLE os_admin.audit_log TO origen_admin')
        && str_contains($proposalGrantSql, 'GRANT SELECT, INSERT ON TABLE public.os_audit_log TO origen_admin')
        && str_contains($proposalGrantSql, 'GRANT USAGE, SELECT ON SEQUENCE public.os_audit_log_id_seq TO origen_admin')
        && str_contains($proposalGrantSql, 'has_sequence_privilege(\'origen_admin\', \'public.os_audit_log_id_seq\', \'USAGE\')'),
    'La propuesta gobernada necesita USAGE de secuencias e INSERT en ambas auditorías; sin eso el panel responde «servicio no disponible».'
);
$diagnosticSource = $auditRead('tools/php/diagnose_catalog_search.php');
$check(
    str_contains($diagnosticSource, 'criteria_len')
        && str_contains($diagnosticSource, 'CatalogRepository::detailSections')
        && str_contains($diagnosticSource, "'clinical_criteria', 'definition', 'clinical_scope', 'short_definition', 'lay_terms'"),
    'El diagnóstico READ ONLY debe comparar el clinical_criteria guardado con lo que muestra Code Browser.'
);
$catalogRepositorySource = $auditRead('portal/Repositories/CatalogRepository.php');
$check(
    str_contains($catalogRepositorySource, '$variant = $variants[$itemId] ?? [\'versions\' => [], \'terms\' => []];')
        && str_contains($catalogRepositorySource, "foreach (\$variant['versions'] as \$version)")
        && str_contains($catalogRepositorySource, "foreach (\$variant['terms'] as \$term)")
        && !str_contains($catalogRepositorySource, "foreach (\$variants['versions'] as \$version)"),
    'La ficha pública debe leer las versiones por item_id; usar el mapa como array plano descarta clinical_criteria.'
);
$proposalDiagnostic = $auditRead('tools/php/diagnose_catalog_proposal.php');
$check(
    str_contains($proposalDiagnostic, "'governance_request' =>")
        && str_contains($proposalDiagnostic, "'audit_app' =>")
        && str_contains($proposalDiagnostic, "'audit_trigger_target' =>")
        && str_contains($proposalDiagnostic, '$pdo->exec(\'ROLLBACK\')')
        && str_contains($proposalDiagnostic, 'SQLSTATE'),
    'El diagnóstico de propuestas debe reproducir los tres INSERT y terminar siempre con ROLLBACK.'
);
$check(
    str_contains($proposalDiagnostic, '=== Payload completo del formulario de edición con ROLLBACK ===')
        && str_contains($proposalDiagnostic, "'clinical_category_code' => 'CLIN-PROC'")
        && str_contains($proposalDiagnostic, "'relations' => [[")
        && str_contains($proposalDiagnostic, "'languages' => [[")
        && str_contains($proposalDiagnostic, 'propose(payload completo)'),
    'El diagnóstico debe repetir propose() con el payload completo del formulario, no solo con una entrada mínima.'
);
$check(
    str_contains($auditRead('portal/Repositories/CatalogRepository.php'), 'private const MAX_PAGE_SIZE = 100;')
        && str_contains($auditRead('portal/Repositories/CatalogRepository.php'), 'SEARCH_DOMAIN_CHUNK')
        && str_contains($auditRead('portal/Repositories/CatalogRepository.php'), 'searchByDomainChunks')
        && str_contains($auditRead('portal/Repositories/CatalogRepository.php'), '$offset + $limit + 1 <= self::MAX_PAGE_SIZE'),
    '«Todos» debe buscar por lotes para no superar el statement_timeout del portal.'
);
$check(
    str_contains($auditRead('api/services/CatalogEngineService.php'), 'private function clinicalTablesAvailable(): bool')
        && str_contains($auditRead('api/services/CatalogEngineService.php'), "'clinical_category_code' =>"),
    'La API debe exponer la nueva dimensión sin romper el contrato `category` existente.'
);
$check(
    str_contains($auditRead('portal/Controllers/BrowseController.php'), "\$code !== '__all__'")
        && str_contains($browseJsSource, 'function checkedCodeInputs(')
        && str_contains($browseJsSource, 'data-code-family')
        && str_contains($browseJsSource, 'replaceResults('),
    'Todos debe significar sin filtro y la selección por familia debe sobrevivir a la búsqueda AJAX.'
);
$check(
    str_contains($auditRead('portal/Views/partials/browse/detail.php'), 'id="browse-clinical-criteria"')
        && str_contains($auditRead('portal/Views/partials/browse/detail/clinical.php'), 'clinical_criteria'),
    'Los criterios clínicos deben ser localizables dentro de la pestaña Concepto.'
);
foreach (['es-AR', 'es', 'en', 'pt-BR'] as $clinicalLocale) {
    $clinicalMessages = Yaml::parseFile($root . '/portal/translations/messages.' . $clinicalLocale . '.yaml');
    $clinicalSection = is_array($clinicalMessages['clinical_category'] ?? null) ? $clinicalMessages['clinical_category'] : [];
    $clinicalLabels = true;
    foreach ($clinicalCodes as $clinicalCode) {
        $clinicalLabels = $clinicalLabels && isset($clinicalSection[$clinicalCode]['label'])
            && trim((string) $clinicalSection[$clinicalCode]['label']) !== '';
    }
    $check(
        $clinicalLabels
            && isset($clinicalMessages['browse']['code_selected_count'])
            && isset($clinicalMessages['admin']['catalogs']['col_clinical_category']),
        $clinicalLocale . ': deben existir las etiquetas de las doce categorías y del browser/admin.'
    );
}

// Modelo transversal de relaciones: contrato aditivo y ficha reutilizable.
$engineSourceRelations = $auditRead('api/services/CatalogEngineService.php');
$check(
    str_contains($engineSourceRelations, "'relations' => \$this->relationsForItem(")
        && str_contains($engineSourceRelations, 'private function relationsForItem(')
        && str_contains($engineSourceRelations, "'clinical' => [], 'terminological' => []")
        && str_contains($engineSourceRelations, "'related_codes' => \$related['codes']")
        && str_contains($engineSourceRelations, "'uvr' => \$related['uvr']"),
    'La API debe añadir data.relations{clinical,terminological} sin alterar mappings, related_codes ni uvr.'
);
$check(
    str_contains($engineSourceRelations, "r.review_status = 'approved'")
        && str_contains($engineSourceRelations, "m.review_status = 'approved'")
        && !str_contains($auditRead('api/index.php'), "'/v1/relations'")
        && !str_contains($auditRead('api/index.php'), "'/v1/dentar/relations'")
        && !str_contains($auditRead('api/index.php'), "'/v1/oftar/relations'"),
    'Las relaciones públicas deben ser solo aprobadas y no crear endpoints por familia.'
);
$repositorySourceRelations = $auditRead('portal/Repositories/CatalogRepository.php');
$check(
    str_contains($repositorySourceRelations, "'relations_by_class' =>")
        && str_contains($repositorySourceRelations, 'public static function itemRelationsByClass(')
        && str_contains($repositorySourceRelations, '$classes[\'clinical\'] = self::dedupeRelations($classes[\'clinical\'])')
        && str_contains($repositorySourceRelations, '$classes[\'terminological\'] = self::dedupeRelations($classes[\'terminological\'])'),
    'El repositorio debe conservar la lista plana y añadir relaciones separadas y deduplicadas por clase.'
);
$check(
    str_contains($auditRead('portal/Views/partials/browse/detail/relations.php'), "sections['relations_by_class']")
        && str_contains($auditRead('portal/Views/partials/browse/detail/relations.php'), 'data-relation-class')
        && str_contains($auditRead('portal/Views/partials/browse/detail.php'), "require __DIR__ . '/detail/' . \$tabKey . '.php'"),
    'La ficha reutilizable debe mostrar clases distintas sin crear una vista por familia.'
);
$flatRelationsBlock = substr(
    $repositorySourceRelations,
    strpos($repositorySourceRelations, 'public static function itemRelations('),
    strpos($repositorySourceRelations, 'public static function itemRelationsByClass(')
        - strpos($repositorySourceRelations, 'public static function itemRelations(')
);
$check(
    str_contains($flatRelationsBlock, "m.review_status = 'approved'")
        && str_contains($flatRelationsBlock, "r.review_status = 'approved'"),
    'La lista plana itemRelations() no debe publicar mapeos ni relaciones pendientes o rechazadas.'
);
$check(
    str_contains($auditRead('portal/Views/partials/browse/detail/relations.php'), '!$hasClassifiedProjection')
        && str_contains($auditRead('portal/Views/partials/browse/context.php'), '$hasClassifiedProjection'),
    'La proyección vacía no debe resucitar relaciones por la ruta de compatibilidad.'
);
foreach (['es-AR', 'es', 'en', 'pt-BR'] as $relationLocale) {
    $relationMessages = Yaml::parseFile($root . '/portal/translations/messages.' . $relationLocale . '.yaml');
    $check(
        isset($relationMessages['browse']['relation_class_clinical'])
            && isset($relationMessages['browse']['relation_class_terminological'])
            && trim((string) $relationMessages['browse']['relation_class_clinical']) !== ''
            && trim((string) $relationMessages['browse']['relation_class_terminological']) !== '',
        $relationLocale . ': deben existir las etiquetas de clase clínica y terminológica.'
    );
    $check(
        isset($relationMessages['browse']['catalog'])
            && !str_contains(mb_strtolower((string) $relationMessages['browse']['catalog']), 'dentar'),
        $relationLocale . ': la etiqueta «browse.catalog» no debe estar ligada a DENTAR.'
    );
}
$fase5Sql = $auditRead('sql/08_arquitectura/fase5_relaciones_transversales.sql');
$check(
    str_contains($fase5Sql, 'relation_type_code VARCHAR(60)')
        && str_contains($fase5Sql, 'fk_ocr_relation_type_code')
        && !str_contains($fase5Sql, 'DELETE FROM')
        && !str_contains($fase5Sql, 'DROP TABLE')
        && !str_contains($fase5Sql, 'TRUNCATE '),
    'El DDL aditivo debe crear relation_type_code con FK y no contener sentencias destructivas.'
);
$fase5SeedSql = $auditRead('sql/08_arquitectura/fase5_semillas_tipos_relacion.sql');
$check(
    substr_count($fase5SeedSql, "'clinical', 'OFTAR-v1.0'") === 31
        && str_contains($fase5SeedSql, "'REL-DX-NARROW'")
        && str_contains($fase5SeedSql, "'REL-DX-BROAD'")
        && !str_contains($fase5SeedSql, 'DELETE FROM')
        && !str_contains($fase5SeedSql, 'DROP TABLE')
        && !str_contains($fase5SeedSql, 'TRUNCATE '),
    'Las semillas del diccionario deben contener 31 tipos, una inversa y ninguna sentencia destructiva.'
);

// CRUD auditable de relaciones: defendido por función SEGURITY DEFINER y RBAC.
$relationSql = $auditRead('sql/08_arquitectura/relaciones_crud_auditable.sql');
$check(
    str_contains($relationSql, 'CREATE OR REPLACE FUNCTION public.os_relation_admin_write(')
        && str_contains($relationSql, 'SECURITY DEFINER')
        && str_contains($relationSql, 'SET search_path = public, pg_temp'),
    'El CRUD de relaciones debe usar una función SECURITY DEFINER con search_path acotado.'
);
$check(
    str_contains($relationSql, "'catalog_relation', 'concept_mapping', 'nomenclador_match'")
        && substr_count($relationSql, "review_status      = 'draft'") >= 1
        && str_contains($relationSql, "review_status       = 'proposed'")
        && str_contains($relationSql, "SET review_status = 'deprecated'")
        && str_contains($relationSql, "review_status = 'rejected'"),
    'El CRUD debe forzar estados no publicables en alta/edición y baja lógica.'
);
$check(
    !str_contains($relationSql, "review_status = 'approved'")
        && !str_contains($relationSql, "review_status      = 'approved'")
        && !preg_match('/\bDELETE\s+FROM\b/i', $relationSql)
        && !preg_match('/\bTRUNCATE\b/i', $relationSql)
        && !preg_match('/\bDROP\s+TABLE\b/i', $relationSql),
    'El CRUD no debe aprobar, borrar físicamente ni usar sentencias destructivas.'
);
$check(
    !str_contains($relationSql, 'relation_type_code')
        && !str_contains($relationSql, 'ADD COLUMN')
        && str_contains($relationSql, "to_regclass('public.os_mapping_metadata')"),
    'El CRUD no debe depender de columnas de fases no aplicadas y debe proteger los metadatos opcionales.'
);
$check(
    str_contains($relationSql, 'REVOKE ALL PRIVILEGES ON FUNCTION public.os_relation_admin_write(')
        && str_contains($relationSql, 'GRANT EXECUTE ON FUNCTION public.os_relation_admin_write(')
        && str_contains($relationSql, 'to_regrole(\'origen_admin\')'),
    'El CRUD debe revocar la función a PUBLIC y conceder EXECUTE solo a origen_admin.'
);

$relationRepoSource = $auditRead('portal/Repositories/RelationAdminRepository.php');
$check(
    str_contains($relationRepoSource, 'public.os_relation_admin_write(')
        && str_contains($relationRepoSource, 'beginTransaction()')
        && str_contains($relationRepoSource, 'AuditLogger::record(')
        && str_contains($relationRepoSource, '$pdo->commit()')
        && str_contains($relationRepoSource, '$pdo->rollBack()'),
    'El repositorio debe escribir y auditar en la misma transacción (fail closed).'
);
$check(
    str_contains($relationRepoSource, "system_name = \\'NOMENCLADOR-AR\\'")
        && str_contains($relationRepoSource, "cat.code = \\'oftar-pr\\'")
        && str_contains($relationRepoSource, 'target_permanent_code'),
    'La resolución de destinos CAO debe usar identificadores NOMENCLADOR-AR, nunca permanent_code.'
);
$check(
    !str_contains($relationRepoSource, "review_status = 'approved'")
        && str_contains($relationRepoSource, 'PortalDatabase::connection()')
        && str_contains($relationRepoSource, 'AdminDatabase::connection()'),
    'El repositorio no debe fijar aprobaciones y debe separar lectura pública de escritura administrativa.'
);

$relationControllerSource = $auditRead('portal/Controllers/AdminRelationController.php');
$check(
    str_contains($relationControllerSource, "'permission' => 'catalog.view'")
        && str_contains($relationControllerSource, "'permission' => 'catalog.edit_draft'")
        && str_contains($relationControllerSource, 'AdminForm::validCsrf()')
        && str_contains($relationControllerSource, "array_key_exists(\$entity, RelationAdminRepository::ENTITIES)"),
    'El controlador debe exigir catalog.view, catalog.edit_draft, CSRF y entidades permitidas.'
);
$check(
    str_contains($relationControllerSource, "mb_strlen(\$reason) < 4")
        && str_contains($relationControllerSource, "AdminForm::fail(\$back, 'relation_reason_required'")
        && str_contains($relationControllerSource, "'delete' => 'relation_deleted'"),
    'El controlador debe exigir razón auditorable y mensajes de estado estables.'
);

$routerSource = $auditRead('portal/Router.php');
$check(
    str_contains($routerSource, "AdminRelationController::index()")
        && str_contains($routerSource, "AdminRelationController::create()")
        && str_contains($routerSource, "AdminRelationController::update()")
        && str_contains($routerSource, "AdminRelationController::delete()")
        && str_contains($routerSource, "if (\$section === 'relations')"),
    'El enrutador debe exponer /admin/relations para consulta, alta, edición y baja.'
);

$relationViewSource = $auditRead('portal/Views/admin/relations/index.php');
$check(
    str_contains($relationViewSource, "t('admin.relations.draft_notice')")
        && str_contains($relationViewSource, 'Csrf::FIELD')
        && str_contains($relationViewSource, 'id="match-targets"')
        && str_contains($relationViewSource, 'id="relation-code-hints"')
        && str_contains($relationViewSource, 'list="relation-code-hints"')
        && str_contains($relationViewSource, 'onchange="this.form.submit()"')
        && str_contains($relationViewSource, "t('admin.relations.resolved_as')"),
    'La vista debe advertir el estado borrador, usar CSRF y mostrar resolución por identificador.'
);
$check(
    str_contains($relationViewSource, 'name="op" value="delete"')
        && str_contains($relationViewSource, 'name="op" value="<?= $isEdit ? \'update\' : \'create\' ?>"'),
    'La vista debe publicar operaciones de alta, edición y baja lógica.'
);

foreach (['es-AR', 'es', 'en', 'pt-BR'] as $locale) {
    $messages = Yaml::parseFile($root . '/portal/translations/messages.' . $locale . '.yaml');
    $check(
        isset($messages['admin']['relations']['draft_notice'])
            && isset($messages['admin']['relations']['entity']['nomenclador_match'])
            && isset($messages['admin']['messages']['relation_created'])
            && isset($messages['admin']['errors']['relation_write_failed']),
        'Las traducciones de ' . $locale . ' deben incluir el CRUD auditable de relaciones.'
    );
    $check(
        isset($messages['admin']['catalogs']['col_identifiers'])
            && isset($messages['admin']['catalogs']['relations_manage'])
            && isset($messages['admin']['relations']['lookup_title'])
            && isset($messages['admin']['relations']['candidate_view'])
            && isset($messages['admin']['relations']['lookup_list_hint'])
            && isset($messages['admin']['relations']['lookup_codes_title'])
            && isset($messages['admin']['relations']['col_catalog'])
            && isset($messages['admin']['relations']['col_direction']),
        'Las traducciones de ' . $locale . ' deben incluir la búsqueda por identificador y el foco por código.'
    );
}

$adminLayoutSource = $auditRead('portal/Views/layouts/admin.php');
$check(
    str_contains($adminLayoutSource, "['/admin/relations', 'admin.relations.nav', 'git-fork', 'catalog.view']"),
    'El menú administrativo debe incluir Relaciones con permiso catalog.view.'
);

$catalogGovernanceRepoSource = $auditRead('portal/Repositories/CatalogGovernanceRepository.php');
$check(
    str_contains($catalogGovernanceRepoSource, 'si.value ILIKE :query')
        && str_contains($catalogGovernanceRepoSource, 'pv.preferred_term ILIKE :query')
        && str_contains($catalogGovernanceRepoSource, 'st.term ILIKE :query')
        && str_contains($catalogGovernanceRepoSource, 'AS identifiers')
        && str_contains($catalogGovernanceRepoSource, "has_table_privilege(:name, 'SELECT')"),
    'La búsqueda del panel de catálogos debe cubrir identificadores y términos, no solo permanent_code.'
);
$check(
    str_contains($catalogGovernanceRepoSource, "WHERE si.item_id = i.id) AS identifiers'")
        && !str_contains($catalogGovernanceRepoSource, "AS identifiers,'")
        && str_contains($catalogGovernanceRepoSource, ": ' NULL::text AS identifiers'"),
    'La lista SELECT del repositorio no debe terminar en coma antes de FROM (SQLSTATE 42601).'
);
$check(
    str_contains($catalogServiceSource, "return (int) (\$actor['user']['id'] ?? 0);")
        && str_contains($catalogServiceSource, "return (string) (\$actor['user']['email'] ?? '');")
        && str_contains($auditRead('portal/Repositories/RelationAdminRepository.php'), "\$actorId = (int) (\$actor['user']['id'] ?? 0);")
        && str_contains($auditRead('portal/Repositories/RelationAdminRepository.php'), "\$actorEmail = (string) (\$actor['user']['email'] ?? '');"),
    'Las escrituras gobernadas deben leer el actor anidado de AdminGuard; leer $actor[id] daba 0 y rompía el FK.'
);
$check(
    str_contains($catalogGovernanceRepoSource, 'private static function tableReadable(PDO $pdo, string $table): bool')
        && str_contains($catalogGovernanceRepoSource, 'to_regclass(:name) IS NULL THEN FALSE')
        && str_contains($catalogGovernanceRepoSource, "tableReadable(\$pdo, 'os_clinical_category')"),
    'Las capas clínicas solo se deben unir si origen_med tiene SELECT; si no, la búsqueda queda vacía sin mensaje.'
);
$check(
    str_contains($relationRepoSource, 'public function items(string $catalog, string $query): array')
        && str_contains($relationRepoSource, 'pv.preferred_term ILIKE :q')
        && str_contains($relationRepoSource, "AND ver.preferred_term IS NOT NULL AND btrim(ver.preferred_term) <> ''")
        && str_contains($relationRepoSource, 'public function itemRelations(int $itemId): array')
        && str_contains($relationRepoSource, 'public function itemMappings(int $itemId): array')
        && str_contains($relationRepoSource, 'public function itemMatches(int $itemId): array'),
    'El repositorio de relaciones debe permitir localizar un ítem y ver todas sus relaciones en ambos sentidos.'
);
$check(
    str_contains($relationRepoSource, 'private static function optionalRows(string $sql, array $params = []): array')
        && str_contains($relationRepoSource, "'catalogs' => self::optionalRows(")
        && str_contains($relationRepoSource, "'systems' => self::optionalRows(")
        && str_contains($relationRepoSource, "'match_targets' => self::optionalRows(")
        && !str_contains($relationRepoSource, "'catalogs' => self::readRows("),
    'Una tabla sin GRANT (os_relation_kind/os_relation_type) no debe vaciar el selector de catálogos.'
);
$check(
    str_contains($relationControllerSource, "'itemId' => \$itemId")
        && str_contains($relationControllerSource, "'candidates' => \$candidates")
        && str_contains($relationControllerSource, "'codeHints' => \$codeHints")
        && str_contains($relationControllerSource, 'return_catalog')
        && str_contains($relationControllerSource, 'return_item'),
    'El controlador debe preservar el catálogo y el ítem al filtrar, editar y volver de una escritura.'
);
$check(
    !str_contains($relationControllerSource, "items(\$catalog, '')")
        && str_contains($relationControllerSource, "\$catalog !== '' || \$query !== ''")
        && str_contains($relationControllerSource, '$codeHints = $repo->items($catalog, $query);'),
    'El datalist de códigos no debe volcar los primeros ítems de todos los catálogos sin contexto.'
);
$check(
    str_contains($relationViewSource, "t('admin.relations.col_catalog')")
        && str_contains($relationViewSource, "\$hintLabel = \$hintDisplay")
        && !str_contains($relationViewSource, "<label for=\"relation-catalog\" class=\"ui-label\"><?= e(\$t('admin.uvr.col_catalog')) ?>"),
    'El selector debe rotularse Catálogo y el datalist debe mostrar término o catálogo, no solo el código.'
);
$check(
    str_contains($relationViewSource, 'name="lookup" value="1"')
        && str_contains($relationViewSource, 'name="return_item"')
        && str_contains($relationViewSource, "t('admin.relations.candidate_view')")
        && str_contains($relationViewSource, "t('admin.relations.col_direction')"),
    'La vista de relaciones debe ofrecer búsqueda por código, foco del ítem y dirección de la relación.'
);
$check(
    str_contains($auditRead('portal/Views/admin/catalogs/item.php'), 'admin.catalogs.relations_manage')
        && str_contains($auditRead('portal/Views/admin/catalogs/index.php'), 'admin.catalogs.col_identifiers'),
    'La ficha y el listado de catálogos deben mostrar identificadores y enlazar con la gestión de relaciones.'
);

// Fases 1 y 2 de la integración con Invoice Ninja.
$check(Cuit::isValid('20-26756539-3'), 'Fase 1: un CUIT válido con guiones debe aprobarse.');
$check(Cuit::isValid('20 26756539 3'), 'Fase 1: un CUIT válido con espacios debe aprobarse.');
$check(Cuit::digits('20-26756539-3') === '20267565393', 'Fase 1: la comparación debe ignorar guiones.');
$check(Cuit::canonical('20 26756539 3') === '20267565393', 'Fase 1: el CUIT canónico debe tener 11 dígitos.');
$check(!Cuit::isValid('20267565390'), 'Fase 1: un dígito verificador incorrecto debe rechazarse.');
$check(!Cuit::isValid('20-12345678-9'), 'Fase 1: un CUIT de formato válido pero dígito inválido debe rechazarse.');
$check(Cuit::isCuitLike('20-26756539-3') && !Cuit::isCuitLike('IVA-123'), 'Fase 1: solo se valida como CUIT lo que tenga 11 dígitos.');
$check(
    Cuit::matchingKey('20-26756539-3') === Cuit::matchingKey('20267565393'),
    'Fase 1: la clave de correspondencia debe ser igual con o sin formato.'
);
$check(Cuit::kind('20-26756539-3') === 'cuil', 'Fase 1: el prefijo 20 debe clasificarse como CUIL, no como CUIT.');
$check(Cuit::kind('30-12345678-1') === 'cuit', 'Fase 1: el prefijo 30 debe clasificarse como CUIT.');
$check(Cuit::kind('GB123456789') === null && Cuit::canonical('GB123456789') === null, 'Fase 1: un identificador extranjero nunca es CUIT.');
$check(Cuit::matchingKey('IVA-123') === 'IVA123', 'Fase 1: un identificador no verificado se normaliza como clave alternativa.');
$check(Cuit::isValidKind('foreign') && Cuit::isValidKind('unverified') && !Cuit::isValidKind('cuit_validado'), 'Fase 1: solo se admiten los cuatro tipos explícitos.');

$check(
    ServiceRequestLifecycle::STATUSES === [
        'submitted', 'under_review', 'additional_information_required',
        'approved', 'rejected', 'cancelled',
    ],
    'Fase 2: el ciclo debe publicar exactamente los seis estados autorizados.'
);
$check(ServiceRequestLifecycle::can('submitted', 'under_review'), 'Fase 2: submitted debe poder pasar a under_review.');
$check(ServiceRequestLifecycle::can('under_review', 'additional_information_required'), 'Fase 2: se debe poder pedir información.');
$check(ServiceRequestLifecycle::can('additional_information_required', 'under_review'), 'Fase 2: la respuesta del cliente debe volver a revisión.');
$check(!ServiceRequestLifecycle::can('approved', 'under_review'), 'Fase 2: approved debe ser terminal.');
$check(!ServiceRequestLifecycle::can('cancelled', 'submitted'), 'Fase 2: cancelled no debe reabrirse.');
$check(ServiceRequestLifecycle::normalize('received') === 'submitted', 'Fase 2: received debe leerse como submitted.');
$check(ServiceRequestLifecycle::normalize('needs_info') === 'additional_information_required', 'Fase 2: needs_info debe leerse como pedido de información.');
$check(ServiceRequestLifecycle::normalize('converted') === 'approved', 'Fase 2: converted debe leerse como approved.');
$check(!ServiceRequestLifecycle::isValid('unknown_status'), 'Fase 2: un estado desconocido no debe ser válido.');
$check(
    preg_match('/^SR-[A-Z0-9]{8}$/', ServiceRequestLifecycle::reference()) === 1,
    'Fase 2: el identificador legible debe tener el formato SR-xxxxxxxx.'
);

$commercialCandidate = [['client_id' => 'cli_1']];
$commercialMultiple = [['client_id' => 'cli_1'], ['client_id' => 'cli_2']];
$check(
    \OrigenSalud\Commercial\InvoiceNinjaGateway::classify($commercialCandidate, ['tax_id'])['status'] === 'exact',
    'Fase 1: un único cliente por CUIT debe ser candidato inequívoco.'
);
$check(
    \OrigenSalud\Commercial\InvoiceNinjaGateway::classify([], [])['status'] === 'none',
    'Fase 1: sin coincidencias debe informarse cliente inexistente.'
);
$check(
    \OrigenSalud\Commercial\InvoiceNinjaGateway::classify($commercialMultiple, ['tax_id'])['status'] === 'needs_review',
    'Fase 1: varios candidatos deben exigir resolución manual.'
);
$check(
    \OrigenSalud\Commercial\InvoiceNinjaGateway::classify($commercialCandidate, ['contact_email'])['status'] === 'needs_review',
    'Fase 1: el correo nunca basta por sí solo para identificar un cliente.'
);

$commercialLinkServiceSource = $auditRead('src/Commercial/CommercialLinkService.php');
$commercialLinkRepositorySource = $auditRead('src/Commercial/CommercialLinkRepository.php');
$commercialAdminControllerSource = $auditRead('portal/Controllers/CommercialOperationsController.php');
$commercialAdminControllerNormalized = str_replace("\r\n", "\n", $commercialAdminControllerSource);
$check(
    str_contains($commercialAdminControllerSource, 'use OrigenSalud\Web\I18n;')
        && !str_contains($commercialAdminControllerSource, 'I18n::t(')
        && str_contains($commercialAdminControllerSource, "I18n::trans('admin.commercial.title')"),
    'El panel comercial debe usar la clase I18n real del portal (OrigenSalud\\Web\\I18n) y su método trans().'
);
$check(
    str_contains($commercialLinkServiceSource, 'organization_already_linked')
        && str_contains($commercialLinkServiceSource, 'client_already_linked')
        && str_contains($commercialLinkServiceSource, 'duplicate_tax_id')
        && str_contains($commercialLinkServiceSource, 'findOrganizationByTaxKey'),
    'Fase 1: deben rechazarse CUIT duplicado, organización ya vinculada y cliente ya vinculado.'
);
$check(
    str_contains($commercialLinkServiceSource, "function unlink(int \$linkId, int \$organizationId")
        && str_contains($commercialLinkServiceSource, "(int) (\$link['organization_id'] ?? 0) !== \$organizationId")
        && str_contains($commercialAdminControllerNormalized, "            \$organizationId,\n            (int) (\$current['user']['id'] ?? 0),"),
    'Fase 1: la desvinculación debe validar la organización del vínculo y usar el actor de /admin.'
);
$check(
    str_contains($commercialLinkRepositorySource, 'action LIKE')
        && str_contains($commercialLinkRepositorySource, 'commercial.%')
        && str_contains($commercialLinkRepositorySource, 'actor_admin_user_id')
        && str_contains($commercialAdminControllerSource, "'audit' => \$service->auditHistory(\$organizationId)"),
    'Fase 1: el panel debe mostrar la auditoría técnica de os_customer.audit_log.'
);
$check(
    str_contains($commercialLinkRepositorySource, 'ON CONFLICT (organization_id) DO UPDATE')
        && str_contains($commercialLinkRepositorySource, 'unlink_reason = NULL'),
    'Fase 1: una desvinculación es lógica y debe permitir una nueva vinculación auditada.'
);
$check(
    str_contains($commercialLinkRepositorySource, "VALUES (:org, :client, :reason, \\'pending\\', NULL, :admin)")
        && str_contains($commercialLinkRepositorySource, 'reviewed_by = NULL'),
    'Fase 1: las revisiones creadas desde /admin no deben falsificar actores del portal de clientes.'
);
$check(
    str_contains($commercialLinkServiceSource, 'return $this->error(\'organization_already_linked\')'),
    'Fase 1: resolver una revisión no debe vincular una organización que ya tiene vínculo activo.'
);

$commercialGatewaySource = $auditRead('src/Commercial/InvoiceNinjaGateway.php');
$legacyNinjaServiceSource = $auditRead('portal-clientes/Services/InvoiceNinjaService.php');
$check(
    str_contains($commercialGatewaySource, "get('/clients'")
        && !str_contains($commercialGatewaySource, 'post(')
        && !str_contains($commercialGatewaySource, 'PUT '),
    'Fase 1: la única puerta a Invoice Ninja debe ser de lectura.'
);
$check(
    str_contains($commercialGatewaySource, "'id_number'")
        && str_contains($commercialGatewaySource, "'vat_number'")
        && str_contains($commercialGatewaySource, "'param' => 'name'")
        && str_contains($commercialGatewaySource, "'param' => 'number'")
        && str_contains($commercialGatewaySource, "row['number']")
        && !str_contains($commercialGatewaySource, 'tax_id_normalized'),
    'Etapa 6B: el gateway usa los campos reales de Invoice Ninja y no campos inexistentes.'
);
$transportSource = $auditRead('portal-clientes/Services/InvoiceNinja/HttpInvoiceNinjaTransport.php');
$check(
    !str_contains($transportSource, 'curl_close(')
        && str_contains($transportSource, 'CURLOPT_CUSTOMREQUEST'),
    'Etapa 6B: el transporte HTTP evita el aviso de curl_close y sigue forzando GET.'
);
$check(
    str_contains($legacyNinjaServiceSource, "'review_id' => null")
        && str_contains($legacyNinjaServiceSource, "'link_id' => null")
        && !str_contains($legacyNinjaServiceSource, 'createReview('),
    'Fase 1: la fachada histórica no debe vincular ni resolver revisiones automáticamente.'
);

$commercialRequestServiceSource = $auditRead('src/Commercial/ServiceRequestService.php');
$commercialRequestRepositorySource = $auditRead('src/Commercial/ServiceRequestRepository.php');
$customerServiceControllerSource = $auditRead('portal-clientes/Controllers/ServiceController.php');
$check(
    str_contains($commercialRequestServiceSource, 'availableServiceIds($serviceIds)')
        && str_contains($commercialRequestServiceSource, 'count($availableIds) !== count($serviceIds)')
        && str_contains($commercialRequestRepositorySource, "status = \\'available\\'"),
    'Fase 2: solo se deben aceptar servicios disponibles del catálogo técnico.'
);
$check(
    str_contains($customerServiceControllerSource, "\$_POST['service_ids']")
        && str_contains($customerServiceControllerSource, "'reference' => (string) \$result['reference']"),
    'Fase 2: el envío debe leer los checkbox del catálogo y devolver el identificador al cliente.'
);
$check(
    str_contains($commercialRequestServiceSource, "'client_visible'")
        && str_contains($commercialRequestServiceSource, "'internal'")
        && str_contains($commercialRequestRepositorySource, 'visibility'),
    'Fase 2: notas internas y mensajes visibles al cliente deben distinguirse en el historial.'
);
$check(
    str_contains($auditRead('portal-clientes/Router.php'), 'CustomerRequestController::show')
        && str_contains($auditRead('portal-clientes/Router.php'), 'CustomerRequestController::answerSubmit')
        && str_contains($auditRead('portal-clientes/Router.php'), 'CustomerRequestController::cancelSubmit'),
    'Fase 2: el cliente debe poder consultar, responder y cancelar sus solicitudes.'
);
$check(
    str_contains($auditRead('portal/Router.php'), 'CommercialOperationsController::requests')
        && str_contains($auditRead('portal/Router.php'), 'private function operations')
        && str_contains($auditRead('portal/Router.php'), "'/operaciones'")
        && str_contains($auditRead('portal/Router.php'), "'status' => 'requestStatus'")
        && str_contains($commercialAdminControllerSource, "'commercial.request.review'"),
    'Fase 2: la revisión comercial debe vivir en /operaciones con su propio permiso.'
);
$check(
    !str_contains($auditRead('portal/Views/layouts/admin.php'), "'/admin/commercial'")
        && str_contains($auditRead('portal/Views/layouts/admin.php'), "'/operaciones/commercial'")
        && str_contains($auditRead('portal/Views/layouts/admin.php'), "'commercial.link.read'")
        && str_contains($auditRead('portal/Views/layouts/operaciones.php'), "'/operaciones/commercial'")
        && str_contains($commercialAdminControllerSource, "'/operaciones/commercial'")
        && !str_contains($commercialAdminControllerSource, "'/admin/commercial'"),
    'El área comercial debe vivir en /operaciones y su acceso en el panel debe exigir commercial.link.read.'
);
$check(
    str_contains($auditRead('portal/Admin/AdminGuard.php'), "'/operaciones'")
        && str_contains($auditRead('portal/Controllers/AdminAuthController.php'), "'/operaciones/'")
        && str_contains($auditRead('portal/Controllers/AdminContextController.php'), "'/operaciones/'"),
    'La sesión interna debe conservar el destino /operaciones al entrar y al cambiar de contexto.'
);
$check(
    \OrigenSalud\Portal\Admin\Rbac::hasPermission(['*'], 'commercial.link.manage')
        && !\OrigenSalud\Portal\Admin\Rbac::hasPermission(['catalog.view'], 'commercial.link.manage'),
    'Las fases 1 y 2 no deben conceder permisos comerciales sin el permiso explícito o wildcard.'
);
$check(
    str_contains($auditRead('sql/09_admin/fase3_comercial_permisos.sql'), 'commercial.request.review')
        && str_contains($auditRead('sql/09_admin/fase3_comercial_permisos.sql'), "SELECT 'superadmin'"),
    'Los permisos comerciales de /admin deben prepararse solo para superadmin.'
);
$commercialIdentityMigration = $auditRead('sql/10_portal_clientes/V12.001__commercial_identity.up.sql');
$check(
    !str_contains($commercialIdentityMigration, 'INSERT INTO os_customer.permission')
        && !str_contains($commercialIdentityMigration, 'INSERT INTO os_customer.role_permission')
        && str_contains($commercialIdentityMigration, 'fase3_comercial_permisos.sql'),
    'Fase 1: los permisos comerciales solo deben vivir en os_admin, nunca en los roles del portal de clientes.'
);
$check(
    str_contains($auditRead('sql/10_portal_clientes/V12.002__service_request_lifecycle.up.sql'), 'WHEN duplicate_object THEN NULL')
        && str_contains($commercialIdentityMigration, 'WHEN duplicate_object THEN NULL'),
    'Las constraints nuevas de las migraciones V12 deben ser idempotentes.'
);
$check(
    str_contains($commercialIdentityMigration, 'tax_id_kind')
        && str_contains($commercialIdentityMigration, 'tax_id_kind_for')
        && !str_contains($commercialIdentityMigration, 'GRANT UPDATE ON TABLE os_customer.invoice_ninja_client_link')
        && !str_contains($commercialIdentityMigration, 'GRANT UPDATE ON TABLE os_customer.invoice_ninja_duplicate_review'),
    'Fase 1: el tipo fiscal debe ser explícito y no deben concederse UPDATE de tabla completa sobre vínculos.'
);
$check(
    str_contains($auditRead('sql/10_portal_clientes/V12.001__commercial_identity.down.sql'), 'DROP COLUMN IF EXISTS tax_id_kind')
        && str_contains($auditRead('sql/10_portal_clientes/V12.001__commercial_identity.down.sql'), 'DROP FUNCTION IF EXISTS os_customer.tax_id_kind_for')
        && str_contains($auditRead('sql/10_portal_clientes/V12.001__commercial_identity.down.sql'), 'GRANT DELETE ON TABLE os_customer.invoice_ninja_client_link'),
    'Fase 1: el down debe eliminar el tipo fiscal y restaurar el baseline de GRANT de V6.001.'
);
$commercialLifecycleUp = $auditRead('sql/10_portal_clientes/V12.002__service_request_lifecycle.up.sql');
$commercialLifecycleDown = $auditRead('sql/10_portal_clientes/V12.002__service_request_lifecycle.down.sql');
$check(
    str_contains($commercialLifecycleUp, 'context               JSONB NOT NULL DEFAULT')
        && str_contains($commercialRequestRepositorySource, 'CAST(:context AS jsonb)'),
    'Fase 2: el historial debe tener la columna context que inserta el repositorio.'
);
$check(
    str_contains($commercialLifecycleUp, 'ALTER COLUMN status TYPE VARCHAR(32)')
        && str_contains($commercialLifecycleUp, 'from_status           VARCHAR(32)')
        && str_contains($commercialLifecycleDown, 'ALTER COLUMN status TYPE VARCHAR(24)'),
    'Fase 2: status y from_status/to_status deben admitir additional_information_required (30 caracteres).'
);
$check(
    str_contains($commercialRequestRepositorySource, 'THEN CAST(:actor AS bigint)')
        && !str_contains($commercialRequestRepositorySource, 'THEN :actor ELSE NULL END'),
    'Fase 2: los parámetros :actor usados en CASE deben llevar CAST a bigint con prepared statements reales.'
);
$check(
    str_contains($commercialLifecycleUp, 'pg_get_constraintdef')
        && str_contains($commercialLifecycleDown, 'pg_get_constraintdef')
        && str_contains($commercialLifecycleDown, "CHECK (status IN ('received','under_review','needs_info','approved','rejected','converted'))"),
    'Fase 2: el CHECK de V7 solo debe reemplazarse tras validar su definición y restaurarse en el down.'
);
$check(
    str_contains($commercialLifecycleDown, 'CHECK ya restaurado a la definición V7')
        && str_contains($auditRead('sql/10_portal_clientes/V12.002__service_request_lifecycle.verify_rollback.sql'), 'definicion_v7_restaurada'),
    'Fase 2: el down debe ser re-ejecutable y su verificación debe confirmar la definición V7.'
);
$check(
    str_contains($commercialLifecycleUp, 'GRANT UPDATE (status, reviewed_by, reviewed_at, admin_actor_user_id, ')
        && !str_contains($commercialLifecycleUp, "EXECUTE 'GRANT UPDATE ON TABLE os_customer.service_request TO origen_customer'")
        && str_contains($commercialLifecycleDown, 'REVOKE UPDATE (status, reviewed_by, reviewed_at, admin_actor_user_id, '),
    'Fase 2: el UPDATE debe ser por columnas y revocarse de forma simétrica en el down.'
);
$check(
    str_contains($auditRead('sql/10_portal_clientes/V12.001__commercial_identity.verify.sql'), "privilege_type IN ('UPDATE','DELETE')")
        && str_contains($auditRead('sql/10_portal_clientes/V12.002__service_request_lifecycle.verify.sql'), "has_table_privilege('origen_customer'"),
    'Las verificaciones V12 deben comprobar también los privilegios efectivos.'
);
foreach (['es-AR', 'en', 'pt-BR', 'es'] as $localeMessages) {
    $messagesSource = $auditRead('portal/translations/messages.' . $localeMessages . '.yaml');
    $check(
        str_contains($messagesSource, 'tax_id_kind_cuil:')
            && str_contains($messagesSource, 'commercial_invalid_tax_id_kind:'),
    'Fase 1: ' . $localeMessages . ' debe incluir los textos de tipo de identificador.'
    );
}
$check(
    str_contains($auditRead('docs/audit/auditoria-integracion-invoice-ninja.md'), 'No implementada'),
    'La auditoría previa debe conservarse como punto de partida histórico.'
);

// I1: alta idempotente de clientes en Invoice Ninja, apagada por defecto.
$provisionerSource = $auditRead('src/Commercial/InvoiceNinjaClientProvisioner.php');
$transportInterfaceSource = $auditRead('portal-clientes/Services/InvoiceNinja/InvoiceNinjaTransport.php');
$mockTransportSource = $auditRead('portal-clientes/Services/InvoiceNinja/MockInvoiceNinjaTransport.php');
$check(
    str_contains($customerConfigSource, "env('INVOICE_NINJA_WRITE_ENABLED', false)")
        && str_contains($envExample, 'INVOICE_NINJA_WRITE_ENABLED=false'),
    'I1: la escritura en Invoice Ninja debe estar apagada por defecto en config y .env.example.'
);
$check(
    str_contains($transportInterfaceSource, 'function post(')
        && str_contains($mockTransportSource, 'function post(')
        && str_contains($transportSource, 'function post('),
    'I1: el transporte debe exponer una escritura real y una simulada.'
);
$check(
    str_contains($provisionerSource, "post('/clients'")
        && str_contains($provisionerSource, "'write_disabled'")
        && str_contains($provisionerSource, "'needs_review'")
        && str_contains($commercialLinkServiceSource, 'ensureClientForOrganization'),
    'I1: el adaptador falla cerrado, no crea clientes ambiguos y vive detrás del servicio de vínculos.'
);
$check(
    str_contains($commercialAdminControllerSource, 'ensureClientForOrganization')
        && str_contains(
            $commercialAdminControllerSource,
            "ServiceRequestLifecycle::normalize((string) (\$post['status'] ?? '')) === 'approved'"
        ),
    'I1: el alta externo solo puede ocurrir después de aprobar la solicitud.'
);
$check(
    str_contains($commercialGatewaySource, "get('/clients'")
        && !str_contains($provisionerSource, 'InvoiceNinjaGateway::classify('),
    'I1: la lectura sigue concentrada en el gateway y la escritura en su adaptador.'
);

$mockDisabled = new MockInvoiceNinjaTransport();
$disabledProvisioner = new InvoiceNinjaClientProvisioner($mockDisabled, false);
$disabledResult = $disabledProvisioner->ensureClient([
    'tax_id' => '30-12345678-1',
    'legal_name' => 'Empresa Sin Escritura',
]);
$check(
    $disabledResult['action'] === 'skipped'
        && $disabledResult['client_id'] === null
        && $mockDisabled->getCalls() === 0
        && $mockDisabled->postCalls() === 0,
    'I1: con la escritura apagada no se realiza ninguna llamada.'
);

$mockCreate = new MockInvoiceNinjaTransport();
$createProvisioner = new InvoiceNinjaClientProvisioner($mockCreate, true);
$firstEnsure = $createProvisioner->ensureClient(['tax_id' => '', 'legal_name' => 'Empresa Alta Idempotente']);
$secondEnsure = $createProvisioner->ensureClient(['tax_id' => '', 'legal_name' => 'Empresa Alta Idempotente']);
$check(
    $firstEnsure['action'] === 'created'
        && preg_match('/^[A-Za-z0-9_-]{1,64}$/', (string) $firstEnsure['client_id']) === 1
        && $secondEnsure['action'] === 'linked'
        && $secondEnsure['client_id'] === $firstEnsure['client_id']
        && $mockCreate->postCalls() === 1,
    'I1: la segunda aprobación reutiliza el cliente creado y no duplica la escritura.'
);

$mockExisting = new MockInvoiceNinjaTransport([
    ['id' => 'CLI-EXIST-1', 'vat_number' => '30123456781', 'name' => 'Empresa Existente'],
]);
$existingProvisioner = new InvoiceNinjaClientProvisioner($mockExisting, true);
$existingEnsure = $existingProvisioner->ensureClient([
    'tax_id' => '30-12345678-1',
    'legal_name' => 'Empresa Existente',
]);
$check(
    $existingEnsure['action'] === 'linked'
        && $existingEnsure['client_id'] === 'CLI-EXIST-1'
        && $existingEnsure['matched_by'] === 'tax_id'
        && $mockExisting->postCalls() === 0,
    'I1: una coincidencia exacta se enlaza sin crear un cliente nuevo.'
);

$mockAmbiguous = new MockInvoiceNinjaTransport([
    ['id' => 'CLI-DUP-A', 'name' => 'Empresa Duplicada'],
    ['id' => 'CLI-DUP-B', 'name' => 'Empresa Duplicada'],
]);
$ambiguousProvisioner = new InvoiceNinjaClientProvisioner($mockAmbiguous, true);
$ambiguousEnsure = $ambiguousProvisioner->ensureClient(['tax_id' => '', 'legal_name' => 'Empresa Duplicada']);
$check(
    $ambiguousEnsure['action'] === 'needs_review'
        && $ambiguousEnsure['client_id'] === null
        && $mockAmbiguous->postCalls() === 0,
    'I1: la ambigüedad queda para revisión humana y no crea clientes.'
);

$mockIncomplete = new MockInvoiceNinjaTransport();
$incompleteProvisioner = new InvoiceNinjaClientProvisioner($mockIncomplete, true);
$incompleteEnsure = $incompleteProvisioner->ensureClient(['tax_id' => '', 'legal_name' => '']);
$check(
    $incompleteEnsure['action'] === 'error'
        && $incompleteEnsure['client_id'] === null
        && $mockIncomplete->postCalls() === 0,
    'I1: sin razón social no se intenta un alta incompleta.'
);

// Fase 1 de Facturación Electrónica — descripción, precio y moneda de
// Invoice Ninja en las tres pantallas, más la vista previa PDF del servidor.
require_once $root . '/src/Commercial/ServiceRequestService.php';
require_once $root . '/portal/Services/ServiceRequestPdf.php';

$feCatalogSource = $auditRead('portal/Services/InvoiceNinjaCatalogService.php');
$fePublicView = $auditRead('portal/Views/service-request.php');
$feAdminRequestView = $auditRead('portal/Views/operaciones/commercial/request.php');
$feCustomerRequestView = $auditRead('portal-clientes/Views/service_request.php');
$feCommercialServiceSource = $auditRead('src/Commercial/ServiceRequestService.php');
$feAdminCommercialSource = $auditRead('portal/Controllers/CommercialOperationsController.php');
$feCustomerRequestControllerSource = $auditRead('portal-clientes/Controllers/CustomerRequestController.php');
$feRouterSource = $auditRead('portal/Router.php');
$fePdfSource = $auditRead('portal/Services/ServiceRequestPdf.php');
$feCommercialRepositorySource = $auditRead('src/Commercial/ServiceRequestRepository.php');

$check(
    str_contains($feCatalogSource, "'notes'")
        && str_contains($fePublicView, 'service_request.prices_on_request')
        && str_contains($fePublicView, 'service_request.currency_unspecified'),
    'FE-01: la solicitud pública debe mostrar la descripción real, la moneda explícita y «Precios a consultar».'
);
$check(
    str_contains($fePublicView, '$totalsByCurrency')
        && str_contains($fePublicView, '$missingPrice')
        && !str_contains($fePublicView, 'number_format('),
    'FE-02: el total se informa por moneda y nunca a medias; sin precio se dice «Precios a consultar».'
);
$check(
    str_contains($commercialGatewaySource, 'function productsByKey')
        && str_contains($commercialGatewaySource, "get('/products'")
        && !str_contains($commercialGatewaySource, 'post(')
        && !str_contains($commercialGatewaySource, 'PUT '),
    'FE-03: la consulta de precios vive en el gateway y sigue siendo de solo lectura.'
);
$check(
    str_contains($mockTransportSource, "'/products'"),
    'FE-04: el transporte simulado debe servir el catálogo para las pruebas.'
);
$check(
    str_contains($feCommercialServiceSource, '?InvoiceNinjaGateway $gateway = null')
        && str_contains($feCommercialServiceSource, 'attachProducts(')
        && str_contains($feCommercialServiceSource, "'product_price'")
        && str_contains($feCommercialServiceSource, "'product_currency'")
        && !str_contains($feCommercialRepositorySource, 'price')
        && !str_contains($feCommercialRepositorySource, 'currency'),
    'FE-05: el detalle enriquece los ítems al renderizar y el precio nunca se persiste.'
);
$check(
    str_contains($feAdminCommercialSource, 'function requestPdf')
        && str_contains($feAdminCommercialSource, 'ServiceRequestPdf::render')
        && str_contains($feAdminCommercialSource, 'new ServiceRequestService(null, null, $gateway)'),
    'FE-06: el detalle admin genera el PDF en el servidor con el gateway inyectado.'
);
$check(
    str_contains($feRouterSource, 'commercial/requests/(\d+)/pdf')
        && str_contains($feRouterSource, 'CommercialOperationsController::requestPdf')
        && str_contains($feRouterSource, 'private function operations'),
    'FE-07: la ruta del PDF es GET y vive detrás de la sesión interna de /operaciones.'
);
$check(
    str_contains($feAdminRequestView, 'product_notes')
        && str_contains($feAdminRequestView, 'admin.commercial.price_on_request')
        && str_contains($feAdminRequestView, '/pdf"')
        && str_contains($feAdminRequestView, "partials/format.php"),
    'FE-08: el detalle admin muestra descripción, precio y el botón de vista previa PDF.'
);
$check(
    str_contains($feCustomerRequestView, 'product_notes')
        && str_contains($feCustomerRequestView, 'customer.service.price_on_request')
        && str_contains($feCustomerRequestView, "portal/Views/partials/format.php")
        && str_contains($feCustomerRequestControllerSource, '$withCatalog')
        && str_contains($feCustomerRequestControllerSource, 'InvoiceNinjaGateway'),
    'FE-09: el detalle del cliente muestra descripción y precio consultando el catálogo solo al abrirlo.'
);
$check(
    str_contains($fePdfSource, 'WinAnsiEncoding')
        && str_contains($fePdfSource, 'mb_convert_encoding')
        && !str_contains($fePdfSource, 'require')
        && !str_contains($fePdfSource, 'Dompdf')
        && !str_contains($fePdfSource, 'composer'),
    'FE-10: el PDF se escribe sin dependencias externas y conserva tildes con WinAnsi.'
);

foreach (['es-AR', 'en', 'pt-BR'] as $feLocale) {
    $feMessages = Yaml::parseFile($root . '/portal/translations/messages.' . $feLocale . '.yaml');
    $feSection = is_array($feMessages['service_request'] ?? null) ? $feMessages['service_request'] : [];
    $feCommercial = is_array($feMessages['admin']['commercial'] ?? null) ? $feMessages['admin']['commercial'] : [];
    $check(
        isset($feSection['prices_on_request'], $feSection['currency_unspecified'])
            && isset(
                $feCommercial['price_on_request'],
                $feCommercial['currency_unspecified'],
                $feCommercial['pdf_preview'],
                $feCommercial['pdf_note']
            ),
        'FE-11: las claves nuevas de precios y PDF deben existir en ' . $feLocale . '.'
    );
}
$feEsMessages = Yaml::parseFile($root . '/portal/translations/messages.es.yaml');
$feEsCommercial = is_array($feEsMessages['admin']['commercial'] ?? null) ? $feEsMessages['admin']['commercial'] : [];
$check(
    isset(
        $feEsCommercial['price_on_request'],
        $feEsCommercial['currency_unspecified'],
        $feEsCommercial['pdf_preview'],
        $feEsCommercial['pdf_note']
    ),
    'FE-12: el locale es debe llevar las mismas claves del panel.'
);
foreach (['es-AR', 'en', 'pt-BR'] as $feLocale) {
    $feCustomerMessages = (string) file_get_contents($root . '/portal-clientes/translations/messages.' . $feLocale . '.yaml');
    $check(
        str_contains($feCustomerMessages, 'customer.service.price_on_request:')
            && str_contains($feCustomerMessages, 'customer.service.currency_unspecified:'),
        'FE-13: el detalle del cliente debe traducir precio y moneda (' . $feLocale . ').'
    );
}

// Comportamiento: coincidencia exacta por product_key y PDF real.
$feProductsMock = new MockInvoiceNinjaTransport([], [
    [
        'id' => '1',
        'product_key' => 'api.snomed',
        'notes' => 'Consulta de conceptos SNOMED CT.',
        'price' => '120.50',
        'currency_code' => 'USD',
        'is_active' => true,
        'is_deleted' => false,
    ],
    ['id' => '2', 'product_key' => '', 'notes' => 'Sin clave', 'price' => 10, 'is_active' => true],
    ['id' => '3', 'product_key' => 'api.borrado', 'notes' => 'Borrado', 'price' => 10, 'is_active' => true, 'is_deleted' => true],
]);
$feGatewayInstance = new \OrigenSalud\Commercial\InvoiceNinjaGateway($feProductsMock);
$feByKey = $feGatewayInstance->productsByKey();
$check(
    isset($feByKey['api.snomed'])
        && $feByKey['api.snomed']['price'] === 120.5
        && $feByKey['api.snomed']['currency'] === 'USD'
        && !isset($feByKey[''])
        && !isset($feByKey['api.borrado'])
        && $feProductsMock->postCalls() === 0,
    'FE-14: productsByKey indexa por product_key, descarta borrados y no escribe.'
);

// Facturación: acceso passwordless solo cuando el portal externo no exige contraseña.
$fePortalClient = [
    'id' => 'CLI-PORTAL',
    'company_id' => '1',
    'is_deleted' => false,
    'contacts' => [
        ['contact_key' => 'portal_key_1234567890', 'email' => 'cliente@origen.test', 'is_primary' => true],
    ],
];
$fePortalClosed = new MockInvoiceNinjaTransport([], [], [
    ['id' => '1', 'settings' => ['enable_client_portal_password' => true]],
], ['CLI-PORTAL' => $fePortalClient]);
$fePortalClosedAccess = (new \OrigenSalud\Commercial\InvoiceNinjaGateway($fePortalClosed))
    ->clientPortalAccess('CLI-PORTAL', 'cliente@origen.test', 'https://billing.test');
$check(
    $fePortalClosedAccess['password_required'] === true
        && $fePortalClosedAccess['url'] === null,
    'FE-17: con contraseña de portal activa no se expone el enlace con contact_key.'
);
$fePortalOpen = new MockInvoiceNinjaTransport([], [], [
    ['id' => '1', 'settings' => ['enable_client_portal_password' => false]],
], ['CLI-PORTAL' => $fePortalClient]);
$fePortalOpenAccess = (new \OrigenSalud\Commercial\InvoiceNinjaGateway($fePortalOpen))
    ->clientPortalAccess('CLI-PORTAL', 'cliente@origen.test', 'https://billing.test');
$check(
    $fePortalOpenAccess['password_required'] === false
        && $fePortalOpenAccess['url'] === 'https://billing.test/client/key_login/portal_key_1234567890',
    'FE-18: sin contraseña de portal se usa el acceso directo por contact_key.'
);
$fePortalJson = new MockInvoiceNinjaTransport([], [], [
    ['id' => '1', 'settings' => '{"enable_client_portal_password":"1"}'],
], ['CLI-PORTAL' => $fePortalClient]);
$check(
    (new \OrigenSalud\Commercial\InvoiceNinjaGateway($fePortalJson))->clientPortalPasswordRequired('1') === true,
    'FE-19: la política de contraseña se interpreta también como JSON serializado.'
);

$feEnriched = \OrigenSalud\Commercial\ServiceRequestService::attachProducts(
    [
        ['code' => 'api.snomed', 'name' => 'SNOMED CT'],
        ['code' => 'sin.vinculo', 'name' => 'Sin vínculo'],
    ],
    $feByKey
);
$check(
    ($feEnriched[0]['product_matched'] ?? null) === true
        && $feEnriched[0]['product_price'] === 120.5
        && $feEnriched[0]['product_currency'] === 'USD'
        && ($feEnriched[1]['product_matched'] ?? null) === false
        && $feEnriched[1]['product_price'] === null
        && $feEnriched[1]['product_currency'] === null,
    'FE-15: sin coincidencia exacta el ítem queda sin precio ni moneda.'
);

$feDetail = [
    'request' => [
        'id' => 1,
        'reference' => 'SR-FE000001',
        'status' => 'under_review',
        'organization_name' => 'Clínica Ejemplo SRL',
        'requested_by_email' => 'compras@ejemplo.ar',
        'created_at' => '2026-12-02 10:00:00+00',
        'invoice_ninja_client_id' => '',
        'note' => 'Necesita integración con SNOMED CT.',
    ],
    'items' => $feEnriched,
    'events' => [],
];
$fePdfBytes = \OrigenSalud\Portal\Services\ServiceRequestPdf::render($feDetail, 'es-AR');
preg_match('/startxref\s+(\d+)/', $fePdfBytes, $feXref);
$feXrefOffset = (int) ($feXref[1] ?? -1);
$check(
    str_starts_with($fePdfBytes, '%PDF-1.4')
        && str_contains($fePdfBytes, '%%EOF')
        && $feXrefOffset > 0
        && substr($fePdfBytes, $feXrefOffset, 4) === 'xref'
        && str_contains($fePdfBytes, 'SR-FE000001'),
    'FE-16: el PDF generado tiene estructura válida y la referencia de la solicitud.'
);
$check(
    str_contains($fePdfBytes, '120,50 USD')
        && str_contains($fePdfBytes, 'Precio a consultar')
        && str_contains($fePdfBytes, mb_convert_encoding('Clínica', 'Windows-1252', 'UTF-8')),
    'FE-17: el PDF muestra precio con moneda, «Precio a consultar» y conserva las tildes.'
);

// ---------------------------------------------------------------------------
// SSO propio Origen Salud <-> FreeScout (módulo OrigenSaludSso).
// ---------------------------------------------------------------------------

$ssoSecret = str_repeat('k', 64);
$ssoAudience = 'freescout-soporte';
$ssoTicket = str_repeat('a', 64);
$ssoBody = (string) json_encode(['ticket' => $ssoTicket], JSON_UNESCAPED_SLASHES);
$ssoTimestamp = (string) time();
$ssoNonce = bin2hex(random_bytes(16));
$ssoSignature = \OrigenSalud\CustomerPortal\Services\SsoService::signPayload(
    $ssoTimestamp,
    $ssoNonce,
    $ssoAudience,
    $ssoBody,
    $ssoSecret
);
$ssoHeaders = [
    'x-origen-timestamp' => $ssoTimestamp,
    'x-origen-nonce' => $ssoNonce,
    'x-origen-audience' => $ssoAudience,
    'x-origen-signature' => $ssoSignature,
];
$ssoConfig = [
    'enabled' => true,
    'shared_secret' => $ssoSecret,
    'audience' => $ssoAudience,
    'ticket_ttl' => 60,
];
$ssoIdentity = [
    'user_id' => 7,
    'email' => 'cliente@ejemplo.ar',
    'full_name' => 'Cliente Ejemplo',
    'user_status' => 'active',
    'email_verified_at' => '2026-01-01 00:00:00+00',
    'organization_id' => 9,
    'organization_code' => 'cli-ejemplo',
    'organization_legal_name' => 'Clínica Ejemplo SRL',
    'organization_display_name' => 'Clínica Ejemplo',
    'organization_status' => 'active',
    'role_code' => 'organization_admin',
    'membership_status' => 'active',
    'permissions' => ['support.create'],
];
$ssoAudit = static function (?int $u, ?int $o, string $a, string $r, array $c = []): void {
};
$ssoConsumer = static function (string $th, string $aud, ?string $ip): ?array {
    return ['id' => 1, 'user_id' => 7, 'organization_id' => 9, 'audience' => 'freescout-soporte'];
};
$ssoResolver = static function (int $uid, int $oid) use ($ssoIdentity): ?array {
    return $ssoIdentity;
};

$ssoValid = \OrigenSalud\CustomerPortal\Services\SsoService::consumeSignedRequest(
    $ssoHeaders,
    $ssoBody,
    '203.0.113.10',
    $ssoConfig,
    static fn (string $nh, string $aud): bool => true,
    $ssoConsumer,
    $ssoResolver,
    $ssoAudit
);
$check(
    ($ssoValid['ok'] ?? false) === true
        && ($ssoValid['data']['aud'] ?? '') === $ssoAudience
        && ($ssoValid['data']['iss'] ?? '') === \OrigenSalud\CustomerPortal\Config::baseUrl()
        && ($ssoValid['data']['membership']['permissions'] ?? []) === ['support.create'],
    'SSO-1: una petición S2S firmada y vigente consume el ticket y devuelve identidad/permisos.'
);

$ssoBadSignatureHeaders = $ssoHeaders;
$ssoBadSignatureHeaders['x-origen-signature'] = str_repeat('0', 64);
$ssoBadSignature = \OrigenSalud\CustomerPortal\Services\SsoService::consumeSignedRequest(
    $ssoBadSignatureHeaders,
    $ssoBody,
    null,
    $ssoConfig,
    static fn (string $nh, string $aud): bool => true,
    $ssoConsumer,
    $ssoResolver,
    $ssoAudit
);
$check(
    ($ssoBadSignature['ok'] ?? true) === false && ($ssoBadSignature['error'] ?? '') === 'invalid_signature',
    'SSO-2: una firma HMAC inválida se rechaza con invalid_signature.'
);

$ssoExpiredHeaders = $ssoHeaders;
$ssoExpiredHeaders['x-origen-timestamp'] = (string) (time() - 120);
$ssoExpiredHeaders['x-origen-signature'] = \OrigenSalud\CustomerPortal\Services\SsoService::signPayload(
    $ssoExpiredHeaders['x-origen-timestamp'],
    $ssoNonce,
    $ssoAudience,
    $ssoBody,
    $ssoSecret
);
$ssoExpired = \OrigenSalud\CustomerPortal\Services\SsoService::consumeSignedRequest(
    $ssoExpiredHeaders,
    $ssoBody,
    null,
    $ssoConfig,
    static fn (string $nh, string $aud): bool => true,
    $ssoConsumer,
    $ssoResolver,
    $ssoAudit
);
$check(
    ($ssoExpired['ok'] ?? true) === false && ($ssoExpired['error'] ?? '') === 'timestamp_expired',
    'SSO-3: un timestamp fuera de la ventana de ±30 s se rechaza.'
);

$ssoWrongAudienceHeaders = $ssoHeaders;
$ssoWrongAudienceHeaders['x-origen-audience'] = 'otra-audiencia';
$ssoWrongAudience = \OrigenSalud\CustomerPortal\Services\SsoService::consumeSignedRequest(
    $ssoWrongAudienceHeaders,
    $ssoBody,
    null,
    $ssoConfig,
    static fn (string $nh, string $aud): bool => true,
    $ssoConsumer,
    $ssoResolver,
    $ssoAudit
);
$check(
    ($ssoWrongAudience['ok'] ?? true) === false && ($ssoWrongAudience['error'] ?? '') === 'invalid_audience',
    'SSO-4: una audiencia distinta a la configurada se rechaza.'
);

$ssoReplay = \OrigenSalud\CustomerPortal\Services\SsoService::consumeSignedRequest(
    $ssoHeaders,
    $ssoBody,
    null,
    $ssoConfig,
    static fn (string $nh, string $aud): bool => false,
    $ssoConsumer,
    $ssoResolver,
    $ssoAudit
);
$check(
    ($ssoReplay['ok'] ?? true) === false && ($ssoReplay['error'] ?? '') === 'replay_detected',
    'SSO-5: un nonce ya registrado se rechaza como replay.'
);

$ssoInvalidTicketBody = (string) json_encode(['ticket' => 'zz'], JSON_UNESCAPED_SLASHES);
$ssoInvalidTicketHeaders = $ssoHeaders;
$ssoInvalidTicketHeaders['x-origen-signature'] = \OrigenSalud\CustomerPortal\Services\SsoService::signPayload(
    $ssoTimestamp,
    $ssoNonce,
    $ssoAudience,
    $ssoInvalidTicketBody,
    $ssoSecret
);
$ssoInvalidTicket = \OrigenSalud\CustomerPortal\Services\SsoService::consumeSignedRequest(
    $ssoInvalidTicketHeaders,
    $ssoInvalidTicketBody,
    null,
    $ssoConfig,
    static fn (string $nh, string $aud): bool => true,
    $ssoConsumer,
    $ssoResolver,
    $ssoAudit
);
$check(
    ($ssoInvalidTicket['ok'] ?? true) === false && ($ssoInvalidTicket['error'] ?? '') === 'invalid_ticket_format',
    'SSO-6: un ticket con formato inválido se rechaza antes de tocar la base.'
);

$ssoInactive = \OrigenSalud\CustomerPortal\Services\SsoService::consumeSignedRequest(
    $ssoHeaders,
    $ssoBody,
    null,
    $ssoConfig,
    static fn (string $nh, string $aud): bool => true,
    $ssoConsumer,
    static fn (int $uid, int $oid): ?array => null,
    $ssoAudit
);
$check(
    ($ssoInactive['ok'] ?? true) === false && ($ssoInactive['error'] ?? '') === 'identity_inactive',
    'SSO-7: una identidad inactiva o membresía vencida se rechaza.'
);

$ssoNoPermission = \OrigenSalud\CustomerPortal\Services\SsoService::consumeSignedRequest(
    $ssoHeaders,
    $ssoBody,
    null,
    $ssoConfig,
    static fn (string $nh, string $aud): bool => true,
    $ssoConsumer,
    static function (int $uid, int $oid) use ($ssoIdentity): ?array {
        $ssoIdentity['permissions'] = ['docs.read'];
        return $ssoIdentity;
    },
    $ssoAudit
);
$check(
    ($ssoNoPermission['ok'] ?? true) === false && ($ssoNoPermission['error'] ?? '') === 'forbidden',
    'SSO-8: sin el permiso support.create el consumo se rechaza.'
);

$ssoServiceSource = (string) file_get_contents($root . '/portal-clientes/Services/SsoService.php');
$check(
    str_contains($ssoServiceSource, 'user_status')
        && str_contains($ssoServiceSource, '/api/sso/consume') === false
        && str_contains($ssoServiceSource, 'registerNonce')
        && str_contains($ssoServiceSource, 'consumeTicketAtomically'),
    'SSO-9: el emisor usa el estado real de la sesión y el consumo atómico con nonce.'
);

$ssoProviderSource = (string) file_get_contents($root . '/tools/freescout/modules/OrigenSaludSso/Providers/OrigenSaludSsoServiceProvider.php');
$ssoRoutesSource = (string) file_get_contents($root . '/tools/freescout/modules/OrigenSaludSso/Routes/web.php');
$ssoClientSource = (string) file_get_contents($root . '/tools/freescout/modules/OrigenSaludSso/Services/OrigenSsoClient.php');
$ssoControllerSource = (string) file_get_contents($root . '/tools/freescout/modules/OrigenSaludSso/Http/Controllers/SsoController.php');
$ssoTicketSource = (string) file_get_contents($root . '/tools/freescout/modules/OrigenSaludSso/Http/Controllers/TicketController.php');
$ssoResolverSource = (string) file_get_contents($root . '/tools/freescout/modules/OrigenSaludSso/Services/CustomerResolver.php');
$check(
    str_contains($ssoProviderSource, 'origensso.web')
        && !str_contains($ssoProviderSource, 'VerifyCsrfToken::class')
        && str_contains($ssoRoutesSource, "->middleware('origensso.web')")
        && str_contains($ssoControllerSource, 'isValidOrigin')
        && str_contains($ssoControllerSource, 'expected_origin'),
    'SSO-10: el callback evita el CSRF de FreeScout sin modificar el core y valida Origin/Referer.'
);
$check(
    str_contains($ssoClientSource, 'issuer_mismatch')
        && str_contains($ssoClientSource, 'hash_equals')
        && str_contains($ssoClientSource, 'CURLOPT_SSL_VERIFYPEER'),
    'SSO-11: el cliente S2S valida emisor/audiencia con comparación segura y exige TLS.'
);
$check(
    str_contains($ssoTicketSource, 'Conversation::create(')
        && str_contains($ssoTicketSource, 'Thread::createExtended(')
        && str_contains($ssoTicketSource, 'Thread::STATE_PUBLISHED')
        && str_contains($ssoTicketSource, 'formatBody(')
        && !str_contains($ssoTicketSource, 'new Conversation()')
        && !str_contains($ssoTicketSource, 'Conversation::STATUS_NO_CHANGE')
        && !str_contains($ssoTicketSource, 'Thread::STATUS_NO_CHANGE')
        && str_contains($ssoTicketSource, 'support.create'),
    'SSO-12: los tickets usan las APIs reales de FreeScout, el folder correcto y exigen support.create.'
);
$check(
    str_contains($ssoResolverSource, 'assertCustomerNotLinkedToAnotherOrganization')
        && str_contains($ssoResolverSource, 'Customer::create(')
        && str_contains($ssoResolverSource, 'IdentityConflictException'),
    'SSO-13: el resolver rechaza reutilizar un cliente vinculado a otra organización.'
);

$ssoTicketsView = (string) file_get_contents($root . '/tools/freescout/modules/OrigenSaludSso/Resources/views/tickets.blade.php');
$ssoTicketView = (string) file_get_contents($root . '/tools/freescout/modules/OrigenSaludSso/Resources/views/ticket.blade.php');
$check(
    !str_contains($ssoTicketsView, '{{ $conv->preview }}')
        && str_contains($ssoTicketView, '@if(in_array(\'support.create\'')
        && str_contains($ssoTicketView, 'getBodyWithFormatedLinks'),
    'SSO-15: el listado no filtra el preview (puede ser nota interna) y responder exige support.create.'
);

$ssoMigration = (string) file_get_contents($root . '/sql/10_portal_clientes/V13.001__sso_tickets.up.sql');
$ssoRollback = (string) file_get_contents($root . '/sql/10_portal_clientes/V13.001__sso_tickets.down.sql');
$check(
    str_contains($ssoMigration, 'sso_ticket')
        && str_contains($ssoMigration, 'sso_nonce')
        && str_contains($ssoMigration, 'GRANT')
        && str_contains($ssoRollback, 'DROP TABLE IF EXISTS os_customer.sso_nonce')
        && str_contains($ssoRollback, 'DROP TABLE IF EXISTS os_customer.sso_ticket'),
    'SSO-14: la migración crea tablas/grants y el rollback las elimina.'
);

// ---------------------------------------------------------------------------
// WhatsApp <-> Origen Salud <-> FreeScout (Fase 2).
// ---------------------------------------------------------------------------

require_once $root . '/portal/Config.php';
require_once $root . '/portal/Services/OpenWaClient.php';
require_once $root . '/portal/Services/FreeScoutWhatsAppGateway.php';

$openWaModuleDir = $root . '/tools/freescout/modules/OrigenSaludWhatsApp';
foreach ([
    'Support/Signature.php',
    'Support/Phone.php',
    'Support/EventId.php',
    'Services/ReplyClassifier.php',
    'Services/ReplyHook.php',
    'Services/InboundRequestValidator.php',
] as $moduleFile) {
    require_once $openWaModuleDir . '/' . $moduleFile;
}

use OrigenSalud\Portal\Config as PortalConfig;
use OrigenSalud\Portal\Services\FreeScoutWhatsAppGateway;
use OrigenSalud\Portal\Services\OpenWaClient;
use Modules\OrigenSaludWhatsApp\Services\InboundRequestValidator;
use Modules\OrigenSaludWhatsApp\Services\ReplyClassifier;
use Modules\OrigenSaludWhatsApp\Services\ReplyHook;
use Modules\OrigenSaludWhatsApp\Support\EventId;
use Modules\OrigenSaludWhatsApp\Support\Phone;
use Modules\OrigenSaludWhatsApp\Support\Signature;

$applyEnv = static function (array $pairs, callable $callback) {
    $backup = [];
    foreach (array_keys($pairs) as $key) {
        $backup[$key] = [
            'env' => array_key_exists($key, $_ENV) ? $_ENV[$key] : null,
            'server' => array_key_exists($key, $_SERVER) ? $_SERVER[$key] : null,
            'getenv' => getenv($key),
        ];
    }

    foreach ($pairs as $key => $value) {
        if ($value === null) {
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);
        } else {
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
            putenv($key . '=' . $value);
        }
    }

    try {
        return $callback();
    } finally {
        foreach ($backup as $key => $previous) {
            if ($previous['env'] === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $previous['env'];
            }

            if ($previous['server'] === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $previous['server'];
            }

            if ($previous['getenv'] === false) {
                putenv($key);
            } else {
                putenv($key . '=' . $previous['getenv']);
            }
        }
    }
};

$openWaBaseEnv = [
    'OPENWA_ENABLED' => 'true',
    'OPENWA_BASE_URL' => 'https://wa.example.test',
    'OPENWA_API_URL' => null,
    'OPENWA_API_KEY' => 'test-key',
    'OPENWA_SESSION_ID' => 'session-1',
    'OPENWA_TIMEOUT' => '10',
    'OPENWA_VERIFY_TLS' => 'true',
];

$configPrecedence = $applyEnv(array_merge($openWaBaseEnv, [
    'OPENWA_ENABLED' => null,
    'OPENWA_BASE_URL' => 'https://wa.example.test/api/',
    'OPENWA_API_URL' => 'https://legacy.example.test',
    'OPENWA_TIMEOUT' => '999',
    'OPENWA_VERIFY_TLS' => 'false',
]), static function (): array {
    return PortalConfig::openWa();
});
$check(
    $configPrecedence['base_url'] === 'https://wa.example.test'
        && $configPrecedence['url'] === 'https://wa.example.test'
        && $configPrecedence['enabled'] === true
        && $configPrecedence['timeout'] === 60
        && $configPrecedence['verify_tls'] === false,
    'WA-1: OPENWA_BASE_URL gana sobre OPENWA_API_URL, quita /api y respeta timeout/TLS.'
);

$configLegacy = $applyEnv(array_merge($openWaBaseEnv, [
    'OPENWA_ENABLED' => null,
    'OPENWA_BASE_URL' => '',
    'OPENWA_API_URL' => 'https://legacy.example.test/api',
]), static function (): array {
    return PortalConfig::openWa();
});
$check(
    $configLegacy['base_url'] === 'https://legacy.example.test'
        && $configLegacy['enabled'] === true,
    'WA-2: sin OPENWA_BASE_URL se conserva el comportamiento legacy.'
);

$configDisabled = $applyEnv(array_merge($openWaBaseEnv, [
    'OPENWA_ENABLED' => 'false',
]), static function (): array {
    return PortalConfig::openWa();
});
$check(
    $configDisabled['enabled'] === false,
    'WA-3: OPENWA_ENABLED=false desactiva aunque haya URL, key y sesión.'
);

$freeScoutConfig = $applyEnv([
    'FREESCOUT_WHATSAPP_ENABLED' => 'true',
    'FREESCOUT_WHATSAPP_BASE_URL' => 'https://soporte.example.test/',
    'FREESCOUT_WHATSAPP_SHARED_SECRET' => str_repeat('x', 64),
    'FREESCOUT_WHATSAPP_MAILBOX_ID' => '1',
    'FREESCOUT_WHATSAPP_DEFAULT_USER_ID' => '7',
    'FREESCOUT_WHATSAPP_WEBHOOK_PATH' => 'origen-whatsapp/inbound',
    'FREESCOUT_WHATSAPP_TIMEOUT' => '99',
], static function (): array {
    return PortalConfig::freeScoutWhatsApp();
});
$check(
    $freeScoutConfig['enabled'] === true
        && $freeScoutConfig['webhook_path'] === '/origen-whatsapp/inbound'
        && $freeScoutConfig['status_path'] === '/origen-whatsapp/status'
        && $freeScoutConfig['health_path'] === '/origen-whatsapp/health'
        && $freeScoutConfig['mailbox_id'] === 1
        && $freeScoutConfig['default_user_id'] === 7
        && $freeScoutConfig['timeout'] === 30,
    'WA-4: la configuración del gateway FreeScout normaliza rutas y límites.'
);

$healthOk = $applyEnv($openWaBaseEnv, static function (): array {
    return OpenWaClient::healthCheck(static function (): array {
        return ['ok' => true, 'status' => 200, 'body' => '{"status":"ok"}', 'error' => null];
    });
});
$check(
    $healthOk['ok'] === true && $healthOk['state'] === 'healthy',
    'WA-5: OpenWA health correcto se informa como healthy.'
);

$healthDisabled = $applyEnv(array_merge($openWaBaseEnv, ['OPENWA_ENABLED' => 'false']), static function (): array {
    return OpenWaClient::healthCheck(static function (): array {
        return ['ok' => true, 'status' => 200, 'body' => '{"status":"ok"}', 'error' => null];
    });
});
$check(
    $healthDisabled['ok'] === false && $healthDisabled['error'] === 'openwa_disabled',
    'WA-6: OpenWA deshabilitado no realiza peticiones y devuelve openwa_disabled.'
);

$sessionCapture = [];
$sessionStatus = $applyEnv($openWaBaseEnv, static function () use (&$sessionCapture): array {
    return OpenWaClient::getSessionStatus('', static function ($method, $url, $headers, $body, $timeout, $verifyTls) use (&$sessionCapture): array {
        $sessionCapture = compact('method', 'url', 'headers', 'body', 'timeout', 'verifyTls');

        return ['ok' => true, 'status' => 200, 'body' => '{"status":"CONNECTED"}', 'error' => null];
    });
});
$check(
    $sessionStatus['ok'] === true
        && $sessionStatus['state'] === 'connected'
        && $sessionCapture['method'] === 'GET'
        && str_ends_with($sessionCapture['url'], '/api/sessions/session-1/status')
        && in_array('X-API-Key: test-key', $sessionCapture['headers'], true),
    'WA-7: el estado de sesión usa /api/sessions/{id}/status con X-API-Key.'
);

$sendCapture = [];
$sendResult = $applyEnv($openWaBaseEnv, static function () use (&$sendCapture): array {
    return OpenWaClient::sendTextMessage('5491123456789', 'Hola', [], static function ($method, $url, $headers, $body, $timeout, $verifyTls) use (&$sendCapture): array {
        $sendCapture = compact('method', 'url', 'headers', 'body', 'timeout', 'verifyTls');

        return ['ok' => true, 'status' => 201, 'body' => '{"messageId":"m-1"}', 'error' => null];
    });
});
$sentPayload = json_decode((string) $sendCapture['body'], true);
$check(
    $sendResult['ok'] === true
        && $sendResult['accepted'] === true
        && $sendResult['state'] === OpenWaClient::STATE_ACCEPTED
        && $sendResult['state'] !== OpenWaClient::STATE_DELIVERED
        && $sendResult['message_id'] === 'm-1'
        && str_ends_with($sendCapture['url'], '/api/sessions/session-1/messages/send-text')
        && $sentPayload === ['chatId' => '5491123456789@c.us', 'text' => 'Hola'],
    'WA-8: HTTP 201 se interpreta como aceptado (no entregado) con payload {chatId,text}.'
);

$sendUnauthorized = $applyEnv($openWaBaseEnv, static function (): array {
    return OpenWaClient::sendTextMessage('5491123456789', 'Hola', [], static function (): array {
        return ['ok' => false, 'status' => 401, 'body' => '{}', 'error' => null];
    });
});
$check(
    $sendUnauthorized['ok'] === false && $sendUnauthorized['error'] === 'openwa_unauthorized',
    'WA-9: un 401 de OpenWA se normaliza como openwa_unauthorized.'
);

$sendServerError = $applyEnv($openWaBaseEnv, static function (): array {
    return OpenWaClient::sendTextMessage('5491123456789', 'Hola', [], static function (): array {
        return ['ok' => false, 'status' => 500, 'body' => '{"message":"boom"}', 'error' => null];
    });
});
$check(
    $sendServerError['ok'] === false && $sendServerError['error'] === 'openwa_rejected',
    'WA-10: un HTTP inesperado de OpenWA se normaliza sin filtrar el cuerpo.'
);

$sendTimeout = $applyEnv($openWaBaseEnv, static function (): array {
    return OpenWaClient::sendTextMessage('5491123456789', 'Hola', [], static function (): array {
        return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'timeout'];
    });
});
$check(
    $sendTimeout['ok'] === false && $sendTimeout['error'] === 'openwa_unreachable',
    'WA-11: un timeout de OpenWA se normaliza como openwa_unreachable.'
);

$missingKey = $applyEnv(array_merge($openWaBaseEnv, ['OPENWA_API_KEY' => '']), static function (): array {
    return OpenWaClient::getSessionStatus();
});
$check(
    $missingKey['ok'] === false && $missingKey['error'] === 'openwa_missing_api_key',
    'WA-12: sin API key no se intenta operar contra OpenWA.'
);

$check(
    OpenWaClient::normalizeChatId('11 2345-6789') === '541123456789@c.us'
        && OpenWaClient::normalizeChatId('5491123456789@c.us') === '5491123456789@c.us'
        && OpenWaClient::normalizeChatId('12345678901234567890@g.us') === '12345678901234567890@g.us'
        && OpenWaClient::normalizeChatId('123') === ''
        && OpenWaClient::mapAckState('delivered') === OpenWaClient::STATE_DELIVERED
        && OpenWaClient::mapAckState('desconocido') === OpenWaClient::STATE_ACCEPTED,
    'WA-13: chatIds y estados ack se normalizan de forma explícita.'
);

$gatewaySecret = str_repeat('g', 64);
$gatewayConfig = [
    'enabled' => true,
    'base_url' => 'https://soporte.example.test',
    'shared_secret' => $gatewaySecret,
    'webhook_path' => '/origen-whatsapp/inbound',
    'status_path' => '/origen-whatsapp/status',
    'health_path' => '/origen-whatsapp/health',
    'audience' => 'origen-whatsapp-v1',
    'timeout' => 5,
];
$gatewayInbound = [
    'event_id' => 'evt-2026-0001',
    'provider' => 'openwa',
    'direction' => 'inbound',
    'message_id' => 'wamid.1',
    'chat_id' => '5491123456789@c.us',
    'phone' => '5491123456789',
    'sender_name' => 'Cliente',
    'message_type' => 'text',
    'text' => 'Hola',
    'timestamp' => time(),
];

$gatewayCapture = [];
$gateway = new FreeScoutWhatsAppGateway(static function ($method, $url, $headers, $body, $timeout, $verifyTls) use (&$gatewayCapture): array {
    $gatewayCapture = compact('method', 'url', 'headers', 'body', 'timeout', 'verifyTls');

    return ['ok' => true, 'status' => 202, 'body' => '{"ok":true,"status":"accepted"}', 'error' => null];
}, $gatewayConfig);

$gatewayResult = $gateway->sendInboundMessage($gatewayInbound);
$gatewayHeaderMap = [];
foreach ($gatewayCapture['headers'] as $headerLine) {
    $parts = explode(':', $headerLine, 2);
    if (count($parts) === 2) {
        $gatewayHeaderMap[strtolower(trim($parts[0]))] = trim($parts[1]);
    }
}
$expectedGatewaySignature = FreeScoutWhatsAppGateway::signPayload(
    $gatewayHeaderMap['x-origen-timestamp'] ?? '',
    $gatewayHeaderMap['x-origen-nonce'] ?? '',
    $gatewayHeaderMap['x-origen-audience'] ?? '',
    (string) $gatewayCapture['body'],
    $gatewaySecret
);
$check(
    $gatewayResult['ok'] === true
        && $gatewayResult['status'] === 202
        && $gateway->configured() === true
        && $gatewayCapture['method'] === 'POST'
        && $gatewayCapture['url'] === 'https://soporte.example.test/origen-whatsapp/inbound'
        && ($gatewayHeaderMap['x-origen-signature'] ?? '') === $expectedGatewaySignature
        && !isset($gatewayHeaderMap['x-api-key'])
        && str_contains((string) $gatewayCapture['body'], '"event_id":"evt-2026-0001"'),
    'WA-14: el gateway firma el cuerpo exacto con HMAC y no envía credenciales de OpenWA.'
);

$gatewayHealthCapture = [];
$gatewayHealth = new FreeScoutWhatsAppGateway(static function ($method, $url, $headers, $body, $timeout, $verifyTls) use (&$gatewayHealthCapture): array {
    $gatewayHealthCapture = compact('method', 'url', 'headers', 'body', 'timeout', 'verifyTls');

    return ['ok' => true, 'status' => 200, 'body' => '{"ok":true}', 'error' => null];
}, $gatewayConfig);
$gatewayHealthResult = $gatewayHealth->healthCheck();
$gatewayHealthHeaders = [];
foreach ($gatewayHealthCapture['headers'] as $headerLine) {
    $parts = explode(':', $headerLine, 2);
    if (count($parts) === 2) {
        $gatewayHealthHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
    }
}
$check(
    $gatewayHealthResult['ok'] === true
        && $gatewayHealthCapture['method'] === 'GET'
        && $gatewayHealthCapture['body'] === null
        && $gatewayHealthCapture['url'] === 'https://soporte.example.test/origen-whatsapp/health'
        && ($gatewayHealthHeaders['x-origen-signature'] ?? '') === FreeScoutWhatsAppGateway::signPayload(
            $gatewayHealthHeaders['x-origen-timestamp'] ?? '',
            $gatewayHealthHeaders['x-origen-nonce'] ?? '',
            $gatewayHealthHeaders['x-origen-audience'] ?? '',
            '',
            $gatewaySecret
        ),
    'WA-15: healthCheck firma un GET con cuerpo vacío.'
);

$gatewayStatusResult = (new FreeScoutWhatsAppGateway(static function (): array {
    return ['ok' => true, 'status' => 202, 'body' => '{"ok":true}', 'error' => null];
}, $gatewayConfig))->updateMessageStatus([
    'event_id' => 'evt-status-1',
    'message_id' => 'm-1',
    'state' => 'delivered',
]);
$check(
    $gatewayStatusResult['ok'] === true && $gatewayStatusResult['status'] === 202,
    'WA-16: updateMessageStatus acepta estados del contrato.'
);

$gatewayInvalidPayload = (new FreeScoutWhatsAppGateway(static function (): array {
    throw new \RuntimeException('no debe llamarse');
}, $gatewayConfig))->sendInboundMessage(['provider' => 'openwa']);
$check(
    $gatewayInvalidPayload['ok'] === false && $gatewayInvalidPayload['error'] === 'invalid_payload',
    'WA-17: un payload entrante incompleto se rechaza antes de emitir la petición.'
);

$gatewayErrorCases = [
    ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'timeout', 'expected' => 'freescout_whatsapp_unreachable'],
    ['ok' => false, 'status' => 401, 'body' => '', 'error' => null, 'expected' => 'freescout_whatsapp_auth_failed'],
    ['ok' => false, 'status' => 409, 'body' => '', 'error' => null, 'expected' => 'freescout_whatsapp_replay_detected'],
    ['ok' => false, 'status' => 413, 'body' => '', 'error' => null, 'expected' => 'freescout_whatsapp_payload_too_large'],
    ['ok' => false, 'status' => 422, 'body' => '', 'error' => null, 'expected' => 'freescout_whatsapp_invalid_payload'],
    ['ok' => false, 'status' => 429, 'body' => '', 'error' => null, 'expected' => 'freescout_whatsapp_rate_limited'],
    ['ok' => false, 'status' => 500, 'body' => '', 'error' => null, 'expected' => 'freescout_whatsapp_remote_error'],
];
$gatewayErrorOk = true;
foreach ($gatewayErrorCases as $case) {
    $response = [
        'ok' => $case['ok'],
        'status' => $case['status'],
        'body' => $case['body'],
        'error' => $case['error'],
    ];
    $result = (new FreeScoutWhatsAppGateway(static function () use ($response): array {
        return $response;
    }, $gatewayConfig))->healthCheck();

    if (($result['error'] ?? null) !== $case['expected']) {
        $gatewayErrorOk = false;
    }
}
$check($gatewayErrorOk, 'WA-18: los errores HTTP/timeout del gateway se normalizan por categoría.');

$gatewayPathGuard = (new FreeScoutWhatsAppGateway(static function (): array {
    throw new \RuntimeException('no debe llamarse');
}, $gatewayConfig))->sendAuthenticatedRequest('GET', '/../etc/passwd');
$gatewayMethodGuard = (new FreeScoutWhatsAppGateway(static function (): array {
    throw new \RuntimeException('no debe llamarse');
}, $gatewayConfig))->sendAuthenticatedRequest('PUT', '/origen-whatsapp/health');
$check(
    $gatewayPathGuard['error'] === 'invalid_path'
        && $gatewayMethodGuard['error'] === 'invalid_method',
    'WA-19: el gateway rechaza rutas relativas y métodos no permitidos.'
);

$gatewayNotConfigured = (new FreeScoutWhatsAppGateway(static function (): array {
    return ['ok' => true, 'status' => 200, 'body' => '{}', 'error' => null];
}, array_merge($gatewayConfig, ['shared_secret' => 'corto'])))->healthCheck();
$check(
    $gatewayNotConfigured['error'] === 'freescout_whatsapp_not_configured',
    'WA-20: un secreto corto deja el gateway no configurado (fail closed).'
);

$signatureTimestamp = (string) time();
$signatureNonce = bin2hex(random_bytes(16));
$signatureAudience = 'origen-whatsapp-v1';
$signatureBody = '{"event_id":"evt-1"}';
$signatureValue = Signature::sign($signatureTimestamp, $signatureNonce, $signatureAudience, $signatureBody, $gatewaySecret);
$check(
    $signatureValue === hash_hmac('sha256', $signatureTimestamp . "\n" . $signatureNonce . "\n" . $signatureAudience . "\n" . $signatureBody, $gatewaySecret)
        && Signature::verify($signatureValue, $signatureTimestamp, $signatureNonce, $signatureAudience, $signatureBody, $gatewaySecret) === true
        && Signature::verify(str_repeat('0', 64), $signatureTimestamp, $signatureNonce, $signatureAudience, $signatureBody, $gatewaySecret) === false
        && Signature::verify($signatureValue, $signatureTimestamp, $signatureNonce, 'otra-audiencia', $signatureBody, $gatewaySecret) === false,
    'WA-21: la firma canónica del módulo coincide con el gateway y falla cerrado.'
);

$check(
    Phone::normalize('11 2345-6789') === '541123456789'
        && Phone::normalize('+54 9 11 2345-6789') === '5491123456789'
        && Phone::fromChatId('5491123456789@c.us') === '5491123456789'
        && Phone::isValidE164('5491123456789')
        && !Phone::isValidE164('012345'),
    'WA-22: teléfonos y chatIds se normalizan para asociar clientes por número.'
);

$uuid = EventId::uuidV4();
$check(
    EventId::isValid($uuid)
        && EventId::isValid('evt-2026-0001')
        && !EventId::isValid('../event'),
    'WA-23: los identificadores de evento son únicos y acotados.'
);

$classifyCases = [
    [['type' => 2, 'state' => 2, 'body' => 'Hola'], true, 'ok'],
    [['type' => 3, 'state' => 2, 'body' => 'Nota'], false, 'internal_note'],
    [['type' => 8, 'state' => 2, 'body' => 'chat'], false, 'system_message'],
    [['type' => 4, 'state' => 2, 'body' => 'line'], false, 'system_message'],
    [['type' => 2, 'state' => 1, 'body' => 'borrador'], false, 'draft'],
    [['type' => 2, 'state' => 2, 'body' => 'Hola', 'meta' => ['origen_wa_origin' => 1]], false, 'module_origin'],
    [['type' => 2, 'state' => 2, 'body' => '<p></p>'], false, 'empty'],
    [['type' => 1, 'state' => 2, 'body' => 'cliente'], false, 'not_public_reply'],
];
$classifyOk = true;
foreach ($classifyCases as [$descriptor, $expectedOk, $expectedReason]) {
    $verdict = ReplyClassifier::classify($descriptor);
    if ($verdict['ok'] !== $expectedOk || $verdict['reason'] !== $expectedReason) {
        $classifyOk = false;
    }
}
$check($classifyOk, 'WA-24: solo respuestas públicas de agente son elegibles para salida.');

$whatsAppChat = new class {
    public $channel = 'whatsapp';

    public function isChat(): bool
    {
        return true;
    }
};
$whatsAppNonChat = new class {
    public $channel = 'whatsapp';

    public function isChat(): bool
    {
        return false;
    }
};
$emailConversation = new class {
    public $channel = 'email';

    public function isChat(): bool
    {
        return false;
    }
};
$check(
    ReplyHook::skipSendReply(false, $whatsAppChat) === false
        && ReplyHook::skipSendReply(false, $whatsAppNonChat) === true
        && ReplyHook::skipSendReply(false, $emailConversation) === false
        && ReplyHook::skipSendReply(true, $emailConversation) === true,
    'WA-25: el filtro de supresión nunca corta el chat de WhatsApp y protege el correo.'
);

$inboundSecret = str_repeat('i', 64);
$inboundAudience = 'origen-whatsapp-v1';
$inboundConfig = [
    'enabled' => true,
    'shared_secret' => $inboundSecret,
    'audience' => $inboundAudience,
    'timestamp_window' => 120,
    'max_body_bytes' => 4096,
    'allowed_message_types' => ['text'],
];
$inboundPayload = [
    'event_id' => 'evt-inbound-1',
    'provider' => 'openwa',
    'direction' => 'inbound',
    'message_id' => 'wamid.1',
    'chat_id' => '5491123456789@c.us',
    'phone' => '5491123456789',
    'sender_name' => 'Cliente',
    'message_type' => 'text',
    'text' => 'Hola',
    'timestamp' => time(),
];
$buildSigned = static function (array $payload, array $overrides = []) use ($inboundSecret, $inboundAudience): array {
    $rawBody = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $timestamp = $overrides['timestamp'] ?? (string) time();
    $nonce = $overrides['nonce'] ?? bin2hex(random_bytes(16));
    $audience = $overrides['audience'] ?? $inboundAudience;
    $signature = $overrides['signature'] ?? Signature::sign($timestamp, $nonce, $audience, $rawBody, $inboundSecret);

    return [
        'raw' => $rawBody,
        'headers' => [
            'x-origen-timestamp' => $timestamp,
            'x-origen-nonce' => $nonce,
            'x-origen-audience' => $audience,
            'x-origen-signature' => $signature,
        ],
    ];
};
$validatorFor = static function (array $overrides = [], ?callable $nonceRegistrar = null, ?callable $eventRegistrar = null) use ($inboundConfig): InboundRequestValidator {
    return new InboundRequestValidator(
        array_merge($inboundConfig, $overrides),
        $nonceRegistrar ?? static fn (string $hash): bool => true,
        $eventRegistrar ?? static fn (string $hash): bool => true
    );
};

$signed = $buildSigned($inboundPayload);
$inboundValid = $validatorFor()->validate($signed['headers'], $signed['raw']);
$check(
    $inboundValid['ok'] === true
        && $inboundValid['status'] === 202
        && ($inboundValid['payload']['phone'] ?? '') === '5491123456789'
        && $inboundValid['duplicate'] === false,
    'WA-26: un inbound firmado y válido se acepta sin persistir conversaciones.'
);

$invalidSignature = $validatorFor()->validate(
    $buildSigned($inboundPayload, ['signature' => str_repeat('0', 64)])['headers'],
    $signed['raw']
);
$check(
    $invalidSignature['ok'] === false && $invalidSignature['status'] === 401 && $invalidSignature['error'] === 'invalid_signature',
    'WA-27: una firma HMAC incorrecta se rechaza con 401.'
);

$expiredTimestamp = (string) (time() - 3600);
$expiredSigned = $buildSigned($inboundPayload, ['timestamp' => $expiredTimestamp]);
$expiredResult = $validatorFor()->validate($expiredSigned['headers'], $expiredSigned['raw']);
$check(
    $expiredResult['ok'] === false && $expiredResult['error'] === 'timestamp_expired',
    'WA-28: un timestamp vencido se rechaza aunque la firma sea correcta.'
);

$wrongAudience = $buildSigned($inboundPayload, ['audience' => 'otra-audiencia']);
$wrongAudienceResult = $validatorFor()->validate($wrongAudience['headers'], $wrongAudience['raw']);
$check(
    $wrongAudienceResult['ok'] === false && $wrongAudienceResult['status'] === 403 && $wrongAudienceResult['error'] === 'invalid_audience',
    'WA-29: una audiencia distinta se rechaza con 403.'
);

$replaySigned = $buildSigned($inboundPayload, ['nonce' => bin2hex(random_bytes(16))]);
$replayResult = $validatorFor([], static fn (string $hash): bool => false)->validate($replaySigned['headers'], $replaySigned['raw']);
$check(
    $replayResult['ok'] === false && $replayResult['status'] === 409 && $replayResult['error'] === 'replay_detected',
    'WA-30: un nonce repetido se rechaza como replay.'
);

$duplicateSigned = $buildSigned($inboundPayload);
$duplicateResult = $validatorFor([], null, static fn (string $hash): bool => false)->validate($duplicateSigned['headers'], $duplicateSigned['raw']);
$check(
    $duplicateResult['ok'] === true && $duplicateResult['duplicate'] === true && $duplicateResult['status'] === 200,
    'WA-31: un event_id repetido se reconoce sin reprocesar.'
);

$invalidRaw = '{"event_id":';
$invalidTimestamp = (string) time();
$invalidNonce = bin2hex(random_bytes(16));
$invalidHeaders = [
    'x-origen-timestamp' => $invalidTimestamp,
    'x-origen-nonce' => $invalidNonce,
    'x-origen-audience' => $inboundAudience,
    'x-origen-signature' => Signature::sign($invalidTimestamp, $invalidNonce, $inboundAudience, $invalidRaw, $inboundSecret),
];
$invalidJsonResult = $validatorFor()->validate($invalidHeaders, $invalidRaw);
$check(
    $invalidJsonResult['ok'] === false && $invalidJsonResult['status'] === 400 && $invalidJsonResult['error'] === 'invalid_json',
    'WA-32: un cuerpo no JSON se rechaza con 400.'
);

$tooLargeResult = $validatorFor()->validate(
    ['x-origen-timestamp' => (string) time(), 'x-origen-nonce' => bin2hex(random_bytes(16)), 'x-origen-audience' => $inboundAudience, 'x-origen-signature' => str_repeat('0', 64)],
    str_repeat('a', 5000)
);
$check(
    $tooLargeResult['ok'] === false && $tooLargeResult['status'] === 413 && $tooLargeResult['error'] === 'payload_too_large',
    'WA-33: un cuerpo mayor al límite se rechaza con 413.'
);

$mismatchPayload = $inboundPayload;
$mismatchPayload['phone'] = '5491100000000';
$mismatchSigned = $buildSigned($mismatchPayload);
$mismatchResult = $validatorFor()->validate($mismatchSigned['headers'], $mismatchSigned['raw']);
$check(
    $mismatchResult['ok'] === false
        && $mismatchResult['status'] === 422
        && (($mismatchResult['payload']['phone'] ?? '') === 'chat_mismatch'),
    'WA-34: teléfono y chatId deben coincidir.'
);

$groupPayload = $inboundPayload;
$groupPayload['chat_id'] = '5491123456789@g.us';
$groupSigned = $buildSigned($groupPayload);
$groupResult = $validatorFor()->validate($groupSigned['headers'], $groupSigned['raw']);
$check(
    $groupResult['ok'] === false
        && (($groupResult['payload']['chat_id'] ?? '') === 'unsupported_group'),
    'WA-35: los grupos de WhatsApp quedan fuera del alcance de esta fase.'
);

$unsupportedPayload = $inboundPayload;
$unsupportedPayload['message_type'] = 'image';
$unsupportedSigned = $buildSigned($unsupportedPayload);
$unsupportedResult = $validatorFor()->validate($unsupportedSigned['headers'], $unsupportedSigned['raw']);
$check(
    $unsupportedResult['ok'] === false
        && (($unsupportedResult['payload']['message_type'] ?? '') === 'unsupported'),
    'WA-36: los tipos de mensaje no soportados se rechazan.'
);

$disabledSigned = $buildSigned($inboundPayload);
$disabledResult = $validatorFor(['enabled' => false])->validate($disabledSigned['headers'], $disabledSigned['raw']);
$check(
    $disabledResult['ok'] === false && $disabledResult['status'] === 503 && $disabledResult['error'] === 'integration_disabled',
    'WA-37: la integración deshabilitada responde 503 sin procesar.'
);

$misconfiguredSigned = $buildSigned($inboundPayload);
$misconfiguredResult = $validatorFor(['shared_secret' => ''])->validate($misconfiguredSigned['headers'], $misconfiguredSigned['raw']);
$check(
    $misconfiguredResult['ok'] === false && $misconfiguredResult['status'] === 503 && $misconfiguredResult['error'] === 'integration_misconfigured',
    'WA-38: sin secreto compartido el endpoint falla cerrado.'
);

$openWaClientSource = (string) file_get_contents($root . '/portal/Services/OpenWaClient.php');
$gatewaySource = (string) file_get_contents($root . '/portal/Services/FreeScoutWhatsAppGateway.php');
$configSourceWa = (string) file_get_contents($root . '/portal/Config.php');
$check(
    str_contains($openWaClientSource, '/api/health')
        && str_contains($openWaClientSource, '/api/sessions/')
        && str_contains($openWaClientSource, '/messages/send-text')
        && str_contains($openWaClientSource, "'X-API-Key: '")
        && str_contains($openWaClientSource, 'public static function healthCheck')
        && str_contains($openWaClientSource, 'public static function getSessionStatus')
        && str_contains($openWaClientSource, 'public static function sendTextMessage')
        && str_contains($openWaClientSource, 'public static function normalizeChatId')
        && str_contains($openWaClientSource, 'public static function configured')
        && str_contains($openWaClientSource, 'public static function notify'),
    'WA-39: el cliente OpenWA expone el contrato real v0.36.0 y mantiene notify().'
);
$check(
    str_contains($gatewaySource, 'hash_hmac')
        && str_contains($gatewaySource, 'X-Origen-Timestamp')
        && str_contains($gatewaySource, 'X-Origen-Nonce')
        && str_contains($gatewaySource, 'X-Origen-Audience')
        && str_contains($gatewaySource, 'X-Origen-Signature')
        && str_contains($gatewaySource, 'sendInboundMessage')
        && str_contains($gatewaySource, 'updateMessageStatus')
        && str_contains($gatewaySource, 'healthCheck')
        && str_contains($gatewaySource, 'sendAuthenticatedRequest'),
    'WA-40: el gateway Origen->FreeScout implementa HMAC y los métodos del contrato.'
);
$check(
    str_contains($configSourceWa, 'OPENWA_BASE_URL')
        && str_contains($configSourceWa, 'OPENWA_API_URL')
        && str_contains($configSourceWa, 'function freeScoutWhatsApp')
        && str_contains($configSourceWa, "'status_path'")
        && str_contains($configSourceWa, "'health_path'"),
    'WA-41: la configuración separa OpenWA (precedencia) y el gateway FreeScout.'
);

$modulePhpSource = '';
$moduleIterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($openWaModuleDir, FilesystemIterator::SKIP_DOTS)
);
foreach ($moduleIterator as $moduleFileInfo) {
    if ($moduleFileInfo->isFile() && $moduleFileInfo->getExtension() === 'php') {
        $modulePhpSource .= (string) file_get_contents($moduleFileInfo->getPathname());
    }
}
$moduleProviderSource = (string) file_get_contents($openWaModuleDir . '/Providers/OrigenSaludWhatsAppServiceProvider.php');
$moduleRoutesSource = (string) file_get_contents($openWaModuleDir . '/Routes/web.php');
$moduleInboundSource = (string) file_get_contents($openWaModuleDir . '/Http/Controllers/InboundController.php');
$moduleAdminView = (string) file_get_contents($openWaModuleDir . '/Resources/views/admin.blade.php');

$check(
    str_contains($moduleProviderSource, "addFilter('channels.list'")
        && str_contains($moduleProviderSource, "addFilter('channel.name'")
        && str_contains($moduleProviderSource, "addAction('menu.manage.append'")
        && str_contains($moduleProviderSource, "addAction('chat_conversation.send_reply'")
        && str_contains($moduleProviderSource, "addFilter('conversation.skip_send_reply_to_customer'"),
    'WA-42: el provider registra canal, menú y hooks de respuesta verificados.'
);
$check(
    str_contains($moduleRoutesSource, "Route::post('/inbound'")
        && str_contains($moduleRoutesSource, "Route::post('/status'")
        && str_contains($moduleRoutesSource, "Route::get('/health'")
        && str_contains($moduleRoutesSource, "->middleware('open')")
        && str_contains($moduleRoutesSource, "'roles' => ['admin']")
        && str_contains($moduleRoutesSource, "'middleware' => ['web', 'auth', 'roles']"),
    'WA-43: endpoints S2S abiertos sin sesión y admin protegido por auth+rol.'
);
$check(
    !str_contains($modulePhpSource, 'OPENWA_API_KEY')
        && !str_contains($modulePhpSource, 'OPENWA_SESSION_ID')
        && !str_contains($modulePhpSource, 'OPENWA_WEBHOOK_SECRET')
        && !str_contains($modulePhpSource, 'X-API-Key')
        && !str_contains($modulePhpSource, '/api/sessions/')
        && !str_contains($modulePhpSource, 'send-text'),
    'WA-44: el módulo no contiene credenciales ni llamadas directas a OpenWA.'
);
$check(
    !str_contains($moduleAdminView, 'shared_secret')
        && !str_contains($moduleAdminView, 'OPENWA_API_KEY')
        && !str_contains($moduleAdminView, 'OPENWA_SESSION_ID')
        && str_contains($moduleAdminView, 'secretConfigured')
        && str_contains($moduleAdminView, 'recentErrors'),
    'WA-45: la pantalla admin solo muestra estado, sin secretos ni credenciales.'
);

$envExampleSource = (string) file_get_contents($root . '/.env.example');
$requiredEnvVars = [
    'OPENWA_ENABLED', 'OPENWA_BASE_URL', 'OPENWA_SESSION_ID', 'OPENWA_API_KEY',
    'OPENWA_WEBHOOK_SECRET', 'OPENWA_TIMEOUT', 'OPENWA_VERIFY_TLS',
    'FREESCOUT_WHATSAPP_ENABLED', 'FREESCOUT_WHATSAPP_BASE_URL', 'FREESCOUT_WHATSAPP_SHARED_SECRET',
    'FREESCOUT_WHATSAPP_MAILBOX_ID', 'FREESCOUT_WHATSAPP_DEFAULT_USER_ID',
    'FREESCOUT_WHATSAPP_WEBHOOK_PATH', 'FREESCOUT_WHATSAPP_TIMEOUT',
    'OPENWA_API_URL', 'WHATSAPP_NOTIFY_TO',
];
$envVarsOk = true;
foreach ($requiredEnvVars as $envVar) {
    if (preg_match('/^' . preg_quote($envVar, '/') . '=/m', $envExampleSource) !== 1) {
        $envVarsOk = false;
    }
}
$check($envVarsOk, 'WA-46: .env.example documenta las variables nuevas y las legacy sin valores reales.');

$check(
    is_file($root . '/docs/implementation/implementacion-whatsapp-fase-2.md')
        && is_file($openWaModuleDir . '/README.md'),
    'WA-47: la implementación y el README del módulo están documentados.'
);

// ---------------------------------------------------------------------------
// Receptor de webhooks de OpenWA (Fase 3, solo aceptación e idempotencia).
// ---------------------------------------------------------------------------

$webhookSecret = str_repeat('w', 64);
$webhookDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'origen-openwa-webhook-' . getmypid() . '-' . bin2hex(random_bytes(4));
$webhookStore = new \OrigenSalud\Api\Services\WebhookIdempotencyStore($webhookDir, 3600);
$webhookConfig = [
    'enabled' => true,
    'secret' => $webhookSecret,
    'max_body_bytes' => 4096,
];
$webhookService = new \OrigenSalud\Api\Services\OpenWaWebhookService($webhookConfig, $webhookStore);
$openWaSign = static fn (string $raw, string $secret): string => 'sha256=' . hash_hmac('sha256', $raw, $secret);
$deliveryFor = static function (array $overrides = []) use ($webhookSecret, $openWaSign): array {
    $payload = [
        'event' => 'message.received',
        'timestamp' => gmdate('c'),
        'sessionId' => '12077936-b7f0-4ac6-9a7c-36d9d9273eb3',
        'idempotencyKey' => 'idem-' . bin2hex(random_bytes(8)),
        'deliveryId' => \Modules\OrigenSaludWhatsApp\Support\EventId::uuidV4(),
        'data' => ['message' => ['id' => 'wamid.1', 'chatId' => '5491123456789@c.us']],
    ];
    $payload = array_replace($payload, $overrides);
    $raw = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return [
        'payload' => $payload,
        'raw' => $raw,
        'signature' => $openWaSign($raw, $webhookSecret),
    ];
};

$acceptedDelivery = $deliveryFor();
$acceptedResult = $webhookService->receive($acceptedDelivery['raw'], $acceptedDelivery['signature'], 'application/json');
$check(
    $acceptedResult['ok'] === true
        && $acceptedResult['status'] === 202
        && $acceptedResult['event'] === 'message.received'
        && $acceptedResult['duplicate'] === false,
    'WA-48: un webhook de OpenWA firmado se acepta con 202 sin persistir conversaciones.'
);

$invalidSignatureResult = $webhookService->receive(
    $acceptedDelivery['raw'],
    'sha256=' . str_repeat('0', 64),
    'application/json'
);
$check(
    $invalidSignatureResult['ok'] === false
        && $invalidSignatureResult['status'] === 401
        && $invalidSignatureResult['error'] === 'invalid_signature',
    'WA-49: una firma HMAC distinta se rechaza con 401.'
);

$missingSignatureResult = $webhookService->receive($acceptedDelivery['raw'], null, 'application/json');
$check(
    $missingSignatureResult['ok'] === false
        && $missingSignatureResult['status'] === 401
        && $missingSignatureResult['error'] === 'invalid_signature',
    'WA-50: un webhook sin X-OpenWA-Signature se rechaza con 401.'
);

$malformedRaw = '{"event":';
$malformedResult = $webhookService->receive($malformedRaw, $openWaSign($malformedRaw, $webhookSecret), 'application/json');
$jsonArrayRaw = '[]';
$jsonArrayResult = $webhookService->receive($jsonArrayRaw, $openWaSign($jsonArrayRaw, $webhookSecret), 'application/json');
$check(
    $malformedResult['status'] === 400
        && $malformedResult['error'] === 'invalid_json'
        && $jsonArrayResult['status'] === 400
        && $jsonArrayResult['error'] === 'invalid_json',
    'WA-51: un cuerpo no JSON o que no es un objeto se rechaza con 400.'
);

$tooLargeRaw = str_repeat('a', 5000);
$tooLargeWebhook = $webhookService->receive($tooLargeRaw, $openWaSign($tooLargeRaw, $webhookSecret), 'application/json');
$check(
    $tooLargeWebhook['ok'] === false
        && $tooLargeWebhook['status'] === 413
        && $tooLargeWebhook['error'] === 'payload_too_large',
    'WA-52: un cuerpo mayor a OPENWA_WEBHOOK_MAX_BYTES se rechaza con 413.'
);

$missingKeyRaw = (string) json_encode([
    'event' => 'message.received',
    'timestamp' => gmdate('c'),
    'sessionId' => 's',
    'deliveryId' => 'd',
    'data' => [],
]);
$missingKeyResult = $webhookService->receive($missingKeyRaw, $openWaSign($missingKeyRaw, $webhookSecret), 'application/json');
$invalidEventRaw = (string) json_encode([
    'event' => '../event',
    'idempotencyKey' => 'idem-x',
    'data' => [],
]);
$invalidEventResult = $webhookService->receive($invalidEventRaw, $openWaSign($invalidEventRaw, $webhookSecret), 'application/json');
$check(
    $missingKeyResult['status'] === 400
        && $missingKeyResult['error'] === 'invalid_payload'
        && $invalidEventResult['status'] === 400
        && $invalidEventResult['error'] === 'invalid_payload',
    'WA-53: eventos sin idempotencyKey o con nombre inválido se rechazan con 400.'
);

$duplicateDelivery = $deliveryFor();
$firstDuplicate = $webhookService->receive($duplicateDelivery['raw'], $duplicateDelivery['signature'], 'application/json');
$secondDuplicate = $webhookService->receive($duplicateDelivery['raw'], $duplicateDelivery['signature'], 'application/json');
$check(
    $firstDuplicate['status'] === 202
        && $firstDuplicate['duplicate'] === false
        && $secondDuplicate['status'] === 200
        && $secondDuplicate['duplicate'] === true,
    'WA-54: un idempotencyKey repetido se reconoce sin reprocesar.'
);

$testDelivery = $deliveryFor(['event' => 'test']);
$testResult = $webhookService->receive($testDelivery['raw'], $testDelivery['signature'], 'application/json; charset=utf-8');
$check(
    $testResult['ok'] === true && $testResult['status'] === 202 && $testResult['event'] === 'test',
    'WA-55: el evento test del botón Probar de OpenWA se acepta con 202.'
);

$misconfiguredResult = (new \OrigenSalud\Api\Services\OpenWaWebhookService([
    'enabled' => true,
    'secret' => '',
    'max_body_bytes' => 4096,
]))->receive($acceptedDelivery['raw'], $acceptedDelivery['signature'], 'application/json');
$disabledResult = (new \OrigenSalud\Api\Services\OpenWaWebhookService([
    'enabled' => false,
    'secret' => $webhookSecret,
    'max_body_bytes' => 4096,
]))->receive($acceptedDelivery['raw'], $acceptedDelivery['signature'], 'application/json');
$check(
    $misconfiguredResult['status'] === 503
        && $misconfiguredResult['error'] === 'integration_misconfigured'
        && $disabledResult['status'] === 503
        && $disabledResult['error'] === 'integration_disabled',
    'WA-56: sin secreto o deshabilitado el receptor falla cerrado con 503.'
);

$wrongContentType = $deliveryFor();
$wrongContentTypeResult = $webhookService->receive($wrongContentType['raw'], $wrongContentType['signature'], 'text/plain');
$check(
    $wrongContentTypeResult['status'] === 415
        && $wrongContentTypeResult['error'] === 'unsupported_media_type',
    'WA-57: un Content-Type distinto de application/json se rechaza con 415.'
);

$check(
    \OrigenSalud\Api\Services\OpenWaWebhookSignature::verify($acceptedDelivery['raw'], $acceptedDelivery['signature'], $webhookSecret) === true
        && \OrigenSalud\Api\Services\OpenWaWebhookSignature::verify($acceptedDelivery['raw'], substr($acceptedDelivery['signature'], 7), $webhookSecret) === false
        && \OrigenSalud\Api\Services\OpenWaWebhookSignature::verify($acceptedDelivery['raw'], $acceptedDelivery['signature'], 'otro-secreto') === false
        && \OrigenSalud\Api\Services\OpenWaWebhookSignature::verify($acceptedDelivery['raw'], null, $webhookSecret) === false,
    'WA-58: la firma exige el prefijo sha256= y falla cerrado con secreto distinto.'
);

$apiIndexSource = (string) file_get_contents($root . '/api/index.php');
$webhookControllerSource = (string) file_get_contents($root . '/api/controllers/OpenWaWebhookController.php');
$webhookServiceSource = (string) file_get_contents($root . '/api/services/OpenWaWebhookService.php');
$webhookSignatureSource = (string) file_get_contents($root . '/api/services/OpenWaWebhookSignature.php');
$webhookRoutePosition = strpos($apiIndexSource, "'/v1/integrations/openwa/webhook'");
$apiKeyPosition = strpos($apiIndexSource, "if (str_starts_with(\$path, '/v1/')");
$check(
    $webhookRoutePosition !== false
        && $apiKeyPosition !== false
        && $webhookRoutePosition < $apiKeyPosition
        && str_contains($apiIndexSource, 'OpenWaWebhookController')
        && str_contains($apiIndexSource, "'POST, OPTIONS'")
        && str_contains($webhookControllerSource, 'rawBody()')
        && str_contains($webhookControllerSource, "header('x-openwa-signature')")
        && str_contains($webhookSignatureSource, 'hash_equals')
        && !str_contains($webhookControllerSource, 'ApiKeyAuthenticator')
        && !str_contains($webhookServiceSource, 'Conversation::')
        && !str_contains($webhookServiceSource, 'PDO'),
    'WA-59: el receptor va antes de la API Key, usa el cuerpo crudo y no persiste conversaciones.'
);

$check(
    str_contains($configSourceWa, 'function openWaWebhook')
        && str_contains($configSourceWa, 'OPENWA_WEBHOOK_MAX_BYTES')
        && str_contains($configSourceWa, 'OPENWA_WEBHOOK_IDEMPOTENCY_TTL')
        && str_contains($configSourceWa, 'OPENWA_WEBHOOK_IDEMPOTENCY_DIR'),
    'WA-60: la configuración del receptor reutiliza OPENWA_WEBHOOK_SECRET y acota tamaño/TTL.'
);

$check(
    str_contains($envExampleSource, 'OPENWA_WEBHOOK_ENABLED')
        && str_contains($envExampleSource, 'OPENWA_WEBHOOK_MAX_BYTES')
        && str_contains($envExampleSource, 'OPENWA_WEBHOOK_IDEMPOTENCY_TTL'),
    'WA-61: .env.example documenta las variables del receptor sin valores reales.'
);

$hadWebhookSecretEnv = array_key_exists('OPENWA_WEBHOOK_SECRET', $_ENV);
$previousWebhookSecretEnv = $_ENV['OPENWA_WEBHOOK_SECRET'] ?? null;
$_ENV['OPENWA_WEBHOOK_SECRET'] = $webhookSecret;
$webhookConfigFromEnv = PortalConfig::openWaWebhook();
if ($hadWebhookSecretEnv) {
    $_ENV['OPENWA_WEBHOOK_SECRET'] = $previousWebhookSecretEnv;
} else {
    unset($_ENV['OPENWA_WEBHOOK_SECRET']);
}
$check(
    $webhookConfigFromEnv['secret'] === $webhookSecret
        && $webhookConfigFromEnv['max_body_bytes'] === 1048576
        && $webhookConfigFromEnv['idempotency_ttl'] === 86400
        && $webhookConfigFromEnv['enabled'] === true
        && str_contains($webhookConfigFromEnv['idempotency_dir'], 'var')
        && !str_contains($webhookConfigFromEnv['idempotency_dir'], DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'var'),
    'WA-62: Config::openWaWebhook reutiliza el secreto y deja la idempotencia fuera del DocumentRoot.'
);

$check(
    is_file($root . '/docs/implementation/implementacion-whatsapp-fase-3-receptor-openwa.md'),
    'WA-63: la fase 3 del receptor está documentada.'
);

foreach (glob($webhookDir . DIRECTORY_SEPARATOR . '*') ?: [] as $webhookTempFile) {
    @unlink($webhookTempFile);
}
@rmdir($webhookDir);

// ---------------------------------------------------------------------------
// SEO Fase 1 y 2: indexación, canónicas, idiomas y 404 reales.
// ---------------------------------------------------------------------------

require_once $root . '/portal/i18n/I18n.php';

// Alias y rutas localizadas: la base de los 301 y de los canonical.
$check(\OrigenSalud\Web\I18n::canonical('es') === 'es-AR', 'SEO: el alias es debe resolver a es-AR.');
$check(\OrigenSalud\Web\I18n::canonical('pt') === 'pt-BR', 'SEO: el alias pt debe resolver a pt-BR.');
$check(\OrigenSalud\Web\I18n::canonical('EN') === 'en', 'SEO: el idioma debe resolverse sin distinguir mayúsculas.');
$check(\OrigenSalud\Web\I18n::canonical('fr') === null, 'SEO: un idioma no soportado no debe resolver.');
$check(
    \OrigenSalud\Web\I18n::localizedPath('en', '/docs') === '/en/docs'
        && \OrigenSalud\Web\I18n::localizedPath('es-AR', '/') === '/es-AR/',
    'SEO: las rutas canónicas deben llevar el prefijo del idioma.'
);
$check(
    \OrigenSalud\Web\I18n::localizedPath('pt-BR', '/es-AR/uvr') === '/pt-BR/uvr',
    'SEO: localizedPath no debe duplicar un prefijo de idioma ya presente.'
);

// Entrada única determinista: cookie explícita > Accept-Language > default.
$savedHeader = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null;
$savedCookie = $_COOKIE[\OrigenSalud\Web\I18n::COOKIE_NAME] ?? null;
$savedDefault = $_ENV['WEB_DEFAULT_LOCALE'] ?? null;
unset($_COOKIE[\OrigenSalud\Web\I18n::COOKIE_NAME]);
$_ENV['WEB_DEFAULT_LOCALE'] = 'es-AR';
$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en-US,en;q=0.9';
$check(\OrigenSalud\Web\I18n::resolveEntry() === 'en', 'SEO: / debe respetar Accept-Language en inglés.');
$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'pt-BR,pt;q=0.9';
$check(\OrigenSalud\Web\I18n::resolveEntry() === 'pt-BR', 'SEO: / debe respetar Accept-Language en portugués.');
unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
$check(\OrigenSalud\Web\I18n::resolveEntry() === 'es-AR', 'SEO: / debe caer al idioma por defecto sin preferencias.');
$_COOKIE[\OrigenSalud\Web\I18n::COOKIE_NAME] = 'pt';
$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en-US';
$check(\OrigenSalud\Web\I18n::resolveEntry() === 'pt-BR', 'SEO: la cookie explícita debe ganar sobre Accept-Language.');
if ($savedHeader === null) {
    unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
} else {
    $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $savedHeader;
}
if ($savedCookie === null) {
    unset($_COOKIE[\OrigenSalud\Web\I18n::COOKIE_NAME]);
} else {
    $_COOKIE[\OrigenSalud\Web\I18n::COOKIE_NAME] = $savedCookie;
}
if ($savedDefault === null) {
    unset($_ENV['WEB_DEFAULT_LOCALE']);
} else {
    $_ENV['WEB_DEFAULT_LOCALE'] = $savedDefault;
}

$seoRouterSource = (string) file_get_contents($root . '/portal/Router.php');
$check(
    str_contains($seoRouterSource, "if (\$path === '/docs' || \$path === '/docs/')")
        && str_contains($seoRouterSource, "redirectLegacyPage('/docs')")
        && str_contains($seoRouterSource, "if (\$path === '/uvr' || \$path === '/uvr/')")
        && str_contains($seoRouterSource, "redirectLegacyPage('/uvr')")
        && !str_contains($seoRouterSource, 'private function legacy('),
    'SEO-04: /docs y /uvr deben redirigir a su ruta localizada, no servir duplicados.'
);
$check(
    str_contains($seoRouterSource, "if (\$path === '/search' || \$path === '/search/')")
        && str_contains($seoRouterSource, "'/web/search.php'"),
    'SEO-02: /search debe resolverse por el front controller.'
);
$check(
    str_contains($seoRouterSource, "standalone('/docs', \$locale)")
        && str_contains($seoRouterSource, "standalone('/uvr', \$locale)"),
    'SEO-04: /{locale}/docs y /{locale}/uvr deben servirse con su idioma de ruta.'
);
$check(
    str_contains($seoRouterSource, "if (isset(\$_GET['lang']))")
        && str_contains($seoRouterSource, "I18n::localizedPath(\$locale, \$target) . \$this->querySuffix(), 301"),
    'SEO-09: un ?lang= redundante en una ruta localizada debe consolidarse con 301.'
);
$check(
    str_contains($seoRouterSource, 'I18n::resolveEntry()')
        && str_contains($seoRouterSource, 'canonicalLocale')
        && str_contains($seoRouterSource, 'rtrim($rest, \'/\')'),
    'SEO-01/SEO-08: la home y las variantes de caja/barra deben resolverse de forma determinista.'
);
$check(
    str_contains($seoRouterSource, "'isErrorPage' => true")
        && str_contains($seoRouterSource, "'pageRobots' => 'noindex'")
        && str_contains($seoRouterSource, "header('Content-Language: ' . \$locale)"),
    'SEO-03: el 404 debe ser real, noindex y sin contenido SEO engañoso.'
);

$seoLayoutSource = (string) file_get_contents($root . '/portal/Views/layouts/main.php');
$check(
    str_contains($seoLayoutSource, '$isErrorPage = !empty($isErrorPage);')
        && str_contains($seoLayoutSource, '$pageRobots = isset($pageRobots)')
        && str_contains($seoLayoutSource, '$hasNoindex = $pageRobots !== \'\'')
        && str_contains($seoLayoutSource, 'if (!$isErrorPage && !$hasNoindex):')
        && str_contains($seoLayoutSource, "if (!\$isErrorPage):"),
    'SEO-03/SEO-12: el layout debe omitir canonical/hreflang/OG en 404 y en páginas noindex.'
);
$check(
    !str_contains($seoLayoutSource, '<link rel="canonical"') || str_contains($seoLayoutSource, '!$hasNoindex'),
    'SEO-05/SEO-12: ninguna página noindex debe emitir canonical.'
);

$seoBrowseSource = (string) file_get_contents($root . '/portal/Controllers/BrowseController.php');
$check(
    str_contains($seoBrowseSource, '$missingDetail = $routeKey !== null && (')
        && str_contains($seoBrowseSource, "['no_results', 'invalid_catalog']")
        && str_contains($seoBrowseSource, "'isErrorPage' => true")
        && str_contains($seoBrowseSource, "'pageRobots' => 'noindex'"),
    'SEO-07: una ficha inexistente o inválida debe devolver 404 sin canonical al catálogo.'
);
$check(
    str_contains($seoBrowseSource, "\$contentKeys = array_flip(array_merge(['q', 'domain', 'catalog'], self::FILTER_KEYS, ['page']));")
        && !str_contains($seoBrowseSource, "['page', 'limit']")
        && str_contains($seoBrowseSource, "'pageRobots' => \$pageRobots"),
    'SEO-05/SEO-06: limit no integra la canónica y las variantes se marcan noindex,follow.'
);
$check(
    str_contains((string) file_get_contents($root . '/portal/Controllers/CommercialOperationsController.php'), "'pageRobots' => 'noindex, nofollow'"),
    'SEO-12: el panel comercial no debe ser indexable.'
);

$seoDocsSource = (string) file_get_contents($root . '/web/docs.php');
$seoUvrSource = (string) file_get_contents($root . '/web/uvr.php');
$seoSearchWebSource = (string) file_get_contents($root . '/web/search.php');
$seoSitemapSource = (string) file_get_contents($root . '/web/sitemap.php');
$check(
    str_contains($seoDocsSource, '$seoRequestPath')
        && str_contains($seoDocsSource, "'/docs.php'")
        && str_contains($seoDocsSource, ', true, 301);'),
    'SEO-13: /docs.php debe consolidarse con 301 en la ruta localizada.'
);
$check(
    str_contains($seoUvrSource, '$seoRequestPath')
        && str_contains($seoUvrSource, "'/uvr.php'")
        && str_contains($seoUvrSource, ', true, 301);'),
    'SEO-13: /uvr.php debe consolidarse con 301 en la ruta localizada.'
);
$check(
    str_contains($seoSearchWebSource, '$seoRequestPath')
        && str_contains($seoSearchWebSource, "'/search.php'")
        && str_contains($seoSearchWebSource, "header('Location: /search' ."),
    'SEO-02: /search.php debe redirigir a /search conservando los parámetros.'
);
$check(
    str_contains($seoSearchWebSource, '$languageAlternates = [];')
        && str_contains($seoSearchWebSource, "['lang'] = \$supportedLocale;")
        && !str_contains($seoSearchWebSource, 'I18n::alternateLinks('),
    'SEO-02/SEO-04: /search no debe enlazar a /{locale}/search inexistentes; el selector debe usar ?lang=.'
);
$check(
    str_contains($seoSitemapSource, "header('Location: /sitemap.xml', true, 301);")
        && str_contains($seoSitemapSource, "'/docs', '/uvr'")
        && !str_contains($seoSitemapSource, '?lang=')
        && !str_contains($seoSitemapSource, '$queryPaths'),
    'SEO-09: el sitemap debe usar rutas localizadas y consolidar /sitemap.php.'
);

$seoNavSource = (string) file_get_contents($root . '/portal/Views/partials/nav-links.php');
$seoFooterSource = (string) file_get_contents($root . '/portal/Views/partials/footer.php');
$check(
    str_contains($seoNavSource, "I18n::localizedPath(\$locale, '/uvr')")
        && str_contains($seoFooterSource, "I18n::localizedPath(\$locale, '/uvr')"),
    'SEO-04: la navegación debe enlazar UVR por ruta localizada, sin ?lang=.'
);

$seoHtaccess = (string) file_get_contents($root . '/web/.htaccess');
$check(
    !str_contains($seoHtaccess, 'RewriteRule ^docs/?$ docs.php')
        && !str_contains($seoHtaccess, 'RewriteRule ^uvr/?$ uvr.php')
        && !str_contains($seoHtaccess, 'RewriteRule ^search/?$ search.php'),
    'SEO-02/SEO-04: Apache no debe servir las rutas legacy como duplicados 200.'
);

$seoNginxActive = (string) file_get_contents($root . '/web_server/nginx/med.origen.ar.conf');
$seoNginxProposal = (string) file_get_contents($root . '/web_server/nginx/seo-phase-1-2.conf');
$check(
    !str_contains($seoNginxActive, 'seo-phase-1-2.conf')
        && str_contains($seoNginxProposal, 'location = /search')
        && !str_contains($seoNginxProposal, 'return 301 /es-AR/docs'),
    'SEO-13: la configuración activa no se modifica y la propuesta conserva el idioma legacy.'
);
$check(
    is_file($root . '/docs/audit/implementacion-seo-fase-1-2.md'),
    'SEO: la implementación de Fase 1 y 2 debe estar documentada.'
);

// ---------------------------------------------------------------------------
// Elegibilidad centralizada UVR (os_uvr_eligible_catalog).
// ---------------------------------------------------------------------------
$uvrRefSource = (string) file_get_contents($root . '/portal/Repositories/CatalogReferenceRepository.php');
$uvrGovSource = (string) file_get_contents($root . '/portal/Admin/UvrGovernanceService.php');
$uvrRepoSource = (string) file_get_contents($root . '/portal/Repositories/UvrRepository.php');
$uvrMigSql = (string) file_get_contents($root . '/sql/08_arquitectura/uvr_elegibilidad_catalogos.sql');

$check(
    str_contains($uvrRefSource, 'function uvrEligibleCatalogs()')
        && str_contains($uvrRefSource, 'function isUvrEligible(string $code): bool')
        && str_contains($uvrRefSource, 'JOIN public.os_uvr_eligible_catalog')
        && !str_contains($uvrRefSource, '$excluded = ['),
    'UVR-ELIG-01: CatalogReferenceRepository centraliza elegibilidad en os_uvr_eligible_catalog sin lista negra hardcodeada.'
);
$check(
    str_contains($uvrGovSource, "editableCatalogs(array \$actor): array\n    {\n        \$visible = \$this->requireAnyCatalog(\$actor, 'edit_draft', 'catalog.edit_draft');\n        \$catalogs = [];\n\n        foreach (CatalogReferenceRepository::uvrCatalogs()")
        || str_contains(str_replace("\r\n", "\n", $uvrGovSource), "editableCatalogs(array \$actor): array\n    {\n        \$visible = \$this->requireAnyCatalog(\$actor, 'edit_draft', 'catalog.edit_draft');\n        \$catalogs = [];\n\n        foreach (CatalogReferenceRepository::uvrCatalogs()"),
    'UVR-ELIG-02: editableCatalogs() usa CatalogReferenceRepository::uvrCatalogs() igual que proposalCatalogs().'
);
$check(
    str_contains($uvrGovSource, 'CatalogReferenceRepository::isUvrEligible($code)')
        && substr_count($uvrGovSource, '$this->isUvrCatalog(') >= 3
        && !str_contains($uvrGovSource, 'if ($code === self::LEGACY_CATALOG_CODE)'),
    'UVR-ELIG-03: propose(), decide() y publish() validan elegibilidad UVR sin bypass legacy.'
);
$check(
    str_contains($uvrRepoSource, 'JOIN public.os_uvr_eligible_catalog'),
    'UVR-ELIG-04: UvrRepository::linkedPrestaciones() exige catálogo elegible en U7-B.'
);
$check(
    str_contains($uvrMigSql, "IN ('dentar-pr', 'nn-pmo', 'oftar-pr')")
        && !str_contains($uvrMigSql, "'dentar-dx'")
        && !str_contains($uvrMigSql, "'oftar-dx'")
        && !str_contains($uvrMigSql, 'DROP TABLE')
        && !str_contains($uvrMigSql, 'TRUNCATE')
        && str_contains($uvrMigSql, 'GRANT SELECT ON TABLE public.os_uvr_eligible_catalog TO origen_med')
        && str_contains($uvrMigSql, 'CREATE OR REPLACE VIEW public.v_os_uvr_prestacion_public')
        && str_contains($uvrMigSql, 'trg_os_uvr_prestacion_valuation_eligible'),
    'UVR-ELIG-05: la migración SQL es aditiva, habilita solo dentar-pr, nn-pmo y oftar-pr, y protege U7-B y permisos.'
);

// Prioridad 1 UVR multicatálogo: vista gobernada, filtros admin y publicación vigente.
require_once $root . '/portal/Admin/UvrGovernanceService.php';
$uvrMultiSql = (string) file_get_contents($root . '/sql/08_arquitectura/uvr_multicatalogo_prioridad1.sql');
$uvrPublicRepoSource = (string) file_get_contents($root . '/portal/Repositories/UvrPublicRepository.php');
$uvrAdminControllerSource = (string) file_get_contents($root . '/portal/Controllers/AdminUvrController.php');
$uvrAdminIndexSource = (string) file_get_contents($root . '/portal/Views/admin/uvr/index.php');
$uvrPublicViewSource = (string) file_get_contents($root . '/portal/Views/partials/browse/detail/uvr.php');

$check(
    str_contains($uvrMultiSql, "IN ('nn-pmo', 'dentar-pr', 'oftar-pr')")
        && str_contains($uvrMultiSql, 'v_os_uvr_multicatalog_work')
        && str_contains($uvrMultiSql, "pc.review_status IN ('approved', 'deprecated')")
        && str_contains($uvrMultiSql, "pc.correspondence_type IN ('corresponding', 'equivalent')")
        && str_contains($uvrMultiSql, "p.prestation_type <> 'diagnostic_procedure'")
        && !str_contains($uvrMultiSql, 'DROP TABLE')
        && !str_contains($uvrMultiSql, 'TRUNCATE')
        && !preg_match('/\bDELETE\s+FROM\b/i', $uvrMultiSql),
    'UVR-MULTI-01: la migración prioridad 1 respeta estados/correspondencias sin fusionar por similitud y es aditiva.'
);
$check(
    str_contains($uvrRepoSource, 'function multiCatalogWork(')
        && str_contains($uvrRepoSource, 'function originalCodesForValuations(')
        && str_contains($uvrGovSource, 'function filterValuations(')
        && str_contains($uvrAdminControllerSource, "UvrGovernanceService::filterValuations")
        && str_contains($uvrAdminIndexSource, 'name="catalog"')
        && str_contains($uvrAdminIndexSource, 'name="specialty"')
        && str_contains($uvrAdminIndexSource, 'name="review_status"'),
    'UVR-MULTI-02: admin resuelve catálogo, código original y especialidad en una sola consulta y ofrece filtros.'
);
$check(
    str_contains($uvrPublicRepoSource, 'published_at IS NOT NULL')
        && str_contains($uvrPublicRepoSource, '(valid_from IS NULL OR valid_from <= CURRENT_DATE)')
        && str_contains($uvrPublicRepoSource, '(valid_to IS NULL OR valid_to >= CURRENT_DATE)')
        && str_contains($uvrPublicViewSource, 'uvr_published_authority')
        && str_contains($uvrPublicViewSource, 'uvr_published_state'),
    'UVR-MULTI-03: Browse solo expone UVR publicado y vigente, con fuente/autoridad y estado.'
);
$check(
    str_contains($uvrGovSource, "method_exists(UvrRepository::class, 'multiCatalogWork')")
        && str_contains($uvrGovSource, "method_exists(UvrRepository::class, 'originalCodesForValuations')")
        && str_contains($uvrAdminControllerSource, "method_exists(UvrGovernanceService::class, 'filterValuations')")
        && str_contains($uvrAdminIndexSource, 'is_array($uvrFilters ?? null)'),
    'UVR-MULTI-04: despliegue parcial degrada al flujo previo sin fatal (method_exists y variables por defecto).'
);
$check(
    str_contains($uvrMultiSql, 'REVOKE ALL PRIVILEGES ON TABLE public.v_os_uvr_multicatalog_work FROM origen_admin')
        && str_contains((string) file_get_contents($root . '/sql/08_arquitectura/verificacion_uvr_multicatalogo_prioridad1.sql'), 'origen_admin_solo_select'),
    'UVR-MULTI-05: la vista gobernada revoca ALL a origen_admin antes de conceder solo SELECT.'
);

$check(
    is_file($root . '/docs/audit/implementacion-elegibilidad-catalogos-uvr.md'),
    'UVR-ELIG-06: el informe de implementación y pruebas debe estar documentado.'
);

// Demo API: una sola notificación al solicitante y mensaje de éxito específico.
$demoServiceSource = $auditRead('portal/Services/ServiceRequestService.php');
$demoControllerSource = $auditRead('portal/Controllers/ServiceRequestController.php');
$demoViewSource = $auditRead('portal/Views/service-request.php');
$demoMailerSource = $auditRead('portal/Services/SmtpMailer.php');
$check(
    strpos($demoServiceSource, '$trialResult = null;') < strpos($demoServiceSource, 'PublicServiceRequestRepository::create(')
        && str_contains($demoServiceSource, '$notification = $demoIssued')
        && str_contains($demoServiceSource, "'demo_issued' => \$demoIssued")
        && str_contains($demoServiceSource, "'demo_issued' => false"),
    'DEMO-01: la demo se emite antes de registrar la solicitud y suprime las notificaciones genéricas.'
);
$check(
    str_contains($demoServiceSource, "if (\$demoIssued && \$trialResult !== null)")
        && str_contains($demoServiceSource, "SmtpMailer::send(\$email, \$trialSubject, \$trialBody, nl2br(e(\$trialBody), false), null, [], \$locale)")
        && str_contains($demoServiceSource, "empty(\$trialMail['ok'])")
        && str_contains($demoServiceSource, 'Encabezado HTTP: X-API-Key: '),
    'DEMO-02: la demo envía únicamente el correo de acceso con idioma declarado.'
);
$check(
    str_contains($demoControllerSource, "'demo_issued' => \$result['demo_issued']")
        && str_contains($demoViewSource, "!empty(\$flash['demo_issued'])")
        && str_contains($demoViewSource, "'success_demo_title'")
        && str_contains($demoViewSource, "'success_demo_text'"),
    'DEMO-03: el portal muestra un mensaje de éxito específico para la demo.'
);
$demoKeySets = [];
foreach (['es-AR', 'en', 'pt-BR'] as $demoLocale) {
    $demoMessages = Yaml::parseFile($root . '/portal/translations/messages.' . $demoLocale . '.yaml');
    $demoKeySets[$demoLocale] = array_keys(is_array($demoMessages['service_request'] ?? null) ? $demoMessages['service_request'] : []);
    $check(
        in_array('success_demo_title', $demoKeySets[$demoLocale], true)
            && in_array('success_demo_text', $demoKeySets[$demoLocale], true),
        'DEMO-04: ' . $demoLocale . ' debe incluir las claves de éxito de la demo.'
    );
}
$check(
    $demoKeySets['en'] === $demoKeySets['es-AR'] && $demoKeySets['pt-BR'] === $demoKeySets['es-AR'],
    'DEMO-05: paridad de claves service_request tras incorporar el estado demo.'
);
$check(
    str_contains($demoMailerSource, "?string \$language = null")
        && str_contains($demoMailerSource, "in_array(\$language, ['es-AR', 'en', 'pt-BR'], true)")
        && str_contains($demoMailerSource, "'Content-Language: ' . \$language"),
    'DEMO-06: el cliente SMTP declara Content-Language solo para idiomas permitidos.'
);

// Telemetría P1 de Browse: eventos, privacidad, idempotencia y fail-open.
require_once __DIR__ . '/browse_telemetry_cases.php';
run_browse_telemetry_cases($check);

// Resultado.
if ($failures !== []) {
    fwrite(STDERR, "FALLOS (" . count($failures) . " de $checks):\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, ' - ' . $failure . "\n");
    }
    exit(1);
}

echo "OK: $checks comprobaciones.\n";
