# Cambios de UI en `editar.php` e `index.php`

Resumen de la devolución aplicada sobre la pantalla de gestión de ofertas.

## 1) `editar.php`

### 1.1 Oferta laboral
- Se eliminó el texto: «Al generar un texto con IA o publicar se guardan automáticamente estos datos.»
- El título del panel pasó de **"Datos de la oferta"** a **"Datos crudos de la oferta"**.

### 1.2 Blog
- Se eliminó el párrafo introductorio del panel.
- **"Bloque de código HTML"** y **"Vista previa HTML"** tienen la misma altura (`min-height: 420px`) y la vista previa se actualiza en vivo al escribir (sin recargar), igual que un editor markdown con preview.
- Botón **"Publicar en blog"** → **"Publicar"**.
- Botón **"Ver artículo en el blog ↗"** → **"Ver ↗"**.

### 1.3 Facebook
- Se eliminó el párrafo introductorio del panel.
- Botón **"Publicar en Facebook"** → **"Publicar"**.
- Se agregó **"Ver ↗"** cuando la pieza tiene URL pública guardada.
- Se eliminó **"Copiar texto"** y **"Descargar imagen"**.

### 1.4 Historia de Facebook
- Se eliminó el párrafo introductorio del panel.
- Botón **"Publicar en Historia de Facebook"** → **"Publicar"**.
- Se agregó **"Ver ↗"** cuando la pieza tiene URL pública guardada.

### 1.5 Instagram
- Se eliminó el párrafo introductorio del panel.
- Botón **"Publicar en Instagram"** → **"Publicar"**.
- Se agregó **"Ver ↗"** cuando la pieza tiene URL pública guardada (se obtiene vía Graph API el `permalink` de la publicación).
- Se eliminó **"Copiar texto"**.

### 1.6 Historia de Instagram
- Se eliminó el párrafo introductorio del panel.
- Botón **"Publicar en Historia de Instagram"** → **"Publicar"**.
- Se agregó **"Ver ↗"** cuando la pieza tiene URL pública guardada (se intenta `permalink` y, si no existe, se arma la URL de la historia con el username de la cuenta).

### 1.7 Artículo para LinkedIn
- Se eliminó el párrafo introductorio del panel.
- Botón **"Publicar en Make"** → **"Publicar"**.
- Se eliminó **"Marcar como publicada"**.
- Se eliminó **"Copiar texto"**.
- Se agregó **"Ver ↗"** cuando Make devuelve una URL pública (`url`, `url_publicada`, `permalink` o `post_url`).

### 1.8 Cabecera
- Se eliminó **"Ver en el blog ↗"**.
- Se agregaron botones condicionales según las URLs guardadas:
  - **Blog ↗** → URL del artículo en Blogger (`ofertas_laborales.url_blog`).
  - **FB ↗** → URL del post de Facebook (`url_publicada`).
  - **IG ↗** → URL del post de Instagram (`url_publicada`).
  - **LI ↗** → URL del post de LinkedIn (`url_publicada`).

## 2) `index.php` / menú lateral
- Se eliminó el enlace **"Ver blog ↗"** del rail (definido en `clases/Ui.php`).

## Soporte de datos y URLs

- Nueva columna `url_publicada VARCHAR(500)` en `piezas_redes_sociales`, creada automáticamente por `editar_asegurar_url_publicada()` (se ejecuta al cargar `editar.php`).
- **Facebook (feed e historia)**: al publicar por Meta se guarda `https://www.facebook.com/<META_PAGE_ID>/posts/<id>`.
- **Instagram (feed)**: al publicar por Meta se consulta el `permalink` del media y se guarda.
- **Instagram (historia)**: se intenta el `permalink`; si no está disponible, se arma `https://www.instagram.com/stories/<username>/<media_id>/`.
- **LinkedIn**: al confirmarse la publicación vía Make se guarda la URL que devuelva el webhook (si viene).
- Los botones **"Ver ↗"** solo se muestran si hay una URL guardada.

## Tokens vencidos de Meta (`Session has expired`)

Si al publicar en Facebook o Instagram aparece un error como
`Error validating access token: Session has expired`, el token de Meta caducó.
Para actualizarlo sin tocar el `.env` del servidor:

1. Ir a **Administración → Meta** (`admin-meta.php`).
2. Pegar el Page Access Token y/o el token de Instagram nuevos.
3. Pulsar **Probar conexión** para verificar que Graph API los acepte.
4. Pulsar **Guardar credenciales**.

