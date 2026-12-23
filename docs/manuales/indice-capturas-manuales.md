# Índice de capturas para los manuales operativos

**Fecha:** 2026-12-23  
**Uso:** guía de qué captura de pantalla va en cada documento, en qué orden y con qué pie.  
**Documentos de referencia:**
- `docs/manuales/manual-colaboradores-codigos-descripciones-uvr-admin.md` (`ADM-01..21`)
- `docs/manuales/manual-cliente-portal-clientes.md` (`CLI-01..12`)
- `docs/manuales/manual-operador-operaciones.md` (`OPS-01..08`)
- `docs/manuales/manual-administrador-portal-clientes.md` (`PADM-01..04`)
- `docs/manuales/manual-cobranza-invoice-ninja.md` (`COB-01..04`)
- `docs/manuales/manual-demo-api.md` (`DEMO-01..05`)
- `docs/portal-clientes/informe-flujo-post-aceptacion-y-operacion-cliente.md` (base técnica)

> **Reglas antes de capturar**
> 1. Usar entorno de prueba o datos ficticios siempre que sea posible; si se captura producción, tapar emails personales, CUITs, tokens, claves API y direcciones IP.
> 2. Mostrar la URL completa y el encabezado de la sección para que el lector sepa dónde está.
> 3. No capturar el secreto de una API key recién generada en material de capacitación; si se documenta el paso, reemplazarlo por `org_XXXX...` en la imagen.
> 4. En pantallas de aprobación/publicación, congelar la vista **antes** y **después** de la acción para mostrar estado y resultado.
> 5. Los nombres de archivo sugeridos siguen el patrón `ADM-01-login.png`, `CLI-03-invitacion.png`, etc.

---

## 1. Manual de colaboradores — códigos, descripciones y UVR (`/admin`)

Detalle paso a paso y bloques `[CAPTURA ADM-NN]` en `manual-colaboradores-codigos-descripciones-uvr-admin.md` (mismo directorio).

| ID | Sección del manual | Pantalla / URL | Qué debe verse | Pie sugerido |
|---|---|---|---|---|
| `ADM-01` | §2.1 | `/admin/login` o `/admin` | Acceso / inicio con menú de Gestión y usuario activo | «Acceso al panel `/admin`: el menú refleja rol y grants.» |
| `ADM-02` | §2.2 | `/admin/invitations` | Formulario de invitación + chips de grants por catálogo | «Alta de colaborador: rol global + permisos por catálogo.» |
| `ADM-03` | §2.3 | `/admin/organizations/{id}` o `/admin/grants/{membership_id}` | Membresías y operaciones por catálogo | «Grants por catálogo de una membresía.» |
| `ADM-04` | §3.1 | `/admin/catalogs/{code}` | Selector, buscador, columnas Código/Identificadores/Término/Estado/Categoría, botón «Ver UVR» | «Listado de códigos con identificadores de trazabilidad y acceso a UVR.» |
| `ADM-05` | §3.2 | `/admin/catalogs/{code}/items/{id}` | Versiones, definición, criterios, relaciones, idiomas | «Ficha de código: versiones, relaciones e idiomas.» |
| `ADM-06` | §3.3 | `/admin/catalogs/{code}` → «Nuevo código» | Código, Estado, Fuente verificable, «Enviar propuesta» | «Alta como propuesta gobernada; el código se crea tras publicación.» |
| `ADM-07` | §3.4 | `/admin/catalogs/{code}?edit={id}` → «Versión: nombre y texto» | Término preferido, Definición, Criterios clínicos, Idioma | «Edición gobernada de título y descripción por idioma/release.» |
| `ADM-08` | §3.4 | `/admin/catalogs/{code}?edit={id}` → «Relaciones» e «Idiomas» | Campos de relación y cobertura idiomática | «Relaciones e idiomas: se preservan identificadores y cobertura.» |
| `ADM-09` | §3.5 | `/admin/catalogs/proposals` | Bandeja de propuestas con estado y actor | «Bandeja de solicitudes de cambio de catálogo.» |
| `ADM-10` | §3.6 | `/admin/catalogs/proposals/{id}` | Tabla de revisiones + «Registrar revisión» (clínica/técnica) | «Doble revisión clínica y técnica por actores distintos.» |
| `ADM-11` | §3.6 | `/admin/catalogs/proposals/{id}` | «Decisión gestionada» (evidencia) y «Publicar» | «Decisión con evidencia y publicación controlada.» |
| `ADM-12` | §4 | `/admin/uvr` | Pestañas A–G, filtros y valoraciones con importe calculado | «Panel UVR A–G; el importe se calcula al mostrar.» |
| `ADM-13` | §4 | `/admin/uvr/catalogs` | Catálogos UVR elegibles disponibles para el usuario | «Catálogos UVR habilitados por elegibilidad y grants.» |
| `ADM-14` | §4.1 | `/admin/uvr/proposals?catalog=...&item=...` | «Valores extraídos del catálogo» + «Editar definición» | «Datos del catálogo base antes de proponer UVR.» |
| `ADM-15` | §4.1 | Mismo formulario → «Nuevos valores UVR» | Prestación/Perfil (o release/metodología), fuente, fechas | «Selección de prestación y perfil que definen componentes aplicables.» |
| `ADM-16` | §4.1 | Mismo formulario → «Componentes» | Work / practice_expense / professional_liability + evidencia y nota | «Tres componentes UVR con evidencia y nota de cálculo.» |
| `ADM-17` | §4.2 | `/admin/uvr/proposals` | Tabla «C» de propuestas UVR (ID, código, fuente, actor, estado) | «Bandeja de propuestas UVR trazadas a su fuente.» |
| `ADM-18` | §4.2 | `/admin/uvr/proposals/{id}` | Revisiones clínica/económica, «Decisión gestionada» | «Revisión clínica y económico-metodológica + decisión con evidencia.» |
| `ADM-19` | §4.3 | `/admin/uvr/tasks` y `/admin/uvr/compare` | Cola de tareas y comparación de valoraciones | «Seguimiento y comparación previa a la aprobación.» |
| `ADM-20` | §4.3 | `/admin/uvr/methodologies` y `/admin/uvr/monetary` | Metodologías, conversiones e índices | «Metodologías y conversiones; importe calculado, nunca almacenado.» |
| `ADM-21` | §5 | `/admin/audit` | Registro de acciones con actor, entidad y estado | «Auditoría de propuestas, revisiones, decisiones y publicaciones.» |

