# Integración con Invoice Ninja — Fases 1 y 2

> **Estado: IMPLEMENTADO EN CÓDIGO; MIGRACIONES PREPARADAS, NO EJECUTADAS.**
>
> No se aplicaron cambios en producción, Invoice Ninja ni bases de datos reales.
> No se hizo commit, push ni deploy. La auditoría de partida es
> [`docs/audit/auditoria-integracion-invoice-ninja.md`](../audit/auditoria-integracion-invoice-ninja.md).

## 1. Principio de separación

| Sistema | Fuente de verdad | Lo que conserva |
|---|---|---|
| Invoice Ninja | Comercial | Clientes, razón social, CUIT fiscal, contactos, productos, precios, cotizaciones, facturas y pagos. |
| Origen Salud | Técnica | Usuarios, organizaciones técnicas, memberships, servicios, solicitudes, decisiones, vínculos opacos, permisos y auditoría. |

Esta implementación **no crea un segundo sistema de clientes**. En PostgreSQL solo
se guarda el identificador opaco del cliente de Invoice Ninja, una clave fiscal
mínima de correspondencia y metadatos operativos. No hay columnas de precio,
importe, factura, pago, razón social ni correo comercial en las tablas técnicas.

La aprobación de una solicitud **no** crea factura, pago, entitlement ni
activación técnica. La habilitación sigue siendo manual y exige verificación
comercial/pago previa.

## 2. Fronteras de portal y base

- `/portal-clientes`: clientes, base aislada `os_customer`, sesión propia y RBAC
  por organización. No ve controles de `/admin`.
- `/admin`: colaboradores y administración, base `os_admin`, sesión propia. No
  comparte tokens ni identidades con el portal de clientes.
- La sección comercial de `/admin` usa un DSN dedicado
  (`COMMERCIAL_ADMIN_DB_*`) que apunta a la base aislada del portal de clientes
  con el rol operativo existente `origen_customer`. No crea roles ni cambia
  privilegios a nivel cluster.
- La capa compartida `src/Commercial/` contiene solo dominio y adaptadores; no
  inicia sesión ni mezcla actores.

## 3. Componentes

| Archivo | Responsabilidad |
|---|---|
| `src/Commercial/Cuit.php` | Normalización, dígitos, validación del dígito verificador y clave de correspondencia. El correo no interviene. |
| `src/Commercial/InvoiceNinjaGateway.php` | Única puerta de lectura a `/clients` mediante el adaptador HTTP/mock existente. Sin escrituras. |
| `src/Commercial/CommercialLinkRepository.php` | Vínculos, revisiones, candidatos, historial de enlaces y lectura de `os_customer.audit_log`. |
| `src/Commercial/CommercialLinkService.php` | Casos de uso de Fase 1: buscar, actualizar clave fiscal, vincular, desvincular y resolver coincidencias. |
| `src/Commercial/ServiceRequestLifecycle.php` | Estados canónicos, transiciones permitidas, equivalencias legadas e identificador legible. |
| `src/Commercial/ServiceRequestRepository.php` | Persistencia sobre `service_request` y `service_request_item` existentes. |
| `src/Commercial/ServiceRequestService.php` | Envío, respuesta, cancelación, cambio de estado, pedido de información y notas internas. |
| `src/Commercial/CommercialAudit.php` | Escritura append-only en `os_customer.audit_log`. |
| `portal-clientes/Controllers/ServiceController.php` | Envío del cliente con validación de servicios disponibles y devolución de `reference`. |
| `portal-clientes/Controllers/CustomerRequestController.php` | Consulta, respuesta y cancelación dentro de la organización activa. |
| `portal/Controllers/CommercialOperationsController.php` | Sección `/operaciones/commercial` con guardias, CSRF, PRG y permisos específicos, fuera del panel de catálogos. |

El facade histórico `portal-clientes/Services/InvoiceNinjaService.php` conserva
su firma, pero solo clasifica candidatos: ya no vincula ni resuelve revisiones.
La vinculación definitiva es explícita y humana desde `/operaciones`.

## 4. Fase 1 — Identidad y vinculación

### 4.1 Reglas de CUIT

- Se acepta CUIT/CUIL con o sin guiones, espacios o puntos.
- La comparación usa solo dígitos: `20-26756539-3` y `20267565393` son iguales.
- Se valida el dígito verificador con pesos `5,4,3,2,7,6,5,4,3,2`.
- Un valor con 11 dígitos e inválido se rechaza; un valor sin forma de CUIT se
  normaliza como clave fiscal alternativa y queda sin verificar.
- Si la clave fiscal ya pertenece a otra organización, la operación se rechaza
  y queda a resolución manual.
- El correo es complementario: nunca identifica por sí solo.

### 4.2 Escenarios de coincidencia

| Escenario | Resultado |
|---|---|
| A — Un cliente por CUIT/clave fiscal | `exact`. El operador debe confirmar el vínculo de forma explícita. |
| B — Sin coincidencias | `none`. No se crea nada en Invoice Ninja. |
| C — Varios candidatos | `needs_review`; se registra una revisión con candidatos y resuelve un humano. |
| D — Coincidencia solo por correo | `needs_review`; el correo nunca basta. |
| E — Organización o cliente ya vinculado | Se rechaza con `organization_already_linked` / `client_already_linked`. |

