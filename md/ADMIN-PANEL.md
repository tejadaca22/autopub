# Autopub — Panel de Administración (`admin-*.php`)

Documentación del estado actual de las pantallas de **Administración**:
`admin-meta.php`, `admin-webhook.php`, `admin-api.php`, `admin-prompts.php`,
`admin-smtp.php` y `admin-general.php`.

---

## Arquitectura de configuración (`.env` mínimo)

- **`.env` = solo credenciales de MySQL**: `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_PORT`. Son lo único que no puede vivir en la base (sin conexión no se puede leer nada). Se editan en el hosting, no en el panel.
- **Todo lo demás vive en la tabla `configuracion`**: SMTP (`smtp_host`, `smtp_port`, `smtp_user`, `smtp_pass`, `smtp_secure`), `blogger_email_secreto`, blog (`blog_url`, `blog_feed_url`), `hosting_url`, OpenRouter (`ia_api_key_texto`, `ia_api_key_imagen`, `openrouter_model_texto`, `openrouter_model_vision`, `openrouter_base_url`), webhook (`webhook_url`, `webhook_secret`), Meta (`meta_page_id`, `meta_page_access_token`, `meta_ig_user_id`, `meta_ig_access_token`, `meta_api_version`) y prompts (`prompt_<canal>`).
- `config.php` carga el `.env`, conecta a MySQL y lee `configuracion`; define las constantes (`SMTP_*`, `BLOGGER_EMAIL_SECRETO`, `BLOG_URL`, `BLOG_FEED_URL`, `HOSTING_URL`, `APP_URL`, `OPENROUTER_*`, `WEBHOOK_*`, `META_*`) con prioridad **BD → `.env` (respaldo) → valor por defecto**.
- Las variables heredadas del `.env` siguen funcionando como respaldo hasta que se importen: **Administración → General → Migración → Importar del .env** copia a la tabla las que falten (sin pisar las guardadas y sin copiar `DB_*`). Después, el `.env` puede quedar solo con las 5 variables de MySQL.

---

## Criterios generales de diseño

Todas las pantallas comparten el **sistema visual Autopub** (`assets/app.css`, tema oscuro con acento teal):

- **Encabezado limpio**: sin etiqueta *Administración*, sin subtítulo y sin botones de acceso rápido a otras páginas. `ui_start()` en `clases/Ui.php` omite el `<p class="eyebrow">` cuando el texto viene vacío.
- **Pestañas y paneles del brand**: `.tabs-wrap` / `.tabs` / `.tab-btn` y `.tab-panels` / `.tab-panel`, con panel `.panel-head` (`panel-title` + `panel-meta`).
- **Campos en 2 columnas**: `.grid-2` con etiquetas simples y cajas de valor enmascarado `.api-key-value`.
- **Sin textos de ayuda innecesarios**: se eliminaron párrafos introductorios, leyendas de origen (`.env` / base de datos), checkboxes de «Borrar…» y notas extensas.
- **Campos vacíos no pisan lo guardado**: al guardar, solo se actualizan los campos que tienen valor nuevo.
- Los valores se guardan en la tabla `configuracion` (se crea sola con `ajustes_tabla_asegurar()`) y tienen prioridad sobre las variables del `.env`.
- Los tokens y claves se muestran siempre **enmascarados** (nunca completos en el HTML).
- Mensajes flash por GET (`?msg=guardado`, `?msg=sin_cambios`) y `logEvent()` para registrar cambios.
- **Menú Administración**: A1 Prompts de IA · A2 APIs de IA · A3 Webhook · A4 Meta · A5 SMTP · A6 General. El pie del rail muestra el host de `BLOG_URL`.

---

## 1) `admin-meta.php` — Meta Graph API

### Pestañas

| Pestaña | Contenido |
|---|---|
| **Facebook** | Campos de Fanpage |
| **Instagram** | Campos de Instagram |
| **Instructivo** | Guía paso a paso para obtener los tokens |

### Campos (2 columnas × 2 filas por pestaña)

**Facebook**
- **ID Fanpage actual** / **ID Fanpage nuevo** (`meta_page_id`)
- **Token Fanpage actual** / **Token Fanpage nuevo** (`meta_page_access_token`)

**Instagram**
- **ID Instagram actual** / **ID Instagram nuevo** (`meta_ig_user_id`)
- **Token Instagram actual** / **Token Instagram nuevo (Content Publishing)** (`meta_ig_access_token`)

