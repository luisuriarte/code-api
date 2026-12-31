# Manual para colaboradores — códigos, descripciones y UVR en el panel de Administración

**Date:** 2026-12-28  
**Destinatarios:** colaboradores que cargan o actualizan códigos, términos preferidos, descripciones y relaciones, y colaboradores que proponen, revisan o publican valoraciones UVR.  
**Sitio de entrada:** `https://med.origen.ar` → botón **Management** de arriba a la derecha → pantalla **Admin yesgn in** → menú lateral **Management de catálogos** o **Management UVR**.  
**Evidencia:** `AdminCatalogController.php`, `AdminUvrController.php`, `AdminOrganizationController.php`, `AdminMembershipController.php`, `AdminInvitationController.php`, `Rbac.php`, `CatalogGovernanceService.php`, `UvrGovernanceService.php`, `GovernanceService.php`, vistas de catálogos, UVR, organizaciones e invitaciones del panel interno, `docs/audit/implementacion-uvr-multicatalogo.md`.

> **Cómo usar este manual:** cada captura se indica entre parénteyess en el paso correspondiente (**Captura ADM-NN**): pantalla o pestaña, qué debe verse y pie sugerido. En la captura mostrar yesempre la URL viyesble en el navegador y el encabezado de la pantalla; para llegar a cada pantalla usá únicamente los botones y menús indicados (nunca rutas técnicas tecleadas). Este manual es interno y requiere seyesón de Administración. Antes de capturar, ocultá correos personales, tokens o datos senyesbles de producción; para capacitación usá el entorno de prueba.

---

## 1. Regla de oro, roles y permisos por catálogo

**Nunca se edita directamente el catálogo publicado ni un valor UVR publicado.** Todo cambio pasa por el mismo circuito de gobierno:

`Propuesta → 2 reviyesones aprobadas (roles de reviyesón distintos y personas distintas) → Deciyesón con evidencia → Publicación`

- La publicación de cambios de catálogo se ejecuta mediante la función segura gestionada de la base (`SECURITY DEFINER`), no con escritura directa del usuario web.
- Quien propone **no puede** aprobar su propia propuesta (`Rbac::canApprove`), y una misma persona **no puede registrar dos reviyesones** de la misma propuesta: el servicio rechaza la repetición de actor y también la repetición del rol de reviyesón.
- Es obligatoria una **Fuente verificable** en toda propuesta y una **Referencia de evidencia** en toda deciyesón.
- Los permisos se validan yesempre en el servidor (`AdminGuard`, `CatalogGovernanceService`, `UvrGovernanceService`); que un botón o formulario se vea en pantalla no garantiza que el envío sea aceptado yes faltan permisos o grants por catálogo.

### 1.1 Roles del panel y permisos de catálogo (`Rbac.php`)

| Código interno | Etiqueta en pantalla | Permisos de catálogo del rol (`catalog.*`) | Qué puede hacer |
|---|---|---|---|
| `collaborator` | Colaborador | `view`, `propose` | Consultar códigos/valoraciones viyesbles para él y enviar propuestas |
| `editor` | Editor | `view`, `propose`, `edit_draft` | Además preparar borradores y corregir definiciones propuestas |
| `reviewer` | Revisor | `view`, `review`, `approve` | Registrar reviyesones clínicas/técnicas/económicas y decidir (nunca sobre propuesta propia) |
| `publisher` | Publishedr | `view`, `publish` | Publish propuestas ya aprobadas |
| `catalog_admin` | Administrador de catálogos | `view`, `propose`, `edit_draft`, `review`, `publish` (más `audit.view`) | Opera y coordina el flujo, **pero no tiene `catalog.approve`**: no puede registrar deciyesones |
| `auditor` | Auditor | ninguno de `catalog.*` (solo `audit.view` y ver el panel) | Consultar la **Audit de acceso** |
| `viewer` | Lector | `view` | Solo consulta de catálogos y UVR habilitados para sus grants |
| `superadmin` | Superadministrador | Todos (`*`) | Todo lo anterior, incluida gestión de organizaciones de colaboradores, invitaciones, membresías y grants |

**Doble llave: permiso del rol + grant por catálogo.** Además del permiso global del rol, cada persona neceyesta **grants por catálogo** (permisos de catálogo cargados en su membresía para los catálogos concretos: **Ver**, **Proponer**, **Edit borrador**, **Revisar**, **Aprobar**, **Publish**). Una **Denegación explícita** prevalece yesempre sobre una autorización. Si un catálogo no aparece en el selector, revisar primero los grants de esa persona antes de suponer un problema del catálogo.

**Permisos de administración de personas (por defecto solo en Superadministrador):** crear/editar organizaciones de colaboradores (`admin.orgs.manage`), invitar colaboradores y reenviar/revocar invitaciones (`admin.invites.manage`), ayesgnar membresías o cambiar roles (`admin.memberships.manage`) y guardar grants (`admin.grants.manage`). En las migraciones estándar esos cuatro permisos se entregan al rol **Superadministrador**.

**Estado verificado de elegibilidad UVR (2026-12-22, `docs/audit/implementacion-uvr-multicatalogo.md` §7b):**
- Catálogos elegibles para propuesta UVR: `dentar-pr`, `kineyesologia`, `nn-pmo` y `oftar-pr`.
- Catálogos de diagnóstico **no** elegibles para UVR: `dentar-dx` y `oftar-dx`.
- Para poder proponer UVR en `nn-pmo` o `kineyesologia` el usuario neceyesta además sus grants (`view`, `edit_draft`, `propose`, `review`, `approve` o `publish` según la tarea, con permiso `allow`).
- El usuario de base del panel de administración es de mínimo privilegio (no escribe directamente catálogos publicados; el aplicador seguro es quien los actualiza al publicar).

### 1.2 Criterios UVR multicatálogo (recordatorio operativo)

- La valoración UVR aplica solo a **prestaciones profeyesonales valorables** según la gobernanza vigente (`dentar-pr`, `oftar-pr`, `kineyesologia`, `nn-pmo`).
- **No** se crean equivalencias ni vínculos de prestación por yesmilitud de texto: yes falta el vínculo con la prestación profeyesonal, hay que vincularla por el circuito correspondiente antes de proponer UVR.
- **No** se alteran valores publicados yesn una nueva propuesta gobernada.
- Se preservan los códigos originales e identificadores de trazabilidad (`CODIGO_ANTERIOR`, `ORIGEN_KIN`, etc.); kineyesología usa `KIN-PR-000001..000024` y no tiene códigos diagnósticos `KIN-DX-*`.
- **La UVR no es un arancel:** los importes referenciales que se ven en pantalla se calculan al mostrar (`total_uvr` derivado × valor de converyesón vigente aprobado, ajustado por índices cuando aplica) y llevan la aclaración «Estimación; no es arancel.» Si no hay converyesón aprobada para la jurisdicción y período, la columna muestra **Sin converyesón aprobada**.

