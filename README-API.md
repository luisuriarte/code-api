# Origen Salud · Documentación de la API REST (v1)

> **Servicio de Terminología Clínica como Servicio (TaaS - Terminology-as-a-Service)**  
> Plataforma de interoperabilidad, catálogos médicos nacionales y ontología odontológica armonizada.

> [!NOTE]
> Especificación OpenAPI 3.1 de la API real: [`docs/api/openapi-3.1.yaml`](docs/api/openapi-3.1.yaml).
> Cubre `/health` y las rutas `/v1/*` implementadas en `api/index.php`. No incluye `/fhir/*`, que se documenta en `README-FHIR.md` y en el centro de documentación del portal.
>
> Spec y README fueron reconciliados con el código en la Fase 2 del plan (§16):
> los 17 desvíos del
> [§13.2 de la propuesta arquitectónica](docs/architecture/propuesta-arquitectura-catalogos-sanitarios.md)
> quedaron corregidos, junto con las afirmaciones falsas de este README
> (UUID, `403`/`429`, `cie10_type`, formato de dominios y `{identifier}`).
> `tests/run.php` es el verificador canónico.

---

## 1. Información General y Acceso

- **URL Base:** `https://api.origen.ar/v1`
- **Health Check público:** `https://api.origen.ar/health`
- **Formato:** JSON (`application/json; charset=utf-8`)
- **Codificación:** UTF-8
- **Tiempos de respuesta:** Medidos en milisegundos (`took_ms` en `meta`).

### Cabeceras HTTP (Headers)

| Cabecera | Tipo | Obligatorio | Descripción |
|---|---|---|---|
| `Authorization` | Request | **Una de dos** | `Bearer <TU_API_KEY>`. Alternativa a `X-API-Key`; si ambas se envían, prevalece `X-API-Key`. |
| `X-API-Key` | Request | **Una de dos** | `<TU_API_KEY>`. Alternativa a Bearer; si ambas se envían, prevalece esta cabecera. |
| `Accept` | Request | Recomendado | `application/json` |
| `Accept-Language` | Request | Opcional | Negociación por `q`. Seleccionables: `es-AR`, `en`, `pt-BR`. `es` y `pt` son alias de entrada; `es-MX` no es alias. |
| `X-Request-Id` | Request/Response | Siempre | Trazabilidad. Generado por el servidor como **32 hexadecimales**; si el cliente envía la cabecera, se aceptan 8–64 caracteres `[A-Za-z0-9._-]` (no es UUID). |
| `Vary` | Response | Siempre | `Accept-Language`. Se agrega sin reemplazar el `Vary: Origin` de CORS. |
| `Content-Language` | Response | Según respuesta | Idioma efectivo del contenido cuando es único. |

Las dos cabeceras de autenticación son alternativas para la API propia: el
autenticador lee primero `X-API-Key` y, si no está, el Bearer de
`Authorization`. `X-Api-Token` y el prefijo `/api/v1` pertenecen a Invoice
Ninja (integración externa): en ejemplos de esta API deben rotularse como
externos y no copiarse como contrato de Origen Salud.

### Negociación de idioma (Fase 9)

- Entrada: parámetro `lang` → alias → `Accept-Language` ordenado por `q` →
  `API_DEFAULT_LANG` (**default real `es`**). Todas las entradas con `q=0`
  fuerzan el default con `fallback_reason='no_acceptable_language'`.
- `lang=es` resuelve a `es-AR` **como entrada**. Un código de contenido ya
  aprobado en `es` se devuelve como `es`: nunca se reescribe a `es-AR`.
- Solo se publican campos con `review_status='approved'` (o revisión vigente en
  `os_field_review`). Sin contenido aprobado, el campo es `null` y se informa
  `untranslated=true`; no se cae a la columna original.
- `meta.requested_language` es lo que pidió el cliente.
- `meta.effective_language` es único solo si todos los campos comparten idioma;
  si hay mezcla es `null` y `meta.field_languages` es la fuente de verdad.
- `meta.available_languages[].selectable` refleja `os_language.is_active`.
- `meta.field_languages[campo]` informa `effective_language`, `source_language`,
  `provenance`, `approval_state`, `fallback_applied`, `fallback_reason`,
  `untranslated` y `dialect_determined`.
- `meta.rf2_language_tag` y `meta.dialect_determined` aplican a SNOMED-CT/RF2.
  Cuando el texto aprobado es `es` sin evidencia regional:
  `effective_language='es'`, `fallback_reason='rf2_dialect_undetermined'`,
  `dialect_determined=false`.
- Las tablas SNOMED/CIE usan el tag primario (`es`/`en`); las tablas DENTAR usan
  la etiqueta regional (`es-AR`, `en`, `pt-BR`).
- D-19 quedó aprobada por la autoridad editorial y registrada con
  `sql/07_multilingue/15_d19_aprobacion_editorial.sql`. `display` y `rationale`
  de los mapeos se publican solo si existe revisión vigente en
  `os_field_review` (`language_code='undet'`) y el `content_hash` coincide. Sin
  esa revisión el valor es `null` con `untranslated=true`; nunca se sirve la
  columna original como atajo.

### Portal y exposición real de CDT/NN (Fase 10)

- El portal (`med.origen.ar`) ofrece `es-AR`, `en` y `pt-BR` mediante URLs con
  prefijo `/{locale}/...` y negocia `Accept-Language`. Los alias `es→es-AR` y
  `pt→pt-BR` son de entrada; `es-MX` no se aliasa. Cada vista emite `hreflang`,
  `og:locale`, `Vary: Accept-Language` y `Content-Language`. Las páginas
  standalone Docs y UVR usan `?lang=` con canónica y selector propios.