### Estado y tipo de conexión

Debajo de **Token Fanpage actual** y **Token Instagram actual** se muestra:

- Etiqueta de estado:
  - **Correcto** (verde, `.badge.publicado`) — la verificación contra Graph API dio OK.
  - **Con error** (rojo, `.badge.error`) — la verificación devolvió error.
  - **Sin configurar** (amarillo, `.badge.pendiente_ia`) — no hay token guardado.
- Línea **Conexión: Meta Graph API**.

La verificación usa `ajustes_meta_probar()` (GET a Graph API sin publicar) al cargar la página o al pulsar **Probar conexión**. Si hay credenciales configuradas, la consulta se ejecuta automáticamente para mostrar el estado.

### Botones

- **Guardar credenciales** (`accion=guardar`): guarda solo los campos nuevos no vacíos.
- **Probar conexión** (`accion=probar`): valida los tokens contra Graph API y muestra el resultado por red.

Ambos botones se **ocultan** cuando está activa la pestaña **Instructivo**.

### Almacenamiento

Al pie se muestra la línea **Almacenamiento actual** con la ubicación efectiva de cada valor: `phpMyAdmin · tabla configuracion (<clave>)`, `archivo .env (<VARIABLE>)`, `token de Página (respaldo)` o `Sin configurar` (helper `ajustes_ubicacion()`).

### Pestaña Instructivo

Se organiza con un **menú lateral de navegación por anclas** (`.instructivo-layout` / `.instructivo-nav`) que lleva a cada sección (`#inst-app`, `#inst-permisos`, `#inst-usuario`, `#inst-token`, `#inst-ids`, `#inst-cargar`, `#inst-errores`), con etiquetas `.badge` por paso. El contenido va en una sola columna a la derecha del menú (en móvil el menú pasa a horizontal). Los botones de guardar/probar se ocultan en esta pestaña.

El instructivo es **mínimamente detallado**: todos los pasos y subpasos (`ol type="a"`), tablas de permisos/activos, bloque `pre` con curl y bloques «Qué verificar». Contenido:

1. **Paso 1 — Crear la app** (`#inst-app`)
   - Requisitos previos: Página con contenido, Instagram profesional vinculado, portafolio comercial (Business Manager), cuenta Administrador, usuario del sistema (Paso 3) y servidor HTTPS público.
   - Pasos 1–6: `Mis apps → Crear app` → tipo **Negocio** → nombre → **Crear app** → vincular al portafolio (`Add to portfolio`) → casos de uso (*Administrar todos los aspectos de tu página* y *API de Instagram*) → anotar **App ID** (Ajustes → Básico) → verificar vinculación en Business Manager.
   - Nota: app en **Sin publicar / Desarrollo** alcanza para activos propios; para terceros hace falta App Review.
2. **Paso 2 — Permisos y roles** (`#inst-permisos`)
   - Agregar permisos en **Casos de uso → Personalizar → Permisos** (no en Ajustes → Básico), por red, en el estado **Listo para la prueba**.
   - Tabla de permisos: Página (`pages_show_list`, `pages_read_engagement`, `pages_manage_posts`, `business_management`) e Instagram (`instagram_basic`, `instagram_content_publish` + opcionales `instagram_manage_messages`, `instagram_manage_comments`).
   - Roles de la app: cuenta de Facebook como **Administrador**, cuenta de Instagram como **Evaluador de Instagram** (aceptar invitación en *Herramientas para profesionales → Apps y sitios web → Invitaciones para evaluadores* si queda Pendiente).
   - Nota: el usuario del sistema no se agrega aquí; se asigna la app como activo en Business Manager.
3. **Paso 3 — Usuario del sistema y activos** (`#inst-usuario`)
   - Crear el usuario del sistema (Usuarios del sistema → Agregar → rol **Empleado**).
   - Tabla de activos: Página, cuenta de Instagram y app (ej. `ES12`) con **Control total**.
   - Alternativa para la app desde *Cuentas → Apps → [app] → Asignar personas*.
   - Notas: `Apps instaladas` puede quedar vacía hasta generar el primer token (normal); si IG no aparece como activo, vincularla primero.
4. **Paso 4 — Generar el token** (`#inst-token`)
   - Usuarios del sistema → seleccionar → **Generar token** → app → caducidad **Nunca** → marcar permisos del Paso 2 → generar y copiar (se muestra una sola vez).
   - Tabla de permisos por red.
   - Verificación en el depurador: Tipo `System User`, Válido, Caducidad `Nunca`, ámbitos correctos.
   - Nota: si el token solo tiene permisos de Página, generar token en el caso de uso de Instagram (SUAT, Nunca, cuenta IG activo).