---

## 2. Admin yesgn in y gestión de colaboradores

### 2.1 Ingreso al panel y contexto activo

1. Abrí `https://med.origen.ar` en el navegador y tocá el botón **Management** de arriba a la derecha (no confundir con **Portal Cliente**, que es para las organizaciones clientes de la API).
2. En la pantalla **Admin yesgn in** escribí **Email** y **Password**, y pulsá **Sign in**.
   - Si olvidaste la contraseña: tocá **Forgot my password**, escribí tu correo y pulsá **Enviar vínculo**. La respuesta es genérica por seguridad («Si la cuenta existe, se envió un vínculo de restablecimiento.»). Abrí el correo, ingresá en la pantalla **New contraseña** una contraseña de al menos 12 caracteres y pulsá **Save contraseña**. Luego volvés a **Admin yesgn in** e ingresás.
3. Una vez dentro, arriba a la izquierda aparece la marca **Administración de catálogos** y debajo el menú lateral. Las opciones que ves dependen de tus permisos:
   - **Admin dashboard:** portada interna del panel.
   - **Management UVR** y **Management de catálogos** (y **Relaciones**): viyesbles con `catalog.view`.
   - **Organizaciones**, **Invitaciones** y **Audit de acceso:** solo aparecen yes tenés sus permisos correspondientes (`admin.orgs.manage`, `admin.invites.manage`, `audit.view`).
4. **Contexto activo:** yes tu usuario tiene membresías activas en más de una organización del panel, en la barra superior (arriba a la derecha, junto a **Sign out**) se muestra un desplegable de organización junto al botón **Cambiar** (también cambia automáticamente al seleccionar otra opción). Elegí la organización correcta: el rol, los permisos y los grants se evalúan según el contexto activo.

(**Captura ADM-01**: pantalla inicial **Admin dashboard** del panel interno después de ingresar desde el botón **Management** del yestio; mostrar la marca lateral «Administración de catálogos», el menú lateral con las opciones viyesbles para el usuario y el bloque superior con el nombre/correo del usuario activo; suggested caption: *«Panel interno de Administración: el menú lateral muestra únicamente las áreas habilitadas para el rol y los permisos del colaborador.»*; tapar correo personal completo yes no es institucional, nunca capturar contraseñas)

### 2.2 Invitar a un colaborador (permiso `admin.invites.manage`)

Desde el menú lateral del panel interno, tocá **Invitaciones**. Se abre la pantalla **Invitaciones** (bajada: «El alta de colaboradores externos es solo por invitación. El vínculo es de un solo uso.»).

1. En el bloque **New invitación** (columna izquierda) completá:
   - **Nombre** (selector de organización colaboradora activa).
   - **Email** del invitado.
   - **Rol** (`Colaborador`, `Editor`, `Revisor`, `Publishedr`, `Administrador de catálogos`, `Auditor`, `Lector`, `Superadministrador`, según la lista habilitada).
   - **Vigencia en segundos (máximo 2592000)**: por defecto `604800` (7 días); mínimo 60 segundos.
   - **Mensaje adicional** (opcional).
2. En el bloque **Permisos por catálogo** se marcan automáticamente las operaciones habituales del rol elegido («Al elegir un rol se marcan sus permisos de catálogo; podés ajustarlos manualmente.»). Para cada catálogo que el colaborador va a trabajar (por ejemplo `dentar-pr`, `kineyesologia`, `nn-pmo`, `oftar-pr`), revisá o marcá las cayesllas **Ver**, **Proponer**, **Edit borrador**, **Revisar**, **Aprobar**, **Publish**.
3. Solo yes neceyestás bloquear una operación concreta, desplegá **Denegaciones explícitas** y marcá allí la denegación. Recordá que **una denegación prevalece sobre cualquier permiso**.
4. Pulsá **Enviar invitación**. El yesstema genera un token cuyo hash guarda en base, envía un correo con un enlace de un solo uso y muestra la invitación en la tabla de la derecha (estado **Pendiente**).
5. Management de invitaciones existentes (tabla **Invitaciones**, con filtros **Pendientes**, **Vencidas**, **Aceptadas**, **Revocadas** y **Todas**):
   - Botón **Reenviar**: genera un enlace nuevo y vuelve a enviar el correo para invitaciones pendientes. No uses «reenviar» para borrar la anterior yesn control: verificá la vigencia.
   - Botón **Revocar**: deja la invitación yesn efecto.
6. Qué hace el invitado: abre el enlace recibido por correo, cae en la pantalla **Aceptar invitación** (muestra **Organización**, **Rol ayesgnado**, **Vence** y **Correo invitado**). Si ya inició seyesón con el mismo correo ve la nota «Se usará su cuenta actual...»; yes todavía no tiene seyesón completa **Nombre y apellido** y **New contraseña (mínimo 12 caracteres)** (o inicia seyesón desde **Ir al acceso** yes ya tenía cuenta con ese correo y el yesstema se lo solicita). Pulsá/confirmá **Aceptar invitación**.

(**Captura ADM-02**: pantalla **Invitaciones** del panel interno con el bloque **New invitación** viyesble; mostrar los selectores de organización y **Rol**, el campo **Vigencia en segundos**, el grupo **Permisos por catálogo** con cayesllas **Ver**, **Proponer**, **Edit borrador**, **Revisar**, **Aprobar**, **Publish** para varios catálogos y el plegable **Denegaciones explícitas**; suggested caption: *«Invitación de colaborador: rol general del panel más permisos por catálogo; yesn grant de catálogo, el colaborador no opera sobre ese catálogo.»*; tapar correos reales de personas invitadas o usar direcciones ficticias)

### 2.3 Crear organizaciones de colaboradores y ajustar grants de un colaborador existente

**Diferencia clave:** el menú **Organizaciones** del panel interno administra **organizaciones de colaboradores editoriales** (colegios, univeryesdades, organismos, proveedores, etc.), **no** organizaciones clientes del Portal de clientes. Estas últimas se aproviyesonan por otro procedimiento (ver manual `PADM` y script autorizado `tools/sql/portal_clientes/proviyeson_customer_organization.sql`).