Los valores guardados en la tabla `configuracion` tienen prioridad sobre el `.env`
y los usan `editar.php`, `publicar-feed.php` y `publicar-historia.php`.

> Aunque el depurador de Meta muestre «Nunca vence», un token generado con un usuario
> normal puede invalidarse cuando vence la sesión de ese usuario (o a los 60 días si es
> de larga duración). Para un token permanente, usar un **Usuario del sistema** de
> Business Manager.

## Archivos tocados

- `editar.php`: textos, botones, sincronización en vivo, migración y guardado de `url_publicada`, cabecera con accesos por red, uso de credenciales Meta administrables.
- `clases/MetaClient.php`: métodos `obtenerPermalinkInstagram()` y `obtenerUsernameInstagram()`.
- `clases/Ajustes.php`: helpers `ajustes_meta_*()` y prueba de conexión contra Graph API.
- `clases/Ui.php`: eliminación del enlace "Ver blog ↗" del rail y acceso **Administración → Meta**.
- `admin-meta.php`: pantalla para actualizar IDs/tokens de Meta y probar la conexión; pestañas Facebook/Instagram y encabezado limpio.
- `admin-webhook.php`: rediseño con el estilo del brand, encabezado limpio y campos URL/Secreto en 2 columnas.
- `admin-api.php`: rediseño con pestañas Texto/Imágenes, encabezado limpio y claves en 2 columnas.
- `admin-prompts.php`: encabezado limpio y editor en 2 columnas (instrucciones + prompt final).
- `publicar-feed.php` / `publicar-historia.php`: usan las credenciales Meta administrables.
- `assets/app.css`: igualación de alturas del editor y la vista previa HTML.
- `md/README.md` y `md/META-GRAPH-API.md`: documentación actualizada.

## 3) `admin-meta.php` (Administración → Meta)

- La pantalla se rediseñó con el **sistema visual actual de Autopub** (pestañas `.tabs-wrap`/`.tabs`/`.tab-btn` y paneles `.tab-panels`/`.tab-panel`, paleta oscura con acento teal), en lugar de estilos propios de colores claros.
- Se crearon **2 pestañas**: **Facebook** e **Instagram**.
- Cada pestaña muestra sus campos en **2 columnas × 2 filas**:
  - Facebook: **ID Fanpage actual** / **ID Fanpage nuevo** / **Token Fanpage actual** / **Token Fanpage nuevo**.
  - Instagram: **ID Instagram actual** / **ID Instagram nuevo** / **Token Instagram actual** / **Token Instagram nuevo (Content Publishing)**.
- Renombrados los campos: `META_PAGE_ID` → **ID Fanpage**, token de Página → **Token de Fanpage**, `META_IG_USER_ID` → **ID Instagram**, y el token de IG como **Token Instagram nuevo (Content Publishing)**.
- Eliminadas: la leyenda sobre el error `Session has expired` y los token de usuario normal, los checkboxes **«Borrar el token/ID guardado y volver a usar el del .env»**, y las leyendas **«Origen del token: Base de datos»**, **«Token de Página/Instagram cargado»**, **«Si queda vacío, el sistema usa el token de Página como respaldo»** y **««Probar conexión» consulta Graph API sin publicar nada...»**.
- Se mantienen los botones **Guardar credenciales** y **Probar conexión**; los campos vacíos no modifican el valor guardado.
- Se eliminaron del encabezado la etiqueta **Administración**, el subtítulo **«Configurá los IDs y tokens de Facebook e Instagram sin editar el .env del servidor.»** y los botones **Prompts de IA**, **APIs de IA** y **Webhook**.
- `clases/Ui.php`: `ui_start()` omite el `<p class="eyebrow">` cuando el texto está vacío (usado por Meta y Webhook).
- Debajo de **Token Fanpage actual** y **Token Instagram actual** se muestra:
  - Etiqueta de estado: **Correcto** (verde), **Con error** (rojo) o **Sin configurar** (amarillo), según la verificación real contra Graph API (`ajustes_meta_probar`).
  - Tipo de conexión: **Meta Graph API**.
- Nueva pestaña **Instructivo** con la guía paso a paso para obtener los tokens (requisitos, app y casos de uso, permisos, Usuario del sistema y activos, generar/verificar el token, obtener IDs, cargar en Autopub y errores comunes). En esa pestaña se ocultan los botones de guardar/probar.

