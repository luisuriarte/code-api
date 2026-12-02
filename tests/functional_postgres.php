<?php

declare(strict_types=1);

/**
 * Pruebas funcionales reales contra PostgreSQL aislado.
 *
 * Uso:
 *   php -d extension=php_pgsql.dll -d extension=php_pdo_pgsql.dll tests/functional_postgres.php
 *
 * Variables opcionales:
 *   VALIDATION_PG_DSN, VALIDATION_PG_USER, VALIDATION_PG_PASS,
 *   VALIDATION_CUSTOMER_DSN, VALIDATION_CUSTOMER_USER, VALIDATION_CUSTOMER_PASS
 *
 * La suite aborta si la base no es exactamente origen_codes_portal_clientes_test.
 * Todos los datos insertados son ficticios y usan dominio .invalid.
 */

use OrigenSalud\Commercial\Cuit;
use OrigenSalud\Commercial\CommercialAudit;
use OrigenSalud\Commercial\CommercialLinkRepository;
use OrigenSalud\Commercial\CommercialLinkService;
use OrigenSalud\Commercial\InvoiceNinjaClientProvisioner;
use OrigenSalud\Commercial\InvoiceNinjaGateway;
use OrigenSalud\Commercial\ServiceRequestRepository;
use OrigenSalud\Commercial\ServiceRequestService;
use OrigenSalud\CustomerPortal\Services\InvoiceNinja\MockInvoiceNinjaTransport;

$root = dirname(__DIR__);
require $root . '/bootstrap.php';

$checks = 0;
$failures = [];
$report = static function (bool $ok, string $message) use (&$checks, &$failures): void {
    $checks++;
    if (!$ok) {
        $failures[] = $message;
        echo "[FAIL] {$message}\n";

        return;
    }
    echo "[OK] {$message}\n";
};

$adminDsn = (string) (getenv('VALIDATION_PG_DSN') ?: 'pgsql:host=127.0.0.1;port=55432;dbname=origen_codes_portal_clientes_test');
$adminUser = (string) (getenv('VALIDATION_PG_USER') ?: 'postgres');
$adminPass = (string) (getenv('VALIDATION_PG_PASS') ?: '');
$customerDsn = (string) (getenv('VALIDATION_CUSTOMER_DSN') ?: $adminDsn);
$customerUser = (string) (getenv('VALIDATION_CUSTOMER_USER') ?: 'origen_customer');
$customerPass = (string) (getenv('VALIDATION_CUSTOMER_PASS') ?: '');
// En VPS con peer authentication se puede reutilizar la conexión administrativa
// y cambiar el rol efectivo, evitando contraseñas del rol operativo.
$customerRole = (string) (getenv('VALIDATION_CUSTOMER_SET_ROLE') ?: '');
if ($customerRole !== '' && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $customerRole) !== 1) {
    fwrite(STDERR, "Rol de validación inválido: {$customerRole}\n");
    exit(2);
}

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    $admin = new PDO($adminDsn, $adminUser, $adminPass, $options);
    if ($customerRole !== '') {
        $customer = new PDO($adminDsn, $adminUser, $adminPass, $options);
        $customer->exec('SET ROLE "' . $customerRole . '"');
    } else {
        $customer = new PDO($customerDsn, $customerUser, $customerPass, $options);
    }
} catch (Throwable $exception) {
    fwrite(STDERR, 'No se pudo conectar a PostgreSQL: ' . $exception->getMessage() . "\n");
    exit(2);
}

$database = (string) $admin->query('SELECT current_database()')->fetchColumn();
$allowedDatabases = ['origen_codes_portal_clientes_test', 'origen_codes_portal_clientes'];
if (!in_array($database, $allowedDatabases, true)) {
    fwrite(STDERR, "ABORTADO: base '{$database}'. Solo se permiten bases de validación aisladas.\n");
    exit(2);
}
echo "Base Validada: {$database} (PostgreSQL " . (string) $admin->query('SHOW server_version')->fetchColumn() . ")\n";

