# Autopub - Publicación automática de ofertas laborales

Sistema web para leer fotografías de ofertas laborales, generar artículos SEO para Blogger y preparar piezas para redes sociales (Facebook, Instagram, LinkedIn), diseñado para ejecutarse en **hosting compartido (Hostinger)** con PHP, MySQL y Cron Jobs.

---

## Características principales

- **Lectura por IA**: Sube una foto/flyer → OpenRouter (modelo de visión) extrae: puesto, localidad, descripción, tareas, requisitos, info extra y forma de postularse.
- **Revisión humana**: Edita los datos antes de generar el contenido.
- **Artículo SEO para Blogger**: Título, resumen, etiquetas y contenido HTML listo para publicar.
- **Copias para redes**: Resumen + localidad + enlace al blog, **SIN** datos de postulación ni contacto (para llevar tráfico al blog monetizado).
- **Imágenes generadas con PHP GD**: Portada del blog + piezas para Facebook (1200×630), Instagram (1080×1080) y LinkedIn (1200×628).
- **Publicación en Blogger por correo**: Usa la función nativa "Publicar por correo electrónico" (SMTP, sin OAuth).
- **Publicación directa en Meta (sin Make/n8n)**: Facebook e Instagram, tanto **feed** como **historias (Stories)**, vía Meta Graph API desde `editar.php` o por endpoints JSON (`publicar-feed.php`, `publicar-historia.php`). Ver [`META-GRAPH-API.md`](META-GRAPH-API.md).
- **Entrega a automatizaciones**: Paquete ZIP descargable (imágenes + CSV) + webhook para Make/n8n (LinkedIn sigue usando Make).
- **Cron Jobs**: Limpieza de temporales, reintentos de publicación fallida y mantenimiento de logs.
- **Administración**: subpáginas para editar los **prompts de IA** por canal (Blog, Facebook, Instagram, LinkedIn) con placeholders y para administrar las **API Keys** de IA (texto e imágenes).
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
├── publicar-feed.php        # Publicación directa en feed de Facebook/Instagram (Meta Graph API)
├── publicar-historia.php    # Publicación directa de historias de Facebook/Instagram
├── webhook-make.php         # Endpoint opcional para Make / n8n / otros
├── cron.php                 # Tareas programadas (llamar desde Hostinger Cron Jobs)
├── config.php               # Carga de .env, constantes, conexión PDO (crear desde config.example.php)
├── .htaccess                # Protección de carpetas sensibles
├── clases/
│   ├── OpenRouterClient.php # IA: visión (extraer) + texto (artículo blog y copia por red)
│   ├── ImageComposer.php    # PHP GD: portada y piezas sociales individuales
│   ├── BlogPublisher.php    # Feed de Blogger: obtener URL e inyectarla en copias
│   ├── MetaClient.php       # Meta Graph API: feed e historias de Facebook e Instagram
│   └── Mailer.php           # SMTP directo para Blogger por correo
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
2. **Gestionar oferta** (`editar.php`) → pestañas sticky **Oferta laboral, Blog, Facebook, Historia de Facebook, Instagram, Historia de Instagram y LinkedIn** (los campos obligatorios se marcan con `(*)` rojo; los opcionales no llevan etiqueta). Todos los campos generados son editables y se guardan al usar **Guardar datos**, **Publicar** o **Reintentar obtener URL** (no se pisan al volver a generar con IA).
3. **Generar por canal** → cada sección tiene su botón **Generar texto con IA** (toma como base los datos de la oferta):
   - Blog: imagen de portada arriba de Título SEO; luego resumen SEO, etiquetas y el bloque de código HTML y vista previa HTML en dos columnas.
   - Redes: descripción/copy (con enlace al blog, sin contacto ni postulación) e imagen de la plataforma.
4. **Publicar en blog** → envía el artículo por SMTP a la dirección secreta de Blogger → busca la URL pública en el feed → la inyecta automáticamente en las copias de redes.
5. **Publicar en redes** → botón **"Publicar"** en cada pestaña: Facebook e Instagram (feed e historias) publican directo por Meta Graph API y marcan la pieza como publicada; **LinkedIn** sigue con Make. Cuando hay URL pública guardada (`url_publicada`), aparece **"Ver ↗"** para abrir la publicación y en la cabecera se muestran los accesos **Blog / FB / IG / LI**. También existe entrega automatizada vía `descargar.php` / `webhook-make.php`.
6. **Listado** (`index.php`) → buscador por columna (Puesto, Empresa, Fecha, Acciones), columna **Estado** con chips Blog / FB / IG / LI (verde = publicado, ámbar = blog listo como borrador, gris = sin publicar) + filtro por estado (todos, blog publicado, alguna red, completo, sin publicar) y orden ascendente/descendente por columna. Selección múltiple con checkboxes para **Eliminar lote**. Clic en la fila abre `editar.php`. Eliminar (individual o en lote) borra la oferta, su publicación, sus piezas y los archivos de imagen asociados.
7. **Administración** → grupo en el menú lateral con cuatro subpáginas (documentación completa en [`ADMIN-PANEL.md`](ADMIN-PANEL.md)):
   - `admin-prompts.php`: edita el prompt de cada canal (Blog, Facebook, Instagram, LinkedIn, Historia de Facebook e Historia de Instagram) en pestañas, con editor en 2 columnas (instrucciones + **Prompt final** sincronizado en vivo), placeholders en una sola fila con scroll horizontal y botón para restaurar el predeterminado.
   - `admin-api.php`: pestañas **Texto** e **Imágenes**, claves enmascaradas en 2 columnas, estado (**Correcto / Con error / Sin configurar**), modelo actual (`OPENROUTER_MODEL_TEXT` / **PHP GD**) y botón **Probar conexión** en Texto.
   - `admin-meta.php`: pestañas **Facebook**, **Instagram** e **Instructivo**; guarda/actualiza los IDs y tokens de Meta (`META_PAGE_ID`, `META_PAGE_ACCESS_TOKEN`, `META_IG_USER_ID`, `META_IG_ACCESS_TOKEN`) en la tabla `configuracion` con prioridad sobre el `.env`. Muestra estado (**Correcto / Con error / Sin configurar**), **Conexión: Meta Graph API**, botón **Probar conexión** y una pestaña con el instructivo para obtener los tokens con Usuario del sistema.
   - `admin-webhook.php`: configura la URL y el secreto HMAC de Make/n8n en 2 columnas, con placeholders de guía y validación de URL.