La búsqueda es de solo lectura y se audita. Vincular exige permiso
`commercial.link.manage`, razón de al menos 4 caracteres y actor administrativo.
Desvincular es lógico (`status='inactive'`), conserva el historial y permite una
nueva vinculación reutilizando la fila única por organización (`ON CONFLICT`).

### 4.3 Datos guardados

- `organization.tax_id_cuit` y `tax_id_cuit_verified_at`: clave canónica.
- `invoice_ninja_client_link`: identificador opaco, criterio, confianza,
  actor administrativo, revisión de origen y campos de desvinculación.
- `invoice_ninja_duplicate_review` e `invoice_ninja_review_candidate`: revisión
  humana de ambigüedades.
- `invoice_ninja_link_event` y `os_customer.audit_log`: historial append-only.

## 5. Fase 2 — Ciclo de solicitudes

### 5.1 Estados y transiciones

| Desde | Hacia |
|---|---|
| `submitted` | `under_review`, `additional_information_required`, `rejected`, `cancelled` |
| `under_review` | `additional_information_required`, `approved`, `rejected`, `cancelled` |
| `additional_information_required` | `under_review`, `approved`, `rejected`, `cancelled` |
| `approved`, `rejected`, `cancelled` | terminales |

Los valores históricos `received`, `needs_info` y `converted` se conservan en la
base y se leen como `submitted`, `additional_information_required` y `approved`.
No se reescriben filas antiguas.

### 5.2 Flujo del cliente

1. Selecciona su organización activa.
2. Marca servicios del catálogo técnico disponible; el backend valida cada id
   contra `os_customer.service` con `status='available'`.
3. Recibe un identificador legible `SR-XXXXXXXX` sin significado comercial.
4. Consulta estado, responde pedidos de información y puede cancelar si la
   transición está permitida.
5. Todas las consultas llevan `request_id + organization_id`; no hay acceso
   cruzado entre organizaciones.

### 5.3 Flujo administrativo

`/operaciones/commercial/requests` permite listar y filtrar por estado u
organización. El detalle muestra organización, solicitante, cliente vinculado,
servicios, estado, resolución e historial. Las operaciones son:

- cambiar estado con motivo, visibilidad y nota de resolución;
- pedir información al cliente;
- aprobar o rechazar;
- agregar notas internas.

Las notas internas tienen `visibility='internal'`; los mensajes al cliente,
`visibility='client_visible'`. El cliente nunca ve notas internas.

## 6. Control de acceso y auditoría

- Permisos nuevos: `commercial.link.read`, `commercial.link.manage` y
  `commercial.request.review`.
- `/admin` resuelve permisos desde `os_admin`; el artefacto
  `sql/09_admin/fase3_comercial_permisos.sql` los prepara solo para
  `superadmin`. Está **preparado, no ejecutado**.
- V12.001 no escribe permisos en `os_customer`: los roles del portal de clientes
  nunca gestionan vínculos ni solicitudes. La autorización comercial tiene una
  sola fuente (`os_admin`).
- Las escrituras pasan por `AdminGuard`, CSRF, validación backend y transacción.
- Cada operación registra actor, organización, acción, resultado, contexto,
  estado anterior/nuevo cuando aplica, motivo y fecha.
- La vista de organización muestra por separado el historial de enlaces y la
  auditoría técnica de `os_customer.audit_log`.

## 7. Configuración

```dotenv
COMMERCIAL_ADMIN_DB_DSN=pgsql:host=...;dbname=origen_codes_portal_clientes_test
COMMERCIAL_ADMIN_DB_USER=origen_customer
COMMERCIAL_ADMIN_DB_PASS=
COMMERCIAL_ADMIN_DB_STATEMENT_TIMEOUT=3
```

Si no hay DSN, la sección comercial se deshabilita con un mensaje localizado;
no cae en 500 ni abre una conexión improvisada. El token de Invoice Ninja solo
se lee en backend y las llamadas HTTP requieren `mode=http`,
`allow_test_calls=true` y token no vacío.

## 8. Migraciones

| Artefacto | Objetivo |
|---|---|
| `sql/10_portal_clientes/V12.001__commercial_identity.up.sql` | CUIT canónico, campos de vinculación, historial y candidatos, sin permisos en `os_customer`. |
| `sql/10_portal_clientes/V12.002__service_request_lifecycle.up.sql` | Referencia, campos de ciclo, historial de eventos y estados legados. |
| `sql/09_admin/fase3_comercial_permisos.sql` | Tres permisos comerciales en `os_admin`, solo para `superadmin`. |

Cada artefacto V12 tiene `down.sql`, `verify.sql` y
`verify_rollback.sql`. Las constraints nuevas usan bloques `DO` con
`WHEN duplicate_object THEN NULL` para ser idempotentes. Los índices únicos se
crean solo si no hay duplicados previos; si los hay, se informa por `NOTICE` y
la resolución queda a revisión humana.

**Ninguna migración fue ejecutada.** Producción requiere acta nueva, backup,
ventana controlada y verificación de integridad posterior.

## 9. Fuera de alcance

No se implementaron cotizaciones, facturas, pagos, webhooks, conversión de
monedas, tablas paralelas de precios, activación automática ni cambios en
`os_catalog`, endpoints públicos de API, consultas de códigos médicos o
arquitectura multilingüe. La gobernanza formal de estados no publicables y los
estados no autorizados quedan para fases posteriores.
