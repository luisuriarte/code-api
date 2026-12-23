# Manual para colaboradores: códigos, descripciones y UVR en `/admin` (Gestión)

**Fecha:** 2026-12-23  
**Destinatarios:** colaboradores que cargan/actualizan códigos, títulos y descripciones, y colaboradores que proponen valoraciones UVR.  
**URL base:** panel `/admin` (ruta sin prefijo de idioma). No es `/operaciones` ni `/portal-clientes`.  
**Evidencia:** `portal/Router.php`, `portal/Controllers/AdminCatalogController.php`, `portal/Controllers/AdminUvrController.php`, `portal/Admin/{Rbac,CatalogGovernanceService,UvrGovernanceService,GovernanceService}.php`, `portal/Views/admin/{catalogs,uvr}/*`, `portal/translations/messages.es-AR.yaml`, `docs/audit/implementacion-uvr-multicatalogo.md` (§7b).

> **Cómo usar este manual:** cada paso incluye un bloque **`[CAPTURA ADM-NN]`** que indica la pantalla exacta, qué debe verse y el pie sugerido para el documento final. Antes de capturar, ocultá correos personales, tokens o datos de producción sensibles; si es material de capacitación, usá el entorno de prueba.

---

## 1. Regla de oro y responsabilidades

**Nunca se edita directamente el catálogo publicado ni un valor UVR publicado.** Todo cambio pasa por:

`Propuesta → 2 revisiones aprobadas (roles distintos, actores distintos) → Decisión con evidencia → Publicación`

- La publicación de cambios de catálogo se ejecuta mediante el aplicador gestionado de la base (`SECURITY DEFINER`), no con escritura directa del usuario web.
- Quien propone **no puede** aprobar su propia propuesta (`Rbac::canApprove`).
- Se exige `source_reference` (fuente verificable) en toda propuesta y `evidence_reference` en toda decisión.
- Los permisos se validan siempre en backend; la UI solo muestra u oculta botones.

### 1.1 Roles y permisos (`portal/Admin/Rbac.php`)

| Rol | Permisos principales (`catalog.*`) | Qué puede hacer |
|---|---|---|
| `collaborator` | `view`, `propose` | Consultar y enviar propuestas |
| `editor` | `view`, `propose`, `edit_draft` | Además preparar borradores/definiciones |
| `reviewer` | `view`, `review`, `approve` | Registrar revisión y decidir (nunca en propuesta propia) |
| `publisher` | `view`, `publish` | Publicar propuestas aprobadas |
| `catalog_admin` | `view`, `propose`, `edit_draft`, `review`, `publish`, `audit.view` | No tiene `catalog.approve` |
| `superadmin` | `*` | Todo, incluido gestión de organizaciones, invitaciones y grants |

Además de los permisos globales del rol, **cada usuario necesita grants por catálogo** (`os_admin.catalog_grant`) para las operaciones `view`, `propose`, `edit_draft`, `review`, `approve`, `publish`. Una denegación explícita gana sobre un permiso amplio. Si un catálogo no aparece en los selectores, revisar grants antes de suponer que es un problema de elegibilidad.

**Estado verificado en producción (2026-12-22, `docs/audit/implementacion-uvr-multicatalogo.md` §7b):**
- Elegibilidad UVR activa: `dentar-pr`, `kinesiologia`, `nn-pmo`, `oftar-pr`.
- Diagnósticos **no** elegibles para UVR: `dentar-dx`, `oftar-dx` (0 filas habilitadas).
- Grants `os_admin.catalog_grant` para `nn-pmo` y `kinesiologia` con `view`, `edit_draft`, `propose`, `review`, `approve`, `publish` (`allowed=true`).
- `origen_admin` tiene solo `SELECT` sobre `public.v_os_uvr_multicatalog_work`; `origen_med` no tiene escritura.

### 1.2 Criterios UVR multicatálogo (recordatorio operativo)

