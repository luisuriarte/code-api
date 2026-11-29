# Implementación de Fases 1 y 2 — Invoice Ninja

> **Estado: CÓDIGO PREPARADO Y VERIFICADO LOCALMENTE; SIN DESPLIEGUE.**
>
> Autorización recibida: solo Fase 1 y Fase 2. No se ejecutaron migraciones en
> bases reales, no se llamó a Invoice Ninja en vivo y no se hizo commit, push ni
> deploy.

## 1. Punto de partida

Se tomó como base la auditoría
[`auditoria-integracion-invoice-ninja.md`](auditoria-integracion-invoice-ninja.md),
cuyo HEAD base fue `0f982f622c6b1a53cde9da088a10ecac4ba9f606` sobre la rama
`feat/relaciones-transversales`. La suite inicial pasó con
`OK: 4159 comprobaciones`.

Cuando la auditoría y el código real divergieron, se siguió el código real:
tablas `service_request`/`service_request_item` existentes, portales separados,
adaptador HTTP/mock de Invoice Ninja y RBAC de `/admin` en `os_admin`.

## 2. Alcance efectivo

### Fase 1 — Identidad y vinculación

- Capa compartida `src/Commercial/` con `Cuit`, gateway de solo lectura,
  repositorios, servicios y auditoría.
- Normalización y validación canónica de CUIT con dígito verificador.
- Comparación sin guiones/espacios; el correo queda como criterio complementario.
- Detección de CUIT duplicado, organización ya vinculada y cliente ya vinculado.
- Búsqueda administrativa en Invoice Ninja sin vinculación automática.
- Resolución manual de coincidencias con candidatos registrados.
- Desvinculación lógica, auditada y reversible mediante nueva vinculación.
- Historial de enlaces y lectura de `os_customer.audit_log` en el panel.

### Fase 2 — Ciclo de solicitudes

- Reutilización de `service_request` y `service_request_item`; sin módulo paralelo.
- Seis estados canónicos con transiciones validadas.
- Lectura de estados históricos sin reescritura de datos.
- Envío desde `/portal-clientes` con validación de catálogo disponible.
- Identificador legible `SR-XXXXXXXX` mostrado al cliente.
- Consulta, respuesta a pedidos de información y cancelación por organización.
- Listado/filtrado, detalle, decisiones, notas internas e historial en `/admin`.

## 3. Archivos nuevos y modificados

### Nuevos

- `src/Commercial/`: diez clases de dominio, persistencia, gateway y auditoría.
- `sql/10_portal_clientes/V12.001__commercial_identity.*.sql` (4 archivos).
- `sql/10_portal_clientes/V12.002__service_request_lifecycle.*.sql` (4 archivos).
- `sql/09_admin/fase3_comercial_permisos.sql`.
- `portal/Controllers/AdminCommercialController.php` y vistas en
  `portal/Views/admin/commercial/`.
- `portal-clientes/Controllers/CustomerRequestController.php` y
  `portal-clientes/Views/service_request.php`.
- `docs/architecture/integracion-invoice-ninja.md` y este documento.

### Modificados

- `bootstrap.php` y `composer.json`: autoload de la capa comercial.
- `portal/Config.php` y `.env.example`: DSN comercial dedicado.
- `portal/Router.php` y `portal/Admin/Rbac.php`: rutas y tres permisos.
- `portal/Views/layouts/admin.php`: entrada de navegación comercial.
- `portal-clientes/Router.php`: rutas de detalle, respuesta y cancelación.
- `portal-clientes/Controllers/ServiceController.php`: envío con `reference`.
- `portal-clientes/Repositories/ServiceRequestRepository.php`: lectura de `reference`.
- `portal-clientes/Services/InvoiceNinjaService.php`: facade neutralizado.
- Catálogos i18n de clientes y `/admin` en los idiomas existentes.
- `tests/run.php`: 41 comprobaciones nuevas de Fase 1 y Fase 2.
- `sql/09_admin/README.md`: registro del artefacto preparado.

## 4. Correcciones frente al estado previo

| Hallazgo | Corrección aplicada |
|---|---|
| `InvoiceNinjaService` vinculaba y resolvía revisiones automáticamente | La fachada ahora solo clasifica; la resolución vive en `CommercialLinkService` desde `/admin`. |
| `ServiceRequestService::submit()` aceptaba ids sin validar contra catálogo | Se valida el conjunto contra `os_customer.service` con `status='available'` y se rechaza cualquier id ausente. |
| `unlink()` no verificaba la organización del vínculo | La firma exige `organizationId` y compara con la fila antes de desvincular. |
| Actores administrativos podían escribirse en columnas de usuario del cliente | Las revisiones usan `requested_by=NULL`; `reviewed_by` y `admin_actor_user_id` quedan separados. |
| Una desvinculación no permitía relink por `UNIQUE (organization_id)` | `createLink()` usa `ON CONFLICT (organization_id) DO UPDATE` y limpia campos de baja. |
| Estados legados del `CHECK` no eran leíbles por el ciclo | `ServiceRequestLifecycle::normalize()` los equipara sin UPDATE masivo. |
| `service_request_reference_format` no era idempotente | Se envolvió en `DO ... EXCEPTION WHEN duplicate_object THEN NULL`. |
| Comentario de verificación V12.001 indicaba 3 objetos | Se corrigió a 2 tablas nuevas. |
| Vista de solicitud usaba una clave i18n inexistente | Se cambió por `admin.commercial.col_status` y se añadieron actor/motivo al historial. |
| Permisos de `/admin` no existían en `os_admin` | Se preparó `fase3_comercial_permisos.sql` solo para `superadmin`. |
| El catálogo de permisos podía ampliarse sin control | La prueba estática sigue exigiendo 14 permisos no comerciales y solo 3 nuevos. |
| V12.001 proponía permisos comerciales en `os_customer` | Se retiraron: los roles del portal de clientes nunca gestionan vínculos ni solicitudes. La autorización existe solo en `os_admin` y se prepara en `fase3_comercial_permisos.sql`. |