- El buscador público `/search` consume `GET /v1/search` desde el servidor,
  reenvía `lang` y `Accept-Language` con el locale seleccionado y muestra
  `meta.requested_language`, `meta.effective_language`, `meta.field_languages`,
  `meta.available_languages` y los avisos de fallback/sin traducir. La API Key
  permanece en el servidor (`WEB_API_KEY` o `WEB_API_TOKEN`).
- CDT 2025 permanece en sus tablas nativas. Se consulta por
  `GET /v1/search/odontologia` y `GET /v1/odontologia/{id}`. No existe
  `/v1/cdt`. `nombre_es→es` y `nombre_en→en`; un texto `es` de CDT nunca se
  presenta como `es-AR` sin evidencia regional (`dialect_determined=false`).
- `GET /v1/nomenclador` consulta únicamente `nomencladores_argentina`, el único
  conjunto con `entity_type='nomenclador'`. No sirve CDT.
- NN 2025 ya fue integrado en `nomencladores_argentina` (`NN_PMO`, 3.264 códigos
  únicos, sin precios desactualizados) y sincronizado con `nn-pmo` y `os_prestacion`.

---

## 2. Autenticación y Seguridad

Todas las peticiones a la superficie `/v1/*` requieren una API Key B2B válida (`api_clients`, claves Demo de 10 días en `api_trial_clients`, o `API_INTERNAL_KEY` en `.env` para uso interno server-to-server). Los webhooks e integraciones S2S (`/v1/integrations/openwa/webhook` y `/v1/integrations/freescout/whatsapp/outbound`) se autentican por firma HMAC-SHA256.

### Modo Demo / Trial (10 días, anti-extracción)
- Se solicita desde **Solicitud de Servicios** eligiendo el producto `API-DEMO-10D` (una única vez por correo electrónico, registrada en `public.api_trial_clients`).
- Emite una clave `org_demo_...` con vigencia automática de **10 días**, **1 req/seg**, **100 req/día**, máximo **`limit=10`** y máximo **`offset=20`** (para impedir descarga masiva de la base).
- Configuración de variables en [`README-ENV.md`](README-ENV.md).

### Ejemplo de autenticación con `curl`

```bash
curl -s -X GET "https://api.origen.ar/v1/domains" \
  -H "Authorization: Bearer orig_live_xxxxxxxxxxxxxxxxxxxxxxxx" \
  -H "Accept: application/json"
```

### Códigos de Estado HTTP

| Código | Significado | Motivo |
|---|---|---|
| `200 OK` | Éxito | La solicitud se completó correctamente. |
| `204 No Content` | Sin contenido | Respuestas pre-flight `OPTIONS` de CORS. |
| `400 Bad Request` | Petición inválida | Parámetros faltantes, tipos incorrectos o sintaxis errónea. |
| `401 Unauthorized` | No autenticado | Clave faltante/vacía, formato inválido o inexistente/inactiva; `error.code=unauthorized` en los tres casos. |
| `403 Forbidden` | Restricción de Demo / permiso | Clave Demo vencida (`trial_expired`), `limit` superior al permitido (`trial_limit_exceeded`) o paginación excesiva (`trial_pagination_limit`). |
| `404 Not Found` | No encontrado | El recurso, código o concepto no existe. |
| `405 Method Not Allowed`| Método no permitido | Se utilizó un método HTTP diferente a `GET` u `OPTIONS`; incluye `Allow: GET, OPTIONS`. |
| `429 Too Many Requests` | Límite de tasa | Se superó `rate_limit_per_second` o el cupo diario de Demo; incluye `Retry-After`. |
| `500 Internal Error`| Error interno | Error no recuperable del servidor; mensaje genérico, detalle solo en log. |
| `503 Service Unavailable`| Mantenimiento | Base de datos o servicio no disponible temporalmente. |

El límite se aplica por cliente autenticado y dirección IP del servidor, en una
ventana fija de un segundo. El sujeto usa `REMOTE_ADDR`, nunca
`X-Forwarded-For`. Si el directorio de estado local (`var/api-rate`) no se puede
escribir, se registra el evento y la solicitud continúa (fail-open); un valor
`rate_limit_per_second = 0` deniega siempre. No se emite `403`: no hay
suspensión de cuentas ni cuotas ejecutadas. Tampoco hay OAuth 2.0, JWT ni
scopes, ni operaciones de escritura (`POST`, `PUT`, `PATCH`, `DELETE`).

`error.code` es el contrato estable. `error.message` es informativo, está en
español (es-AR) y no se localiza según `lang` ni `Accept-Language`. Para `401`
el código emite tres textos distintos:

- Falta la clave o la cabecera está vacía: `Falta la API Key. Enviá el header X-API-Key o Authorization: Bearer <clave>.`
- Formato inválido: `La API Key tiene un formato inválido.`
- Clave inexistente o inactiva: `La API Key es inválida o está inactiva.` (mismo
  mensaje para ambos casos; no se distingue cuál de las dos causas ocurrió).

---

## 3. Catálogo de Dominios Clínicos

### `GET /v1/domains`
Devuelve la lista de dominios terminológicos disponibles en la plataforma y sus configuraciones.

```bash
curl -s -X GET "https://api.origen.ar/v1/domains" \
  -H "Authorization: Bearer <TU_API_KEY>"
```

#### Respuesta de ejemplo (abreviada)

La forma real de cada dominio es `id`, `label` y `description` como objetos
`{es, en}`, `source` y `mode` (**no** `code` ni textos planos).