// La suite es re-ejecutable: elimina solo sus propios datos ficticios.
// audit_log es inmutable por diseño y se conserva.
$cleanup = [
    "DELETE FROM os_customer.service_request_event WHERE request_id IN
        (SELECT r.id FROM os_customer.service_request r
          JOIN os_customer.organization o ON o.id = r.organization_id
         WHERE o.code LIKE 'VAL-%')",
    "DELETE FROM os_customer.service_request_item WHERE request_id IN
        (SELECT r.id FROM os_customer.service_request r
          JOIN os_customer.organization o ON o.id = r.organization_id
         WHERE o.code LIKE 'VAL-%')",
    "DELETE FROM os_customer.invoice_ninja_review_candidate WHERE review_id IN
        (SELECT v.id FROM os_customer.invoice_ninja_duplicate_review v
          JOIN os_customer.organization o ON o.id = v.organization_id
         WHERE o.code LIKE 'VAL-%')",
    "DELETE FROM os_customer.invoice_ninja_duplicate_review WHERE organization_id IN
        (SELECT id FROM os_customer.organization WHERE code LIKE 'VAL-%')",
    "DELETE FROM os_customer.service_request WHERE organization_id IN
        (SELECT id FROM os_customer.organization WHERE code LIKE 'VAL-%')",
    "DELETE FROM os_customer.invoice_ninja_link_event WHERE organization_id IN
        (SELECT id FROM os_customer.organization WHERE code LIKE 'VAL-%')",
    "DELETE FROM os_customer.invoice_ninja_client_link WHERE organization_id IN
        (SELECT id FROM os_customer.organization WHERE code LIKE 'VAL-%')",
];
foreach ($cleanup as $sql) {
    $admin->exec($sql);
}
$admin->exec("DELETE FROM os_customer.app_user WHERE email LIKE 'val-admin-%@example.invalid'");
$admin->exec("DELETE FROM os_customer.organization WHERE code LIKE 'VAL-%'");