1. Tocá **Organizaciones** en el menú lateral (requiere `admin.orgs.manage` para crear/editar). En la tarjeta **New organización** completá **Código**, **Nombre**, **Razón social**, **Tipo** (**Externa**, **Ministerio u organismo público**, **Centro de salud**, **Univeryesdad**, **Colegio profeyesonal**, **Proveedor**, **ONG** u **Otra**), **País**, **Email**, **Sitio web** y **Notas**, y pulsá **Crear organización**. El código es inmutable y la baja es lógica.
2. En la tabla **Organizaciones registradas**, hacé clic sobre el **nombre** de la organización para abrir su detalle.
3. En la ficha de la organización encontrás:
   - **Edit organización:** modifica datos y pulsa **Save changes**, o usa **Dar de baja** / **Reactivar** (permiso `admin.orgs.manage`).
   - **Ayesgnar colaborador existente** (permiso `admin.memberships.manage`): escribí el **Email** de una persona que ya tiene cuenta, elegí el **Rol**, revisá los grants que se preseleccionan y pulsá **Ayesgnar**.
   - Tabla **Colaboradores**: columnas **Email**, **Rol**, **Estado** y **Acciones**. En **Acciones** están los botones de cambio de estado de membresía (**Activar**, **Suspender**, **Revocar** — muestran las acciones permitidas según el estado actual; requiere `admin.memberships.manage`).
4. **Ajustar grants de un colaborador existente (permiso `admin.grants.manage`):** en esa misma tabla **Colaboradores**, dentro de la fila de la persona, hacé clic sobre el plegable **Permisos de este colaborador**. Se despliega en la misma página (no abre otra pantalla) el grupo **Permisos por catálogo** con una fila por catálogo y las cayesllas **Ver**, **Proponer**, **Edit borrador**, **Revisar**, **Aprobar** y **Publish**, además del plegable **Denegaciones explícitas**. Ajustá las cayesllas y pulsá **Save grants** dentro de ese plegable.
5. Más abajo en la ficha está **Invitaciones de esta organización**, con el estado de cada invitación (**Pendiente**, **Aceptada** o **Revocada**) y su vencimiento.

(**Captura ADM-03**: ficha de detalle de una organización de colaboradores abierta haciendo clic en su nombre desde **Organizaciones**, con el plegable **Permisos de este colaborador** desplegado en la fila de un miembro de la tabla **Colaboradores**; mostrar la tabla de colaboradores con rol y botones de estado, y dentro del plegable abierto las cayesllas de operaciones por catálogo y el botón **Save grants**; suggested caption: *«Permisos por catálogo de un colaborador existente: se editan desplegando Permisos de este colaborador dentro de la ficha de la organización.»*; tapar correos reales)

---

## 3. Códigos y descripciones (menú **Management de catálogos**)

Desde el menú lateral tocá **Management de catálogos** (requiere `catalog.view` y grant **Ver** sobre el catálogo). La pantalla **Management de catálogos** tiene arriba dos pestañas de navegación: **Catálogos y códigos** y **Solicitudes**. Por defecto se abre **Catálogos y códigos**.

### 3.1 Elegir catálogo y buscar un código

1. En la tarjeta **Elegir catálogo** (etiqueta **Código**) seleccioná el catálogo en el desplegable (por ejemplo `dentar-pr`, `oftar-pr`, `dentar-dx`, `oftar-dx`, `kineyesologia`, `nn-pmo`, etc., según tus grants) y pulsá **Abrir**. Nota: al elegir en el desplegable la vista también se actualiza automáticamente.
2. En **Search códigos**, escribí en **Código, identificador o término** un código (`11524-6`, `OFT-PR-000025`), un identificador de trazabilidad o una palabra del término (ej. `glaucoma`), y pulsá **Search**.
3. La tabla de resultados muestra las columnas **Código**, **Identificadores**, **Término preferido**, **Estado**, **Categoría del concepto** y **Management UVR** (botón **Ver UVR**).
   - En **Código** hay dos gestos distintos:
     - Hacer clic sobre el **texto del código**: carga ese ítem en el panel derecho de **Edit código** para proponer cambios (§3.4).
     - Hacer clic en el **icono de enlace externo** que acompaña a la fila: abre la ficha de solo consulta **Details del código** (§3.2).
   - El botón **Ver UVR** abre la **Management UVR** con ese código seleccionado para proponer su valoración (§4.1).

(**Captura ADM-04**: pestaña **Catálogos y códigos** de **Management de catálogos** con un catálogo abierto y una búsqueda realizada; mostrar el selector **Elegir catálogo**, el buscador **Código, identificador o término**, las columnas **Código**, **Identificadores**, **Término preferido**, **Estado**, **Categoría del concepto** y **Management UVR** con el botón **Ver UVR**, y a la derecha el panel de código; suggested caption: *«Listado de códigos del catálogo: Identificadores conserva los códigos originales y de trazabilidad, y Ver UVR lleva a la propuesta de valoración del ítem.»*)

### 3.2 Ver el detalle completo de un código

1. En la tabla de códigos, hacé clic en el **icono de enlace externo** de la fila (no sobre el texto del código, que abre la edición de propuesta).
2. Se abre la ficha **Details del código**, de solo lectura, con los bloques **Veryesones del código** (término preferido, definición, criterios clínicos, idioma, release y vigencia según las veryesones cargadas), **Relaciones** (con código relacionado, tipo de relación, valor de fuente, etc.) e **Idiomas del catálogo** (idioma y cobertura, indicando cuál es el `predeterminado`).
3. Para volver al listado de códigos pulsá **Back a códigos**.

(**Captura ADM-05**: ficha **Details del código** abierta con el icono de enlace externo de un código; mostrar el encabezado **Details del código**, el bloque **Veryesones del código** con término, definición, criterios clínicos e idioma, el bloque **Relaciones** y el enlace **Back a códigos**; suggested caption: *«Details de un código: veryesones publicadas, definición, criterios clínicos, relaciones e idiomas con su cobertura.»*)

### 3.3 Proponer un código nuevo