## 4) `admin-webhook.php` (Administración → Webhook)

- Se aplicó el mismo criterio de `admin-meta.php`: encabezado limpio (sin etiqueta **Administración**, subtítulo ni botones de acceso rápido), panel con el estilo del brand y campos en **2 columnas × 2 filas**:
  - **URL actual** / **URL nueva**
  - **Secreto HMAC actual** / **Secreto HMAC nuevo**
- Eliminados: el párrafo introductorio (`panel-lead`), las leyendas de origen (`Origen de la URL`, `Origen del secreto`), el badge **Activo/Sin configurar** con el estado, los checkboxes **«Borrar… y volver a usar el del .env»**, los hints de ayuda y la nota final.
- Los campos nuevos vacíos no modifican el valor guardado; si la URL no es válida se muestra el error.
- Se mantiene el botón **Guardar webhook**.
- Placeholders de ayuda:
  - **URL nueva**: «URL del webhook de Make o n8n (ej. https://hook.us1.make.com/...)».
  - **Secreto HMAC nuevo**: «Secreto HMAC de 32 caracteres (dejalo vacío para conservar el actual)».

## 5) `admin-api.php` (Administración → APIs de IA)

- Rediseño con el estilo del brand y encabezado limpio (sin etiqueta **Administración**, subtítulo ni botón **Prompts de IA**).
- **2 pestañas**: **Texto** (OpenRouter) e **Imágenes** (Opcional).
- Cada pestaña muestra **Clave actual** y **Clave nueva** en **2 columnas**.
- Eliminados: los párrafos introductorios, los badges de estado y origen (`Origen: .env/Base de datos`), los checkboxes de borrar, los hints y la sección **Modelos en uso**.
- La pestaña **Texto** mantiene **Guardar clave** y **Probar conexión**; la pestaña **Imágenes** mantiene **Guardar clave**.
- Los campos vacíos no modifican el valor guardado; el backend ya no procesa checkboxes de borrado.
- Debajo de **Clave actual** (en Texto e Imágenes) se muestra:
  - Etiqueta de estado: **Correcto** (verde), **Con error** (rojo) o **Sin configurar** (amarillo). En Texto se verifica contra OpenRouter; en Imágenes se muestra **Correcto** si hay clave guardada.
  - **Modelo actual**: `OPENROUTER_MODEL_TEXT` en Texto y **PHP GD** en Imágenes.

## 6) `admin-prompts.php` (Administración → Prompts de IA)

- Encabezado limpio (sin etiqueta **Administración**, subtítulo ni botón **APIs de IA**).
- Se mantienen las pestañas por canal (Blog, Facebook, Instagram, LinkedIn, Historias).
- El editor quedó en **2 columnas**:
  - Izquierda: **Instrucciones para la IA** con los chips de placeholders y el textarea.
  - Derecha: **Prompt final** (vista previa con datos de ejemplo, antes oculta en un `<details>`).
- Eliminados: el párrafo introductorio (`panel-lead`), el hint largo bajo el textarea y la fecha de última actualización en el encabezado de cada canal (queda solo **Personalizado** / **Predeterminado**).
- Se mantienen **Guardar prompt** y **Restaurar predeterminado**.
- Los chips de placeholders **Insertar:** se muestran en una sola fila con scroll horizontal (`.ph-chips--row`).
- Las cajas **Instrucciones para la IA** y **Prompt final** tienen la misma altura fija (420 px) con scroll vertical (`.prompt-box`).
- **Sincronización en vivo**: al escribir en *Instrucciones para la IA* (o insertar un placeholder) se actualiza en tiempo real *Prompt final* sin recargar, replicando el reemplazo de placeholders, el bloque de datos y el formato de respuesta (`script.prompt-demo` por canal).

---

## 7) Configuración sin `.env` (`.env` mínimo) + `admin-smtp.php` y `admin-general.php`

### `config.php`

- El `.env` queda **solo para credenciales de MySQL** (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_PORT`); se editan en el hosting, no en el panel.
- `config.php` carga el `.env`, conecta a MySQL y lee la tabla `configuracion`; define las constantes con prioridad **BD → `.env` (respaldo) → valor por defecto**: `HOSTING_URL`, `APP_URL`, `BLOG_URL`, `BLOG_FEED_URL`, `OPENROUTER_API_KEY`, `OPENROUTER_MODEL_TEXT/VISION/BASE_URL`, `SMTP_*`, `BLOGGER_EMAIL_SECRETO`, `WEBHOOK_*`, `META_API_VERSION`, `META_PAGE_ID`, `META_PAGE_ACCESS_TOKEN`, `META_IG_USER_ID`, `META_IG_ACCESS_TOKEN`.
- Helpers nuevos: `config_env_archivo()`, `config_env_ruta()`, `config_env_valor()`, `config_bd_valor()`, `config_cfg()`.
- Las variables heredadas del `.env` siguen funcionando como respaldo hasta importarlas a la base.

### `clases/Ui.php`

- Menú **Administración** ampliado: **A5 SMTP** (`admin-smtp.php`) y **A6 General** (`admin-general.php`).
- El pie del rail muestra el host de `BLOG_URL` (antes fijo a `cta2022.blogspot.com`).
- `assets/app.css`: `.rail` con `overflow-y: auto` para evitar cortes con más enlaces.

### `admin-smtp.php` (nuevo)

- Panel único en 2 columnas: servidor SMTP actual/nuevo (con puerto y seguridad actuales + badge **Correcto / Con error / Sin configurar** y `Conexión: SMTP`), usuario actual/nuevo (contraseña enmascarada), contraseña nueva, puerto nuevo, seguridad nueva (`ssl`, `tls`, `none`) y correo de Blogger actual/nuevo.
- Botones **Guardar SMTP** y **Probar conexión** (`ajustes_smtp_probar()`: conecta, EHLO, STARTTLS si es `tls`, AUTH LOGIN, sin enviar correo).
- Guarda en `configuracion`: `smtp_host`, `smtp_port`, `smtp_user`, `smtp_pass`, `smtp_secure`, `blogger_email_secreto`.
- Al pie: **Almacenamiento actual** por campo.

### `admin-general.php` (nuevo)

- Pestañas **Blog**, **Sistema** y **Migración**.
- **Blog**: `blog_url` y `blog_feed_url` (actual/nueva).
- **Sistema**: `hosting_url`, `openrouter_model_texto`, `openrouter_model_vision`, `openrouter_base_url`, `meta_api_version`; datos de la base en solo lectura (host, base, usuario, contraseña enmascarada) indicando que se edita solo en el `.env`.
- **Migración**: muestra el `.env` detectado y las variables pendientes (solo nombres); botón **Importar del .env** (`ajustes_importar_env()`): copia a `configuracion` las variables mapeadas que falten, sin pisar las guardadas ni copiar `DB_*`.
- La pestaña activa se puede abrir con `?tab=blog|sistema|migracion`.

### Mensajes actualizados

- `clases/Mailer.php`, `clases/MakeClient.php` y `publicar.php` ahora indican **Administración → SMTP / Webhook** en lugar de `.env`.

## Cambios de UI (28/12/2026, commit `f5b7318`)

### Cuenta de usuario en el menú lateral (`clases/Ui.php` + `assets/app.css`)

- El bloque `.rail-user` pasó a **1 columna y 3 filas**: nombre completo (sin cortar con puntos suspensivos), email y botón **Salir** en rojo (`.rail-logout`) que envía POST con CSRF a `logout.php`.
- Páginas de acceso: `login.php` (ingreso y configuración inicial del primer administrador), `crear-cuenta.php` (solo visual, deshabilitada), `recuperar.php` (envío de enlace por SMTP y nueva contraseña) y `logout.php`.

### index.php

- Eliminado el botón **Ver** de la columna Acciones; la fila de la oferta sigue abriendo `editar.php` al hacer clic.

### editar.php

- Todos los botones de cada canal (**Generar otro texto con IA**, **Guardar cambios**, **Publicar**, **Ver ↗**, etc.) están al final del panel.
- La barra `.toolbar` es transparente: sin fondo, borde ni padding.
- **Blog**: metadatos (título SEO, resumen SEO, etiquetas) en una columna y portada en la otra; **Bloque de código HTML** y **Vista previa HTML** tienen la misma altura fija (460 px; 340 px en móvil) y la vista previa hace scroll.
- **Redes e historias**: descripción/copy e imagen en dos columnas (en historias la imagen es más angosta); en móvil pasan a una columna.
- La pestaña activa se conserva al guardar, generar o publicar: campo oculto `tab_activo`, clases `active` calculadas en PHP y sincronización de `?tab=...` en la URL desde JavaScript.