---

## Instalación en Hostinger (paso a paso)

### 1. Base de datos
- En el panel de Hostinger → **Bases de datos MySQL** → Crear base de datos (ej. `autopub`) y usuario.
- Entrar a **phpMyAdmin** → Importar `gitignore/database.sql` (crea 5 tablas; `configuracion` también se crea sola en el primer uso).

### 2. Archivos de configuración
```bash
# En la raíz de public_html/
cp gitignore/config.example.php config.php
cp gitignore/.env.example .env
```

Editar **`config.php`** con tus credenciales de base de datos (DB_HOST, DB_NAME, DB_USER, DB_PASS, DB_PORT).

Editar **`.env`** con TODAS las variables:
```env
# Base de datos
DB_HOST=localhost
DB_NAME=autopub
DB_USER=tu_usuario_db
DB_PASS=tu_password_db
DB_PORT=3306

# OpenRouter (crear cuenta en openrouter.ai y generar API key)
OPENROUTER_API_KEY=sk-or-xxxxxxxxxxxx
OPENROUTER_MODEL_VISION=google/gemini-1.5-flash
OPENROUTER_MODEL_TEXT=openai/gpt-4o-mini
OPENROUTER_BASE_URL=https://openrouter.ai/api/v1

# SMTP de Hostinger (Correo corporativo o SMTP del hosting)
SMTP_HOST=smtp.tudominio.com
SMTP_PORT=465
SMTP_USER=tu_correo@tudominio.com
SMTP_PASS=tu_password_smtp
SMTP_SECURE=ssl

# Blogger - Configuración > Otro > Publicar por correo electrónico
BLOGGER_EMAIL_SECRETO=cta2022.abc123@blogger.com
BLOG_URL=https://cta2022.blogspot.com/
BLOG_FEED_URL=https://cta2022.blogspot.com/feeds/posts/default

# Webhook opcional (Make / n8n)
WEBHOOK_URL=https://hooks.make.com/tu_webhook_aqui
WEBHOOK_SECRET=tu_secreto_opcional
```

### 3. Configurar Blogger "Publicar por correo"
1. En Blogger: **Configuración → Otro → Publicar por correo electrónico**
2. Crear/ver la dirección secreta (ej. `cta2022.abc123@blogger.com`)
3. Elegir: **"Publicar como borrador"** (recomendado para revisar antes) o "Publicar directamente"
4. Copiar esa dirección a `.env` → `BLOGGER_EMAIL_SECRETO`
5. Poner la URL del feed en `.env` → `BLOG_FEED_URL` (formato: `https://tublog.blogspot.com/feeds/posts/default`)

### 4. Subir archivos al hosting
Subir **todo el contenido** a `public_html/` **EXCEPTO**:
- `.env` (nunca se sube al repo, solo en el servidor)
- Carpetas `gitignore/`, `md/` (solo documentación)

Estructura final en el servidor:
```
public_html/
├── index.php, subir.php, editar.php, generar.php, vista-previa.php, publicar.php, descargar.php, webhook-make.php, cron.php
├── admin-prompts.php, admin-api.php, admin-webhook.php
├── config.php, .htaccess
├── clases/
├── assets/
├── uploads/originals/
├── generado/covers/, generado/social/facebook/, instagram/, linkedin/
├── temp/, logs/
```

### 5. Cron Job en Hostinger
En **Hostinger → Avanzado → Cron Jobs** → Añadir:
```
Comando: php /home/tuusuario/public_html/cron.php
Frecuencia: Cada 15 minutos (o lo que permita tu plan)
```
Esto limpia temporales, reintenta publicaciones fallidas y mantiene logs limpios.

---

## Variables de entorno (.env) - Referencia completa