```json
{
  "data": [
    {
      "id": "snomed",
      "label": { "es": "SNOMED-CT", "en": "SNOMED-CT" },
      "description": {
        "es": "Ontología clínica completa: hallazgos, procedimientos, productos, sustancias y estructuras.",
        "en": "Full clinical ontology: findings, procedures, products, substances and body structures."
      },
      "source": "snomed",
      "mode": "full"
    },
    {
      "id": "cie10",
      "label": { "es": "CIE-10", "en": "ICD-10" },
      "description": {
        "es": "Diagnósticos y procedimientos CIE-10 con descripciones bilingües y mapeo a SNOMED-CT.",
        "en": "ICD-10 diagnoses and procedures with bilingual descriptions and SNOMED-CT mappings."
      },
      "source": "cie10",
      "mode": "full"
    },
    {
      "id": "odontologia",
      "label": { "es": "Odontología", "en": "Dentistry" },
      "description": {
        "es": "Nomenclador de prestaciones odontológicas y su vínculo con SNOMED-CT.",
        "en": "Dental procedure nomenclator and its SNOMED-CT links."
      },
      "source": "odontologia",
      "mode": "catalog"
    }
  ],
  "meta": {
    "domains": ["snomed", "cie10", "anmat", "laboratorio", "vacunas", "odontologia", "prestaciones", "programas", "imagenes", "nomenclador", "vademecum", "genericos", "dispositivos", "loinc", "oftar"],
    "default_domains": ["snomed", "cie10", "anmat"]
  },
  "request_id": "7f3c9a1e8b2d4f60"
}
```

---

## 3. Origen Catalog Engine: Nomencladores Argentinos y familia DENTAR

Origen Salud implementa el **Origen Catalog Engine 1.0**, una arquitectura desacoplada que separa la identidad de las prestaciones, los aranceles vigentes y las terminologías semánticas internacionales:

| Grupo | Catálogo (`code`) | Función |
|---|---|---|
| **Propio** | `dentar` | Marca paraguas de la familia odontológica. Rol `family`: no publica ítems ni releases. |
| **Propio** | `dentar-pr` | DENTAR-PR: procedimientos odontológicos (`DNT-PR-NNNNNN`), armonizados con ADA CDT 2025 y Nomenclador Argentino. |
| **Propio** | `dentar-dx` | DENTAR-DX: diagnósticos bucomaxilofaciales (`DNT-DX-NNNNNN`), armonizados con CIE-10 K00-K14. |
| **Propio** | `oftar` | Marca paraguas de la familia oftalmológica. Rol `family`: no publica ítems ni releases. |
| **Propio** | `oftar-pr` | OFTAR-PR: procedimientos oftalmológicos (`OFT-PR-NNNNNN`) con valoración UVR. |
| **Propio** | `oftar-dx` | OFTAR-DX: diagnósticos oftalmológicos (`OFT-DX-NNNNNN`), CIE-10 H00-H59, sin UVR. |
| **Argentina** | `nn-pmo` | Nomenclador Nacional de Prestaciones Médicas, Quirúrgicas y Sanatoriales (PMO). |
| **Argentina** | `nbu` | Nomenclador Bioquímico Único de CUBRA (con Unidades Bioquímicas y LOINC). |
| **Argentina** | `nhpgd` | Nomenclador de Hospitales Públicos de Gestión Descentralizada (recupero de costos). |
| **Argentina** | `andis` | Nomenclador de Prestaciones Básicas para Personas con Discapacidad (rehabilitación/módulos). |
| **Argentina** | `kinesiologia`| Nomenclador de Fisioterapia y Kinesiología (motriz, respiratoria, sesiones). |
| **Argentina** | `salud-mental`| Nomenclador de Psicología y Salud Mental (psicoterapia, psicodiagnóstico). |
| **Argentina** | `imagenes-ar` | Prácticas prescribibles de Diagnóstico por Imágenes (SNOMED CT AR / modalidad DICOM). |
| **Argentina** | `pmo-ar`      | Programa Médico Obligatorio (PMO — Res. MSAL 201/2002). |
| **Farmacia** | `vademecum` | Vademécum farmacéutico multicapa con Troquel, AlfaBeta, Kairos, GTIN y SNOMED CT. |

### 3.1. Listar Catálogos Registrados
#### `GET /v1/catalogs`
```bash
curl -s -X GET "https://api.origen.ar/v1/catalogs" \
  -H "Authorization: Bearer <TU_API_KEY>"
```
Cada catálogo devuelve, entre otros campos, `role` (`family` o `catalog`),
`family` (código de la marca paraguas) y `short_name`. Los productos
`dentar-pr` y `dentar-dx` declaran `family: "dentar"`; `oftar-pr` y `oftar-dx`
declaran `family: "oftar"`.

**Catálogos previstos o reservados:** `OFTAR-AN` (anatomía), `OFTAR-IN`
(insumos) y `OFTAR-DI` (dispositivos) están previstos y no tienen códigos,
datos ni releases publicados. En DENTAR, `DENTAR-AN` (anatomía dental) y
`DENTAR-CL` (hallazgos clínicos) están cargados internamente sin exposición
pública, mientras `DENTAR-IN`, `DENTAR-PD` y `DENTAR-EQ` permanecen reservados.
Ninguno se sirve por `/v1/*` ni por `/fhir/*` hasta su publicación.

#### Endpoints de descubrimiento adicionales

| Endpoint | Uso |
|---|---|
| `GET /v1/refsets` | RefSets de SNOMED CT disponibles como filtro. |
| `GET /v1/catalogs/{catalog_code}/releases` | Versiones con vigencia y estado de un catálogo. |
| `GET /v1/pricing-units` | Unidades arancelarias disponibles. |

Un catálogo inexistente o sin datos devuelve `200` con `data: []` en estas
rutas; no se emite `404`.