## 5. Decisiones registradas

1. **Invoice Ninja es fuente comercial única.** El código solo lee `/clients`
   mediante `InvoiceNinjaGateway`; no hay llamadas HTTP dispersas ni escrituras.
2. **DSN dedicado con rol actual.** Se usa `origen_customer` en una conexión
   separada; no se crean roles ni se altera el cluster.
3. **Vinculación explícita.** La búsqueda nunca vincula; requiere permiso,
   razón y actor de `/admin`.
4. **Aprobación ≠ habilitación.** Aprobar no crea entitlements, facturas ni
   pagos.
5. **Sin precios propios.** No hay columnas de importe, moneda, producto,
   factura ni pago en las tablas comerciales de Origen Salud.
6. **Separación de portales.** No se comparte sesión, token, RBAC ni identidad
   entre `/admin` y `/portal-clientes`.
7. **Idioma y estética.** Se reutilizan los catálogos i18n existentes y las
   clases visuales del panel; no se introduce framework ni dependencia nueva.
8. **Una sola fuente de autorización.** Los tres permisos comerciales se
   conceden únicamente en `os_admin`; `os_customer` guarda vínculos y auditoría,
   pero sus roles no reciben permisos comerciales.

## 6. Verificación local realizada

| Comprobación | Resultado |
|---|---|
| `php -l` sobre todos los PHP nuevos y modificados | Sin errores de sintaxis. |
| `php tests/run.php` | `OK: 4200 comprobaciones`. |
| Paridad i18n de clientes (`es-AR`, `en`, `pt-BR`) | Correcta; mismas claves y orden. |
| Paridad i18n de `/admin` (`es-AR`, `es`, `en`, `pt-BR`) | Correcta; claves nuevas presentes en los cuatro archivos. |
| Pruebas funcionales puras de CUIT | CUIT válido con guiones/espacios, dígito inválido y clave sin formato. |
| Pruebas funcionales puras del ciclo | Transiciones permitidas/denegadas, equivalencias legadas y formato de referencia. |
| Pruebas de coincidencia | Único cliente, sin cliente, múltiples y solo por correo. |
| Comprobaciones estáticas de seguridad | Permisos, CSRF, actor administrativo, ausencia de auto-link y solo lectura de Invoice Ninja. |

No se ejecutaron migraciones SQL porque no hay base de pruebas autorizada ni
secretos de producción. Las verificaciones `verify.sql` están preparadas pero
todavía no aplicadas.

## 7. Verificación pendiente antes de desplegar

1. Obtener autorización nueva, backup y acta de ventana de mantenimiento.
2. Aplicar V12.001 y V12.002 en la base aislada; ejecutar sus `verify.sql`.
3. Aplicar `fase3_comercial_permisos.sql` en `origen_codes` y verificar que
   solo `superadmin` recibe los tres permisos.
4. Confirmar versión remota de Invoice Ninja, scopes reales del token,
   parámetros válidos de `/clients`, paginación y cabeceras requeridas con
   llamadas `GET` controladas desde backend.
5. Probar en entorno aislado: CUIT duplicado, cliente inexistente, múltiples
   candidatos, cliente ya vinculado, vinculación sin permiso, desvinculación
   auditada y relink.
6. Probar el ciclo completo: envío, estado, pedido de información, respuesta,
   aprobación/rechazo/cancelación y aislamiento entre organizaciones.
7. Confirmar que `/admin/audit` sigue leyendo solo `os_admin.audit_log` y que la
   auditoría comercial se consulta desde la nueva vista.

## 8. Riesgos y mitigaciones

| Riesgo | Mitigación |
|---|---|
| Token con permisos de escritura | El gateway no expone operaciones de escritura; la verificación de scopes es tarea previa al despliegue. |
| Filtros de `/clients` distintos a los supuestos | Modo `mock` por defecto; las llamadas HTTP requieren configuración explícita y verificación remota. |
| Duplicados históricos de CUIT o cliente | Los índices únicos solo se crean si no hay conflictos; la resolución es manual. |
| Confusión entre actor cliente y administrador | Columnas separadas, DSN separado y guardias distintos. |
| Rechazo por `UNIQUE (organization_id)` al relink | `ON CONFLICT` reutiliza la fila y limpia metadatos de baja. |
| Pérdida de estados históricos | Se conservan en la base y se normalizan solo en lectura. |
| Activación comercial indebida | Ninguna transición del ciclo crea entitlements, facturas ni pagos. |

## 9. Conclusión

El código de Fase 1 y Fase 2 está listo para revisión y pruebas controladas.
La suite local pasa y no se introducen dependencias ni cambios fuera de alcance.
Quedan pendientes, y requieren autorización expresa, la ejecución de
migraciones, la verificación remota del contrato de Invoice Ninja y cualquier
publicación a entornos compartidos o producción.