- Elegibilidad solo por **prestación profesional valiosa**: `dentar-pr`, `oftar-pr`, `kinesiologia`, `nn-pmo` (según gobernanza vigente).
- **No** se crean equivalencias por similitud de texto.
- **No** se alteran valores publicados sin propuesta gobernada.
- Se preservan códigos originales e identificadores (`CODIGO_ANTERIOR`, `ORIGEN_KIN`, etc.); kinesiología usa `KIN-PR-000001..000024` y no tiene `KIN-DX-*`.

---

## 2. Acceso y alta de colaboradores

### 2.1 Ingreso al panel
1. Abrir `/admin/login`.
2. Ingresar email y contraseña; si corresponde completar reset desde `/admin/forgot` y `/admin/reset`.

**[CAPTURA ADM-01]**
- **Pantalla:** `/admin/login` (o `/admin` ya autenticado, con menú lateral visible).
- **Qué debe verse:** formulario de acceso / pantalla de inicio del panel con el menú de Gestión y el usuario activo.
- **Pie sugerido:** *«Acceso al panel `/admin`. El menú muestra las áreas disponibles según rol y grants del colaborador.»*
- **Nota:** no capturar contraseñas ni tokens.

### 2.2 Invitar a un colaborador (solo con `admin.invites.manage`)
Ruta: `/admin/invitations` → formulario de invitación (`AdminInvitationController::store`, `GovernanceService::createInvitation`).

Campos: organización, email, rol, mensaje, TTL de la invitación y **grants por catálogo** (chips `view | propose | edit_draft | review | approve | publish` por cada catálogo; sección plegable de denegaciones explícitas).

1. Elegir organización activa y rol.
2. Marcar los grants necesarios para los catálogos que el colaborador trabajará.
3. Enviar invitación: se genera token (hash en base) y se envía correo con enlace `/admin/invite?token=...`.
4. El colaborador abre el enlace, define nombre y contraseña en `/admin/invite` y queda habilitado.

**[CAPTURA ADM-02]**
- **Pantalla:** `/admin/invitations` con el formulario de invitación y el selector de grants por catálogo desplegado.
- **Qué debe verse:** selector de organización/rol, chips de operaciones por catálogo (ej. `dentar-pr`, `kinesiologia`, `nn-pmo`, `oftar-pr`), botón de denegaciones.
- **Pie sugerido:** *«Alta de colaborador: rol global + permisos por catálogo. Sin grant de catálogo, el colaborador no ve ni puede proponer sobre ese catálogo.»*
- **Nota:** ocultar emails reales si el manual es público.

### 2.3 Ajustar grants de un colaborador existente
Ruta: `/admin/organizations/{id}` → membresías → `/admin/grants/{membership_id}` (`AdminMembershipController::grant`).

**[CAPTURA ADM-03]**
- **Pantalla:** `/admin/organizations/{id}` (detalle de organización y miembros) o el formulario de grants de la membresía.
- **Qué debe verse:** rol asignado y casillas de operaciones por catálogo.
- **Pie sugerido:** *«Grants por catálogo de una membresía. Se usan tanto para gestión de códigos como para propuestas UVR.»*

---

## 3. Códigos y descripciones (`/admin/catalogs`)

Pestañas: **«Catálogos y códigos»** (`/admin/catalogs`) y **«Solicitudes»** (`/admin/catalogs/proposals`).

### 3.1 Elegir catálogo y buscar un código
1. Entrar a `/admin/catalogs`.
2. En «Elegir catálogo», seleccionar el catálogo y pulsar **Abrir**.
3. En «Buscar códigos» ingresar código, identificador o término y pulsar **Buscar**.
4. La tabla muestra: Código, Identificadores, Término preferido, Estado, Categoría del concepto y el botón **«Ver UVR»**.

**[CAPTURA ADM-04]**
- **Pantalla:** `/admin/catalogs/{code}` con resultados de búsqueda.
- **Qué debe verse:** selector de catálogo, buscador, columnas Código / Identificadores / Término preferido / Estado / Categoría del concepto y botón «Ver UVR».
- **Pie sugerido:** *«Listado de códigos del catálogo. «Identificadores» conserva los códigos originales y de trazabilidad; el botón «Ver UVR» lleva a la propuesta valorable de ese ítem.»*