### 3.2. Consultar Prestaciones de un Catálogo
#### `GET /v1/catalogs/{catalog_code}/items?q={query}&limit={n}`
```bash
# Buscar hemograma en NBU
curl -s -X GET "https://api.origen.ar/v1/catalogs/nbu/items?q=hemograma" \
  -H "Authorization: Bearer <TU_API_KEY>"

# Buscar consulta en Nomenclador Nacional
curl -s -X GET "https://api.origen.ar/v1/catalogs/nn-pmo/items?q=consulta" \
  -H "Authorization: Bearer <TU_API_KEY>"

# Buscar procedimientos en DENTAR-PR
curl -s -X GET "https://api.origen.ar/v1/catalogs/dentar-pr/items?q=conducto" \
  -H "Authorization: Bearer <TU_API_KEY>"

# Buscar diagnósticos en DENTAR-DX
curl -s -X GET "https://api.origen.ar/v1/catalogs/dentar-dx/items?q=caries" \
  -H "Authorization: Bearer <TU_API_KEY>"
```

### 3.3. Ficha Técnica de la Prestación con Aranceles y Mapeos
#### `GET /v1/catalogs/{catalog_code}/items/{item}`
Devuelve la identidad permanente, categoría clínica (`clinical_category`, `clinical_category_code`), aranceles vigentes (UB, Galenos, Módulos o Pesos), mapeos cruzados a **SNOMED-CT**, **CIE-10** y **LOINC**, además de `related_codes` (códigos relacionados en `os_prestacion_codigo`, NBU, CIE-10, programas SUMAR/REMEDIAR/ENO, GTIN) y `uvr` (valoración UVR publicada en `v_os_uvr_prestacion_public`). El campo aditivo `relations` separa `clinical` y `terminological`; solo incluye filas `approved` y no sustituye a `mappings`, `related_codes` ni `uvr`.
Si el catálogo o el ítem no existe, la respuesta es `404` con `ErrorEnvelope`
(`error.code=not_found`); no se devuelve `200` con `data: []`.

```bash
curl -s -X GET "https://api.origen.ar/v1/catalogs/nbu/items/660475" \
  -H "Authorization: Bearer <TU_API_KEY>"
```

### 3.4. Motor de Mapeos y Equivalencias Semánticas
#### `GET /v1/mappings?system={system}&code={code}`
Permite encontrar qué prestaciones nacionales corresponden a un concepto internacional (o viceversa). Sin paginación: el servicio aplica un `LIMIT 50` fijo; `limit` y `offset` no se aplican.
```bash
# ¿Qué prácticas corresponden al código LOINC 58410-2?
curl -s -X GET "https://api.origen.ar/v1/mappings?system=LOINC&code=58410-2" \
  -H "Authorization: Bearer <TU_API_KEY>"

# ¿Qué prestaciones tratan el diagnóstico CIE-10 K02.1?
curl -s -X GET "https://api.origen.ar/v1/mappings?system=CIE-10&code=K02.1" \
  -H "Authorization: Bearer <TU_API_KEY>"
```

`target_display` y `rationale` usan el mismo dual-read condicionado que
`GET /v1/catalogs/{catalog_code}/items/{item}`: requieren aprobación D-19 vigente
en `os_field_review`. Cada resultado incluye `field_languages` y `untranslated`.
Cuando se publica, `effective_language` es `undet`: `os_concept_mapping` no tiene
`language_code` y no se inventa `es-AR`. Un cambio de texto o `source_reference`
retira la aprobación del campo y registra `approval_invalidated` (D-31). El modo
de escritura de importadores permanece `OS_IMPORT_MODE=dual`; `new_only` no se
activa automáticamente.

### 3.5. Farmacia: Consulta Directa por Troquel, AlfaBeta, Kairos o GTIN
#### `GET /v1/medicines/identifiers/{system}/{code}`
```bash
# Por Número de Troquel
curl -s -X GET "https://api.origen.ar/v1/medicines/identifiers/troquel/458921" \
  -H "Authorization: Bearer <TU_API_KEY>"

# Por Código AlfaBeta o Kairos
curl -s -X GET "https://api.origen.ar/v1/medicines/identifiers/alfabeta/12045" \
  -H "Authorization: Bearer <TU_API_KEY>"

# Por Código de Barras EAN-13 / GTIN
curl -s -X GET "https://api.origen.ar/v1/medicines/identifiers/gtin/7791234567890" \
  -H "Authorization: Bearer <TU_API_KEY>"
```

---

## 4. Búsqueda Unificada Multimodelo

### `GET /v1/search`
Permite buscar simultáneamente a través de múltiples vocabularios clínicos utilizando trigramas (`pg_trgm`), coincidencia exacta, por prefijo y por contención, con scoring por similitud. No hay coincidencia fonética implementada.

#### Parámetros de consulta (Query Params)

| Parámetro | Tipo | Defecto | Descripción |
|---|---|---|---|
| `q` | `string` | **Requerido** | Término, código exacto o parte del nombre a buscar. |
| `domains` | `string` | `snomed,cie10,anmat` | Dominios separados por coma; `all` incluye todos los dominios listados en `/v1/domains`. |
| `lang` | `string` | `es` | Idioma de las descripciones: `es`, `es-AR`, `en` o `pt-BR` según el resolvedor. |
| `limit` | `int` | `20` | Cantidad de resultados por página (máx. `50` por defecto; `API_PAGE_LIMIT_MAX` puede subirlo hasta `100`). |
| `offset` | `int` | `0` | Desplazamiento para paginación. |
| `refsets` | `string` | `null` | Filtrado por RefSets de SNOMED CT (separados por coma; alias `refset`). Hasta 10 códigos únicos `[A-Z0-9_]{2,24}` y `domains` debe incluir `snomed`. |
| `cie10_type`| `string` | `null` | Filtra CIE-10 por tipo: `diagnostico` o `procedimiento`. |

