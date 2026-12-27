# Manual de cobranza — Invoice Ninja y registro de evidencia

**Fecha:** 2026-12-23  
**Audiencia:** equipo de cobranza/comercial que opera Invoice Ninja y registra la condición comercial en el sistema propio.  
**Dominio de Invoice Ninja:** `gestion.origen.ar` (dominio operativo indicado por el equipo). **Atención:** el valor por defecto en código (`PORTAL_CUSTOMER_IN_BASE_URL`, `README-ENV.md`) es `https://gestion.uriarte.ar`; confirmar con el responsable qué URL corresponde al entorno antes de redactar/upload de capturas o de habilitar llamadas HTTP reales (`PORTAL_CUSTOMER_IN_ALLOW_TEST_CALLS`).  
**Evidencia:** `README-ENV.md`, `portal-clientes/Controllers/BillingController.php`, `portal-clientes/Services/EntitlementService.php`, `portal-clientes/Repositories/ContractRepository.php`, `src/Commercial/InvoiceNinjaClientProvisioner.php`, `docs/portal-clientes/informe-flujo-post-aceptacion-y-operacion-cliente.md`.

> **Cómo usar este manual:** cada captura se indica **entre paréntesis** en el paso correspondiente (**Captura COB-NN**): pantalla, qué debe verse y pie sugerido. Las capturas son del **sistema externo Invoice Ninja**, no de rutas de este repositorio. Usar datos ficticios o tapar razones sociales, CUITs, importes y enlaces mágicos reales.

## 1. Fuente de verdad y límites de integración

- **Invoice Ninja es la fuente comercial:** clientes, presupuestos, facturas, cobros, saldo y vencimiento viven allí.
- **El sistema propio (`os_customer`) no guarda importes, presupuestos, facturas ni pagos:** solo referencias opacas (`client_ref`, `item_ref`), estado de la verificación manual y habilitaciones técnicas.
- **No hay sincronización automática de pagos ni webhooks.** «Estar al día» se consulta en Invoice Ninja; luego un superadmin registra la verificación en `/portal-clientes/{locale}/servicios`.
- La escritura automática de clientes hacia Invoice Ninja está **apagada por defecto** (`INVOICE_NINJA_WRITE_ENABLED=false`, fail-closed): aprobar una solicitud en `/operaciones` **no** crea cliente externo mientras el gate esté apagado, y **no** revierte la aprobación local.

---

## 2. Cliente en Invoice Ninja

1. Identificar la organización de cliente en `/portal-clientes/{locale}/organizations` (`os_customer.organization`) o en `/operaciones/commercial/organizations/{id}`, y su CUIT/razón social; **no** en `/admin/organizations` (allí están las organizaciones de colaboradores).
2. En Invoice Ninja, buscar el cliente por identificador fiscal, razón social o contacto.
3. Si existe y es único, tomar nota del identificador opaco del cliente para el vínculo (`/operaciones/commercial/organizations/{id}` → `link`). Si hay ambigüedad, no crear duplicado: resolverla en `/operaciones` (ver `manual-operador-operaciones.md` §2.2).
4. Si no existe, crearlo en Invoice Ninja (o habilitar de forma explícita el alta idempotente con `INVOICE_NINJA_WRITE_ENABLED=true` tras aprobar la solicitud comercial).

(**Captura COB-01**: ficha de cliente en Invoice Ninja (`gestion.origen.ar`); mostrar razón social, identificador fiscal, contacto, estado y portal de cliente; pie sugerido: *«Invoice Ninja: fuente de verdad comercial. El vínculo con el sistema propio usa solo el identificador opaco del cliente.» *(tapar CUIT/contacto real)*)

---

## 3. Presupuesto

1. Crear/emitir el presupuesto en Invoice Ninja con los ítems acordados a la solicitud comercial aprobada.
2. Registrar la referencia del presupuesto/ítem en el sistema propio mediante `client_ref` / `item_ref` al crear el contrato (`/portal-clientes/{locale}/servicios` → «Nuevo contrato»); **no** copiar el importe.
3. Confirmar la aceptación del presupuesto antes de emitir la factura. El sistema propio **no genera presupuestos** automáticamente.