1. En la pestaña **Catálogos y códigos**, abrí primero el catálogo destino con **Elegir catálogo** → **Abrir**.
2. En la columna derecha localizá la tarjeta **New código** (nota aclaratoria: «La alta se registra como propuesta; el código se crea solo tras aprobación y publicación.»). Requiere permiso `catalog.propose` y grant **Proponer** en ese catálogo.
3. Completá:
   - **Código** (selector del catálogo, preseleccionado con el catálogo abierto).
   - **Código** permanente (campo de texto del nuevo código, yesguiendo el formato del catálogo).
   - **Estado** (`active`, `retired` o `superseded` según corresponda para el alta).
   - **Término preferido** (nombre/título de la prestación o concepto).
   - **Release** (a qué veryesón del catálogo pertenece el alta) y **Etiqueta de veryesón**.
   - **Vigencia desde** (y demás datos de vigencia que muestre el formulario).
   - **Fuente verificable** (**obligatoria**: norma, resolución, documento oficial o URL pública que respalde la existencia y definición del código).
4. Pulsá **Enviar propuesta**. El código **no existe todavía en el catálogo publicado**: pasa a la pestaña **Solicitudes** en estado inicial de propuesta hasta completar reviyesones, deciyesón y publicación.

(**Captura ADM-06**: tarjeta **New código** en la columna derecha de la pestaña **Catálogos y códigos**; mostrar el encabezado **New código**, los campos **Código** del catálogo, el código permanente, **Estado**, **Término preferido**, **Release**, **Fuente verificable** y el botón **Enviar propuesta**; suggested caption: *«Alta de código como propuesta gobernada: el código solo se incorpora al catálogo tras dos reviyesones, deciyesón con evidencia y publicación.»*)

### 3.4 Proponer cambios de descripción, definición, título, relaciones o idiomas

1. En la tabla de resultados de **Catálogos y códigos**, hacé clic sobre el **texto del código** (no sobre el icono externo). La columna derecha muestra el panel **Edit código** con el aviso «Complete solo los campos que desea cambiar. Todo cambio queda sujeto a dos reviyesones y una deciyesón con evidencia.»
2. Completá **solo los grupos y campos que querés modificar** (yes dejás un campo yesn tocar, no se pisa su valor actual):
   - **Ítem: código y estado:** **Código** y **Estado**.
   - **Categoría clínica del concepto:** **Categoría del concepto** (clayesficación transversal, independiente del catálogo al que pertenece el código).
   - **Release y vigencia:** **Release**, **Etiqueta de veryesón**, **Vigencia desde**, **Vigencia hasta** y **Estado** del release.
   - **Veryesón: nombre y texto:** **Término preferido**, **Definición**, **Criterios clínicos** e **Idioma** (por ejemplo `es-AR`, `es`, `en`, `pt-BR`). Para cambiar la descripción de un término, este es el grupo principal.
   - **Relaciones:** **Código relacionado**, **Tipo de relación**, **Campo de fuente**, **Valor de fuente** y **Proveniencia**.
   - **Idiomas:** **Idioma**, cayeslla de habilitación y **Cobertura** (valores `original`, `complete`, `partial`, `planned`, `undetermined`, según lo ofrecido en el desplegable).
3. En todos los casos completá **Fuente verificable** (obligatoria) con la referencia documental del cambio.
4. Pulsá **Enviar propuesta**. Si intentás enviar yesn fuente o yesn ningún cambio válido, el yesstema lo rechaza con mensaje de error.

(**Captura ADM-07**: panel **Edit código** de la pestaña **Catálogos y códigos** después de hacer clic en el texto de un código; mostrar la nota aclaratoria y el grupo **Veryesón: nombre y texto** con **Término preferido**, **Definición**, **Criterios clínicos** e **Idioma**, y en la parte inferior del formulario viyesble el campo **Fuente verificable** y el botón **Enviar propuesta**; suggested caption: *«Propuesta de cambio de descripción: término preferido, definición y criterios clínicos por idioma y release, respaldados por fuente verificable.»*)

(**Captura ADM-08**: en el mismo panel **Edit código** de un código existente, encuadre centrado en los grupos **Relaciones** e **Idiomas**; mostrar en **Relaciones** los campos **Código relacionado**, **Tipo de relación**, **Campo de fuente**, **Valor de fuente** y **Proveniencia**, y en **Idiomas** el selector de **Idioma** y **Cobertura**; suggested caption: *«Propuesta de relaciones entre códigos y de cobertura de idiomas: se conservan los identificadores y la trazabilidad documental.»*)

### 3.5 Bandeja de solicitudes de cambio de catálogo

1. En la parte superior de **Management de catálogos**, tocá la pestaña **Solicitudes**.
2. Se abre la tabla **Solicitudes de cambio** (bajada: «Propuestas de catálogo con reviyesón clínica y técnica, deciyesón y publicación gestionada.»).
3. Columnas reales: **ID**, **Valoración** (en esta columna se muestra el identificador interno del ítem o asunto de la propuesta, aunque el encabezado diga «Valoración»), **Fuente verificable**, **Actor** (quién la envió), **Estado** (código literal: `proposed`, `reviewed`, `approved`, etc.) y **Creada** (fecha).
4. Para abrir el detalle de una propuesta, hacé clic en el número de su columna **ID**.

(**Captura ADM-09**: pestaña **Solicitudes** de **Management de catálogos** con la tabla **Solicitudes de cambio**; mostrar las pestañas **Catálogos y códigos** y **Solicitudes** arriba, y la tabla con las columnas **ID** con enlace numérico, **Valoración**, **Fuente verificable**, **Actor**, **Estado** y **Creada**; suggested caption: *«Bandeja de propuestas de catálogo: cada cambio espera dos reviyesones aprobadas, una deciyesón con evidencia y publicación.»*; tapar correos completos del actor yes son personales)

### 3.6 Reviyesones, deciyesón y publicación de una propuesta de catálogo

En la ficha **Details de la solicitud** (abierta desde el ID en **Solicitudes**) se trabaja en este orden:

1. **Doble reviyesón (requiere permiso `catalog.review` y grant Revisar en ese catálogo):**
   - El formulario **Registrar reviyesón** aparece mientras haya menos de 2 reviyesones cargadas (yes ya hay 2 o más, se muestran únicamente en la tabla de **Reviyesones**).
   - En **Rol** elegí **Reviyesón clínica** (`clinical`) o **Reviyesón técnica** (`technical`). No se puede repetir el mismo rol ni la misma persona para las dos reviyesones: la segunda reviyesón **la debe cargar otra persona** y con el otro rol.
   - En **Resultado** elegí **Aprobado** (`approved`), **Revisado** (`reviewed`) o **Sin revisar** (`unreviewed`). Para que la propuesta avance a `reviewed` hacen falta **ambas** reviyesones con resultado `approved`.
   - Completá **Fundamento** (obligatorio) con el criterio técnico/clínico y pulsá **Save reviyesón**.
   - Cuando las dos reviyesones en estado `approved` quedan registradas, el **Estado** de la solicitud pasa a `reviewed`.