#### Ejemplo de búsqueda
```bash
curl -s -X GET "https://api.origen.ar/v1/search?q=caries&domains=odontologia,snomed,cie10&limit=5" \
  -H "Authorization: Bearer <TU_API_KEY>"
```

### `GET /v1/search/{domain}`
Atajo directo para buscar exclusivamente dentro de un dominio específico.
- `/v1/search/odontologia?q=conducto`
- `/v1/search/cie10?q=K02`
- `/v1/search/snomed?q=endodoncia`

---

## 5. Módulo Odontológico Armonizado (DENTAR-PR / DENTAR-DX / CDT / CIE-10)

El módulo odontológico de Origen Salud unifica:
1. **DENTAR-PR:** 844 procedimientos con identificadores permanentes `DNT-PR-NNNNNN` (cargados en `origen_codes`).
2. **DENTAR-DX:** 223 diagnósticos con identificadores permanentes `DNT-DX-NNNNNN`.
3. **DENTAR-AN / DENTAR-CL:** 624 y 218 conceptos derivados de SNOMED AR RF2, cargados internamente y **sin exposición pública en la API**. Los términos publicados en español son los de la fuente; la versión `language_code='en'` se genera por trigger editorial (§4.2), no como sinónimo dentro de `es-AR`.
4. **ADA CDT 2025:** estándar internacional de la Asociación Dental Americana (ej. `D0150`, `D2140`, `D3310`). Las 333 relaciones reales conservan sus 15 tipos en `os_catalog_relation` y son navegables desde Browse.
5. **Nomenclador Odontológico Argentino:** 11 capítulos de obras sociales y medicina prepaga (`01.01` a `11.02`).
6. **SNOMED CT / CIE-10 (K00–K14):** conceptos clínicos y justificación clínica de auditoría.

Cada producto tiene su propio prefijo, reglas de mapeo y ciclo de releases. La
marca `dentar` sólo agrupa la familia en `GET /v1/catalogs`. `DENTAR-IN`,
`DENTAR-PD` y `DENTAR-EQ` están **reservados**, sin datos cargados. La API no
publica `DENTAR-AN` ni `DENTAR-CL`, ni sus códigos `DNT-AN-NNNNNN` /
`DNT-CL-NNNNNN`, hasta que exista una release aprobada.

---

### 5.1. Búsqueda y Catálogo de Diagnósticos Odontológicos

#### `GET /v1/odontologia/diagnosticos`
Permite listar o buscar en el catálogo clínico de diagnósticos DENTAR-DX vinculados con **CIE-10** y **SNOMED-CT**.

##### Parámetros opcionales:
- `q`: Búsqueda de texto libre en nombres de diagnósticos, códigos CIE-10 o SCTID.
- `snomed`: Filtro exacto por SCTID de SNOMED-CT (ej. `80967001`).
- `cie10`: Filtro por código CIE-10 (ej. `K02` o `K02.1`).

Esta ruta no pagina: devuelve todos los diagnósticos coincidentes y `limit` no
se aplica.

```bash
curl -s -X GET "https://api.origen.ar/v1/odontologia/diagnosticos?snomed=80967001" \
  -H "Authorization: Bearer <TU_API_KEY>"
```

##### Respuesta:
```json
{
  "data": [
    {
      "catalog": "DENTAR-DX",
      "code": "DNT-DX-000005",
      "clinical_name": "Caries limitada al esmalte (manchas blancas / cavitación incipiente)",
      "definition": "Lesión cariosa limitada al esmalte dental.",
      "clinical_criteria": "Diagnóstico clínico y/o radiográfico de lesión no cavitada o cavitación incipiente.",
      "category": {
        "code": "CAT-DX",
        "name": "Diagnósticos odontológicos (CIE-10 K00-K14)"
      },
      "cie10": {
        "code": "K02.0",
        "description": "Caries limitada al esmalte"
      },
      "snomed_ct": {
        "concept_id": "80967001",
        "term": "Caries dental"
      }
    },
    {
      "catalog": "DENTAR-DX",
      "code": "DNT-DX-000006",
      "clinical_name": "Caries de la dentina (cavitación simple, compuesta o compleja)",
      "definition": "Lesión cariosa que compromete la dentina.",
      "clinical_criteria": "Diagnóstico clínico y/o radiográfico con compromiso de dentina.",
      "category": {
        "code": "CAT-DX",
        "name": "Diagnósticos odontológicos (CIE-10 K00-K14)"
      },
      "cie10": {
        "code": "K02.1",
        "description": "Caries de la dentina"
      },
      "snomed_ct": {
        "concept_id": "80967001",
        "term": "Caries dental"
      }
    }
  ],
  "meta": {
    "total": 2,
    "snomed": "80967001",
    "language": "es",
    "took_ms": 1.45
  }
}
```

---

### 5.2. Detalle de Diagnóstico y Procedimientos Indicados

#### `GET /v1/odontologia/diagnosticos/{code}`
Permite consultar un diagnóstico odontológico y obtener **todas las prestaciones que lo tratan o resuelven clínicamente**.

##### Identificadores admitidos:
- **SCTID de SNOMED-CT:** ej. `80967001` (Caries dental), `71738007` (Pulpitis), `110463002` (Periodontitis).
- **Código CIE-10:** ej. `K02`, `K02.1`, `K04.0`.
- **Código DENTAR-DX:** ej. `DNT-DX-000006`.
- **ID numérico interno:** ej. `6`.