5. **Paso 5 — Obtener los IDs** (`#inst-ids`)
   - Preparación del Explorador de Graph API: elegir la app, Token de usuario, Permisos, Generar token, escribir solo la ruta con método GET.
   - Tabla de consultas (`me/businesses`, `{business-id}/owned_pages`, `{page-id}?fields=instagram_business_account{id,username}`) con el dato que se copia de cada respuesta.
   - Equivalencia HTTP real en `pre` con curl.
   - Notas: el token del Explorador es corto (solo para consultar/canjear); revisar permisos en el depurador.
6. **Paso 6 — Cargar en Autopub** (`#inst-cargar`)
   - Pegar ID Fanpage y ID Instagram en sus pestañas; tokens vacíos conservan los actuales.
   - Guardar credenciales → Probar conexión → verificar etiquetas **Correcto**.
   - Dónde se guarda: tabla `configuracion` en phpMyAdmin (claves `meta_page_id`, `meta_page_access_token`, `meta_ig_user_id`, `meta_ig_access_token`) con prioridad sobre `.env`.
   - Qué hacer si una etiqueta queda en **Con error** o **Sin configurar**.
7. **Errores comunes** (`#inst-errores`)
   - Tabla de 6 filas: `No hay permisos disponibles` al generar token, `publish_actions deprecated`, `Session has expired`, cuenta de Instagram sin asignar, token sin un permiso y token inválido/copiado mal.

### Notas técnicas

- La publicación en Facebook usa el Page Access Token que `MetaClient::obtenerPageAccessToken()` obtiene canjeando el token del Usuario del sistema (`GET /{page-id}?fields=access_token`).
- Un mismo token de Usuario del sistema puede usarse en Fanpage e Instagram si incluye permisos de ambas redes.
- Guía completa de Meta: [`META-GRAPH-API.md`](META-GRAPH-API.md).

---

## 2) `admin-webhook.php` — Webhook (Make / n8n)

### Estructura

Panel único con el estilo del brand (sin pestañas) y campos en **2 columnas × 2 filas**:

- **URL actual** / **URL nueva** (`webhook_url`)
- **Secreto HMAC actual** / **Secreto HMAC nuevo** (`webhook_secret`)

### Placeholders de guía

- **URL nueva**: `URL del webhook de Make o n8n (ej. https://hook.us1.make.com/...)`
- **Secreto HMAC nuevo**: `Secreto HMAC de 32 caracteres (dejalo vacío para conservar el actual)`

### Comportamiento

- La URL se valida con `ajustes_webhook_url_valida()` (debe empezar con `http://` o `https://` e incluir dominio).
- Campos vacíos no modifican lo guardado.
- Eliminados: párrafo introductorio, badges de estado, orígenes, checkboxes de borrar, hints y nota final.
- Botón único **Guardar webhook**.
- Al pie se muestra **Almacenamiento actual** (URL y Secreto: `phpMyAdmin · tabla configuracion (<clave>)` o `archivo .env (<VARIABLE>)`).
- Se usa en `MakeClient` y `webhook-make.php`, firmando con `X-Autopub-Signature`.

---

## 3) `admin-api.php` — APIs de IA

### Pestañas

| Pestaña | Contenido |
|---|---|
| **Texto** | API Key de OpenRouter |
| **Imágenes** | API Key de imágenes (reservada) |

### Campos (2 columnas por pestaña)

- **Clave actual** / **Clave nueva** (`ia_api_key_texto`)
- **Clave actual** / **Clave nueva** (`ia_api_key_imagen`)

### Estado y modelo

Debajo de **Clave actual** en cada pestaña:

- Etiqueta de estado:
  - **Correcto** (verde), **Con error** (rojo) o **Sin configurar** (amarillo).
  - En **Texto** se verifica contra OpenRouter con `ajustes_probar_api_texto()` (`GET /key`, sin consumo).
  - En **Imágenes** se muestra **Correcto** si hay clave guardada y **Sin configurar** si no.
- **Modelo actual**:
  - Texto: valor de `OPENROUTER_MODEL_TEXT`.
  - Imágenes: **PHP GD** (generación local actual; la clave de imágenes queda reservada).

### Botones