| Variable | Descripción | Ejemplo |
|----------|-------------|---------|
| `DB_HOST` | Host MySQL | `localhost` |
| `DB_NAME` | Nombre BD | `autopub` |
| `DB_USER` | Usuario BD | `u1234567_autopub` |
| `DB_PASS` | Password BD | `********` |
| `DB_PORT` | Puerto MySQL | `3306` |
| `OPENROUTER_API_KEY` | Key de OpenRouter | `sk-or-xxx` |
| `OPENROUTER_MODEL_VISION` | Modelo visión | `google/gemini-1.5-flash` |
| `OPENROUTER_MODEL_TEXT` | Modelo texto | `openai/gpt-4o-mini` |
| `OPENROUTER_BASE_URL` | URL API OpenRouter | `https://openrouter.ai/api/v1` |
| `SMTP_HOST` | Servidor SMTP | `smtp.tudominio.com` |
| `SMTP_PORT` | Puerto SMTP | `465` |
| `SMTP_USER` | Usuario SMTP | `correo@tudominio.com` |
| `SMTP_PASS` | Password SMTP | `********` |
| `SMTP_SECURE` | `ssl` o `tls` | `ssl` |
| `BLOGGER_EMAIL_SECRETO` | Email secreto Blogger | `blog.secreto@blogger.com` |
| `BLOG_URL` | URL del blog | `https://cta2022.blogspot.com/` |
| `BLOG_FEED_URL` | Feed Atom del blog | `https://cta2022.blogspot.com/feeds/posts/default` |
| `WEBHOOK_URL` | URL webhook Make/n8n (también configurable en Administración → Webhook) | `https://hooks.make.com/...` |
| `WEBHOOK_SECRET` | Secreto HMAC (también configurable en Administración → Webhook) | `secreto123` |
| `META_API_VERSION` | Versión de Meta Graph API | `v20.0` |
| `META_PAGE_ID` | ID de la Página de Facebook | `101356978670742` |
| `META_PAGE_ACCESS_TOKEN` | Page Access Token (feed e historias de Facebook) | `EAA...` |
| `META_IG_USER_ID` | ID de la cuenta de Instagram Business | `17841445726861569` |
| `META_IG_ACCESS_TOKEN` | Token de Instagram Content Publishing (fallback: `META_PAGE_ACCESS_TOKEN`) | `EAA...` |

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

- `.htaccess` bloquea acceso directo a: `clases/`, `gitignore/`, `logs/`, `temp/`, `uploads/originals/`, `generado/`, `config.php`, `.env`, `database.sql`.
- `.env` y `config.php` están en `.gitignore` → **nunca se suben a GitHub**.
- Las imágenes subidas se guardan con nombres únicos (`oferta_<hash>.jpg`).
- SMTP usa autenticación LOGIN sobre SSL/TLS.

---

## Solución de problemas comunes

> Protocolo de actuación ante errores de producción: ver [`PROTOCOLO-BUGS.md`](PROTOCOLO-BUGS.md).

| Problema | Causa probable | Solución |
|----------|----------------|----------|
| "Error de cURL: 60" | SSL certificado | Verificar `OPENROUTER_BASE_URL` y que el hosting tenga CA certs actualizados |
| "SMTP connect failed" | Credenciales SMTP | Revisar `SMTP_HOST`, `SMTP_PORT` (465 SSL / 587 TLS), usuario y pass en Hostinger |
| "Blogger no publica" | Email secreto incorrecto | Regenerar en Blogger → Configuración > Publicar por correo |
| "Feed no devuelve URL" | Feed bloqueado o title distinto | Verificar `BLOG_FEED_URL`; el match es por título |
| "Imágenes no se generan" | PHP GD no instalado | En Hostinger: PHP Selector → extensiones → activar `gd` |
| "Timeout en OpenRouter" | Modelo lento / imagen grande | Reducir tamaño de imagen antes de subir; usar `gemini-1.5-flash` |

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

> Documentación completa de las 4 pantallas (pestañas, campos, estados y comportamiento): [`ADMIN-PANEL.md`](ADMIN-PANEL.md).

### Menú lateral
Grupo **Administración** con cuatro subpáginas:
- **Prompts de IA** (`admin-prompts.php`)
- **APIs de IA** (`admin-api.php`)
- **Webhook** (`admin-webhook.php`)
- **Meta** (`admin-meta.php`)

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
- **Nota de seguridad:** por decisión del usuario, las páginas de Administración no tienen login; cualquiera con la URL puede acceder (las claves nunca se muestran completas).

### Columnas nuevas en el listado (`index.php`)
- Columna **Estado** con chips: `Blog`, `FB`, `IG`, `LI`.
  - Verde (`on`): publicado.
  - Ámbar (`warn`): el blog tiene artículo en borrador/enviado, aún sin publicar.
  - Gris: sin publicar.
- Filtro por estado y orden por cantidad de canales publicados.

## Soporte

Si tenés problemas en la instalación:
1. Revisá `logs/app.log` y `logs/cron.log` en el servidor.
2. Verificá que todas las variables de `.env` estén completas.
3. Probá el SMTP con un script simple de prueba.
4. Comprobá que la API Key de OpenRouter tenga créditos y acceso a los modelos indicados.