(**Captura COB-02**: presupuesto en Invoice Ninja con estado aceptado; mostrar número/referencia, cliente, ítems y estado; pie sugerido: *«Presupuesto comercial aceptado en Invoice Ninja; el sistema propio conserva solo referencias externas, sin importes.»)

---

## 4. Factura y cobro

1. Emitir la factura desde el presupuesto aceptado en Invoice Ninja.
2. Registrar el cobro (total o parcial según condición acordada) en Invoice Ninja y verificar que la factura quede marcada como pagada.
3. Consultar el estado «al día», saldo y vencimientos **en Invoice Ninja**: ningún pago actualiza automáticamente el sistema propio.

(**Captura COB-03**: factura con pago registrado y vista de saldo/vencimientos del cliente en Invoice Ninja; mostrar estado pagado, fecha de cobro y vencimientos; pie sugerido: *«El estado «al día» y los vencimientos se consultan en Invoice Ninja; no se sincronizan ni almacenan en os_customer.» *(tapar importes si el manual es público)*)

---

## 5. Registrar la evidencia en el sistema propio

Tras confirmar el cobro en Invoice Ninja, un **superadmin activo** de `/portal-clientes` ejecuta (ver `manual-administrador-portal-clientes.md` §2–3):

1. **Verificar pago / condición comercial:** `/portal-clientes/{locale}/servicios` → «Verificar pago» (`POST .../servicios/payment`, `contract_id`). Marca el contrato `active` + `commercial_condition='payment_confirmed'` con `commercial_verified_by` y `commercial_verified_at`, y audita `service.contract.payment_verified`.
2. **Activar entitlement:** tabla «Habilitaciones pendientes de revisión» → **Activar** (`POST .../servicios/activate`). Solo funciona si el contrato está verificado y dentro de `valid_from`/`valid_to`; de lo contrario bloquea con `customer.service.payment_required`.
3. **Ante suspensiones o vencimientos:** revisar `valid_to` del contrato y `expires_at` del entitlement; no existe aviso automático ni tarea programada, por lo que el control de vencimientos es manual.

> **Evidencia recomendada para auditoría:** número de factura/recibo de Invoice Ninja + fecha de cobro en la nota/resolución comercial del lado interno; el contrato y el entitlement del sistema propio **no** almacenan importes.

(**Captura COB-04**: pantalla `/portal-clientes/es-AR/billing` con «Abrir facturación» y, al lado, el resultado de la verificación/activación en `/servicios`; mostrar enlace al portal nativo, mensaje de éxito y estado `active`; pie sugerido: *«El portal-clientes enlaza al portal nativo de Invoice Ninja y registra manualmente la condición comercial verificada.»)

### 5.1 Enlace al portal de facturación del cliente
- `/portal-clientes/{locale}/billing` muestra el enlace al portal nativo de Invoice Ninja: si la organización está vinculada y Invoice Ninja devuelve un `contact_key` válido, genera un enlace directo; si no está vinculada o la empresa exige contraseña, usa la URL general configurada y muestra el aviso.
- `/portal-clientes/{locale}/billing/open` redirige al enlace directo cuando está disponible; si no, vuelve a `/billing`.

---

## 6. Checklist de cierre de cobranza

- [ ] Cliente único identificado en Invoice Ninja (sin duplicados ni coincidencias ambiguas pendientes).
- [ ] Presupuesto aceptado y factura emitida/cobrada en Invoice Ninja.
- [ ] Referencias externas (`client_ref`, `item_ref`) registradas en el contrato del sistema propio, sin importes.
- [ ] Verificación manual de pago ejecutada por superadmin (`commercial_verified_at` completo).
- [ ] Entitlement activado y vigencia (`valid_to`, `expires_at`) verificada.
- [ ] Si se aprobó una solicitud en `/operaciones` y `INVOICE_NINJA_WRITE_ENABLED=false`, se coordinó el alta/vínculo externo manualmente.
- [ ] Capturas sin CUITs, importes, emails ni enlaces mágicos reales.