- **Texto**: **Guardar clave** y **Probar conexión**.
- **Imágenes**: **Guardar clave**.

### Almacenamiento

Al pie se muestra **Almacenamiento actual**:
- Texto: `phpMyAdmin · tabla configuracion (ia_api_key_texto)` o `archivo .env (OPENROUTER_API_KEY)`.
- Imágenes: `phpMyAdmin · tabla configuracion (ia_api_key_imagen)` o `Sin configurar`.

### Eliminado

Párrafos introductorios, badges de origen, checkboxes de borrar, hints y la sección **Modelos en uso**.

---

## 4) `admin-prompts.php` — Prompts de IA

### Pestañas por canal

Blog, Facebook, Instagram, LinkedIn, Historia de Facebook e Historia de Instagram (clic cambia de pestaña y actualiza `?canal=` en la URL).

### Editor en 2 columnas

- **Arriba de las columnas**: chips de placeholders **Insertar:** en una sola fila con scroll horizontal (`.ph-chips.ph-chips--row`), a ancho completo, encima de *Instrucciones para la IA* y *Prompt final*.
- **Izquierda — Instrucciones para la IA**: textarea del prompt (`.prompt-box`, altura fija 420 px con scroll vertical).
- **Derecha — Prompt final**: vista previa del prompt completo con datos de ejemplo (`.editor-preview.prompt-box`, misma altura fija de 420 px con scroll vertical).

### Sincronización en vivo

- Al escribir en **Instrucciones para la IA** se actualiza **Prompt final** en tiempo real, sin recargar la página.
- Al insertar un placeholder desde los chips también se actualiza la vista previa.
- El cálculo en JavaScript replica el del servidor:
  1. Reemplaza los placeholders `{{...}}` por los valores de la oferta de ejemplo.
  2. Recorta espacios finales (`rtrim`).
  3. Agrega el **bloque de datos** de la oferta.
  4. Agrega el **formato de respuesta JSON** del canal.
- Los datos de ejemplo por canal se inyectan en `<script type="application/json" class="prompt-demo" data-canal="...">` (valores, bloque de datos y bloque de respuesta).

### Acciones

- **Guardar prompt** (`accion=guardar`): guarda en `configuracion` con clave `prompt_<canal>`.
- **Restaurar predeterminado** (`accion=restaurar`): borra la personalización y vuelve al prompt del código.
- El encabezado de cada canal muestra solo **Personalizado** o **Predeterminado** (sin fecha).
- Eliminados: párrafo introductorio, hint largo bajo el textarea y el `<details>` de vista previa (reemplazado por la columna derecha).

### Placeholders disponibles

`{{empresa}}`, `{{puesto}}`, `{{localidad}}`, `{{localidad_mayusculas}}`, `{{descripcion}}`, `{{tareas}}`, `{{requisitos}}`, `{{info_extra}}`, `{{como_postularse}}`, `{{fuente}}`, `{{url_blog}}`, `{{plataforma}}`, `{{empresa_conocida}}`, `{{aviso_pago}}`, `{{fecha_publicacion}}`, `{{horario_publicacion}}`.

---

## 5) `admin-smtp.php` — SMTP y correo de Blogger

### Estructura

Panel único (sin pestañas), 2 columnas × 4 filas:

- **Servidor SMTP actual** / **Servidor SMTP nuevo** (`smtp_host`) — junto al actual: puerto, seguridad y badge de estado (**Correcto / Con error / Sin configurar** vía `ajustes_smtp_probar()`, que conecta por SMTP y autentica sin enviar correo) + `Conexión: SMTP`.
- **Usuario actual** / **Usuario nuevo** (`smtp_user`) — debajo del actual, contraseña enmascarada.
- **Contraseña nueva** (`smtp_pass`) y **Puerto nuevo** (`smtp_port`, default 465).
- **Seguridad nueva** (`smtp_secure`): opciones `SSL`, `TLS / STARTTLS` y `Sin cifrado` (`none`), con opción «Conservar la actual».
- **Correo de Blogger actual** / **Correo de Blogger nuevo** (`blogger_email_secreto`), validado como email.

### Comportamiento

- **Guardar SMTP** (`accion=guardar`): valida puerto (1–65535), seguridad y email; guarda solo campos con valor.
- **Probar conexión** (`accion=probar`): usa los valores nuevos o los actuales y muestra el resultado.
- Campos vacíos conservan el valor actual; valores enmascarados.
- Al pie: **Almacenamiento actual** por campo (`phpMyAdmin · tabla configuracion (<clave>)`, `archivo .env (VARIABLE)` o `Sin configurar`).
- Lo consumen `Mailer` (`SMTP_HOST/PORT/USER/PASS/SECURE`) y las publicaciones a Blogger (`BLOGGER_EMAIL_SECRETO`).