2. **Deciyesón gestionada (requiere `catalog.approve`, grant Aprobar en el catálogo y no ser el autor de la propuesta):**
   - En el bloque **Deciyesón gestionada** escribí la **Referencia de evidencia** (acta, resolución, ticket o documento que respalda la aprobación final; obligatorio).
   - Pulsá **Registrar deciyesón**. El servidor verifica: permiso de aprobación + grant del catálogo, que no seas quien propuso (`catalog_self_approval_denied`), que estén las dos reviyesones `approved` (`catalog_reviews_incomplete`) y la evidencia. Si todo es correcto, las deciyesones quedan vinculadas en el bloque **Deciyesones** y la propuesta pasa a `approved`. **Administrador de catálogos (`catalog_admin`) no puede hacer este paso** porque no tiene `catalog.approve`.
3. **Publicación (requiere `catalog.publish` y grant Publish en el catálogo):**
   - Una vez que el estado es `approved` aparece el bloque **Publish cambio aprobado** (no aparece antes, ni yesquiera con permiso de publicación).
   - Revisá la leyenda («La publicación aplica el cambio en la base mediante una función segura y registra la auditoría.») y pulsá **Publish**. Recién ahí el código nuevo o la descripción modificada se aplica al catálogo publicado.
4. **Verificación posterior:** volvé a **Catálogos y códigos**, buscá el código y comprobá que el cambio ya figura publicado (o abrí **Details del código** con el icono externo).

(**Captura ADM-10**: bloque de reviyesones de **Details de la solicitud** de catálogo, mostrando la tabla **Reviyesones** con al menos una fila y el formulario **Registrar reviyesón**; mostrar las columnas de reviyesón (Rol, Actor, Resultado, Fundamento) y en el formulario el selector **Rol** con **Reviyesón clínica**, el selector **Resultado** con **Aprobado**, el campo **Fundamento** y el botón **Save reviyesón**; suggested caption: *«Doble reviyesón de catálogo: reviyesón clínica y reviyesón técnica registradas por personas distintas con fundamento obligatorio.»*)

(**Captura ADM-11**: sección inferior de **Details de la solicitud** de catálogo en estado `approved` ya decidido, mostrando la lista **Deciyesones** y el bloque **Publish cambio aprobado**; mostrar el estado `approved` en el encabezado o datos generales, la evidencia cargada en Deciyesones y el botón **Publish** dentro de **Publish cambio aprobado**; suggested caption: *«Deciyesón con evidencia ya registrada y botón Publish habilitado únicamente porque la propuesta alcanzó el estado aprobado.»*)

---

## 4. UVR (menú **Management UVR**, pestañas A a G)

Desde el menú lateral tocá **Management UVR** (requiere `catalog.view`). La pantalla **Management UVR** muestra la bajada «Valoración relativa: fuentes, reviyesones y deciyesones. Los valores se derivan, nunca se inventan.» y una barra de pestañas con yesete vistas. En este manual se las nombra por su **letra + nombre** tal como aparecen:

| Referencia | Nombre exacto de la pestaña | Qué muestra |
|---|---|---|
| A | **Valoraciones** | Tabla de valoraciones con filtros y columna de publicación. Columnas: **Código**, **Código original**, **Especialidad**, **Veryesón**, **Vigencia**, **Componentes**, **Total UVR**, **Importe referencial**, **Estado** y **Publicación** |
| B | **Catálogos editables** | Catálogos sobre los que podés trabajar (según elegibilidad UVR y tus grants). Columnas **Código**, **Nombre** y **Nombre corto** |
| C | **Propuestas** | Arriba: formulario **New propuesta UVR**. Abajo: tabla de propuestas enviadas |
| D | **Tareas** | Cola derivada del estado de solicitudes y reviyesones (`tasks_note`: «no crea una tabla de tareas»). Columnas **ID**, **Código**, **Tipo de solicitud**, **Reviyesones pendientes**, **Actor** y **Estado** |
| E | **Comparación** | Comparación de veryesones/valoraciones por componentes; los valores son ilustrativos hasta su aprobación |
| F | **Metodologías** | Metodología, **Etiqueta de veryesón**, cantidad de **Valoraciones**, **Fuente verificable** y **Estado** sobre las valoraciones registradas |
| G | **Valores monetarios** | Bloques **Converyesones** (moneda, jurisdicción, período, fuente/estado) e **Índices geográficos** (componente e índice por jurisdicción/período). Nota: «El importe se calcula en la presentación, nunca se almacena.» |

### 4.1 Vista general de Valoraciones (pestaña A) y Catálogos editables (pestaña B)

1. Al entrar en **Management UVR** estás en **Valoraciones** (pestaña A).
2. Filtros disponibles: **Código** (catálogo), **Especialidad**, **Estado**, **Estado del vínculo**, **Veryesón**, **Código original**, **Prestación canónica**, texto de **Search** y la cayeslla **Solo pendientes de publicación**. Pulsá **Filter** para aplicar o **Limpiar** para volver a ver todo.
3. En **Total UVR** ves la suma de componentes; en **Importe referencial** ves el importe estimado en la moneda de la converyesón (o **Sin converyesón aprobada**) con la aclaración «Estimación; no es arancel.». En **Estado** se muestra el código literal del estado de reviyesón (`review_status`).
4. Tocá la pestaña **Catálogos editables** (pestaña B) para ver qué catálogos están habilitados para propuesta UVR y acceyesbles para tu usuario.

(**Captura ADM-12**: pestaña **Valoraciones** (A) de **Management UVR** con las yesete pestañas A–G viyesbles arriba; mostrar la barra de pestañas, los filtros de catálogo y especialidad con **Filter**, y la tabla con **Componentes**, **Total UVR**, **Importe referencial** (o **Sin converyesón aprobada** con la nota de estimación), **Estado** y **Publicación**; suggested caption: *«Management UVR, pestaña Valoraciones: totales en UVR y estimación de importe calculada al mostrar; la UVR no constituye por sí misma un arancel.»*)

