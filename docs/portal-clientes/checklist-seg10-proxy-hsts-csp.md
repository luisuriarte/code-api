# Checklist SEG-10 — Evidencia del proxy y decisión HSTS/CSP

> **Estado: PLANTILLA PENDIENTE. No ejecutada ni verificada por el asistente.**
> **Fecha:** 2026-11-29.
> **Responsable de completarla:** responsable del proyecto, con acceso al VPS.
> **Origen:** `docs/audit/informe-final.md:46,72,165,182` (SEG-05 / SEG-10) y
> `docs/audit/problemas-detectados.md:79-85,284-291`.
>
> Este documento **no autoriza** cambios en Nginx, PHP-FPM ni `.env`. Solo
> organiza la evidencia necesaria para decidir *dónde* emitir `Strict-Transport-Security`
> y `Content-Security-Policy`. El asistente no verifica el VPS por instrucción
> expresa del responsable.

## 1. Estado actual en el repositorio

| Frente | Cabeceras que sí existen | HSTS / CSP |
|---|---|---|
| Sitio público (`web/index.php`, `web/.htaccess`) | `nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `X-Frame-Options: SAMEORIGIN` (nginx) | Ausentes |
| Portal de clientes (`web/portal-clientes/index.php:14-20`) | `nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Cache-Control: private, no-store`; `X-Frame-Options` **solo de nginx** | Ausentes |
| API (`api/http/Response.php:21-37`, `api/.htaccess`) | `nosniff`, `Referrer-Policy: no-referrer`, `Cache-Control: no-store` | Ausentes |
| `/admin` (`portal/Controllers/AdminAuthController.php:119`) | `Referrer-Policy: no-referrer` en páginas con token | Ausentes |

`X-Frame-Options` tuvo un conflicto de doble emisión (PHP + nginx) y se resolvió
dejando **una sola fuente**: nginx (`acta-acceso-sitio-publico.md:113-139`,
regresión en `tests/run.php:3506-3511`). HSTS y CSP deben seguir el mismo
criterio: **una única fuente por cabecera**, nunca `add_header` y `header()`
superpuestos.

La guardia HTTPS del portal depende de `PORTAL_CUSTOMER_REQUIRE_HTTPS` y
`PORTAL_CUSTOMER_TRUSTED_PROXY_IPS` (`portal-clientes/Config.php:33-80`,
`web/portal-clientes/index.php:24-27`). Sin TLS detectado responde `403`;
`X-Forwarded-Proto: https` solo se acepta si `REMOTE_ADDR` está en la lista de
proxies de confianza (IP exacta o CIDR IPv4). Lista vacía = no confiar.

## 2. Evidencia a capturar en el VPS

Pegar salidas **sin secretos**. Las URLs son de ejemplo; usar los dominios reales.

| # | Evidencia | Comando sugerido | Estado |
|---|---|---|---|
| E1 | Cabeceras del sitio público | `curl -sS -o /dev/null -D - https://<sitio>/es-AR/` | ☐ |
| E2 | Cabeceras del portal de clientes | `curl -sS -o /dev/null -D - https://<sitio>/portal-clientes/es-AR/login` | ☐ |
| E3 | Cabeceras de la API (sin credenciales) | `curl -sS -o /dev/null -D - https://<sitio>/v1/domains` | ☐ |
| E4 | Redirección HTTP→HTTPS | `curl -sS -o /dev/null -D - http://<sitio>/es-AR/` | ☐ |
| E5 | Configuración vigente de nginx (solo líneas relevantes) | `nginx -T 2>&1 \| grep -iE 'add_header\|proxy_set_header\|X-Forwarded-Proto\|listen .*ssl\|Strict-Transport\|Content-Security'` | ☐ |
| E6 | Valores del entorno sin secretos | imprimir solo `PORTAL_CUSTOMER_REQUIRE_HTTPS` y `PORTAL_CUSTOMER_TRUSTED_PROXY_IPS` | ☐ |
| E7 | Duplicados actuales de cabeceras | contar líneas de cada cabecera en E1…E3 | ☐ |
| E8 | ¿Existe CSP/HSTS ya en el proxy? | `grep -iE 'strict-transport-security\|content-security-policy'` sobre E1…E5 | ☐ |

```text
E1  HSTS=
    CSP=
    X-Frame-Options=
E2  HSTS=
    CSP=
    X-Frame-Options=
    HTTP= (código)
E3  HSTS=
    CSP=
    HTTP= (código; 401 es esperable sin API key)
E4  código=
    Location=
E6  require_https=
    trusted_proxy_ips=
E8  fuentes_encontradas=
```

### E9 — Comportamiento de `X-Forwarded-Proto` (SEG-05)

Ejecutar sobre una ruta **pública y sin sesión** del portal, para no afectar
usuarios reales:

```bash
curl -sS -o /dev/null -w '%{http_code}\n' \
  -H 'X-Forwarded-Proto: http' \
  https://<sitio>/portal-clientes/es-AR/login
curl -sS -o /dev/null -w '%{http_code}\n' \
  -H 'X-Forwarded-Proto: https' \
  https://<sitio>/portal-clientes/es-AR/login
```

| Resultado | Interpretación |
|---|---|
| Ambos `200` | El proxy sobrescribe/ignora la cabecera del cliente; la guardia no es engañable desde fuera. |
| El primero `403` | La cabecera del cliente llega a PHP y `REMOTE_ADDR` figura como proxy de confianza: corregir **SEG-05 antes** de hablar de HSTS. |
| Otro resultado | Registrar código exacto y no concluir; revisar E5 y E6. |

```text
E9  spoof_http=     spoof_https=     conclusion=
```

### E10 — Valores que ve PHP (opcional, con autorización)

Si E5/E9 no bastan, se puede usar un script temporal **fuera del repositorio**
que imprima únicamente `REMOTE_ADDR`, `HTTPS`, `HTTP_X_FORWARDED_PROTO` y la
lista de cabeceras recibidas. Debe eliminarse en la misma ventana y su creación
requiere autorización explícita. No imprimir cookies, tokens ni cuerpo.

```text
E10 ejecutado=  REMOTE_ADDR=  HTTPS=  X-Forwarded-Proto=  eliminado=
```

## 3. Matriz de decisión

| Escenario según E1…E10 | Decisión |
|---|---|
| El proxy emite HSTS y CSP correctos en los tres frentes, sin duplicados | No cambiar código; versionar la evidencia E1…E8 y cerrar SEG-10 como “verificado en proxy”. |
| El proxy no emite ninguna de las dos | Elegir una única fuente (recomendación: nginx) y ejecutar el plan de la sección 4. Sin HSTS mientras E4 no confirme redirección HTTPS. |
| El proxy emite solo una | Completar la faltante en la misma fuente; no agregar la ya presente desde PHP. |
| E9 muestra que la cabecera del cliente engaña a la guardia | Cerrar SEG-05 primero (sobrescribir `X-Forwarded-Proto` en nginx y revisar `PORTAL_CUSTOMER_TRUSTED_PROXY_IPS`). No emitir HSTS todavía. |
| Hay duplicados (E7 > 1) | Eliminar la fuente secundaria antes de agregar nada nuevo. |

## 4. Plan propuesto si hay que emitirlas

Orden y precauciones; **los valores exactos se deciden con la evidencia**, no se
inventan en esta plantilla.

1. **HSTS solo después de E4 y E9 favorables.** Empezar con `max-age` corto
   (por ejemplo `300`), verificar, y ampliar en etapas (`86400`, luego
   `31536000`). `includeSubDomains` solo tras inventariar subdominios; `preload`
   solo con decisión explícita por ser difícil de revertir.
2. **CSP en modo `Report-Only` primero.** No existe un endpoint de reportes en
   el repo: la observación se hace por consola del navegador y por E1…E3.
   Solo pasar a `Content-Security-Policy` cuando no haya bloqueos inesperados.
3. **Inventario previo** de scripts, estilos, fuentes y recursos externos de
   los tres frentes. No copiar una CSP genérica que rompa el portal, el panel
   `/admin` o la API.
4. **Una sola fuente por cabecera**, como en `X-Frame-Options`. Registrar en E7
   el conteo posterior: exactamente una línea por cabecera.
5. **Cambio con acta**: modificar nginx o PHP, recargar `nginx`/`php8.5-fpm`,
   ejecutar `php tests/run.php` y repetir E1…E3.
6. **Rollback**: quitar la directiva agregada, recargar el servicio y repetir
   E1…E3 hasta volver al estado registrado. Sin `preload`, HSTS se revierte
   reduciendo `max-age`.

## 5. Verificación posterior y cierre

| # | Comprobación | Estado |
|---|---|---|
| V1 | HSTS/CSP presentes o ausentes según la decisión de la sección 3 | ☐ |
| V2 | Una sola línea por cabecera en los tres frentes | ☐ |
| V3 | `/es-AR/`, `/portal-clientes/es-AR/login` y `/v1/domains` sin `5xx` | ☐ |
| V4 | Flujo de login del portal sigue funcionando (si CSP pasó a enforce) | ☐ |
| V5 | Guardia HTTPS: petición sin TLS sigue respondiendo `403` | ☐ |
| V6 | `php tests/run.php` en verde tras el cambio | ☐ |
| V7 | Evidencia guardada en `docs/validation/logs/seg10_<fecha>.log` sin secretos | ☐ |
| V8 | Decisión registrada y `informe-final.md:46,72,165,182` actualizado | ☐ |

SEG-10 **no se marca cerrado** hasta completar E1…E10, la decisión de la
sección 3 y V1…V8. Esta plantilla no sustituye la ejecución ni autoriza cambios
en el VPS.