---

## 6) `admin-general.php` — Blog, Sistema y Migración

### Pestañas

| Pestaña | Contenido |
|---|---|
| **Blog** | `blog_url` (URL del blog, se normaliza con `/` final) y `blog_feed_url` (feed Atom) |
| **Sistema** | `hosting_url` (si está vacío se detecta del request), `openrouter_model_texto`, `openrouter_model_vision`, `openrouter_base_url`, `meta_api_version` (`v20.0`) + datos de la base en modo lectura |
| **Migración** | Ruta del `.env` detectado, variables pendientes de importar (solo nombres) y botón **Importar del .env** |

### Comportamiento

- **Blog** (`accion=guardar_blog`) y **Sistema** (`accion=guardar_sistema`): validan URLs con `ajustes_webhook_url_valida()` y la versión de Meta con `^v\d+\.\d+$`; guardan solo campos nuevos.
- En **Sistema** se muestra la base de datos en solo lectura (host, base, usuario y contraseña enmascarada) con la nota de que se edita solo en el `.env` del hosting.
- **Migración** (`accion=importar_env`): `ajustes_importar_env()` recorre `ajustes_mapa_env()` (20 variables: `HOSTING_URL`, `BLOG_*`, `OPENROUTER_*`, `SMTP_*`, `BLOGGER_EMAIL_SECRETO`, `WEBHOOK_*`, `META_*`), copia a `configuracion` las que estén en el `.env` y falten en la base, sin pisar las existentes ni tocar `DB_*`. Redirige con `?msg=importado&n=<copiadas>&e=<existentes>&tab=migracion` y registra `logEvent('admin_general', ...)`.
- La pestaña activa se puede abrir por URL con `?tab=blog|sistema|migracion`.

---

## Componentes y CSS agregados

En `assets/app.css`:

- `.ph-chips--row`: chips de placeholders en una fila con scroll horizontal (`flex-wrap: nowrap; overflow-x: auto;`).
- `.ph-chips--row .ph-chip`: sin salto de línea y sin encogerse.
- `.prompt-box`: altura fija 420 px (`height`/`min-height`/`max-height`) con `overflow: auto`, usada en el textarea y en la vista previa.
- `.instructivo-content` (dentro de `.instructivo-layout`): `h4` de subtítulo, tablas de permisos/activos/IDs/errores con cabecera monoespaciada, hover en filas, `code` con fondo y `pre` con scroll horizontal para curl/PHP; media query para tablas en móvil.

En `clases/Ui.php`:

- `ui_start()` omite `<p class="eyebrow">` si el texto está vacío.
- `ajustes_ubicacion($origen, $claveBd, $claveEnv)`: devuelve la ubicación efectiva de un valor (`phpMyAdmin · tabla configuracion (clave)`, `archivo .env (VARIABLE)`, `token de Página (respaldo)` o `Sin configurar`).

---

## Archivos relacionados

- `admin-meta.php`
- `admin-webhook.php`
- `admin-api.php`
- `admin-prompts.php`
- `admin-smtp.php`
- `admin-general.php`
- `config.php` (`.env` mínimo de MySQL + carga de `configuracion`)
- `clases/Ajustes.php` (helpers `ajustes_meta_*()`, `ajustes_probar_api_texto()`, `ajustes_prompt_*()`, `ajustes_webhook_*()`, `ajustes_smtp_probar()`, `ajustes_origen_config()`, `ajustes_importar_env()`)
- `clases/Ui.php` (shell, navegación de Administración y componentes)
- `assets/app.css` (sistema visual, clases de prompts e instructivo)
- `md/UI-EDITAR.md` (resumen de cambios de UI por pantalla)
- `md/META-GRAPH-API.md` (guía completa de Meta Graph API)

---

## Nota de seguridad

Las páginas de Administración no tienen login por decisión del proyecto: cualquiera con la URL puede acceder y modificar la configuración. Las claves y tokens nunca se muestran completos (se enmascaran). Se recomienda proteger el panel (`.htpasswd`, contraseña de directorio en Hostinger o restricción por IP), dejando público `generado/` para que Instagram pueda descargar las imágenes.