---

## 2. Manual del cliente (`/portal-clientes/{locale}/...`)

| ID | Sección del manual | Pantalla / URL | Qué debe verse | Pie sugerido |
|---|---|---|---|---|
| `CLI-01` | Ingreso | `/portal-clientes/es-AR/login` | Formulario de login y enlace «olvide mi clave» | «Acceso del cliente al portal (`/portal-clientes/{locale}/login`).» |
| `CLI-02` | Alta por invitación | Correo + `/portal-clientes/es-AR/invitations/{token}` | Enlace del correo y formulario: nombre, contraseña, confirmación | «Aceptación de invitación: el usuario define su contraseña.» *(tapar token)* |
| `CLI-03` | Recuperación | `/portal-clientes/es-AR/forgot` y `/reset/{token}` | Solicitud de email y carga de nueva contraseña | «Reset de contraseña con token por correo.» *(tapar token)* |
| `CLI-04` | Inicio | `/portal-clientes/es-AR/` | Panel con organización activa y navegación | «Home del portal de clientes.» |
| `CLI-05` | Organización | `/portal-clientes/es-AR/organizations` | Organizaciones activas, cambio y edición de datos | «Organización activa y cambio de contexto.» |
| `CLI-06` | Miembros | `/portal-clientes/es-AR/members` | Tabla de miembros, roles e invitaciones pendientes | «Gestión de miembros e invitaciones (roles del portal-clientes).» |
| `CLI-07` | Credenciales | `/portal-clientes/es-AR/credentials` | Tabla de API keys: prefijo, últimos 4, estado, botones Crear/Rotar/Revocar | «Credenciales API: solo se muestran prefijo y últimos 4 dígitos.» |
| `CLI-08` | Credenciales | Pantalla de creación con secreto único | Mensaje «guarde esta clave, no se volverá a mostrar» | «La clave completa se muestra una sola vez al crear/rotar.» *(reemplazar por `org_XXXX...`)* |
| `CLI-09` | Servicios | `/portal-clientes/es-AR/servicios` | «Catálogo verificado» y formulario «Solicitar servicios» | «Catálogo verificado de endpoints y solicitud de servicios (informativo; no otorga permisos).» |
| `CLI-10` | Solicitud | `/portal-clientes/es-AR/servicios/requests/{id}` | Detalle, ítems, eventos, respuesta y cancelación | «Seguimiento de la solicitud comercial del cliente.» |
| `CLI-11` | Facturación | `/portal-clientes/es-AR/billing` y `/billing/open` | Enlace al portal nativo de Invoice Ninja | «Acceso a facturación: el portal-clientes enlaza a Invoice Ninja.» |
| `CLI-12` | Soporte | `/portal-clientes/es-AR/support` | Tickets / enlace SSO a FreeScout | «Soporte del cliente.» |

---

## 3. Manual del operador (`/operaciones`)