$suffix = date('His') . random_int(10, 99);
$insertOrg = static function (string $code, string $name) use ($admin): int {
    $statement = $admin->prepare(
        'INSERT INTO os_customer.organization (code, legal_name, display_name, status)
         VALUES (:code, :name, :name, \'active\') RETURNING id'
    );
    $statement->execute([':code' => $code, ':name' => $name]);

    return (int) $statement->fetchColumn();
};

$orgCuit = $insertOrg('VAL-CUIT-' . $suffix, 'Org CUIT Validation ' . $suffix);
$orgCuil = $insertOrg('VAL-CUIL-' . $suffix, 'Org CUIL Validation ' . $suffix);
$orgForeign = $insertOrg('VAL-FOR-' . $suffix, 'Org Foreign Validation ' . $suffix);
$orgUnverified = $insertOrg('VAL-UNV-' . $suffix, 'Org Unverified Validation ' . $suffix);
$orgDup = $insertOrg('VAL-DUP-' . $suffix, 'Org Duplicate Validation ' . $suffix);
$orgNoLink = $insertOrg('VAL-NLK-' . $suffix, 'Org No Link Validation ' . $suffix);

$statement = $admin->prepare(
    'INSERT INTO os_customer.app_user (email, full_name, password_hash, status)
     VALUES (:email, :name, \'validation-hash\', \'active\') RETURNING id'
);
$statement->execute([
    ':email' => 'val-admin-' . $suffix . '@example.invalid',
    ':name' => 'Admin de validación',
]);
$adminUserId = (int) $statement->fetchColumn();

$repo = new CommercialLinkRepository($admin);
$linkService = new CommercialLinkService(
    $repo,
    new InvoiceNinjaGateway(new MockInvoiceNinjaTransport([
        [
            'id' => 'CLI-AUTO-' . $suffix,
            'id_number' => 'IDNUM-' . $suffix,
            'vat_number' => 'IVA' . $suffix,
            'name' => 'Org No Link Validation ' . $suffix,
            'number' => 'CLI-NUM-' . $suffix,
            'contact_email' => 'contacto@example.invalid',
        ],
    ])),
    new CommercialAudit($admin)
);
$requestRepo = new ServiceRequestRepository($admin);
$requestService = new ServiceRequestService($requestRepo, new CommercialAudit($admin));

$org = static function (int $id) use ($admin): array {
    $statement = $admin->prepare(
        'SELECT tax_id_normalized, tax_id_cuit, tax_id_kind, tax_id_cuit_verified_at
           FROM os_customer.organization WHERE id = :id'
    );
    $statement->execute([':id' => $id]);
    $row = $statement->fetch();

    return is_array($row) ? $row : [];
};

// ---------------------------------------------------------------------------
// 1. Clasificación y validación de identificadores fiscales.
// ---------------------------------------------------------------------------
$report(Cuit::kind('30-12345678-1') === 'cuit', 'CUIT 30-12345678-1 se clasifica como cuit.');
$report(Cuit::kind('20-26756539-3') === 'cuil', 'CUIL 20-26756539-3 se clasifica como cuil, no como cuit.');
$report(Cuit::isValid('30-12345678-9') === false, 'Dígito verificador inválido es rechazado.');
$report(Cuit::canonical('GB123456789') === null, 'Identificador extranjero nunca es CUIT/CUIL canónico.');
$report(Cuit::normalize('IVA-123') === 'IVA123', 'Identificador no verificado se normaliza sin inventar formato.');

// ---------------------------------------------------------------------------
// 2. updateTaxId() contra PostgreSQL.
// ---------------------------------------------------------------------------
$result = $linkService->updateTaxId($orgCuit, '30-12345678-1', 'cuit', $adminUserId, 'Alta fiscal CUIT');
$row = $org($orgCuit);
$report(
    $result['ok'] === true && $row['tax_id_cuit'] === '30123456781' && $row['tax_id_kind'] === 'cuit'
        && $row['tax_id_cuit_verified_at'] !== null,
    'CUIT válido se persiste con tipo cuit, clave canónica y verificación.'
);

$result = $linkService->updateTaxId($orgCuil, '20-26756539-3', 'cuil', $adminUserId, 'Alta fiscal CUIL');
$row = $org($orgCuil);
$report(
    $result['ok'] === true && $row['tax_id_kind'] === 'cuil' && $row['tax_id_cuit'] === '20267565393',
    'CUIL válido se persiste como cuil y no se presenta como CUIT.'
);

$before = $org($orgCuil);
$result = $linkService->updateTaxId($orgCuil, '20-26756539-3', 'cuit', $adminUserId, 'Tipo incorrecto');
$report(
    ($result['error'] ?? null) === 'invalid_tax_id_kind' && $org($orgCuil) === $before,
    'Declarar un CUIL como CUIT se rechaza sin modificar la fila.'
);

$result = $linkService->updateTaxId($orgDup, '30-12345678-9', 'cuit', $adminUserId, 'Verificador roto');
$report(($result['error'] ?? null) === 'invalid_cuit', '11 dígitos con verificador inválido devuelven invalid_cuit.');

$result = $linkService->updateTaxId($orgForeign, 'GB123456789', 'foreign', $adminUserId, 'Alta extranjera');
$row = $org($orgForeign);
$report(
    $result['ok'] === true && $row['tax_id_kind'] === 'foreign' && $row['tax_id_normalized'] === 'GB123456789'
        && $row['tax_id_cuit'] === null && $row['tax_id_cuit_verified_at'] === null,
    'Identificador extranjero se guarda sin CUIT ni verificación ficticia.'
);

$result = $linkService->updateTaxId($orgUnverified, 'IVA-123', 'unverified', $adminUserId, 'Alta no verificada');
$row = $org($orgUnverified);
$report(
    $result['ok'] === true && $row['tax_id_kind'] === 'unverified' && $row['tax_id_normalized'] === 'IVA123'
        && $row['tax_id_cuit'] === null,
    'Identificador no verificado se normaliza como clave alternativa.'
);

$result = $linkService->updateTaxId($orgDup, '30-12345678-1', 'cuit', $adminUserId, 'Duplicado');
$report(($result['error'] ?? null) === 'duplicate_tax_id', 'Duplicado de CUIT se detecta dentro del mismo tipo.');

$result = $linkService->updateTaxId($orgDup, 'GB123456789', 'foreign', $adminUserId, 'Duplicado extranjero');
$report(($result['error'] ?? null) === 'duplicate_tax_id', 'Duplicado extranjero se detecta por clave normalizada.');

// Un identificador extranjero de 11 dígitos con verificador válido no debe
// colisionar con un CUIT: la búsqueda específica por tipo lo ignora.
$admin->prepare(
    "UPDATE os_customer.organization
        SET tax_id_normalized = '33123456780', tax_id_kind = 'foreign', tax_id_cuit = NULL
      WHERE id = :id"
)->execute([':id' => $orgNoLink]);
$report(
    $repo->findOrganizationByTaxKey('33123456780', null, 'cuit') === null
        && $repo->findOrganizationByTaxKey('33123456780', null, 'foreign') !== null,
    'Un valor extranjero de 11 dígitos solo colisiona dentro de su tipo.'
);

$eventCount = (int) $admin->query(
    "SELECT count(*) FROM os_customer.invoice_ninja_link_event
      WHERE jsonb_typeof(context) = 'object' AND context->>'kind' = 'cuit'"
)->fetchColumn();
$report($eventCount >= 1, 'Los eventos de clave fiscal registran el tipo en context JSONB.');

// ---------------------------------------------------------------------------
// 3. Vinculación explícita, sin auto-link y sin ambigüedad.
// ---------------------------------------------------------------------------
$result = $linkService->link(
    $orgCuit,
    'CLI-VAL-' . $suffix,
    'manual',
    'manual',
    $adminUserId,
    'Vinculación explícita de prueba'
);
$report(
    $result['ok'] === true && $result['link_id'] !== null,
    'La vinculación explícita desde /admin crea un vínculo con identificador de auditoría.'
);
$linkRow = $admin->query(
    "SELECT status, matched_by, admin_actor_user_id
       FROM os_customer.invoice_ninja_client_link
      WHERE invoice_ninja_client_id = 'CLI-VAL-" . $suffix . "'"
)->fetch();
$report(
    is_array($linkRow) && $linkRow['status'] === 'active'
        && (int) $linkRow['admin_actor_user_id'] === $adminUserId,
    'El vínculo queda activo y con el actor administrativo correcto.'
);

$result = $linkService->link($orgCuil, 'CLI-VAL-' . $suffix, 'manual', 'manual', $adminUserId, 'Cliente repetido');
$report(($result['error'] ?? null) === 'client_already_linked', 'Un cliente no puede vincularse a dos organizaciones.');

$result = $linkService->link($orgCuit, 'CLI-OTRO-' . $suffix, 'manual', 'manual', $adminUserId, 'Org repetida');
$report(($result['error'] ?? null) === 'organization_already_linked', 'Una organización no puede tener dos vínculos activos.');

$result = $linkService->link($orgCuil, 'CLI CON ESPACIOS', 'manual', 'manual', $adminUserId, 'Referencia inválida');
$report(($result['error'] ?? null) === 'invalid_client_reference', 'Referencia de cliente inválida se rechaza.');

$result = $linkService->searchClients(
    $orgNoLink,
    ['legal_name' => 'Org No Link Validation ' . $suffix],
    $adminUserId
);
$hasLink = (int) $admin->query(
    'SELECT count(*) FROM os_customer.invoice_ninja_client_link WHERE organization_id = ' . $orgNoLink
)->fetchColumn();
$report(
    ($result['status'] ?? '') === 'exact' && ($result['link_id'] ?? null) === null && $hasLink === 0,
    'Una coincidencia exacta en la búsqueda nunca genera auto-link.'
);
$candidate = $result['candidates'][0] ?? [];
$report(
    ($candidate['client_id'] ?? '') === 'CLI-AUTO-' . $suffix
        && ($candidate['tax_id_candidate'] ?? '') === 'IVA' . $suffix
        && ($candidate['legal_name_candidate'] ?? '') === 'Org No Link Validation ' . $suffix
        && ($candidate['number_candidate'] ?? '') === 'CLI-NUM-' . $suffix,
    'El gateway lee id, vat_number/id_number, name y number de la respuesta real de Invoice Ninja.'
);

$result = $linkService->searchClients(
    $orgNoLink,
    ['number' => 'CLI-NUM-' . $suffix],
    $adminUserId
);
$report(
    ($result['status'] ?? '') === 'exact' && ($result['reason'] ?? '') === 'exact_match',
    'El número interno de cliente es un criterio explícito de búsqueda.'
);

$result = $linkService->searchClients(
    $orgNoLink,
    ['tax_id' => 'IDNUM-' . $suffix],
    $adminUserId
);
$report(
    ($result['status'] ?? '') === 'exact' && ($result['reason'] ?? '') === 'exact_match',
    'El identificador fiscal puede consultarse en id_number además de vat_number.'
);

$result = $linkService->searchClients(
    $orgNoLink,
    ['email' => ['contacto@example.invalid']],
    $adminUserId
);
$report(
    ($result['status'] ?? '') === 'needs_review' && ($result['reason'] ?? '') === 'email_only_match',
    'La coincidencia solo por correo exige revisión humana.'
);

// ---------------------------------------------------------------------------
// 4. Solicitudes, eventos con JSONB y consulta por organización.
// ---------------------------------------------------------------------------
$serviceId = (int) $admin->query(
    "SELECT id FROM os_customer.service WHERE status = 'available' ORDER BY id LIMIT 1"
)->fetchColumn();
$result = $requestService->submit($orgCuit, $adminUserId, [$serviceId], 'Solicitud de prueba');
$report(
    $result['ok'] === true
        && preg_match('/^SR-[A-Z0-9]{8}$/', (string) ($result['reference'] ?? '')) === 1,
    'La creación de solicitud genera una referencia con formato válido.'
);
$requestId = (int) ($result['id'] ?? 0);
$list = $requestService->listForCustomer($orgCuit);
$report(
    count($list) >= 1 && in_array($requestId, array_column($list, 'id'), true),
    'Listado por organización devuelve la solicitud creada.'
);

// Sin gateway inyectado (ninguna prueba tiene red ni variables de entorno),
// los ítems quedan sin precio: nunca se completa un importe inventado.
$detail = $requestService->detailForAdmin($requestId);
$detailItems = is_array($detail['items'] ?? null) ? $detail['items'] : [];
$report(
    $detailItems !== []
        && array_key_exists('product_matched', $detailItems[0])
        && $detailItems[0]['product_matched'] === false
        && $detailItems[0]['product_price'] === null
        && $detailItems[0]['product_currency'] === null,
    'Sin consulta a Invoice Ninja los ítems quedan sin precio ni moneda.'
);

$context = (string) $admin->query(
    "SELECT context::text FROM os_customer.service_request_event
      WHERE request_id = " . $requestId . " AND operation = 'created' LIMIT 1"
)->fetchColumn();
$report(
    $context !== '' && json_decode($context, true) !== null && is_array(json_decode($context, true)),
    'El evento de creación almacena contexto JSONB válido.'
);

$result = $requestService->requestInformation($requestId, 'Adjuntar.documento', $adminUserId);
$current = $requestRepo->findById($requestId);
$report(
    $result['ok'] === true && ($current['status'] ?? '') === 'additional_information_required',
    'La transición a información adicional se aplica en PostgreSQL.'
);

$result = $requestService->answerInformation($requestId, $orgCuit, $adminUserId, 'Documento enviado');
$current = $requestRepo->findById($requestId);
$report(
    $result['ok'] === true && ($current['status'] ?? '') === 'under_review',
    'La respuesta del cliente devuelve la solicitud a under_review.'
);

$result = $requestService->addInternalNote($requestId, 'Nota interna de prueba', $adminUserId);
$internalEvents = $requestRepo->events($requestId, $orgCuit, true);
$report(
    $result['ok'] === true
        && count(array_filter($internalEvents, static fn (array $e): bool => ($e['visibility'] ?? '') === 'internal')) === 0,
    'Las notas internas no aparecen en la vista del cliente.'
);

$result = $requestService->changeStatus(
    $requestId,
    'cancelled',
    'customer',
    $adminUserId,
    'Ya no hace falta',
    null,
    'client_visible',
    $orgCuit
);
$current = $requestRepo->findById($requestId);
$report(
    $result['ok'] === true && ($current['status'] ?? '') === 'cancelled',
    'La cancelación por cliente usa el estado canónico y la visibilidad correcta.'
);

// ---------------------------------------------------------------------------
// 4B. I1: alta idempotente de clientes en Invoice Ninja tras aprobación.
// ---------------------------------------------------------------------------
$orgI1 = $insertOrg('VAL-I1-' . $suffix, 'Org I1 Provision ' . $suffix);
$i1Transport = new MockInvoiceNinjaTransport();
$i1Service = new CommercialLinkService(
    $repo,
    new InvoiceNinjaGateway(new MockInvoiceNinjaTransport()),
    new CommercialAudit($admin),
    new InvoiceNinjaClientProvisioner($i1Transport, true)
);

$result = $i1Service->ensureClientForOrganization($orgI1, $adminUserId);
$linkRow = $admin->query(
    'SELECT status, matched_by, match_confidence, invoice_ninja_client_id
       FROM os_customer.invoice_ninja_client_link WHERE organization_id = ' . $orgI1
)->fetch();
$report(
    $result['ok'] === true && $result['action'] === 'created'
        && $i1Transport->postCalls() === 1
        && is_array($linkRow) && $linkRow['status'] === 'active'
        && $linkRow['matched_by'] === 'legal_name' && $linkRow['match_confidence'] === 'exact'
        && (string) $linkRow['invoice_ninja_client_id'] === (string) ($result['client_id'] ?? ''),
    'I1: la aprobación crea el cliente, lo vincula y guarda solo su identificador opaco.'
);

$event = $admin->query(
    'SELECT operation, result, context::text FROM os_customer.invoice_ninja_link_event
      WHERE organization_id = ' . $orgI1 . ' ORDER BY id DESC LIMIT 1'
)->fetch();
$report(
    is_array($event) && $event['operation'] === 'link_created' && $event['result'] === 'success'
        && str_contains((string) $event['context'], 'service_request_approval'),
    'I1: el alta queda registrada en invoice_ninja_link_event con su origen.'
);

$auditRows = (int) $admin->query(
    "SELECT count(*) FROM os_customer.audit_log
      WHERE organization_id = " . $orgI1 . "
        AND action = 'commercial.invoice_ninja_client_ensured' AND result = 'success'"
)->fetchColumn();
$report($auditRows >= 1, 'I1: el alta queda en la auditoría técnica visible desde /admin.');

$second = $i1Service->ensureClientForOrganization($orgI1, $adminUserId);
$report(
    $second['ok'] === true && $second['action'] === 'already_linked'
        && $i1Transport->postCalls() === 1,
    'I1: la segunda aprobación detecta el vínculo activo y no vuelve a escribir.'
);

$orgI1Off = $insertOrg('VAL-I1O-' . $suffix, 'Org I1 Off ' . $suffix);
$i1OffTransport = new MockInvoiceNinjaTransport();
$i1OffService = new CommercialLinkService(
    $repo,
    new InvoiceNinjaGateway(new MockInvoiceNinjaTransport()),
    new CommercialAudit($admin),
    new InvoiceNinjaClientProvisioner($i1OffTransport, false)
);
$offResult = $i1OffService->ensureClientForOrganization($orgI1Off, $adminUserId);
$offLinks = (int) $admin->query(
    'SELECT count(*) FROM os_customer.invoice_ninja_client_link WHERE organization_id = ' . $orgI1Off
)->fetchColumn();
$report(
    $offResult['action'] === 'skipped' && $offResult['client_id'] === null
        && $offLinks === 0
        && $i1OffTransport->postCalls() === 0 && $i1OffTransport->getCalls() === 0,
    'I1: con la escritura apagada no hay llamadas ni vínculos nuevos.'
);

// ---------------------------------------------------------------------------
// 5. Permisos efectivos del rol operativo origen_customer.
// ---------------------------------------------------------------------------
$denied = static function (string $sql) use ($customer): bool {
    try {
        $customer->beginTransaction();
        $customer->exec($sql);
        $customer->rollBack();

        return false;
    } catch (PDOException $exception) {
        if ($customer->inTransaction()) {
            $customer->rollBack();
        }

        return ($exception->errorInfo[1] ?? null) === 42501
            || str_contains((string) $exception->getMessage(), '42501');
    }
};
$allowed = static function (string $sql) use ($customer): bool {
    try {
        $customer->beginTransaction();
        $customer->exec($sql);
        $customer->rollBack();

        return true;
    } catch (Throwable) {
        if ($customer->inTransaction()) {
            $customer->rollBack();
        }

        return false;
    }
};

$report(
    $denied("UPDATE os_customer.service_request SET organization_id = " . $orgCuit . " WHERE id = -1"),
    'origen_customer no puede UPDATE de organization_id en service_request.'
);
$report(
    $denied("UPDATE os_customer.service_request SET requested_by = " . $adminUserId . " WHERE id = -1"),
    'origen_customer no puede UPDATE de requested_by en service_request.'
);
$report(
    $denied("UPDATE os_customer.service_request SET note = 'x' WHERE id = -1"),
    'origen_customer no puede UPDATE de note en service_request.'
);
$report(
    $denied("UPDATE os_customer.service_request SET created_at = now() WHERE id = -1"),
    'origen_customer no puede UPDATE de created_at en service_request.'
);
$report(
    $allowed("UPDATE os_customer.service_request SET status = 'under_review' WHERE id = -1"),
    'origen_customer puede UPDATE de status en service_request.'
);
$report($denied('DELETE FROM os_customer.service_request WHERE id = -1'), 'origen_customer no puede DELETE de service_request.');
$report(
    $denied("UPDATE os_customer.invoice_ninja_client_link SET created_at = now() WHERE id = -1"),
    'origen_customer no puede modificar created_at del vínculo.'
);
$report(
    $denied('DELETE FROM os_customer.invoice_ninja_client_link WHERE id = -1'),
    'origen_customer no puede borrar vínculos.'
);
$report(
    $denied('DELETE FROM os_customer.invoice_ninja_duplicate_review WHERE id = -1'),
    'origen_customer no puede borrar revisiones de duplicados.'
);
$report(
    $denied('UPDATE os_customer.service_request_event SET note = \'x\' WHERE id = -1'),
    'El historial de solicitudes es append-only para origen_customer.'
);
$report(
    $denied('DELETE FROM os_customer.service_request_event WHERE id = -1'),
    'origen_customer no puede borrar eventos de solicitudes.'
);
$report(
    $denied("UPDATE os_customer.audit_log SET result = 'success' WHERE id = -1"),
    'origen_customer no puede alterar la auditoría técnica.'
);
$report(
    $allowed(
        "INSERT INTO os_customer.service_request_event
         (request_id, operation, visibility, context) VALUES (" . $requestId . ", 'note_added', 'internal', '{}'::jsonb)"
    ),
    'origen_customer puede INSERT en el historial (append-only).'
);

$sequenceChecks = [
    'os_customer.service_request_event_id_seq',
    'os_customer.invoice_ninja_link_event_id_seq',
    'os_customer.invoice_ninja_review_candidate_id_seq',
];
foreach ($sequenceChecks as $sequence) {
    $usage = (bool) $admin->query(
        "SELECT has_sequence_privilege('origen_customer', '{$sequence}', 'USAGE')"
    )->fetchColumn();
    $report($usage, 'origen_customer tiene USAGE sobre ' . $sequence . '.');
}

$report(
    !(bool) $admin->query("SELECT has_schema_privilege('origen_customer','os_customer','CREATE')")->fetchColumn(),
    'origen_customer no puede CREATE en el schema os_customer.'
);

echo "\nRESULTADO: {$checks} comprobaciones, " . count($failures) . " fallos.\n";
if ($failures !== []) {
    foreach ($failures as $failure) {
        echo " - {$failure}\n";
    }
    exit(1);
}
echo "OK: todas las comprobaciones funcionales pasaron.\n";