```bash
curl -s -X GET "https://api.origen.ar/v1/odontologia/diagnosticos/K02.1" \
  -H "Authorization: Bearer <TU_API_KEY>"
```

##### Respuesta:
```json
{
  "data": {
    "catalog": "DENTAR-DX",
    "diagnosis": {
      "dentar_diagnosis_code": "DNT-DX-000006",
      "clinical_name": "Caries de la dentina (cavitación simple, compuesta o compleja)",
      "definition": "Lesión cariosa que compromete la dentina.",
      "clinical_criteria": "Diagnóstico clínico y/o radiográfico con compromiso de dentina.",
      "category": {
        "code": "CAT-DX",
        "name": "Diagnósticos odontológicos (CIE-10 K00-K14)"
      },
      "cie10": {
        "code": "K02.1",
        "description": "Caries de la dentina"
      },
      "snomed_ct": {
        "concept_id": "80967001",
        "term": "Caries dental"
      }
    },
    "indicated_procedures": [
      {
        "catalog": "DENTAR-PR",
        "dentar_code": "DNT-PR-000007",
        "name": "Restauración con amalgama - cavidad simple",
        "category": "Operatoria Dental y Restauradora",
        "nomenclador_argentino": "02.01",
        "cdt_code": "D2140",
        "snomed_concept_id": "424759004",
        "relationship_type": "indicacion_habitual",
        "clinical_rationale": "Caries oclusal o proximal que compromete dentina y requiere restauración definitiva"
      },
      {
        "catalog": "DENTAR-PR",
        "dentar_code": "DNT-PR-000010",
        "name": "Restauración con composite / resina fotocurable - cavidad simple",
        "category": "Operatoria Dental y Restauradora",
        "nomenclador_argentino": "02.04",
        "cdt_code": "D2330",
        "snomed_concept_id": "424759004",
        "relationship_type": "indicacion_habitual",
        "clinical_rationale": "Caries dental activa con compromiso estético o funcional"
      }
    ]
  },
  "meta": {
    "total_indicated_procedures": 2,
    "language": "es",
    "took_ms": 2.10
  }
}
```

---

### 5.3. Justificación Clínica de Prestaciones (Matriz de Auditoría)

#### `GET /v1/odontologia/{code}/diagnosticos`
Devuelve los diagnósticos médicos y justificaciones que fundamentan una práctica odontológica para auditoría y facturación.

##### Identificadores admitidos:
- **Código Nomenclador Argentino:** ej. `01.01`, `02.01`, `03.01`.
- **Código ADA CDT 2025:** ej. `D0150`, `D2140`, `D3310`.
- **Código DENTAR-PR:** ej. `DNT-PR-000001`, `DNT-PR-000007` (formato `DNT-PR-NNNNNN`).
- **SCTID SNOMED-CT de la práctica:** ej. `424759004`.
- **ID numérico de la tabla `odontologia_prestaciones`:** ej. `1`.

```bash
curl -s -X GET "https://api.origen.ar/v1/odontologia/02.01/diagnosticos" \
  -H "Authorization: Bearer <TU_API_KEY>"
```

##### Respuesta:
```json
{
  "data": {
    "procedure": {
      "dentar_code": "DNT-PR-000001",
      "name": "Evaluación oral integral - paciente nuevo o ya conocido",
      "nomenclador_argentino": "01.01",
      "cdt_code": "D0150",
      "category": "CAT-DIAG"
    },
    "clinical_justifications": [
      {
        "dentar_diagnosis_code": "DNT-DX-000006",
        "name": "Caries de la dentina (cavitación simple, compuesta o compleja)",
        "cie10": {
          "code": "K02.1",
          "description": "Caries de la dentina"
        },
        "snomed_ct": {
          "concept_id": "80967001"
        },
        "relationship_type": "indicacion_habitual",
        "clinical_rationale": "Caries oclusal o proximal que compromete dentina y requiere restauración definitiva"
      },
      {
        "dentar_diagnosis_code": "DNT-DX-0009",
        "name": "Abrasión y atrición dentaria patológica",
        "cie10": {
          "code": "K03.1",
          "description": "Abrasión de los dientes"
        },
        "snomed_ct": {
          "concept_id": "47444005"
        },
        "relationship_type": "indicacion_posible",
        "clinical_rationale": "Pérdida de sustancia dentaria por atrición oclusal severa"
      }
    ]
  },
  "meta": {
    "total_diagnoses": 2,
    "language": "es",
    "took_ms": 1.85
  }
}
```

---

### 5.4. Búsqueda Integral por SNOMED-CT

#### `GET /v1/odontologia/snomed/{sctid}`
Permite consultar cualquier código SNOMED-CT y obtener de inmediato su contraparte en odontología (tanto si es una práctica como si es un diagnóstico).

```bash
curl -s -X GET "https://api.origen.ar/v1/odontologia/snomed/80967001" \
  -H "Authorization: Bearer <TU_API_KEY>"
```

##### Respuesta:
```json
{
  "data": {
    "snomed_concept_id": "80967001",
    "has_procedures": false,
    "has_diagnoses": true,
    "procedures": [],
    "diagnoses": [
      {
        "dentar_diagnosis_code": "DNT-DX-0005",
        "clinical_name": "Caries limitada al esmalte (manchas blancas / cavitación incipiente)",
        "cie10": {
          "code": "K02.0",
          "description": "Caries limitada al esmalte"
        },
        "snomed_ct": {
          "concept_id": "80967001",
          "term": "Caries dental"
        }
      },
      {
        "dentar_diagnosis_code": "DNT-DX-000006",
        "clinical_name": "Caries de la dentina (cavitación simple, compuesta o compleja)",
        "cie10": {
          "code": "K02.1",
          "description": "Caries de la dentina"
        },
        "snomed_ct": {
          "concept_id": "80967001",
          "term": "Caries dental"
        }
      }
    ]
  },
  "meta": {
    "procedures_count": 0,
    "diagnoses_count": 2,
    "language": "es",
    "took_ms": 1.25
  }
}
```