### 3.2 Ver detalle de un código
Ruta: `/admin/catalogs/{code}/items/{item_id}` (icono de enlace externo en la fila).
Muestra versiones, relaciones, idiomas y acceso UVR.

**[CAPTURA ADM-05]**
- **Pantalla:** `/admin/catalogs/{code}/items/{item_id}`.
- **Qué debe verse:** ficha del código con versiones (término, definición, criterios clínicos, idioma), relaciones e idiomas del catálogo.
- **Pie sugerido:** *«Ficha de un código: versiones, definición, criterios clínicos, relaciones e idiomas habilitados.»*

### 3.3 Proponer un código nuevo
1. En `/admin/catalogs/{code}`, sección **«Nuevo código»** (`operation=create`).
2. Completar: catálogo, **Código** (`permanent_code`), **Estado** (`active|retired|superseded`), fuente verificable y los datos de versión/release/idioma que correspondan.
3. Pulsar **«Enviar propuesta»**. El código **no** se crea hasta aprobación y publicación.

**[CAPTURA ADM-06]**
- **Pantalla:** `/admin/catalogs/{code}` → panel «Nuevo código» (mitad derecha).
- **Qué debe verse:** campos Código, Estado, Fuente verificable y botón «Enviar propuesta».
- **Pie sugerido:** *«Alta de código como propuesta gobernada. El alta efectiva ocurre solo tras dos revisiones, decisión y publicación.»*

### 3.4 Proponer cambios de descripción / definición / título
1. En la tabla, hacer clic sobre el **código** (abre `?edit={item_id}`), sección **«Editar código»** (`operation=update`).
2. Completar **solo** los campos a modificar, agrupados en:
   - **Ítem: código y estado** (`permanent_code`, `status`).
   - **Categoría del concepto** (`clinical_category_code`: dimensión transversal, no se graba en `os_catalog`).
   - **Release y vigencia** (`release_id`, `version_tag`, `valid_from`, `valid_to`, `release_status`).
   - **Versión: nombre y texto** (`preferred_term`, `definition`, `clinical_criteria`, `language_code` ∈ `es-AR|es|en|pt-BR`).
   - **Relaciones** (`target_item_id`, `relation_type`, `source_field`, `source_value`, `provenance`).
   - **Idiomas** (`language_code`, `enabled`, `coverage_status` ∈ `original|complete|partial|planned|undetermined`).
   - **Fuente verificable** (`source_reference`, obligatorio).
3. Pulsar **«Enviar propuesta»**.

**[CAPTURA ADM-07]**
- **Pantalla:** `/admin/catalogs/{code}?edit={item_id}` → «Editar código», sección «Versión: nombre y texto».
- **Qué debe verse:** Término preferido, Definición, Criterios clínicos, Idioma y, más abajo, Fuente verificable y «Enviar propuesta».
- **Pie sugerido:** *«Edición gobernada de la descripción: término preferido, definición y criterios clínicos por idioma y release.»*

**[CAPTURA ADM-08]**
- **Pantalla:** `/admin/catalogs/{code}?edit={item_id}` → secciones «Relaciones» e «Idiomas del catálogo».
- **Qué debe verse:** campos de relación y de cobertura idiomática.
- **Pie sugerido:** *«Relaciones e idiomas: se preservan identificadores y se registra cobertura de cada traducción.»*

### 3.5 Bandeja de solicitudes de cambio de catálogo
Ruta: `/admin/catalogs/proposals` → **«Solicitudes»**; detalle `/admin/catalogs/proposals/{id}`.

**[CAPTURA ADM-09]**
- **Pantalla:** `/admin/catalogs/proposals`.
- **Qué debe verse:** tabla de propuestas con ID, asunto, fuente, actor, estado de revisión y fecha.
- **Pie sugerido:** *«Bandeja de propuestas de catálogo: cada cambio espera dos revisiones y una decisión con evidencia.»*