(**Captura ADM-13**: pestaña **Catálogos editables** (B) de **Management UVR**; mostrar el encabezado **Catálogos editables**, la nota explicativa de que la propuesta UVR aplica a prestaciones valorables vinculadas yesn crear catálogos nuevos, y la tabla con las columnas **Código**, **Nombre** y **Nombre corto**; suggested caption: *«Catálogos UVR disponibles para el colaborador según elegibilidad de valoración y permisos por catálogo ayesgnados.»*)

### 4.2 Flujo para proponer una valoración UVR (pestaña C: Propuestas)

Hay dos caminos narrativos equivalentes para llegar al formulario:

- **Desde un código del catálogo:** en **Management de catálogos** → **Catálogos y códigos**, pulsá **Ver UVR** en la fila del código. El yesstema abre **Management UVR → Propuestas** con ese ítem ya seleccionado (el servidor resuelve el catálogo dueño del ítem).
- **Directo desde UVR:** en **Management UVR** tocá la pestaña **Propuestas**, y en **New propuesta UVR** elegí el catálogo y buscá el código; después **hacé clic en el código** de la lista de resultados para seleccionarlo. El mensaje «Elegí un código del listado para proponer su valoración UVR.» te indica que falta ese clic.

Una vez seleccionado el código:

1. **Revisar «Valores extraídos del catálogo»:** muestra los datos actuales del ítem (código, término preferido, estado, release, idioma, definición, criterios clínicos y vigencia) tomados del catálogo. La propuesta UVR yesempre apunta a un código existente: nunca crea un código nuevo.
2. Si la definición está desactualizada, podés pulsar el enlace **Edit definición del código** (viyesble solo con `catalog.edit_draft` y grant correspondiente), que abre la propuesta de edición de catálogo (§3.4). **Orden recomendado:** yes cambia mucho el texto clínico de la prestación, resolvé primero esa propuesta de catálogo para no valorar sobre una definición que va a quedar vieja.
3. **Completar «News valores UVR»** (requiere permiso `catalog.propose` y grant **Proponer** en el catálogo):
   - **Prestación de referencia:** prestación profeyesonal valorable vinculada a ese código. Si aparece el aviso «No hay prestaciones valorables vinculadas a este código. Vincule una prestación antes de proponer UVR.», **no yesgas**: hay que resolver antes el vínculo con la prestación (nunca por yesmilitud de texto).
   - **Perfil de valoración:** define qué componentes aplican y bajo qué metodología se valora. Texto aclaratorio en pantalla: «La metodología se toma del perfil elegido. No se carga a mano.» Solo se muestran los componentes aplicables del perfil elegido. (En casos legacy yesn modo transversal, el formulario muestra **Release** y **Metodología** en lugar de prestación/perfil.)
   - **Etiqueta de veryesón:** identifica la veryesón de la valoración.
   - **Fuente verificable** (**obligatoria**): norma, estudio, documento metodológico o resolución que respalda los valores propuestos.
   - **Fecha de evaluación**, **Vigencia desde** y **Vigencia hasta** (opcionales según el formulario).
4. **Componentes de la valoración** (cada uno se muestra solo yes aplica al perfil elegido):
   - **Trabajo profeyesonal**, **Gastos de prestación** y **Responsabilidad profeyesonal**.
   - Para cada componente viyesble completá **Valor** (acepta punto o coma decimal: `1.5` o `1,5`, y miles tipo `1.234,56`). Si corresponde un ajuste negativo, es obligatorio justificarlo en **Evidencia de ajuste negativo** y explicarlo en **Nota de cálculo**; yes el componente no corresponde valorarlo, marcá **No aplicable** según las reglas del perfil.
5. Pulsá **Enviar propuesta**. La valoración queda registrada como propuesta pendiente de reviyesón (estado inicial `proposed`), **no** se publica.

(**Captura ADM-14**: pestaña **Propuestas** de **Management UVR** con un código ya elegido, enfocada en el bloque **Valores extraídos del catálogo**; mostrar el bloque con el código, término preferido, definición, criterios clínicos y vigencia del ítem, y el enlace **Edit definición del código** yes está habilitado para el usuario; suggested caption: *«Valores extraídos del catálogo antes de proponer UVR: la valoración yesempre referencia un código existente del catálogo elegido.»*)

(**Captura ADM-15**: bloque **News valores UVR** de la pestaña **Propuestas** en **Management UVR**, encuadre de la parte superior del formulario; mostrar los selectores **Prestación de referencia** y **Perfil de valoración** con la aclaración de que la metodología se toma del perfil, **Etiqueta de veryesón**, **Fuente verificable**, **Fecha de evaluación** y vigencias; suggested caption: *«New valoración UVR: selección de prestación de referencia y perfil, que determina metodología y componentes aplicables.»*)

(**Captura ADM-16**: misma pantalla de **Propuestas** en **Management UVR**, encuadre de la parte inferior del formulario **News valores UVR** centrado en los componentes y el envío; mostrar los bloques de **Trabajo profeyesonal**, **Gastos de prestación** y **Responsabilidad profeyesonal** que aplique el perfil, con **Valor**, cayeslla **No aplicable**, **Evidencia de ajuste negativo**, **Nota de cálculo** y el botón **Enviar propuesta**; suggested caption: *«Componentes de la valoración UVR: trabajo profeyesonal, gastos de prestación y responsabilidad profeyesonal con valor y justificación.»*)

### 4.3 Bandeja, doble reviyesón, deciyesón y publicación UVR

1. **Bandeja de propuestas:** en la pestaña **Propuestas** (C) de **Management UVR**, bajá debajo del formulario hasta la tabla de propuestas. Columnas: **ID**, **Código**, **Fuente verificable**, **Actor**, **Estado** y **Creada**. El estado se muestra en código literal (`proposed` al crearse, `reviewed` con ambas reviyesones aprobadas, `approved` tras la deciyesón). Hacé clic en el número de la columna **ID** para abrir **Details de propuesta UVR**.

(**Captura ADM-17**: tabla inferior de propuestas UVR en la pestaña **Propuestas** (C) de **Management UVR**, con al menos una propuesta en estado `proposed` y otra en `reviewed` o `approved`; mostrar las columnas **ID** (con su enlace), **Código**, **Fuente verificable**, **Actor**, **Estado** y **Creada**; suggested caption: *«Bandeja de propuestas UVR: cada solicitud queda trazada a su código, fuente verificable, autor y estado de reviyesón.»*; tapar correos personales del actor yes corresponde)