---

### 5.5. Detalle de Prestación Odontológica y Reglas de Auditoría

#### `GET /v1/odontologia/{id}`
Obtiene la ficha técnica completa de una prestación por su ID interno con todas sus exigencias de auditoría médica.

```bash
curl -s -X GET "https://api.origen.ar/v1/odontologia/1" \
  -H "Authorization: Bearer <TU_API_KEY>"
```

##### Respuesta:
```json
{
  "data": {
    "domain": "odontologia",
    "id": "1",
    "code": "01.01",
    "term": "Consulta de diagnóstico, fichado y plan de tratamiento",
    "subtitle": "Capítulo I - Consultas",
    "kind": "dental_procedure",
    "metadata": {
      "nomenclator_code": "01.01",
      "cdt_code": "D0150",
      "cdt_category": "Diagnostic",
      "cdt_category_name": "Diagnóstico y Evaluaciones Clínicas",
      "chapter": "Capítulo I - Consultas",
      "tooth_specification": false,
      "face_specification": false,
      "pre_op_xray": false,
      "post_op_xray": false,
      "dental_chart_required": true,
      "periodontal_chart_required": false,
      "material": null,
      "jaw": null,
      "audit_rules": "Requiere confección de odontograma completo firmado por el paciente."
    },
    "snomed_concept": {
      "concept_id": "424759004",
      "term": "Examen de la cavidad bucal"
    }
  },
  "meta": {
    "language": "es",
    "took_ms": 1.10
  }
}
```

---

## 6. Endpoints SNOMED CT

### `GET /v1/concepts/{id}` o `GET /v1/snomed/{id}`
Devuelve el detalle del concepto SNOMED-CT, sus descripciones FSN y sinónimos, relaciones jerárquicas directas (padres e hijos), mapeos a CIE-10, y el bloque `"dental"` enriquecido automáticamente si el concepto tiene vínculos odontológicos.

```bash
curl -s -X GET "https://api.origen.ar/v1/snomed/80967001?lang=es" \
  -H "Authorization: Bearer <TU_API_KEY>"
```

#### Respuesta de ejemplo:
```json
{
  "data": {
    "concept_id": "80967001",
    "active": true,
    "effective_time": "20240131",
    "module_id": "900000000000207008",
    "definition_status_id": "900000000000073002",
    "descriptions": {
      "es": [
        {
          "description_id": "136932014",
          "term": "caries dental",
          "term_type": "synonym",
          "type_id": "900000000000013009"
        }
      ]
    },
    "parents": [
      {
        "concept_id": "275298006",
        "term": "trastorno del diente",
        "active": true
      }
    ],
    "children": [
      {
        "concept_id": "64969001",
        "term": "caries de la dentina",
        "active": true
      }
    ],
    "cie10_codes": [
      {
        "code": "K02.9",
        "type": "diagnostico",
        "description": "Caries dental, no especificada"
      }
    ],
    "dental": {
      "procedures": [],
      "diagnoses": [
        {
          "dentar_diagnosis_code": "DNT-DX-0005",
          "clinical_name": "Caries limitada al esmalte (manchas blancas / cavitación incipiente)",
          "cie10": {
            "code": "K02.0",
            "description": "Caries limitada al esmalte"
          }
        }
      ]
    }
  },
  "meta": {
    "language": "es",
    "took_ms": 3.80
  }
}
```

---

## 7. Endpoints CIE-10

### `GET /v1/cie10/{codigo}`
Detalle de un código CIE-10 oficial de la OMS. Acepta códigos con punto (`K02.1`) o sin punto (`K021`).

```bash
curl -s -X GET "https://api.origen.ar/v1/cie10/K02.1" \
  -H "Authorization: Bearer <TU_API_KEY>"
```

#### Respuesta:
```json
{
  "data": {
    "code": "K02.1",
    "type": "diagnostico",
    "descriptions": {
      "es": [
        "Caries de la dentina"
      ],
      "en": [
        "Caries of dentine"
      ]
    },
    "snomed_mappings": [
      {
        "concept_id": "80967001",
        "term": "caries dental"
      }
    ]
  },
  "meta": {
    "language": "es",
    "took_ms": 1.60
  }
}
```

---

## 8. Catálogo Internacional LOINC (Laboratorio y Observaciones Clínicas)

Origen Salud integra la versión completa y oficial de **LOINC 2.83** con más de **112.400 conceptos clínicos** armonizados con sus capas lingüísticas en español (México y Argentina).

### 8.1. Búsqueda y filtrado en LOINC
#### `GET /v1/loinc`

##### Parámetros de consulta:
| Parámetro | Tipo | Descripción |
|---|---|---|
| `q` | `string` | Término libre o código LOINC (ej. `hemograma`, `58410-2`, `glucosa`). |
| `class` | `string` | Filtro por tipo de clase (ej. `HEM/BC`, `CHEM`, `MICRO`, `SERO`). |
| `status` | `string` | Filtro por estado: `ACTIVE`, `DEPRECATED`, `DISCOURAGED`. |
| `system` | `string` | Filtro por muestra o espécimen: `Ser/Plas`, `Bld`, `Urine`, `Pt`. |
| `limit` | `int` | Límite de resultados (defecto: `20`, máx: `100`). |
| `offset` | `int` | Paginación (defecto: `0`). |