### 3.6 Revisiones, decisión y publicación (catálogo)
En `/admin/catalogs/proposals/{id}`:
1. **Revisión 1 y 2** (`catalog.review`): roles `clinical` y `technical`, actores distintos, resultado `approved|reviewed|unreviewed` y `rationale` obligatorio. Con ambas revisiones `approved`, el estado pasa a `reviewed`.
2. **Decisión** (`catalog.approve` + grant `approve` del catálogo): `evidence_reference` obligatorio; no se permite autoprobación; se registran decisiones por revisión aprobada y el estado pasa a `approved`.
3. **Publicación** (`catalog.publish` + grant `publish`): botón habilitado solo si el estado es `approved`; ejecuta el aplicador gestionado de la base.

**[CAPTURA ADM-10]**
- **Pantalla:** `/admin/catalogs/proposals/{id}` con la tabla de revisiones y el formulario «Registrar revisión».
- **Qué debe verse:** roles «Revisión clínica» / «Revisión técnica», resultado, fundamento y botón «Guardar revisión».
- **Pie sugerido:** *«Doble revisión de una propuesta de catálogo: clínica y técnica, por personas distintas.»*

**[CAPTURA ADM-11]**
- **Pantalla:** `/admin/catalogs/proposals/{id}` con «Decisión gestionada» y/u opción «Publicar» visibles.
- **Qué debe verse:** Referencia de evidencia, «Registrar decisión» y, una vez aprobada, el bloque de publicación con «Publicar».
- **Pie sugerido:** *«Decisión con evidencia y publicación controlada. El catálogo publicado solo cambia después de este paso.»*

---

## 4. UVR (`/admin/uvr`, vistas A–G)

Todas las vistas cuelgan de `/admin` y exigen `catalog.view` + grants. No se crean rutas `/v1` ni `/fhir` y no se publican valores no aprobados.

| Pestaña | Ruta | Contenido |
|---|---|---|
| **A** | `/admin/uvr` | Valoraciones con filtros por catálogo/especialidad y cálculo de importe en presentación |
| **B** | `/admin/uvr/catalogs` | Catálogos sobre los que se puede proponer (según elegibilidad + grants `edit_draft`) |
| **C** | `/admin/uvr/proposals` | Bandeja y formulario de propuesta UVR |
| **D** | `/admin/uvr/tasks` | Cola derivada del estado de solicitudes y revisiones (no tabla propia) |
| **E** | `/admin/uvr/compare` | Comparación de valoraciones por componentes |
| **F** | `/admin/uvr/methodologies` | Metodología, versión, fuente y estado |
| **G** | `/admin/uvr/monetary` | Conversiones e índices geográficos (importe calculado, nunca almacenado) |

**[CAPTURA ADM-12]**
- **Pantalla:** `/admin/uvr` (pestaña A) con las pestañas A–G visibles.
- **Qué debe verse:** navegación A–G, filtros de catálogo/especialidad y tabla de valoraciones con importe calculado.
- **Pie sugerido:** *«Panel UVR: pestañas A–G. Los importes se calculan al mostrar; la UVR no constituye por sí misma un arancel.»*

**[CAPTURA ADM-13]**
- **Pantalla:** `/admin/uvr/catalogs` (pestaña B).
- **Qué debe verse:** listado de catálogos UVR elegibles habilitados para el usuario según grants.
- **Pie sugerido:** *«Catálogos UVR disponibles para proponer. Si falta uno, se revisa la elegibilidad y los grants del colaborador.»*

### 4.1 Flujo para proponer una valoración UVR (pestaña C)
Enlace directo desde la tabla de códigos: botón **«Ver UVR»** → `/admin/uvr/proposals?service_item_id={id}` (el servidor resuelve el catálogo del ítem).

