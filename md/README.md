# Autopub - Publicación automática de ofertas laborales

Sistema web para leer fotografías de ofertas laborales, generar artículos SEO para Blogger y preparar piezas para redes sociales (Facebook, Instagram, LinkedIn), diseñado para ejecutarse en **hosting compartido (Hostinger)** con PHP, MySQL y Cron Jobs.

---

## Características principales

- **Acceso protegido**: login obligatorio en todo el panel y en Administración, cierre de sesión, recuperación de contraseña por email (enlace de un solo uso) y página de registro solo visual (próximamente). Ver [Seguridad](#seguridad).
- **Lectura por IA**: Sube una foto/flyer → OpenRouter (modelo de visión) extrae: puesto, localidad, descripción, tareas, requisitos, info extra y forma de postularse. El intérprete de respuestas tolera JSON con saltos de línea literales, texto alrededor, BOM, backticks o comas finales (ver [Optimización OpenRouter](#optimización-openrouter-la-ia-no-devolvió-json-válido)).
- **Revisión humana**: Edita los datos antes de generar el contenido.
- **Artículo SEO para Blogger**: Título, resumen, etiquetas y contenido HTML listo para publicar.
- **Copias para redes**: Resumen + localidad + enlace al blog, **SIN** datos de postulación ni contacto (para llevar tráfico al blog monetizado).
- **Imágenes generadas con PHP GD**: Portada del blog + piezas para Facebook (1200×630), Instagram (1080×1080) y LinkedIn (1200×628).
- **Publicación en Blogger por correo**: Usa la función nativa "Publicar por correo electrónico" (SMTP, sin OAuth).
- **Publicación directa en Meta (sin Make/n8n)**: Facebook e Instagram, tanto **feed** como **historias (Stories)**, vía Meta Graph API desde `editar.php` o por endpoints JSON (`publicar-feed.php`, `publicar-historia.php`). Ver [`META-GRAPH-API.md`](META-GRAPH-API.md).
- **Entrega a automatizaciones**: Paquete ZIP descargable (imágenes + CSV) + webhook para Make/n8n (LinkedIn sigue usando Make).
- **Cron Jobs**: Limpieza de temporales, reintentos de publicación fallida y mantenimiento de logs.
- **Administración**: subpáginas para editar los **prompts de IA** por canal, las **API Keys** de IA, **SMTP/Blogger**, **Webhook**, **Meta** y **General** (blog, hosting, modelos OpenRouter, versión de Meta y migración del `.env`).
- **Estado por oferta en el listado**: indica si el artículo está publicado en el blog y en qué redes (FB, IG, LI) ya se publicó, con filtro y orden.

---

## Estructura del proyecto

```
/public_html/                # Raíz web (subir al hosting)
├── index.php                # Panel principal: ofertas registradas (filtros, orden, selección múltiple, Ver / Eliminar)
├── subir.php                # Subir captura + fuente → OpenRouter → redirige a editar.php
├── editar.php               # Gestión de la oferta: datos, blog, Facebook, Instagram y LinkedIn
├── generar.php              # (Legacy) generación conjunta; la UI usa editar.php
├── vista-previa.php         # (Legacy) vista previa; la UI usa editar.php
├── publicar.php             # (Legacy) publicar en Blogger; la UI usa editar.php
├── descargar.php            # Descargar paquete ZIP por oferta (imágenes + CSV)
├── publicar-feed.php        # Publicación directa en feed de Facebook/Instagram (Meta Graph API) · requiere sesión (JSON)
├── publicar-historia.php    # Publicación directa de historias de Facebook/Instagram · requiere sesión (JSON)
├── webhook-make.php         # Endpoint opcional para Make / n8n / otros · requiere sesión (JSON)
├── cron.php                 # Tareas programadas (CLI sin login; por web pide sesión)
├── config.php               # Configuración central (viene en el repo): lee .env (MySQL) y la tabla configuracion
├── login.php                # Ingreso con email y contraseña (configuración inicial del 1er administrador)
├── crear-cuenta.php         # Página de registro solo visual (deshabilitada; próximamente)
├── recuperar.php            # Recuperar contraseña: envía enlace por email y permite definir una nueva
├── logout.php               # Cerrar sesión (POST + CSRF)
├── .htaccess                # Protección de carpetas sensibles
├── .gitignore               # Ignora 00 - BACKUPS/ y .env locales
├── clases/
│   ├── Auth.php             # Sesión, login, CSRF, recuperación de contraseña y layout de acceso
│   ├── OpenRouterClient.php # IA: visión (extraer) + texto (artículo blog y copia por red) + parser JSON tolerante
│   ├── ImageComposer.php    # PHP GD: portada y piezas sociales individuales
│   ├── BlogPublisher.php    # Feed de Blogger: obtener URL e inyectarla en copias
│   ├── MetaClient.php       # Meta Graph API: feed e historias de Facebook e Instagram
│   ├── Ajustes.php          # Configuración editable (tabla configuracion), prompts, pruebas de conexión
│   ├── MakeClient.php       # Envío firmado (HMAC) al webhook de Make/n8n
│   ├── Ui.php               # Shell de la interfaz: rail, navegación, usuario conectado y logout
│   └── Mailer.php           # SMTP directo para Blogger por correo y recuperación de contraseña
├── assets/
│   ├── css/, js/, img/
│   └── templates/           # (Opcional) Fondos personalizados para imágenes
├── uploads/
│   └── originals/           # Fotos subidas por el usuario (protegido por .htaccess)
├── generado/
│   ├── covers/              # Portadas del blog (protegido)
│   └── social/
│       ├── facebook/        # Piezas Facebook (protegido)
│       ├── instagram/       # Piezas Instagram (protegido)
│       └── linkedin/        # Piezas LinkedIn (protegido)
├── temp/                    # Archivos temporales ZIP (limpieza por cron)
└── logs/                    # Logs de aplicación y cron (protegido)
```

---

## Flujo de trabajo completo

1. **Subir foto + fuente** (`subir.php`) → formulario único: **Oferta de trabajo** (JPG/PNG/WEBP, obligatoria), **Recurso de imagen para portada** (opcional, misma fila en 2 columnas) y **Fuente** (obligatoria) → OpenRouter Vision extrae los datos → se guarda en MySQL (`ofertas_laborales`, estado `extraido`) → redirige a `editar.php?oferta_id=<id>`.
2. **Gestionar oferta** (`editar.php`) → pestañas sticky **Oferta laboral, Blog, Facebook, Historia de Facebook, Instagram, Historia de Instagram y LinkedIn**; los paneles de canales usan dos columnas y los botones quedan al final, y al guardar se mantiene la pestaña activa (los campos obligatorios se marcan con `(*)` rojo; los opcionales no llevan etiqueta). Todos los campos generados son editables y se guardan al usar **Guardar datos**, **Publicar** o **Reintentar obtener URL** (no se pisan al volver a generar con IA).
3. **Generar por canal** → cada sección tiene su botón **Generar texto con IA** (toma como base los datos de la oferta):
   - Blog: metadatos (título SEO, resumen SEO, etiquetas) en una columna y portada en la otra; debajo, bloque de código HTML y vista previa HTML en dos columnas de igual altura.
   - Redes: descripción/copy (con enlace al blog, sin contacto ni postulación) e imagen de la plataforma.
4. **Publicar en blog** → envía el artículo por SMTP a la dirección secreta de Blogger → busca la URL pública en el feed → la inyecta automáticamente en las copias de redes.
5. **Publicar en redes** → botón **"Publicar"** en cada pestaña: Facebook e Instagram (feed e historias) publican directo por Meta Graph API y marcan la pieza como publicada; **LinkedIn** sigue con Make. Cuando hay URL pública guardada (`url_publicada`), aparece **"Ver ↗"** para abrir la publicación y en la cabecera se muestran los accesos **Blog / FB / IG / LI**. También existe entrega automatizada vía `descargar.php` / `webhook-make.php`.
6. **Listado** (`index.php`) → buscador por columna (Puesto, Empresa, Fecha, Acciones), columna **Estado** con chips Blog / FB / IG / LI (verde = publicado, ámbar = blog listo como borrador, gris = sin publicar) + filtro por estado (todos, blog publicado, alguna red, completo, sin publicar) y orden ascendente/descendente por columna. Selección múltiple con checkboxes para **Eliminar lote**. Clic en la fila abre `editar.php`. Eliminar (individual o en lote) borra la oferta, su publicación, sus piezas y los archivos de imagen asociados.
7. **Administración** → grupo en el menú lateral con seis subpáginas (documentación completa en [`ADMIN-PANEL.md`](ADMIN-PANEL.md)):
   - `admin-prompts.php`: edita el prompt de cada canal (Blog, Facebook, Instagram, LinkedIn, Historia de Facebook e Historia de Instagram) en pestañas, con editor en 2 columnas (instrucciones + **Prompt final** sincronizado en vivo), placeholders en una sola fila con scroll horizontal y botón para restaurar el predeterminado.
   - `admin-api.php`: pestañas **Texto** e **Imágenes**, claves enmascaradas en 2 columnas, estado (**Correcto / Con error / Sin configurar**), modelo actual (`OPENROUTER_MODEL_TEXT` / **PHP GD**) y botón **Probar conexión** en Texto.
   - `admin-meta.php`: pestañas **Facebook**, **Instagram** e **Instructivo**; guarda/actualiza los IDs y tokens de Meta (`META_PAGE_ID`, `META_PAGE_ACCESS_TOKEN`, `META_IG_USER_ID`, `META_IG_ACCESS_TOKEN`) en la tabla `configuracion` con prioridad sobre el `.env`. Muestra estado (**Correcto / Con error / Sin configurar**), **Conexión: Meta Graph API**, botón **Probar conexión** y una pestaña con el instructivo para obtener los tokens con Usuario del sistema.
   - `admin-webhook.php`: configura la URL y el secreto HMAC de Make/n8n en 2 columnas, con placeholders de guía y validación de URL.
   - `admin-smtp.php`: configura servidor SMTP, puerto, seguridad (SSL/TLS/sin cifrado), usuario, contraseña y correo secreto de Blogger, con estado y botón **Probar conexión**.
   - `admin-general.php`: pestañas **Blog** (URL del blog y del feed), **Sistema** (URL del hosting, modelos de texto y visión de OpenRouter, URL base, versión de Meta API y datos de la base en solo lectura) y **Migración** (importa a la tabla los valores que todavía estén en el `.env`).

---

## Instalación en Hostinger (paso a paso)

### 1. Base de datos
- En el panel de Hostinger → **Bases de datos MySQL** → Crear base de datos (ej. `autopub`) y usuario.
- Entrar a **phpMyAdmin** → Importar `gitignore/database.sql` (crea 7 tablas: `ofertas_laborales`, `publicaciones_blog`, `piezas_redes_sociales`, `log_ejecucion`, `configuracion`, `usuarios` y `password_resets`; `configuracion`, `usuarios` y `password_resets` también se crean solas en el primer uso si el usuario de BD tiene permiso `CREATE`).

### 2. Archivos de configuración

`config.php` ya viene en el repositorio (no se copia). Solo hay que crear el **`.env` mínimo** con las credenciales de MySQL, preferentemente **fuera de `public_html`** (Hostinger → Gestor de archivos → `../autopub-config/.env`):

```env
DB_HOST=localhost
DB_NAME=tu_base_de_datos
DB_USER=tu_usuario_db
DB_PASS=tu_password_db
DB_PORT=3306
```

El `.env` es **solo** para esas 5 credenciales (sin ellas no hay conexión a la base). Todo lo demás se configura desde el panel **Administración** y se guarda en la tabla `configuracion` (se crea sola en el primer uso).

**Si venís de una instalación anterior con todo el `.env`:** subí el código nuevo y entrá a **Administración → General → Migración → Importar del .env**. Eso copia a la base las variables que falten (SMTP, OpenRouter, blog, webhook, Meta) sin pisar lo ya guardado ni tocar las `DB_*`. Después dejá en el `.env` solo las 5 líneas de MySQL.

### 3. Configurar Blogger "Publicar por correo"

1. En Blogger: **Configuración → Otro → Publicar por correo electrónico**.
2. Crear/ver la dirección secreta (ej. `cta2022.abc123@blogger.com`).
3. Elegir: **"Publicar como borrador"** (recomendado para revisar antes) o "Publicar directamente".
4. Entrar a **Administración → SMTP**: cargar servidor, puerto, seguridad (SSL/TLS), usuario, contraseña y pegar la dirección secreta de Blogger en **Correo de Blogger** → **Guardar SMTP** → **Probar conexión**.
5. En **Administración → General → Blog** cargar la URL del blog y la URL del feed (`https://tublog.blogspot.com/feeds/posts/default`).

### 4. Subir archivos al hosting
Subir **todo el contenido** a `public_html/` **EXCEPTO**:
- `.env` (nunca se sube al repo, solo en el servidor)
- Carpetas `gitignore/`, `md/` (solo documentación)

Estructura final en el servidor:
```
public_html/
├── index.php, subir.php, editar.php, generar.php, vista-previa.php, publicar.php, descargar.php, webhook-make.php, cron.php
├── login.php, crear-cuenta.php, recuperar.php, logout.php
├── admin-prompts.php, admin-api.php, admin-webhook.php, admin-meta.php, admin-smtp.php, admin-general.php
├── config.php, .htaccess
├── clases/ (incluye Auth.php)
├── assets/
├── uploads/originals/
├── generado/covers/, generado/social/facebook/, instagram/, linkedin/, facebook_historia/, instagram_historia/
├── temp/, logs/
```

**Primer acceso:** al abrir el sitio, `login.php` muestra la **Configuración inicial** porque la tabla `usuarios` está vacía. Creá ahí la cuenta de administrador con un email real (ahí llegarán los enlaces de recuperación) y una contraseña de al menos 8 caracteres. Una vez creada, la configuración inicial desaparece y solo queda el login. `crear-cuenta.php` queda visible pero deshabilitada (el registro público se habilitará más adelante).

### 5. Cron Job en Hostinger
En **Hostinger → Avanzado → Cron Jobs** → Añadir:
```
Comando: php /home/tuusuario/public_html/cron.php
Frecuencia: Cada 15 minutos (o lo que permita tu plan)
```
Esto limpia temporales, reintenta publicaciones fallidas y mantiene logs limpios.

---

## Configuración: `.env` mínimo y tabla `configuracion`

### `.env` (solo credenciales de MySQL)

| Variable | Descripción | Ejemplo |
|----------|-------------|---------|
| `DB_HOST` | Host MySQL | `localhost` |
| `DB_NAME` | Nombre BD | `autopub` |
| `DB_USER` | Usuario BD | `u1234567_autopub` |
| `DB_PASS` | Password BD | `********` |
| `DB_PORT` | Puerto MySQL | `3306` |

Por decisión del proyecto, las credenciales de MySQL se editan solo en el `.env` del hosting (no desde el panel): sin conexión a la base no se puede leer la tabla `configuracion`.

### Resto de la configuración (tabla `configuracion`, desde el panel)

| Concepto | Clave en `configuracion` | Pantalla del panel | Respaldo en `.env` (instalaciones viejas) |
|----------|--------------------------|--------------------|-------------------------------------------|
| API Key texto | `ia_api_key_texto` | APIs de IA → Texto | `OPENROUTER_API_KEY` |
| API Key imágenes | `ia_api_key_imagen` | APIs de IA → Imágenes | — |
| Modelo de texto | `openrouter_model_texto` | General → Sistema | `OPENROUTER_MODEL_TEXT` |
| Modelo de visión | `openrouter_model_vision` | General → Sistema | `OPENROUTER_MODEL_VISION` |
| URL base OpenRouter | `openrouter_base_url` | General → Sistema | `OPENROUTER_BASE_URL` |
| SMTP | `smtp_host`, `smtp_port`, `smtp_user`, `smtp_pass`, `smtp_secure` | SMTP | `SMTP_*` |
| Correo de Blogger | `blogger_email_secreto` | SMTP | `BLOGGER_EMAIL_SECRETO` |
| Blog | `blog_url`, `blog_feed_url` | General → Blog | `BLOG_URL`, `BLOG_FEED_URL` |
| URL del hosting | `hosting_url` | General → Sistema | `HOSTING_URL` (si falta se detecta del request) |
| Webhook | `webhook_url`, `webhook_secret` | Webhook | `WEBHOOK_URL`, `WEBHOOK_SECRET` |
| Meta API | `meta_api_version` | General → Sistema | `META_API_VERSION` |
| Meta Página | `meta_page_id`, `meta_page_access_token` | Meta → Facebook | `META_PAGE_ID`, `META_PAGE_ACCESS_TOKEN` |
| Meta Instagram | `meta_ig_user_id`, `meta_ig_access_token` | Meta → Instagram | `META_IG_USER_ID`, `META_IG_ACCESS_TOKEN` |
| Prompts | `prompt_<canal>` | Prompts de IA | — |

> `config.php` define las constantes con prioridad **tabla `configuracion` → variable del `.env` (respaldo) → valor por defecto**. El panel de cada pantalla muestra en **Almacenamiento actual** si el valor vigente está en `phpMyAdmin · tabla configuracion` o en `archivo .env` (respaldo).

> Los `META_*` también pueden guardarse desde **Administración → Meta** (`admin-meta.php`), con botón **Probar conexión**. Si un token caduca (`Session has expired`), se actualiza ahí sin tocar el `.env`.

> **Token permanente (recomendado):** se genera con un **Usuario del sistema** de Business Manager (Caducidad: Nunca), asignándole la Página, la cuenta de Instagram y la app, y marcando permisos de Página e Instagram. Un mismo token sirve para Facebook e Instagram; Autopub lo canjea por el Page token al publicar. Paso a paso en [`META-GRAPH-API.md`](META-GRAPH-API.md) → sección 2.3.

> Guía completa de Meta Graph API (app, permisos, tokens, flujos y errores): [`META-GRAPH-API.md`](META-GRAPH-API.md).

---

## Modelos de IA recomendados (OpenRouter)

| Uso | Modelo | Costo aprox. | Por qué |
|-----|--------|--------------|---------|
| **Visión (leer foto)** | `google/gemini-1.5-flash` | ~$0.0002/img | Rápido, barato, buen JSON |
| **Texto (redactar SEO)** | `openai/gpt-4o-mini` | ~$0.0001/1k tokens | Económico, buen español, sigue instrucciones |

> **Nota:** Si querés usar generación de imágenes por IA (DALL-E, Stable Diffusion), se puede agregar como opción futura en `ImageComposer.php`. Por ahora se usa PHP GD (gratis, sin créditos, determinístico).

---

## Conexión con Metricool / Make / n8n

### Opción A: Descarga manual (lista para usar)
- En `vista-previa.php` o `publicar.php` → clic en **"Descargar paquete (ZIP + CSV)"**
- El ZIP contiene:
  - `imagenes/portada.jpg`, `facebook.jpg`, `instagram.jpg`, `linkedin.jpg`, `original.jpg`
  - `articulo.html` (contenido completo para Blogger)
  - `copias_redes.csv` (columnas: plataforma, texto_copia, estado)
  - `README.txt` con instrucciones
- Subí las imágenes y copiá los textos a Metricool manualmente.

### Opción B: Automatizado con Make / n8n
1. En Make/n8n: crear un **Webhook** (Custom webhook) y copiar su URL pública.
2. Configurar la URL y el secreto desde el front-end: **Administración → Webhook** (`admin-webhook.php`) → pegar la URL y (opcional) el secreto HMAC → **Guardar webhook**. Se guarda en la tabla `configuracion` y tiene prioridad sobre el `.env`.
   - Alternativa por `.env` del servidor (fuera de `public_html`: `../autopub-config/.env`, o `../.env`, o `.env` en la raíz):
     ```env
     WEBHOOK_URL=https://hook...make.com/...
     WEBHOOK_SECRET=un_texto_largo_y_aleatorio
     ```
   - Si no hay valor guardado en la base de datos, el sistema usa el del `.env`; desde la página Webhook también se puede borrar lo guardado para volver al `.env`.
3. Desde `editar.php` → pestaña de la red → botón **"Publicar"** (envía a Make) se envía **solo esa pieza** (texto + URL pública de la imagen + URL del blog) con firma HMAC en el header `X-Autopub-Signature`.
   - También se puede disparar por URL:
     ```
     https://tudominio.com/webhook-make.php?oferta_id=123&plataforma=facebook
     ```
   - Sin `plataforma` mantiene el modo anterior (envía la oferta completa).
4. Payload por pieza:
   ```json
   {
     "autopub": true,
     "modo": "pieza",
     "oferta_id": 123,
     "plataforma": "facebook",
     "pieza_id": 45,
     "texto_copia": "...",
     "url_imagen": "https://tudominio.com/generado/social/facebook/123_facebook.jpg",
     "url_blog": "https://cta2022.blogspot.com/....html",
     "titulo_puesto": "...",
     "localidad": "...",
     "montado_en": "2026-..."
   }
   ```
5. En Make: usar los datos para publicar en Facebook/Instagram/LinkedIn (Meta requiere que `url_imagen` sea pública y accesible). Terminar el escenario con un módulo **Webhook Response** (HTTP 200 + JSON); la respuesta se muestra en el popup de `editar.php`.
   - Para **historias** (`plataforma: facebook_historia` o `instagram_historia`), el escenario necesita rutas propias con módulos HTTP contra Meta Graph API (Make no tiene módulo nativo de historias). Autopub ya envía el texto, la URL pública de la imagen vertical 1080×1920 y la plataforma; ver `make/README.md` → **Historias**.
6. Si Make responde 2xx con un JSON que confirma la publicación (`success: true` + `id`, `post_id` o `urn`), la pieza pasa automáticamente a `publicado`, el ID queda en `log_ejecucion` y, si la respuesta trae `url` / `url_publicada` / `permalink` / `post_url`, se guarda en `url_publicada` para el botón **"Ver ↗"**. Si Make responde 2xx pero sin ID (por ejemplo `Accepted`), la pieza queda en `enviado_make`.
7. Para verificar la firma HMAC en n8n: nodo Crypto → HMAC SHA256 del body raw con `WEBHOOK_SECRET` y comparar con `X-Autopub-Signature`. En Make, el Webhook puede validarse con una URL larga y secreta; si se requiere HMAC estricto, usar un módulo HTTP intermedio o n8n.

---

## Seguridad

- **Login obligatorio**: `index.php`, `subir.php`, `editar.php`, `generar.php`, `vista-previa.php`, `publicar.php`, `descargar.php` y todas las `admin-*.php` exigen sesión (`auth_requerir_login()`); sin sesión redirigen a `login.php?redirect=…`. Ver detalle en [`ADMIN-PANEL.md` → Acceso y seguridad](ADMIN-PANEL.md#acceso-y-seguridad-login).
- **Endpoints JSON** (`publicar-feed.php`, `publicar-historia.php`, `webhook-make.php`): sin sesión responden `401` JSON. **`cron.php`** se ejecuta sin login por CLI (Hostinger Cron Jobs) y por web exige sesión.
- **Contraseñas**: `password_hash(PASSWORD_DEFAULT)` / `password_verify()`; sesión `autopub_sesion` con cookie HttpOnly, SameSite=Lax y Secure en HTTPS; expiración por inactividad a las 12 h; `session_regenerate_id(true)` al ingresar.
- **CSRF**: token de sesión en login, creación inicial, recuperación, restablecimiento y logout.
- **Recuperación de contraseña**: enlace enviado por SMTP al email de registro; token aleatorio guardado solo como hash SHA-256, vence en 60 minutos y es de un solo uso. La respuesta de la página no revela si el email existe.
- **Registro público cerrado**: `crear-cuenta.php` es solo visual (no crea usuarios). El primer administrador se crea una única vez desde `login.php` si no existe ningún usuario.
- **Tablas**: `usuarios` y `password_resets` (ver `gitignore/database.sql`). Para desactivar un acceso: `activo = 0`; para cerrar sesiones abiertas: incrementar `session_version`.
- **`.htaccess`** bloquea acceso directo a `clases/`, `gitignore/`, `logs/`, `temp/`, `00 - BACKUPS/`, `config.php`, `.env`, `database.sql`, backups `.bak/.orig/.log/.sql` y scripts dentro de `uploads/` y `generado/`. Las imágenes estáticas de `generado/` son públicas a propósito para que Meta Graph API pueda descargarlas al publicar en Instagram.
- **Guard en `clases/*.php`**: cada archivo de `clases/` responde `403` si se ejecuta directo por web (comprueba que `APP_ROOT` esté definido por `config.php`); solo funcionan incluidos desde las páginas del sistema.
- **`.gitignore`** raíz ignora `00 - BACKUPS/` y `.env` (los backups locales y credenciales no se suben a GitHub). El `.env` del servidor solo contiene las credenciales de MySQL.
- Las imágenes subidas se guardan con nombres únicos (`oferta_<hash>.jpg`).
- SMTP usa autenticación LOGIN sobre SSL/TLS.
- **Registro de eventos**: `logs/app.log` guarda `auth_login`, `auth_login_fallido`, `auth_reset`, `auth_reset_error`, `auth_setup`, etc.

---

## Solución de problemas comunes

> Protocolo de actuación ante errores de producción: ver [`PROTOCOLO-BUGS.md`](PROTOCOLO-BUGS.md).

| Problema | Causa probable | Solución |
|----------|----------------|----------|
| "Error de cURL: 60" | SSL certificado | Verificar `OPENROUTER_BASE_URL` y que el hosting tenga CA certs actualizados |
| "SMTP connect failed" | Credenciales SMTP | Revisar en **Administración → SMTP** servidor, puerto (465 SSL / 587 TLS), seguridad, usuario y contraseña; usar **Probar conexión**. |
| "Blogger no publica" | Email secreto incorrecto | Regenerar en Blogger → Configuración > Publicar por correo |
| "Feed no devuelve URL" | Feed bloqueado o title distinto | Verificar `BLOG_FEED_URL`; el match es por título |
| "Imágenes no se generan" | PHP GD no instalado | En Hostinger: PHP Selector → extensiones → activar `gd` |
| "Timeout en OpenRouter" | Modelo lento / imagen grande | Reducir tamaño de imagen antes de subir; usar `gemini-1.5-flash` |
| "La IA no devolvió JSON válido" | El modelo devolvió JSON con saltos de línea literales, texto alrededor, BOM, backticks o comas finales | Ya se tolera en `clases/OpenRouterClient.php` (`decodificarJsonIa()`): limpia, recorta, escapa controles y quita comas finales antes de `json_decode()`. Si persiste, el error muestra el contenido recibido para diagnosticar. |
| "No puedo ingresar / olvidé mi contraseña" | Sesión vencida, contraseña incorrecta o primer uso | Usar **¿Olvidaste tu contraseña?** en `login.php` (`recuperar.php`): envía un enlace por email (vence en 60 min, un solo uso). Si todavía no hay usuarios, `login.php` muestra la Configuración inicial. |
| "No llega el correo de recuperación" | SMTP sin configurar, credenciales incorrectas o spam | Probar **Administración → SMTP → Probar conexión**, revisar spam y `logs/app.log` (`auth_reset_error`). |
| "401 Sesión no iniciada" en endpoints JSON | Llamada a `publicar-feed.php`, `publicar-historia.php` o `webhook-make.php` sin sesión | Iniciar sesión en `login.php` en el mismo navegador (cookie de sesión) antes de llamar al endpoint. |

---

## Próximos pasos / Mejoras futuras

- [ ] Migración a **Blogger API v3** (OAuth) para control total (categorías, labels, programación).
- [ ] Integración opcional de **generación de imágenes por IA** (DALL-E 3, Stable Diffusion) en `ImageComposer.php`.
- [ ] Panel de **estadísticas de tráfico** (clics desde redes → blog) vía Google Analytics / Search Console API.
- [ ] **Multi-idioma** (español/portugués/inglés) para ofertas internacionales.
- [ ] **Cola de trabajo** persistente en BD para procesamiento asíncrono (si el volumen crece).

---

## Licencia y uso

Proyecto personal para automatización propia. Código abierto para adaptar a tus necesidades. Sin garantías.

---

## Cambios UI recientes (commit 24517e9 / origin/main)

### `editar.php`
- ✅ Eliminado: "Autopub // Gestión de oferta" (eyebrow vacío)
- ✅ Eliminado: botón "← Volver al listado" del header
- ✅ Título "Oferta #15" reducido visualmente con clase `.title-sm`
- ✅ Tabs horizontales reemplazando acordeones verticales (6 tabs: Imagen original, Datos de la oferta, Artículo para el blog, Facebook, Instagram, LinkedIn); contenedor con `overflow-x: auto` para scroll si excede el ancho
- ✅ En tabs de contenido (blog y redes): botón "Generar texto con IA" → **"Generar otro texto con IA"**
- ✅ En todos los tabs excepto "Imagen original" y "Datos de la oferta": botón **"Guardar cambios"** (`guardar_datos`)
- ✅ Mensajes de éxito/error ahora como **modal/popup emergente** con ícono y botón "Aceptar" (elemento `#msg-modal` en el HTML)

### `subir.php`
- ✅ Nuevo checkbox: **"¿Se trata de una empresa conocida en el medio?"** (campo `empresa_conocida`)
- ✅ Botón renombrado: **"Procesar con IA"** (era "Extraer datos con IA →")
- ✅ Lógica: tras extraer exitosamente, el sistema **genera automáticamente** todos los textos (artículo blog + 3 copias de redes) con una sola llamada IA (`redactarContenido`), guarda la publicación y genera las 4 imágenes (portada + sociales)

### `clases/Ui.php`
- ✅ `ui_start()` acepta 7º parámetro `$titleClass` para reducir tamaño del `<h1>`

### `assets/app.css`
- ✅ Estilos de tabs horizontales, `.title-sm`, modal/popup y scrollbar personalizado

---

## Cambios UI recientes (commit 1a38736 / origin/main)

### `editar.php` — `Datos de la oferta` (pestaña única, diseño en 2 columnas)
- ✅ Fusionadas las pestañas "Imagen original" y "Datos de la oferta" en una sola: **"Datos de la oferta"** (activa por defecto).
- ✅ Nuevo diseño `.datos-layout` en 2 columnas: columna izquierda `.datos-media` (imagen original fija con `position: sticky`, título con badge y caption) y columna derecha `.datos-form` (todos los campos del formulario).
- ✅ En escritorio la columna de imagen se queda visible mientras se scrollea el formulario.
- ✅ En pantallas ≤900px colapsa a 1 columna (`.datos-media` pasa a `position: static`).
- ✅ Eliminado el panel `panel-imagen` separado y su botón de pestaña; `showTab()` sigue funcionando con blog, Facebook, Instagram y LinkedIn.

### `subir.php` y `editar.php` — labels de checkboxes
- ✅ "¿Se trata de una empresa conocida en el medio?" → **"Empresa conocida en el medio"** (campo `empresa_conocida`).
- ✅ "¿Se trata de un aviso pago?" → **"Aviso pago"** (campo `aviso_pago`).
- ✅ Actualizado en ambos archivos para mantener consistencia.

### `assets/app.css`
- ✅ `.tab-panels .tab-panel { margin: 22px 0 0; }` → gap de exactamente 22px entre la barra de pestañas y la tarjeta (colapsa con el `margin-bottom` del wrap, no se suma).
- ✅ Nueva cuadrícula `.datos-layout`: `grid-template-columns: minmax(260px,340px) minmax(0,1fr)`, `gap: 26px 30px`, `align-items: start`.
- ✅ `.datos-media` con `position: sticky; top: 20px` (estático en ≤900px).
- ✅ `.datos-media-head`, `.datos-media-title`, `.datos-form { min-width: 0 }`.
- ✅ Media query `@media (max-width: 900px)` que apila las columnas.

Verificación: `FINAL DEPTH: 0`, `php -l` OK en `editar.php` y `subir.php`; probado en `editar.php?oferta_id=20` y `subir.php` de producción (`autopub.empleosalta12.ar`) y en mock local.

---

## Cambios UI — barra de pestañas sticky, full-width (editar.php)

- ✅ El navbar de pestañas (Oferta laboral, Blog, Facebook, Historia de Facebook, Instagram, Historia de Instagram, LinkedIn) es una **barra de navegación horizontal plana de ancho completo** (full-width).
- ✅ **Sticky al scrollear**: `position: sticky; top: 0; z-index: 20` en escritorio, y `top: 59px` en ≤900px para quedar justo debajo del rail móvil sticky. Fondo oscuro translúcido (`rgba(5, 11, 18, .92)`) con `backdrop-filter: blur(14px)` (y `-webkit-backdrop-filter`) para que no se transparente el contenido de abajo.
- ✅ **Full-width real**: `width: calc(100vw - 250px)` en escritorio (descuenta el rail lateral) y `width: 100vw` en ≤900px; `margin-left` negativo y `padding` horizontal iguales al padding de `.main` (`clamp(18px, 4vw, 54px)`, `18px` en móvil) para que las pestañas sigan alineadas con el título "Oferta #N" y la tarjeta "Datos de la oferta" sin cortarse a los costados.
- ✅ `body { overflow-x: clip; }` evita scroll horizontal por el breakout de `100vw` sin crear un contenedor de scroll que rompa el `sticky` (los ancestros `.shell`, `.main` y `form` no tienen `overflow`).
- ✅ La barra tiene `padding: 13px clamp(18px, 4vw, 54px)` (13px vertical en móvil: `13px 18px`) para dar más aire a las pestañas.
- ✅ Se mantienen `border-top`/`border-bottom` de 1px (`var(--line)`), sin border-left/right, sin border-radius ni sombras.
- ✅ Pestaña activa conserva texto en color acento (`var(--accent)`, cian/turquesa) con `border-bottom` de 2px en el mismo color.
- ✅ `.tabs` sin scroll horizontal (`overflow: visible`, `flex-wrap: nowrap`, scrollbar oculto); en ≤1150px las pestañas pasan a `flex-wrap: wrap` con botones más compactos.
- ✅ `.tab-panels .tab-panel` se mantiene como tarjeta con borde, radius y sombra.

## Cambios UI — `subir.php`, `editar.php`, historias y tabs sticky

### `subir.php` — carga de oferta
- ✅ Label **"Captura de imagen"** → **"Oferta de trabajo"**, marcado solo con `(*)` rojo (`.req`, `aria-hidden="true"`); se quitó la etiqueta "Obligatorio".
- ✅ Nuevo campo opcional **"Recurso de imagen para portada"** (`recurso_portada`): acepta JPG, PNG o WEBP, se guarda en `uploads/originals/portada_*.ext` y su nombre en la columna `ofertas_laborales.recurso_portada`. No muestra ninguna etiqueta de obligatoriedad (se quitó "Opcional").
- ✅ **"Oferta de trabajo"** y **"Recurso de imagen para portada"** se muestran en una misma fila de 2 columnas (`.grid-2`, `align-items: stretch`, ambos `file-drop` con `flex: 1` para igualar altura); en pantallas ≤720px colapsan a 1 columna.
- ✅ Campos obligatorios (Oferta de trabajo, Fuente) usan solo `(*)` rojo; campos opcionales (fecha, horario, recurso de portada) sin etiquetas de obligatoriedad.
- ✅ `subir.php` verifica `information_schema.COLUMNS` y crea la columna `recurso_portada` con `ALTER TABLE` solo si falta (si el usuario de BD no tiene permiso, la oferta se guarda igual sin el recurso y queda logueado). Al eliminar la oferta también se borra el archivo del recurso.
- ✅ `gitignore/database.sql` incluye la columna `recurso_portada VARCHAR(500) DEFAULT NULL`.
- ✅ JS `bindFileTitle` mantiene `id="imagen"` / `fd-title` y `id="recurso_portada"` / `fd-title-portada` para mostrar el nombre del archivo elegido.

### `editar.php` y general — labels obligatorios/opcionales
- ✅ En **Oferta laboral** (antes "Datos de la oferta"), Puesto y Localidad usan `(*)` rojo en lugar de "Obligatorio".
- ✅ Los campos opcionales no muestran etiqueta "Opcional" de ningún tipo (solo su label normal).
- ✅ `.req` en `assets/app.css` pasa de píldora con borde a texto `(*)` en color rojo (`var(--red)`), sin fondo ni caja.

### `editar.php` — pestañas, Historias y barra sticky
- ✅ Pestañas renombradas para que entren en una sola fila sin scroll: **"Oferta laboral"** (`datos`), **"Blog"** (`blog`), **"Facebook"** (`facebook`), **"Historia de Facebook"** (`facebook_historia`), **"Instagram"** (`instagram`), **"Historia de Instagram"** (`instagram_historia`) y **"LinkedIn"** (`linkedin`).
- ✅ Nuevas pestañas **"Historia de Facebook"** e **"Historia de Instagram"**, con el mismo flujo que las redes de feed: Generar texto con IA, Guardar cambios, Publicar y Ver ↗.
- ✅ Cada historia es una pieza independiente en `piezas_redes_sociales` con `plataforma` = `facebook_historia` / `instagram_historia` y texto propio. Se generan con los prompts editables `prompt_facebook_historia` y `prompt_instagram_historia` (Administración → Prompts de IA).
- ✅ Imagen vertical **1080×1920** generada con PHP GD en `generado/social/facebook_historia/<id>_facebook_historia.jpg` e `generado/social/instagram_historia/<id>_instagram_historia.jpg`; en su pestaña se muestra más angosta (`.tab-panel--historia`). La composición vertical deja libres las zonas de UI de Meta arriba y abajo.
- ✅ `editar_asegurar_plataformas_historia()` consulta `information_schema.COLUMNS` y amplía el `ENUM` de `piezas_redes_sociales.plataforma` solo si faltan los valores nuevos (`facebook_historia`, `instagram_historia`); si no hay permisos, registra `migracion_error` sin romper la carga.
- ✅ **"Generar blog + 3 redes (1 IA)"** no toca las historias: cada historia se genera desde su propia pestaña.
- ✅ Al enviar una historia a Make, el payload usa `plataforma: facebook_historia|instagram_historia` y `url_imagen` pública bajo `/generado/social/<plataforma>/...`; el auto-marcado a `publicado` funciona igual si Make devuelve `success: true` + plataforma coincidente + ID (`post_id`, `id`, `urn`, `publicacion_id`).
- ✅ `webhook-make.php` y `MakeClient` aceptan las dos plataformas nuevas; `index.php` limpia también los archivos de historias al eliminar una oferta.
- ✅ `gitignore/database.sql` actualiza el `ENUM` de `plataforma`; `config.php` y `gitignore/config.example.php` crean los directorios `facebook_historia` e `instagram_historia`.

### `assets/app.css` — barra de tabs sticky sin scroll
- ✅ `.tabs-wrap--sticky`: `position: sticky; top: 10px` en escritorio y `top: 66px` en ≤900px (debajo del rail móvil sticky de ~59px), `z-index: 40`, fondo casi opaco (`.985/.99`) con `backdrop-filter: blur(14px)`, borde, sombra y padding interior para que nada quede superpuesto.
- ✅ `.tabs-wrap--sticky .tabs`: `overflow: visible; flex-wrap: nowrap; gap: 2px` → las 7 pestañas quedan en una única fila sin scroll horizontal en escritorio; botones con `padding: 0 11px` y `font-size: .84rem` para que entren cómodas.
- ✅ En pantallas ≤1150px (donde el rail lateral deja menos ancho útil) las pestañas pasan a `flex-wrap: wrap` y botones de 38px, manteniendo la barra sticky sin scroll horizontal.
- ✅ `.datos-media` en `top: 86px` (y `top: 112px` entre 901–1150px, cuando la barra sticky ocupa 2 filas) para quedar debajo de la barra sticky sin superponerse.
- ✅ Ajuste responsive de `.tab-panel--historia .media-grid--single` (300px en escritorio, 260px en ≤720px).

### Make — historias
- Make no tiene módulo nativo de historias: agregar en el escenario las rutas `facebook_historia` e `instagram_historia` con módulos HTTP contra Meta Graph API en 2 pasos (crear contenedor + publicar). Ver detalle y requisitos en `make/README.md`.

---

## Cambios recientes (28/12/2026)

> Los cambios de interfaz de cuenta de usuario, listado y editor de ofertas quedaron implementados, desplegados y verificados en el commit **`f5b7318`**.

### Seguridad: login obligatorio
- ✅ Nuevas páginas: `login.php` (ingreso + configuración inicial del primer administrador), `crear-cuenta.php` (solo visual, formulario deshabilitado, no crea usuarios), `recuperar.php` (envío de enlace por email y definición de nueva contraseña) y `logout.php` (POST + CSRF).
- ✅ Nuevo `clases/Auth.php`: sesión `autopub_sesion` (HttpOnly, SameSite=Lax, Secure en HTTPS), expiración por inactividad de 12 h, `session_version` para invalidar sesiones al cambiar contraseña, CSRF, redirecciones internas seguras, validación de token de recuperación y layout de las páginas de acceso.
- ✅ Recuperación de contraseña: token aleatorio de 64 hex guardado como hash SHA-256 en `password_resets`, vence a los 60 minutos, un solo uso, reenvío limitado a 45 s, email HTML enviado por `Mailer` con el SMTP de **Administración → SMTP**. La respuesta no revela si el email existe.
- ✅ Tablas nuevas `usuarios` y `password_resets` en `gitignore/database.sql` (también se crean solas con `auth_tabla_asegurar()`).
- ✅ Protección aplicada a `index.php`, `subir.php`, `editar.php`, `generar.php`, `vista-previa.php`, `publicar.php`, `descargar.php` y `admin-*.php`; endpoints JSON (`publicar-feed.php`, `publicar-historia.php`, `webhook-make.php`) responden `401` sin sesión; `cron.php` funciona por CLI y por web pide sesión.
- ✅ Rail lateral: bloque de cuenta en **1 columna y 3 filas** (nombre completo, email y **Salir** en rojo; POST con CSRF a `logout.php`). Ya no se corta el nombre con puntos suspensivos.
- ✅ CSS de acceso en `assets/app.css` (`.auth-*`, `.rail-user`, `.rail-logout`).
- ✅ `.gitignore` raíz ignora `00 - BACKUPS/` y `.env`; `.htaccess` bloquea también `00 - BACKUPS/`.

### OpenRouter: «La IA no devolvió JSON válido»
- ✅ `clases/OpenRouterClient.php` (commit `2e2764c`): nuevo `decodificarJsonIa()` + `escaparControlesEnStringsJson()` + `quitarComasFinalesJson()`.
- ✅ Limpia BOM y cercas markdown ```json, recorta texto antes/después del objeto o array, escapa saltos de línea/tabulaciones/controles literales dentro de strings, elimina comas finales y reintenta con `JSON_INVALID_UTF8_SUBSTITUTE`. Solo si todo falla devuelve el error con el contenido original.

### Administración y editor
- ✅ `md/ADMIN-PANEL.md`: nuevas secciones **Acceso y seguridad (login)**, **Optimización OpenRouter** y **Nota de seguridad** actualizada.
- ✅ **Administración → General → Novedades** (`admin-general.php?tab=novedades`): registro visible de estos cambios dentro del panel.
- ✅ `editar.php` (commit `9dd55a3`): botón **Marcar como publicada** restaurado en la pestaña LinkedIn para piezas `enviado_make`; muestra **Publicada ✓** si ya está publicada.
- ✅ `index.php`: se eliminó el botón **Ver** de la columna Acciones; la fila completa sigue abriendo `editar.php`.
- ✅ `editar.php`: en todos los canales los botones (**Generar otro texto con IA**, **Guardar cambios**, **Publicar**, **Ver ↗**) quedaron al final del panel; `.toolbar` ahora es transparente (sin fondo ni borde).
- ✅ `editar.php` (Blog): **Bloque de código HTML** y **Vista previa HTML** tienen la misma altura fija (`460px`; `340px` en móvil) y la vista previa hace scroll.
- ✅ `editar.php`: Blog, Facebook, Instagram, LinkedIn e Historias se muestran en dos columnas (texto/metadatos + imagen) y la pestaña activa se conserva al guardar, generar o publicar (`tab_activo` + `?tab=…`).
- ✅ `md/README.md`: estructura, instalación (primer acceso), seguridad, solución de problemas y este registro actualizados.

---

## Cambios realizados (documentación de cambios en producción)

### `index.php` (https://autopub.empleosalta12.ar/index.php)
- ✅ Eliminado: eyebrow "Autopub // Panel"
- ✅ Eliminado: subtítulo "Ofertas laborales del Blog CTA 2022. Extraé, revisá, generá y publicá desde un solo lugar."
- ✅ Eliminadas: las 4 tarjetas KPI

### `subir.php` (https://autopub.empleosalta12.ar/subir.php)
- ✅ Eliminado: eyebrow "Autopub // Ingesta"
- ✅ Eliminado: texto "Subí la captura del aviso y cargá la fuente. La IA extrae los datos y te lleva a la gestión de la oferta."
- ✅ Eliminado: texto "Podés pegar un enlace, un correo o cualquier texto de referencia."
- ✅ Eliminado: texto "Si se marca, se prioriza el reconocimiento de marca en la extracción."
- ✅ Agregado: campo "¿Se trata de un aviso pago?"
- ✅ Fix: al hacer clic en "Procesar con IA" no se generaban las imágenes en los tabs
- ✅ Agregados: campos **Fecha de publicación** (date) y **Horario de publicación** (time) al formulario e INSERT en BD
- ✅ Agregados campos BD: `empresa_conocida`, `aviso_pago`, `fecha_publicacion`, `horario_publicacion`

### `editar.php` (https://autopub.empleosalta12.ar/editar.php)
- ✅ En "Datos de la oferta": incorporados campos **¿Empresa conocida en el medio?**, **¿Aviso pago?**, **Fecha de publicación**, **Horario de publicación**
- ✅ Eliminados acordeones: todos los tabs (Imagen original, Datos de la oferta, Artículo para el blog, Facebook, Instagram, LinkedIn) ahora están sueltos sobre el lienzo de la web, sin `<details>`/`<summary>`
- ✅ `UPDATE ofertas_laborales` persiste `empresa_conocida`, `aviso_pago`, `fecha_publicacion`, `horario_publicacion`

### `gitignore/database.sql`
- ✅ Agregadas columnas: `empresa_conocida TINYINT(1) DEFAULT 0`, `aviso_pago TINYINT(1) DEFAULT 0`, `horario_publicacion TIME NULL DEFAULT NULL`

## Cambios pendientes / A realizar

- [x] **Verificado en producción:** las columnas `empresa_conocida`, `aviso_pago` y `horario_publicacion` ya existen en `ofertas_laborales` (consulta a `information_schema.COLUMNS` devolvió las 3) → **no ejecutar `ALTER TABLE`**
- [x] Cambio de BD completado sin necesidad de nuevos `ALTER`

---

## Administración de IA y credenciales

> Documentación completa de las 6 pantallas (pestañas, campos, estados y comportamiento): [`ADMIN-PANEL.md`](ADMIN-PANEL.md).

### Menú lateral
Grupo **Administración** con seis subpáginas:
- **Prompts de IA** (`admin-prompts.php`)
- **APIs de IA** (`admin-api.php`)
- **Webhook** (`admin-webhook.php`)
- **Meta** (`admin-meta.php`)
- **SMTP** (`admin-smtp.php`)
- **General** (`admin-general.php`)

Todas usan el sistema visual Autopub (pestañas y paneles `.tabs-wrap` / `.tab-panels`), encabezado limpio sin subtítulo ni botones de acceso rápido, y campos en 2 columnas.

### Meta Graph API (`admin-meta.php`)
- Pestañas **Facebook**, **Instagram** e **Instructivo**.
- Facebook: **ID Fanpage actual/nuevo** y **Token Fanpage actual/nuevo**.
- Instagram: **ID Instagram actual/nuevo** y **Token Instagram actual/nuevo (Content Publishing)**.
- Debajo del token actual: etiqueta **Correcto** (verde) / **Con error** (rojo) / **Sin configurar** (amarillo) y **Conexión: Meta Graph API**.
- Botones **Guardar credenciales** y **Probar conexión**; en la pestaña Instructivo se ocultan.
- La pestaña **Instructivo** resume cómo crear la app, configurar permisos, asignar activos al Usuario del sistema, generar el token permanente, obtener los IDs y cargar todo en Autopub.

### Webhook (Make / n8n)
- Página `admin-webhook.php` para configurar desde el front-end la **URL del webhook** y el **secreto HMAC** sin editar el `.env` en Hostinger.
- Campos en 2 columnas: **URL actual/nueva** y **Secreto HMAC actual/nuevo**.
- Placeholders de guía para la URL de Make/n8n y para el secreto HMAC.
- Se guardan en la tabla `configuracion` con claves `webhook_url` y `webhook_secret`.
- `ajustes_webhook_url()` / `ajustes_webhook_secret()` usan primero el valor de la BD y, si no existe, caen a `WEBHOOK_URL` / `WEBHOOK_SECRET` del `.env`.
- La URL se valida (`http://` o `https://` con dominio) y tanto la URL como el secreto se muestran enmascarados. Los campos vacíos conservan el valor actual.
- `MakeClient` y `webhook-make.php` usan estos valores efectivos y firman con el secreto vigente en el header `X-Autopub-Signature`.

### Prompts por canal
- Pestañas para **6 canales independientes**: Blog, Facebook, Instagram, LinkedIn, Historia de Facebook e Historia de Instagram.
- Editor en **2 columnas**: izquierda **Instrucciones para la IA** (chips de placeholders en una sola fila con scroll horizontal + textarea), derecha **Prompt final** con datos de ejemplo.
- Ambas cajas tienen altura fija de **420 px** con scroll vertical y se **sincronizan en vivo** al escribir o insertar un placeholder.
- Cada canal se guarda en la tabla `configuracion` con clave `prompt_blog`, `prompt_facebook`, `prompt_instagram`, `prompt_linkedin`, `prompt_facebook_historia` e `prompt_instagram_historia`. Si no hay nada guardado, se usa el prompt predeterminado del código (`clases/Ajustes.php`).
- Placeholders disponibles: `{{empresa}}`, `{{puesto}}`, `{{localidad}}`, `{{localidad_mayusculas}}`, `{{descripcion}}`, `{{tareas}}`, `{{requisitos}}`, `{{info_extra}}`, `{{como_postularse}}`, `{{fuente}}`, `{{url_blog}}`, `{{plataforma}}`, `{{empresa_conocida}}`, `{{aviso_pago}}`, `{{fecha_publicacion}}`, `{{horario_publicacion}}`.
- Al generar, el sistema arma: **instrucciones editables + bloque de datos de la oferta + esquema JSON de respuesta**. El bloque de datos y el JSON no se editan desde la UI y garantizan que la respuesta se pueda interpretar.
- La generación "todo" (`subir.php` y `editar.php`) hace **una llamada por canal** para respetar cada prompt.
- Botón **Restaurar predeterminado** por canal (borra la personalización guardada).

### API Keys
- Pestañas **Texto** e **Imágenes**, cada una con **Clave actual/nueva** en 2 columnas.
- **Texto** (`ia_api_key_texto`): se usa en todas las llamadas de redacción. Si está vacía, cae al valor de `OPENROUTER_API_KEY` del `.env`.
- **Imágenes** (`ia_api_key_imagen`): se guarda para una futura generación de imágenes por IA; hoy `ImageComposer` usa PHP GD.
- Debajo de **Clave actual** se muestra el estado **Correcto / Con error / Sin configurar** y el **Modelo actual** (`OPENROUTER_MODEL_TEXT` en Texto; **PHP GD** en Imágenes).
- Las claves se muestran siempre enmascaradas; los campos vacíos conservan la clave actual.
- **Probar conexión** (Texto) consulta `GET /key` de OpenRouter (sin costo).
- La tabla `configuracion` se crea automáticamente (`CREATE TABLE IF NOT EXISTS`). Si el usuario de BD no tuviera permisos de creación, la página muestra el SQL para ejecutar en phpMyAdmin.
- **Nota de seguridad:** desde el 28/12/2026 todas las páginas del panel y de Administración requieren login (ver [Seguridad](#seguridad)); las claves nunca se muestran completas.

### Columnas nuevas en el listado (`index.php`)
- Columna **Estado** con chips: `Blog`, `FB`, `IG`, `LI`.
  - Verde (`on`): publicado.
  - Ámbar (`warn`): el blog tiene artículo en borrador/enviado, aún sin publicar.
  - Gris: sin publicar.
- Filtro por estado y orden por cantidad de canales publicados.

## Soporte

Si tenés problemas en la instalación:
1. Revisá `logs/app.log` y `logs/cron.log` en el servidor.
2. Verificá que el `.env` tenga las 5 credenciales de MySQL (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_PORT`) y que el resto esté configurado en el panel (SMTP, APIs de IA, Webhook, Meta, General).
3. Probá el SMTP con un script simple de prueba.
4. Comprobá que la API Key de OpenRouter tenga créditos y acceso a los modelos indicados.