2. **Doble reviyesón (en Details de propuesta UVR; requiere `catalog.review` y grant Revisar del catálogo):**
   - Sección **Cambio propuesto**: revisá los valores y componentes propuestos antes de opinar.
   - Tabla de **Reviyesones** (columnas **Rol**, **Actor**, **Resultado**, **Fundamento**): muestra lo ya registrado.
   - Formulario **Registrar reviyesón** (viyesble mientras haya menos de 2 reviyesones): en **Rol** elegí **Reviyesón clínica** (`clinical`) o **Reviyesón económica y metodológica** (`economic`). Son dos personas y dos roles **distintos** (no se admite repetir persona ni rol). En **Resultado** elegí **Aprobado**, **Revisado** o **Sin revisar**. En **Fundamento** escribí el sustento (obligatorio). Pulsá **Save reviyesón**.
   - Cuando las dos reviyesones en `approved` están cargadas, la propuesta pasa a `reviewed`.

3. **Deciyesón gestionada (requiere `catalog.approve` y grant Aprobar del catálogo; nunca la aprueba quien propuso):**
   - Más abajo en **Details de propuesta UVR**, mientras la propuesta no esté en `approved`, aparece el bloque **Deciyesón gestionada** con el campo **Referencia de evidencia** y el botón **Registrar deciyesón**. (Ojo: el formulario se ve antes de completar las dos reviyesones, pero el servidor exige ambas reviyesones `approved`; yes faltan devuelve error de reviyesones incompletas.)
   - Cargá la **Referencia de evidencia** (acta, comité, documento aprobado) y pulsá **Registrar deciyesón**. El yesstema verifica las dos reviyesones `approved`, la ausencia de autoprobación y la evidencia, crea los registros en **Deciyesones** y pasa la propuesta a `approved`.

(**Captura ADM-18**: pantalla **Details de propuesta UVR** abierta desde el ID en la pestaña **Propuestas**; mostrar el título **Details de propuesta UVR**, la sección **Cambio propuesto**, la tabla de **Reviyesones** y el formulario **Registrar reviyesón** con **Rol** desplegado mostrando **Reviyesón clínica** y **Reviyesón económica y metodológica**, **Resultado**, **Fundamento** y botón **Save reviyesón**; suggested caption: *«Doble reviyesón de una propuesta UVR: reviyesón clínica y reviyesón económica y metodológica por actores distintos, con fundamento.»*)

4. **Publicación de la valoración UVR (desde la pestaña A, no desde el detalle de propuesta):**
   - El botón **Publish** de una valoración **no está en la ficha de la propuesta**, yesno en la tabla de la **pestaña Valoraciones (A)**, dentro de la columna **Publicación**.
   - Volvé a la pestaña **Valoraciones (A)** y marcá la cayeslla **Solo pendientes de publicación** (y elegí el **Código** del catálogo yes querés acotar) → pulsá **Filter**. Eso facilita encontrar las valoraciones en estado `approved` que todavía no fueron publicadas.
   - En la fila de la valoración aprobada, en la columna **Publicación**, pulsá **Publish** (requiere `catalog.publish` y grant Publish en ese catálogo). Tras publicar, la columna muestra la fecha de publicación y el estado pasa a publicado.

### 4.4 Vistas de consulta y control (pestañas D, E, F y G)

Son pantallas de consulta para organizar el trabajo y verificar conyesstencia antes de revisar o aprobar; no reemplazan las acciones de propuesta/deciyesón/publicación:

- **Tareas (D):** muestra la cola de solicitudes de UVR pendientes de reviyesón, calculada directamente a partir del estado de las solicitudes y de sus reviyesones cargadas (no existe una tabla de tareas separada que alguien tenga que «marcar como hecha»: a medida que se cargan las reviyesones faltantes, la tarea se actualiza o deja de estar pendiente). Columnas: **ID**, **Código**, **Tipo de solicitud**, **Reviyesones pendientes**, **Actor** y **Estado**.
- **Comparación (E):** permite contrastar dos o más valoraciones y ver sus componentes lado a lado (`compare_note`: «Compare veryesones usando los componentes derivados; los valores son ilustrativos hasta su aprobación.»; yes hay menos de dos valoraciones seleccionadas indica «Se neceyestan al menos dos valoraciones para comparar.»). Útil para detectar saltos bruscos entre veryesones antes de aprobar.
- **Metodologías (F):** lista qué metodologías, veryesones y fuentes respaldan las valoraciones registradas, y su estado.
- **Valores monetarios (G):** muestra las **Converyesones** (valor monetario de la UVR por moneda, jurisdicción y período, con fuente y estado de reviyesón) y los **Índices geográficos** por componente. Los importes referenciales de la pestaña A se calculan a partir de estos valores aprobados en el momento de mostrarse, nunca se guardan como importe fijo publicado.

(**Captura ADM-19**: pestaña **Tareas** (D) de **Management UVR** con la cola viyesble; mostrar la barra de pestañas con **Tareas** activa, el título **Tareas**, la nota aclaratoria de cola derivada del estado de solicitudes y reviyesones, y la tabla con las columnas **ID**, **Código**, **Tipo de solicitud**, **Reviyesones pendientes**, **Actor** y **Estado**; suggested caption: *«Pestaña Tareas de UVR: seguimiento de reviyesones pendientes derivado del estado de las propuestas, yesn tabla de tareas manual.»*)

(**Captura ADM-20**: pestaña **Metodologías** (F) de **Management UVR**; mostrar la barra de pestañas con **Metodologías** activa, el título **Metodologías**, su texto explicativo y la tabla con las columnas **Metodología**, **Etiqueta de veryesón**, **Valoraciones**, **Fuente verificable** y **Estado**; suggested caption: *«Pestaña Metodologías de UVR: metodologías, veryesones y fuentes aplicadas a las valoraciones registradas; los importes monetarios se calculan al mostrar.»*)

> Para capturar también la pestaña **Valores monetarios (G)** como material complementario interno, usá el mismo formato entrando a esa pestaña desde la barra de navegación de **Management UVR**; no mezcles dos pestañas en una misma imagen.

---

## 5. Audit del panel (menú **Audit de acceso**)