1. **Elegir catálogo** y **buscar código** (o usar el enlace «Ver UVR»).
2. Hacer clic en el código deseado: se cargan los **«Valores extraídos del catálogo»** (código, término preferido, estado, release, idioma, definición, criterios, vigencia). Si hace falta corregir la definición, existe el enlace **«Editar definición del código»** (requiere `catalog.edit_draft`).
3. En **«Nuevos valores UVR»** completar:
   - Si el modo transversal está activo: **Prestación de referencia** (vinculada al código) y **Perfil de valoración** (define qué componentes aplican y la metodología; no se carga a mano).
   - En modo legacy: `release_id`, `version_tag`, `methodology`.
   - `version_tag`, **Fuente verificable**, **Fecha de evaluación**, **Vigencia desde/hasta** (opcionales).
   - Componentes: **Trabajo profesional** (`work`), **Gastos de prestación** (`practice_expense`), **Cobertura de responsabilidad profesional** (`professional_liability`); cada uno con Valor (decimal), «No aplicable», «Evidencia de ajuste negativo» y «Nota de cálculo».
4. Pulsar **«Enviar propuesta»**.

**[CAPTURA ADM-14]**
- **Pantalla:** `/admin/uvr/proposals?catalog={code}&item={id}` → bloque «Valores extraídos del catálogo».
- **Qué debe verse:** código, término preferido, definición, criterios clínicos, release/vigencia y enlace «Editar definición del código».
- **Pie sugerido:** *«Datos tomados del catálogo antes de proponer UVR. La propuesta siempre apunta a un código existente del catálogo elegido.»*

**[CAPTURA ADM-15]**
- **Pantalla:** `/admin/uvr/proposals?catalog={code}&item={id}` → formulario «Nuevos valores UVR» (parte superior: prestación/perfil o release/metodología, fuente, fechas).
- **Qué debe verse:** selectores de Prestación de referencia y Perfil de valoración (si aplica), Fuente verificable, Fecha de evaluación y Vigencias.
- **Pie sugerido:** *«Selección de prestación y perfil: el perfil determina metodología y componentes aplicables.»*

**[CAPTURA ADM-16]**
- **Pantalla:** mismo formulario → «Componentes de la valoración» y botón «Enviar propuesta».
- **Qué debe verse:** los tres componentes con Valor, casilla «No aplicable», Evidencia de ajuste negativo y Nota de cálculo.
- **Pie sugerido:** *«Componentes UVR: trabajo profesional, gastos de prestación y responsabilidad profesional, con evidencia y nota de cálculo.»*

### 4.2 Bandeja, revisiones, decisión y publicación UVR
1. En la parte inferior de `/admin/uvr/proposals`, tabla de propuestas (ID, código, fuente, actor, estado, creada) → abrir `/admin/uvr/proposals/{id}`.
2. **Revisiones** (`catalog.review` + grant `review`): roles **`clinical`** y **`economic`** (revisión clínica y económica/metodológica), actores distintos, `rationale` obligatorio, resultado `approved|reviewed|unreviewed`. Con ambas `approved` → `reviewed`.
3. **Decisión** (`catalog.approve` + grant `approve`): `evidence_reference` obligatorio, sin autoprobación; vincula la aprobación a la valoración y pasa el estado a `approved`.
4. **Publicación** (`catalog.publish` + grant `publish`): desde la vista A o el detalle, según la valoración aprobada. No se publican valores sin decisión aprobada.

**[CAPTURA ADM-17]**
- **Pantalla:** `/admin/uvr/proposals` → tabla «C» de propuestas UVR.
- **Qué debe verse:** ID, código, fuente verificable, actor solicitante, estado (`proposed`/`reviewed`/`approved`) y fecha.
- **Pie sugerido:** *«Bandeja de propuestas UVR. Cada propuesta queda trazada a su fuente y solicitante.»*

**[CAPTURA ADM-18]**
- **Pantalla:** `/admin/uvr/proposals/{id}` → «Detalle de propuesta UVR», revisiones y decisión.
- **Qué debe verse:** cambio propuesto, tabla de revisiones (clínica / económica y metodológica), formulario «Registrar revisión», «Decisión gestionada» con «Referencia de evidencia».
- **Pie sugerido:** *«Revisión clínica y económico-metodológica, decisión con evidencia y publicación posterior de la valoración UVR.»*

