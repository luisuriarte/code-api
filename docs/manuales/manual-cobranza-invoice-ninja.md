# Manual de cobranza — Invoice Ninja y registro de evidencia

**Fecha:** 2026-12-28  
**Audiencia:** equipo de cobranza/comercial que opera Invoice Ninja y registra la condición comercial en el sistema propio.  
**Dominio de Invoice Ninja:** `https://gestion.origen.ar` (dominio operativo indicado por el equipo). Antes de subir capturas o habilitar llamadas HTTP reales, confirmar con el responsable que la configuración del entorno apunte efectivamente a ese dominio.  
**Evidencia:** `README-ENV.md`, `portal-clientes/Controllers/BillingController.php`, `portal-clientes/Services/EntitlementService.php`, `portal-clientes/Repositories/ContractRepository.php`, `src/Commercial/InvoiceNinjaClientProvisioner.php`, `docs/portal-clientes/informe-flujo-post-aceptacion-y-operacion-cliente.md`.

> **Cómo usar este manual:** cada captura se indica **entre paréntesis** en el paso correspondiente (**Captura COB-NN**): pantalla, qué debe verse y pie sugerido. Las capturas son del **sistema externo Invoice Ninja**, salvo las que indican el Portal de clientes. Usar datos ficticios o tapar razones sociales, CUITs, importes y enlaces mágicos reales.

## 1. Fuente de verdad y límites de integración

- **Invoice Ninja es la fuente comercial:** clientes, presupuestos, facturas, cobros, saldo y vencimiento viven allí.
- **El sistema propio no guarda importes, presupuestos, facturas ni pagos:** solo referencias externas opacas, estado de la verificación manual y habilitaciones técnicas.
- **No hay sincronización automática de pagos ni webhooks.** «Estar al día» se consulta en Invoice Ninja; luego un superadmin registra la verificación en el Portal de clientes.
- La escritura automática de clientes hacia Invoice Ninja está **apagada por defecto**: aprobar una solicitud en el área **Operaciones** del sitio `https://med.origen.ar` **no** crea un cliente externo mientras esa opción esté apagada, y **no** revierte la aprobación local.

---

## 2. Cliente en Invoice Ninja

1. Identificar primero la organización del cliente. Desde `https://med.origen.ar`, tocar el botón de arriba a la derecha **Gestión**: se abre la pantalla **Acceso al panel**, donde se ingresa **Correo electrónico** y **Contraseña** y se pulsa **Ingresar** (sesión con `commercial.link.read` o `commercial.link.manage`). En el menú lateral tocar **Operaciones**, luego **Comercial** (se abre **Identidad comercial y vínculos**), y en la tabla **Organizaciones técnicas** pulsar el enlace **Detalle** de la fila. **No** entrar a **Organizaciones** del menú general: allí están las organizaciones de colaboradores editoriales, no las del Portal de clientes.
2. En `https://gestion.origen.ar` (Invoice Ninja), buscar el cliente por identificador fiscal, razón social o contacto.
3. Si existe y es único, tomar nota del identificador opaco del cliente para vincularlo desde la ficha comercial de la organización (en **Operaciones → Comercial → Detalle**), usando la tarjeta **Vincular manualmente** (requiere `commercial.link.manage`). Si hay ambigüedad, no crear duplicado: resolverla en **Coincidencias pendientes** (ver `manual-operador-operaciones.md`).
4. Si no existe, crearlo en Invoice Ninja (o habilitar de forma explícita la escritura hacia Invoice Ninja tras aprobar la solicitud comercial).

(**Captura COB-01**: ficha de cliente en `https://gestion.origen.ar`; mostrar razón social, identificador fiscal, contacto, estado y portal de cliente; pie sugerido: *«Invoice Ninja: fuente de verdad comercial. El vínculo con el sistema propio usa solo el identificador opaco del cliente.»*; tapar CUIT y contacto real)

---

## 3. Presupuesto

1. En `https://gestion.origen.ar`, crear o emitir el presupuesto con los ítems acordados a la solicitud comercial aprobada.
2. Al crear el contrato en el Portal de clientes (**Portal Cliente** → **Iniciar sesión** como superadmin → **Mis servicios** → **Panel de operador de Origen Salud** → «Registrar contrato verificado»), cargar únicamente la **Referencia externa de cliente** y la **Referencia externa de ítem**; **no** copiar el importe.
3. Confirmar la aceptación del presupuesto en Invoice Ninja antes de emitir la factura. El Portal de clientes **no genera presupuestos** automáticamente.