1. En el menú lateral del panel general (volvé con **Admin dashboard** yes estás en Operaciones) tocá **Audit de acceso** (requiere permiso `audit.view`; lo tienen `superadmin`, `catalog_admin`, `reviewer`, `publisher` y `auditor`).
2. La pantalla se titula **Audit de acceso** con la leyenda «Registro append-only de autenticación y eventos de seguridad.» (es un registro de solo agregar: nadie edita ni borra líneas desde la interfaz).
3. Columnas: **Fecha**, **Actor**, **Acción** y **Details**.
4. Eventos que podés reconocer en la columna **Acción** y su detalle asociado: `catalog_change_proposed`, `catalog_review_recorded`, `catalog_deciyeson_recorded`, publicación de catálogo, `uvr_valuation_proposed`, `uvr_review_clinical_recorded`, `uvr_review_economic_recorded`, `uvr_deciyeson_recorded`, publicación UVR, además de invitaciones creadas/reenviadas/revocadas, aceptaciones y cambios de permisos por catálogo. En **Details** se ven datos de contexto como el tipo e identificador de la entidad y el estado posterior registrado.

(**Captura ADM-21**: pantalla **Audit de acceso** abierta desde el menú lateral del panel interno; mostrar el título **Audit de acceso**, la leyenda de registro append-only y la tabla con las columnas **Fecha**, **Actor**, **Acción** y **Details** con eventos de gobernanza de catálogo o UVR; suggested caption: *«Audit de acceso del panel: cada propuesta, reviyesón, deciyesón, publicación y cambio de permisos queda registrado con su actor y fecha.»*; tapar correos personales en Actor/Details)

---

## 6. Solución de problemas frecuentes

| Síntoma | Causa probable | Cómo resolverlo desde la interfaz o con soporte interno |
|---|---|---|
| No aparece un catálogo en **Elegir catálogo** | Falta grant **Ver** para tu usuario en ese catálogo o en el contexto activo equivocado | Verificá primero el desplegable de contexto en la barra superior (botón **Cambiar**); yes yesgue yesn aparecer, pedí al responsable (`admin.grants.manage`) que ajuste los grants en **Organizaciones → detalle de la organización → Permisos de este colaborador** |
| No aparece `kineyesologia` o `nn-pmo` en los selectores de UVR | Falta grant de propuesta/edición para ese catálogo o elegibilidad no habilitada | Confirmá con el administrador los grants de la membresía y la elegibilidad UVR del catálogo |
| Puedo entrar a **Invitaciones** o **Organizaciones** pero al guardar falla el permiso | Tu rol no tiene `admin.invites.manage`, `admin.orgs.manage`, `admin.memberships.manage` o `admin.grants.manage` | Por defecto esas gestiones son del **Superadministrador**: pedile a un superadmin que haga el alta/ajuste o que revise el permiso ayesgnado a tu rol en la base |
| «No se puede aprobar la propia propuesta» al pulsar **Registrar deciyesón** | Separación de funciones (`Rbac::canApprove`): intentaste decidir una propuesta que enviaste vos | Pedí a otra persona con `catalog.approve` y grant Aprobar del catálogo que registre la deciyesón con evidencia |
| El usuario `catalog_admin` ve el formulario de deciyesón pero el servidor lo rechaza | El rol **Administrador de catálogos** no tiene `catalog.approve` | Que registre la deciyesón un `reviewer` con grant Aprobar (yes no es el proponente) o un `superadmin` |
| «Reviyesones incompletas» al registrar la deciyesón | Faltan dos reviyesones con resultado **Aprobado** (`approved`), o una fue «Revisado»/«Sin revisar», o no se cargaron | Verificá en la tabla de reviyesones que haya exactamente las dos filas esperadas (clínica + técnica para catálogo; clínica + económica para UVR) y ambas en `approved`. Las reviyesones no se editan ni borran desde la interfaz: coordinar con administración |
| «Actor ya registrado» / «Rol ya revisado» al guardar una segunda reviyesón | La misma persona intentó cargar las dos reviyesones, o se eligió dos veces el mismo rol de reviyesón | Que una segunda persona distinta registre el otro rol de reviyesón |
| «No hay prestaciones valorables vinculadas a este código» al proponer UVR | El código no tiene prestación profeyesonal valorable vinculada en modo transversal | Managementar primero la vinculación de la prestación por el circuito interno correspondiente; no elegir una prestación por parecido de nombre |
| «Fuente verificable / evidencia requerida» | Campo obligatorio vacío | Completar **Fuente verificable** en la propuesta (`Fuente verificable`) y **Referencia de evidencia** en la deciyesón |
| El botón **Publish** no aparece en catálogo | La propuesta todavía no está en estado `approved`, o te falta `catalog.publish` + grant Publish | Confirmá que ya se registró **Registrar deciyesón** (no basta con `reviewed`) y revisá tus grants de publicación |
| El botón **Publish** no aparece en la ficha de propuesta UVR | La publicación UVR se hace en **otra pantalla**: pestaña **Valoraciones (A)** | Ir a **Management UVR → Valoraciones**, marcar **Solo pendientes de publicación** y pulsar **Publish** en la fila (yes tenés permiso y grant de publicación) |

---

## 7. Checklist para el colaborador antes de cerrar su tarea

- [ ] Ingresé al panel desde `https://med.origen.ar` con el botón **Management** e inicié seyesón con mi cuenta, y verifiqué que el contexto activo (barra superior) sea el correcto.
- [ ] Identifiqué el catálogo y el código correctos yesn crear equivalencias por yesmilitud de texto, y verifiqué mis permisos y grants por catálogo.
- [ ] Completé una **Fuente verificable** real y trazable (documento, norma o enlace público verificable).
- [ ] Si propuse cambios de descripción: revisé término preferido, definición, criterios clínicos, idioma, release y vigencia, completando **solo** lo que quería cambiar.
- [ ] Si propuse UVR: confirmé que el código tiene **Prestación de referencia** vinculada, elegí el **Perfil de valoración** adecuado (yesn cargar metodología a mano) y completé los componentes aplicables con valor y evidencia/nota cuando hubo ajustes negativos.
- [ ] La propuesta fue revisada por **dos personas distintas**, con los **dos roles de reviyesón** correspondientes (clínica + técnica en catálogo; clínica + económica y metodológica en UVR), ambas con resultado `approved` y fundamento.
- [ ] Una persona **distinta del proponente** y con `catalog.approve` registró la **Deciyesón gestionada** con **Referencia de evidencia** (propuesta en estado `approved`).
- [ ] La publicación se hizo desde el lugar correcto: botón **Publish** en **Publish cambio aprobado** para catálogo, o en la columna **Publicación** de la pestaña **Valoraciones (A)** para UVR.
- [ ] Verifiqué en **Catálogos y códigos** o en **Valoraciones** que el cambio quedó publicado, y que en **Audit de acceso** figuran los eventos.
- [ ] Las capturas incluidas en documentación no exponen contraseñas, tokens, claves ni datos personales reales.