### 4.3 Vistas de consulta (D–E–F–G)

**[CAPTURA ADM-19]**
- **Pantalla:** `/admin/uvr/tasks` (D) y `/admin/uvr/compare` (E).
- **Qué debe verse:** cola de tareas pendientes derivada del estado de solicitudes; comparación de valoraciones por componentes.
- **Pie sugerido:** *«Seguimiento de tareas pendientes y comparación de valoraciones antes de aprobar.»*

**[CAPTURA ADM-20]**
- **Pantalla:** `/admin/uvr/methodologies` (F) y `/admin/uvr/monetary` (G).
- **Qué debe verse:** metodología/versión/fuente/estado; conversiones e índices geográficos.
- **Pie sugerido:** *«Metodologías y conversiones monetarias. El importe se calcula en la presentación, nunca se almacena como valor publicado.»*

---

## 5. Auditoría

Ruta: `/admin/audit` (`audit.view`). Registra acciones como `catalog_change_proposed`, `catalog_review_recorded`, `catalog_decision_recorded`, `uvr_valuation_proposed`, `uvr_review_clinical_recorded`, `uvr_review_economic_recorded`, `uvr_decision_recorded`, `uvr_published`, invitaciones y grants.

**[CAPTURA ADM-21]**
- **Pantalla:** `/admin/audit`.
- **Qué debe verse:** traza de acciones con actor, tipo de entidad, entidad y estado posterior.
- **Pie sugerido:** *«Auditoría de gobernanza: cada propuesta, revisión, decisión y publicación queda registrada con actor.»*

---

## 6. Solución de problemas frecuentes

| Síntoma | Causa probable | Acción |
|---|---|---|
| No aparece un catálogo en los selectores | Falta `os_admin.catalog_grant` para ese catálogo u operación | Revisar grants de la membresía (`/admin/grants/{id}`); ver §2.3 |
| No aparece `kinesiologia` / `nn-pmo` en UVR | Elegibilidad o grants no cargados | Verificar `os_uvr_eligible_catalog` y grants (`docs/audit/implementacion-uvr-multicatalogo.md` §7b) |
| «No se puede aprobar la propia propuesta» | Separación de funciones (`Rbac::canApprove`) | Otra persona con `catalog.approve` + grant `approve` debe decidir |
| «Revisiones incompletas» | Faltan las 2 revisiones aprobadas o se repitió rol/actor | Registrar `clinical` + `technical` (catálogo) o `clinical` + `economic` (UVR) con actores distintos |
| «No hay prestaciones valorables vinculadas» en UVR | El código no tiene prestación vinculada en modo transversal | Vincular la prestación antes de proponer UVR; no usar similitud de texto |
| «Fuente verificable / evidencia requerida» | Campo obligatorio vacío | Completar `source_reference` en propuesta y `evidence_reference` en decisión |
| Botón «Publicar» no aparece | La propuesta aún no está `approved` o falta grant `publish` | Completar revisiones + decisión y verificar grants |

---

## 7. Checklist para el colaborador

- [ ] Ingresé a `/admin` con mi usuario y verifiqué mis grants de catálogo.
- [ ] Identifiqué el catálogo y el código correcto (sin crear equivalencias por texto similar).
- [ ] Completé `source_reference` verificable.
- [ ] Para descripciones: revisé término preferido, definición, criterios clínicos, idioma, release y vigencia.
- [ ] Para UVR: verifiqué prestación vinculada, perfil y los tres componentes con evidencia/nota.
- [ ] La propuesta fue revisada por dos roles distintos y dos actores distintos.
- [ ] Otra persona registró la decisión con `evidence_reference`.
- [ ] Solo después se publicó y se verificó el resultado en `/admin/catalogs` o `/admin/uvr`.
- [ ] Las capturas del manual no exponen secretos ni datos personales reales.