(**Captura COB-02**: presupuesto en Invoice Ninja con estado aceptado; mostrar número o referencia, cliente, ítems y estado; pie sugerido: *«Presupuesto comercial aceptado en Invoice Ninja; el sistema propio conserva solo referencias externas, sin importes.»*)

---

## 4. Factura y cobro

1. Emitir la factura desde el presupuesto aceptado en `https://gestion.origen.ar`.
2. Registrar el cobro (total o parcial según la condición acordada) en Invoice Ninja y verificar que la factura quede marcada como pagada.
3. Consultar el estado «al día», saldo y vencimientos **en Invoice Ninja**: ningún pago actualiza automáticamente el sistema propio.

(**Captura COB-03**: factura cobrada de un cliente en Invoice Ninja (`https://gestion.origen.ar`); mostrar el número de factura, el cliente, el estado pagado y la fecha de cobro registrada; pie sugerido: *«El cobro y los vencimientos se consultan en Invoice Ninja; no se sincronizan ni se almacenan en el sistema propio.»*; tapar CUIT, correos e importes reales)

---

## 5. Registrar la evidencia en el sistema propio

Tras confirmar el cobro en Invoice Ninja, un **superadmin activo** entra desde `https://med.origen.ar` tocando el botón de arriba a la derecha **Portal Cliente**; en la pantalla **Ingresar al portal de clientes** completa **Correo electrónico** y **Contraseña** y pulsa **Ingresar**. Después toca **Mis servicios** en el menú lateral y baja al bloque **Panel de operador de Origen Salud** (ver `manual-administrador-portal-clientes.md`):

1. **Verificar pago confirmado:** ingresar el ID de contrato y presionar **Registrar verificación**. Marca el contrato como activo y con pago confirmado, guarda quién y cuándo verificó, y audita la acción.
2. **Habilitar servicio:** en la tabla **Habilitaciones pendientes** tocar **Habilitar**. Solo funciona si el contrato está verificado y vigente; de lo contrario el sistema avisa que el pago confirmado todavía no fue verificado.
3. **Suspender o revocar:** desde **Habilitaciones registradas**, según corresponda. Como no hay aviso automático de vencimientos, el control de vigencias es manual.

> **Evidencia recomendada para auditoría:** número de factura o recibo de Invoice Ninja y fecha de cobro en la nota comercial interna; el contrato y la habilitación del sistema propio **no** almacenan importes.

(**Captura COB-04**: resultado de **Registrar verificación** en el bloque **Panel de operador de Origen Salud** de **Mis servicios** en el Portal de clientes; mostrar el mensaje de éxito «Pago confirmado verificado. Falta la decisión técnica de habilitación.» y la tarjeta **Verificar pago confirmado**; pie sugerido: *«La verificación manual del pago confirmado se registra en el panel del operador antes de habilitar el servicio.»*; tapar identificadores reales)

### 5.1 Enlace al portal de facturación del cliente
- En el Portal de clientes, la opción **Facturación y pagos** muestra el botón **Abrir portal de facturación**: si la organización está vinculada y Invoice Ninja devuelve un identificador de contacto válido, genera un enlace directo; si no está vinculada o la empresa exige contraseña, abre la URL general configurada y muestra el aviso correspondiente.

---

## 6. Checklist de cierre de cobranza

- [ ] Cliente único identificado en `https://gestion.origen.ar` (sin duplicados ni coincidencias ambiguas pendientes).
- [ ] Presupuesto aceptado y factura emitida/cobrada en Invoice Ninja.
- [ ] Referencias externas de cliente e ítem registradas en el contrato del sistema propio, sin importes.
- [ ] Verificación manual de pago ejecutada por superadmin en **Mis servicios**.
- [ ] Habilitación activa y vigencias verificadas.
- [ ] Si se aprobó una solicitud con la escritura a Invoice Ninja apagada, se coordinó el alta o vínculo externo manualmente.
- [ ] Capturas sin CUITs, importes, emails ni enlaces mágicos reales.