| ID | Sección del manual | Pantalla / URL | Qué debe verse | Pie sugerido |
|---|---|---|---|---|
| `OPS-01` | Inicio | `/operaciones/commercial` | Panel de organizaciones y vínculos comerciales | «Área interna de operaciones comerciales.» |
| `OPS-02` | Vínculo | `/operaciones/commercial/organizations/{id}` | Datos fiscales, búsqueda en Invoice Ninja y vínculo | «Vínculo entre organización técnica y cliente de Invoice Ninja.» |
| `OPS-03` | Revisión | `/operaciones/commercial/reviews/{id}` (botón de resolución) | Decisión de coincidencia / rechazo y nota | «Resolución humana de coincidencias ambiguas.» |
| `OPS-04` | Bandeja | `/operaciones/commercial/requests` | Filtros por estado/organización y listado | «Bandeja de solicitudes comerciales autenticadas.» |
| `OPS-05` | Detalle | `/operaciones/commercial/requests/{id}` | Solicitud, ítems, eventos y estados permitidos | «Detalle de solicitud comercial y transiciones disponibles.» |
| `OPS-06` | PDF | `/operaciones/commercial/requests/{id}/pdf` | Vista previa del PDF de la solicitud | «PDF de solicitud para respaldo/comunicación.» |
| `OPS-07` | Acciones | Formularios de estado, información y nota en `/operaciones/commercial/requests/{id}` | Selector `status`, `reason`/`resolution_note`, `visibility`, mensaje, nota interna | «Cambio de estado, pedido de información y nota interna; al aprobar se intenta asegurar cliente en IN.» |
| `OPS-08` | Solicitudes públicas | `/operaciones/solicitudes` | Listado de `public_service_request` (incluidas demos) | «Seguimiento de solicitudes públicas y demos API.» |

---

## 4. Manual administrativo del portal-clientes (registro interno)

| ID | Sección del manual | Pantalla / URL | Qué debe verse | Pie sugerido |
|---|---|---|---|---|
| `PADM-01` | Alta organización | `/admin/organizations` | Formulario de organización y asignación de owner | «Alta administrativa de la organización técnica (no existe auto-registro).» |
| `PADM-02` | Panel operador | `/portal-clientes/es-AR/servicios` → bloque de operador | Formularios «Nuevo contrato», verificación de pago y activación | «Registro administrativo: contrato, verificación de pago/condición y entitlement.» |
| `PADM-03` | Verificación | Mismo bloque, estado `commercial_verified` | Referencia externa, nota y quién verificó | «Verificación administrativa con evidencia externa; no guarda importes.» |
| `PADM-04` | Activación | Mismo bloque, entitlement activo | Servicio, organización, contrato verificado y estado | «Activación técnica manual posterior al pago verificado.» |

---

## 5. Manual de cobranza / Invoice Ninja (`gestion.origen.ar`)

Estas capturas son del **sistema externo** Invoice Ninja; no corresponden a una ruta de este repositorio.

| ID | Sección del manual | Pantalla | Qué debe verse | Pie sugerido |
|---|---|---|---|---|
| `COB-01` | Cliente | Ficha de cliente en Invoice Ninja | Identificación fiscal, contacto, portal de cliente | «Invoice Ninja: fuente de verdad comercial del cliente.» |
| `COB-02` | Presupuesto | Presupuesto aceptado | Ítems, estado y referencia | «Presupuesto comercial; el sistema propio no lo genera automáticamente.» |
| `COB-03` | Factura/cobro | Factura y pago registrado | Estado de pago y vencimiento | «Estado «al día» y vencimiento: se consultan aquí, no en `os_customer`.» |
| `COB-04` | Enlace | Pantalla de acceso del portal de facturación | URL/portal nativo que enlaza `/billing` | «El portal-clientes redirige al portal nativo de Invoice Ninja.» |

---

## 6. Manual demo API (`/solicitud`)

| ID | Sección del manual | Pantalla / URL | Qué debe verse | Pie sugerido |
|---|---|---|---|---|
| `DEMO-01` | Solicitud | `/solicitud` (localizado) | Selección de servicio demo y formulario de email | «Solicitud pública de demo API (10 días, una por email).» |
| `DEMO-02` | Confirmación | Pantalla de resultado tras enviar demo | Mensaje de éxito específico de demo (sin mención de «revisión humana») | «La demo emite la clave en el acto; no pasa por revisión humana.» |
| `DEMO-03` | Correo | Correo recibido | Asunto/cuerpo del correo de acceso demo con clave y vencimiento | «Se envía únicamente el correo de acceso demo.» *(tapar clave real)* |
| `DEMO-04` | Rechazo | Pantalla tras repetir email ya usado | Mensaje `trial_already_requested` | «Un email que ya tuvo demo no puede solicitar otra.» |
| `DEMO-05` | Consumo | Respuesta HTTP de `/v1/*` con clave demo | `200`, `403 trial_expired`, `429 rate_limit_exceeded` / cuota diaria | «Validación de la clave demo: vigencia, 1 req/s y cupo diario.» *(tapar clave)* |

---

## 7. Orden sugerido de armado

1. **Colaboradores `/admin`** (`ADM-01..21`) — ya tiene manual con capturas indicadas en cada paso.
2. **Cliente portal-clientes** (`CLI-01..12`).
3. **Operador `/operaciones`** (`OPS-01..08`).
4. **Administración interna portal-clientes** (`PADM-01..04`).
5. **Cobranza / Invoice Ninja** (`COB-01..04`).
6. **Demo API** (`DEMO-01..05`).