```bash
curl -s -X GET "https://api.origen.ar/v1/loinc?q=hemograma&limit=5" \
  -H "Authorization: Bearer <TU_API_KEY>"
```

##### Respuesta:
```json
{
  "data": [
    {
      "code": "58410-2",
      "long_common_name": "CBC panel - Blood by Automated count",
      "display_name": "Recuento sanguíneo completo con recuento diferencial automatizado en sangre",
      "component": "Hemograma completo",
      "property": "Contenido numérico",
      "time_aspect": "Punto en el tiempo",
      "system": "Sangre",
      "scale": "Cuantitativo",
      "method": "Contador automatizado",
      "class": "HEM/BC",
      "status": "ACTIVE",
      "shortname": "CBC pnl Auto Bld",
      "example_units": null,
      "example_ucum_units": "10*3/uL",
      "order_obs": "Both"
    }
  ],
  "meta": {
    "query": "hemograma",
    "class": null,
    "status": null,
    "system": null,
    "limit": 5,
    "offset": 0,
    "returned": 1,
    "language": "es",
    "took_ms": 1.45
  }
}
```

### 8.2. Ficha Técnica y Mapeos de un Concepto LOINC
#### `GET /v1/loinc/{code}`

Devuelve todos los atributos clínicos, fórmulas, unidades UCUM, tabla de mapeos `MapTo` y su correlación con los nomencladores oficiales de Argentina (NBU, NN/PMO).

```bash
curl -s -X GET "https://api.origen.ar/v1/loinc/58410-2" \
  -H "Authorization: Bearer <TU_API_KEY>"
```

##### Respuesta:
```json
{
  "data": {
    "code": "58410-2",
    "long_common_name": "CBC panel - Blood by Automated count",
    "display_name": "Recuento sanguíneo completo con recuento diferencial automatizado en sangre",
    "component": "Hemograma completo",
    "property": "Contenido numérico",
    "time_aspect": "Punto en el tiempo",
    "system": "Sangre",
    "scale": "Cuantitativo",
    "method": "Contador automatizado",
    "class": "HEM/BC",
    "status": "ACTIVE",
    "shortname": "CBC pnl Auto Bld",
    "example_ucum_units": "10*3/uL",
    "order_obs": "Both",
    "consumer_name": "Hemograma completo automatizado",
    "definition": "Panel de recuento celular hematológico completo...",
    "mappings_map_to": [],
    "argentine_nomenclators": [
      {
        "nomenclator": "NBU",
        "code": "660475",
        "description": "Hemograma completo (recuento de hematíes, leucocitos, fórmula leucocitaria, Hb y Hto)",
        "unit_type": "UB",
        "unit_value": 3.8000
      }
    ]
  },
  "meta": {
    "took_ms": 0.85
  }
}
```

---

## 9. Programa Médico Obligatorio (PMO / PMOE - Res. 201/2002)

Servicio normativo y arancelario de la canasta básica de cobertura obligatoria de Argentina (Res. 201/2002 y Actualización 1/2002).

### 9.1 Búsqueda de Prácticas Médicas PMO

```http
GET /v1/pmo/practicas?q={termino}&capitulo={codigo_o_nombre}&cobertura_condicionada={bool}
```

```bash
curl -s -H "X-API-Key: TU_API_KEY" \
  "https://api.origen.ar/v1/pmo/practicas?q=craneotomia"
```

### 9.2 Detalle de Práctica PMO por Código

```http
GET /v1/pmo/practicas/{codigo}
```

```bash
curl -s -H "X-API-Key: TU_API_KEY" \
  "https://api.origen.ar/v1/pmo/practicas/010101"
```

### 9.3 Medicamentos y Precios de Referencia PMO

```http
GET /v1/pmo/medicamentos?q={droga_o_presentacion}&atc={codigo_atc}
```

```bash
curl -s -H "X-API-Key: TU_API_KEY" \
  "https://api.origen.ar/v1/pmo/medicamentos?q=amoxicilina"
```

### 9.4 Textos y Resoluciones Normativas PMO

```http
GET /v1/pmo/normativa?q={termino}&seccion={seccion}
```

```bash
curl -s -H "X-API-Key: TU_API_KEY" \
  "https://api.origen.ar/v1/pmo/normativa?q=materno"
```

---

## 10. Medicamentos ANMAT y Catálogos Locales

| Endpoint | Descripción | Identificador |
|---|---|---|
| `GET /v1/anmat/{id}` | Vademécum ANMAT con certificado y nombre genérico | ID de registro |
| `GET /v1/laboratorio/{id}` | Prácticas bioquímicas con código LOINC y SNOMED | ID de registro |
| `GET /v1/vacunas/{id}` | Inmunizaciones MSAL con esquemas de vacunación | ID de registro |
| `GET /v1/prestaciones/{id}` | Prestaciones médicas generales / PMO | ID de registro |
| `GET /v1/imagenes/{id}` | Estudios de imágenes con modalidad DICOM y LOINC | ID de registro |
| `GET /v1/programas/{id}` | Planes de cobertura social y atributos poblacionales | ID de registro |

---

## 11. Monitoreo y Health Check

### `GET /health`
Endpoint público diseñado para balanceadores de carga, monitoreo de uptime y Kubernetes probes. **No requiere autenticación**.

```bash
curl -s -X GET "https://api.origen.ar/health"
```

```json
{
  "status": "ok",
  "service": "origen-salud-api",
  "version": "1.0.0",
  "time": "2026-11-15T14:45:00Z",
  "checks": {
    "database": "ok"
  }
}
```
Si la base de datos no responde, devuelve código HTTP `503 Service Unavailable`.
