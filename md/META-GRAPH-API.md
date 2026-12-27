# Autopub — Publicación directa con Meta Graph API (Facebook e Instagram)

Guía completa de la implementación que quedó funcionando en Autopub: publicación directa de **feed** e **historias (Stories)** en **Facebook** e **Instagram** por Meta Graph API, **sin Make ni n8n**. Sirve como referencia para replicar el proceso en este u otros sistemas.

> **Resultado validado:** se publicaron historias y publicaciones reales en Facebook e Instagram desde la interfaz de Autopub (`editar.php`) y desde los endpoints `publicar-feed.php` / `publicar-historia.php`. La única red que sigue usando Make es **LinkedIn** (no pertenece a Meta).

---

## 1. Arquitectura general

```
editar.php (botones "Publicar en Facebook/Instagram/...")
        │
        ├─ acción POST publicar_meta_<plataforma>
        │   (valida pieza, texto, enlace al blog e imagen;
        │    llama a MetaClient y marca estado='publicado')
        │
        ▼
clases/MetaClient.php  ──►  https://graph.facebook.com/{version}/...
        │
        ├─ publicarFeedFacebook()        → POST /{page-id}/photos (multipart)
        ├─ publicarHistoriaFacebook()    → 2 pasos: /photos (published=false) + /photo_stories
        ├─ publicarFeedInstagram()       → contenedor IMAGE + media_publish
        └─ publicarHistoriaInstagram()   → contenedor STORIES + media_publish
        ▲
        │
publicar-feed.php / publicar-historia.php  (endpoints HTTP opcionales, devuelven JSON)
```

- **Piezas**: cada oferta tiene una fila en `piezas_redes_sociales` por plataforma (`facebook`, `instagram`, `linkedin`, `facebook_historia`, `instagram_historia`) con `archivo_imagen` y `texto_copia`.
- **Imágenes**: `generado/social/<plataforma>/<oferta_id>_<plataforma>.jpg` (Facebook 1200×630, Instagram 1080×1080, historias 1080×1920).
- **URL pública para Instagram**: `APP_URL + generado/social/<plataforma>/<archivo>` (Meta descarga la imagen por HTTP; debe ser accesible sin login).
- **Estado**: al publicar con éxito se actualiza `piezas_redes_sociales.estado = 'publicado'` y se registra en `log_ejecucion` (`meta_feed` o `meta_historia`, con el ID devuelto).

---

## 2. Crear y configurar la app en Meta for Developers

1. Entrar a https://developers.facebook.com/ → **Mis apps → Crear app**.
2. Tipo de app: **Negocio** (Business). Nombre de ejemplo: `ES12` (en Autopub se usó una sola app para todo; no hace falta una app por red).
3. **Casos de uso** a agregar:
   - `Administrar mensajes y contenido en Instagram`
   - `Administrar todos los aspectos de tu página`
4. Anotar el **App ID** y el **App Secret** (Ajustes → Básico). El App Secret no se usa en esta implementación (no hay OAuth propio) y nunca debe subirse al repo.
5. La app puede quedar **Sin publicar** (modo desarrollo): alcanza para publicar en Páginas y cuentas de Instagram propias con rol en la app. Para uso con terceros se requiere revisión de Meta.

### 2.1 Permisos por caso de uso (dónde se agregan)

Los permisos se agregan **dentro de cada caso de uso**, no en "Ajustes → Básico":

1. En la app de Meta for Developers → menú lateral **Casos de uso** (Use cases).
2. En la tarjeta del caso de uso correspondiente, clic en **Personalizar** (Customize).
3. Se abre la personalización con pestañas/bloques (permisos, configuración, etc.). Buscar la sección **Permisos** (Permissions).
4. Clic en **Agregar** / **Agregar permisos** (Add), marcar los permisos necesarios y guardar.
5. Verificar que cada permiso quede con estado **Listo para la prueba** (Ready for testing). Si dice *No agregado* o no aparece, el token no lo va a incluir y la llamada a Graph API fallará con error de permisos (#200 / #100).

**Caso de uso `Administrar todos los aspectos de tu página` (Página de Facebook):**

| Permiso | Para qué se usa |
|---|---|
| `pages_show_list` | Listar las Páginas que administra el usuario (`GET /me/accounts`) |
| `pages_read_engagement` | Leer datos de la Página y la cuenta de Instagram vinculada (`instagram_business_account`) |
| `pages_manage_posts` | Publicar fotos en el feed (`POST /{page-id}/photos`) e historias (`POST /{page-id}/photo_stories`) |
| `business_management` | Acceder al **portafolio comercial** (Business Manager) y listar sus páginas con `GET /{business-id}/owned_pages` |

**Caso de uso `Administrar mensajes y contenido en Instagram`:**

| Permiso | Para qué se usa |
|---|---|
| `instagram_basic` | Leer datos de la cuenta de Instagram Business (`GET /{ig-user-id}`) |
| `instagram_content_publish` | Publicar feed e historias en Instagram (`/media` + `/media_publish`) |
| `instagram_manage_messages` | Solo si además se gestionan DMs (no se usa para publicar) |
| `instagram_manage_comments` | Solo si además se gestionan comentarios (no se usa para publicar) |

> En Autopub los permisos de Instagram alcanzan con `instagram_basic` + `instagram_content_publish`; los de mensajes/comentarios se dejan porque vienen en el mismo caso de uso.
> Si falta `business_management`, `GET /{business-id}/owned_pages` devuelve vacío o error de permisos, y no se puede obtener el Page Access Token del portafolio.

### 2.2 Roles de la app

1. **Configuración de la app → Roles de la app**: agregar la cuenta de Facebook que administra la Página y la cuenta de Instagram (rol **Evaluador de Instagram** / Administrador).
2. Si el rol queda **Pendiente**, la cuenta de Instagram debe aceptar la invitación desde la app de Instagram: **Configuración → Herramientas para profesionales → Apps y sitios web → Invitaciones para evaluadores**.

---

## 3. Portafolio comercial, Página e Instagram

Caso real: el portafolio **Clientes T** administra la Página **Fundación Codeins** y la cuenta **fcodeins**.

1. En https://business.facebook.com/ verificar que la app esté conectada (Configuración → Integraciones → Apps conectadas) y que Página e Instagram sean activos del portafolio.
2. La cuenta de Instagram debe ser **Profesional (Business o Creator)** y estar **vinculada a la Página de Facebook**.
3. En el **Explorador de Graph API** (con el método `GET` seleccionado en el desplegable y un token de usuario que tenga `business_management`), escribir **solo la ruta** en el campo de consulta (sin `GET`, sin `/` inicial y sin URL base):
   ```
   me/businesses
   → devuelve el portafolio (ej. Clientes T, id 1642148112901469)

   {business-id}/owned_pages?fields=id,name,access_token
   → devuelve la Página con SU access_token (Page Access Token), ej.
     Fundación Codeins, id 101356978670742
   ```
   Alternativa sin portafolio: `me/accounts?fields=id,name,access_token`.

   > **Importante:** en el Explorador la consulta se escribe como `me/businesses` (no `GET /me/businesses`): el Explorador ya antepone `https://graph.facebook.com/{version}/` y agrega el `access_token`, y el método (`GET`/`POST`) se elige en el desplegable de al lado. La forma `GET https://graph.facebook.com/v20.0/me/businesses?access_token=...` es la llamada HTTP real (curl, código, Postman).

> El **Page Access Token** obtenido por `owned_pages`/`accounts` es el que se usa para publicar en la Página. El token de usuario normal no publica en feed/historias de Página igual de bien y puede caducar.

### 3.1 Consultas en el Explorador de Graph API

El **Explorador de Graph API** (Graph API Explorer) es la herramienta web para probar consultas y obtener los IDs y tokens. URL: https://developers.facebook.com/tools/explorer/

**Preparar el Explorador:**

1. Abrir https://developers.facebook.com/tools/explorer/
2. Arriba a la derecha, en **Aplicación de Meta** (Meta App), seleccionar la app (ej. `ES12`).
3. En **Tipo de token / Usuario o página**, dejar **Token de usuario** (User Token) para las consultas iniciales.
4. Abrir **Permisos** (Permissions):
   - Agregar `pages_show_list`, `pages_read_engagement`, `pages_manage_posts`, `business_management`, `instagram_basic`, `instagram_content_publish` (y `instagram_manage_messages`, `instagram_manage_comments` si se usan).
   - En algunas versiones hay que usar **Agregar permiso** / **Agregar permisos manualmente** y tildar cada uno; deben quedar tildados en la lista.
   - Si un permiso no aparece para agregar, revisar que esté agregado en **Casos de uso → Personalizar → Permisos** (ver sección 2.1).
5. Clic en **Generar token de acceso** (Generate Access Token) → iniciar sesión con la cuenta de Facebook que administra la Página y el portafolio → aceptar los permisos. El token aparece en el campo **Token de acceso**.
6. Escribir la consulta en el campo **Consulta** (Query) y pulsar **Enviar** (Send). La respuesta JSON aparece a la derecha.

**Consultas útiles (para pegar en el campo «Consulta» del Explorador):**

> En el Explorador el método **GET** ya está seleccionado en el desplegable; en la consulta se escribe **solo la ruta**, por ejemplo `me/businesses` (no `GET /me/businesses` ni la URL completa). El Explorador arma solo `https://graph.facebook.com/{version}/` + ruta + `access_token`.

```text
# 1) Confirmar el usuario y que el token funciona
me?fields=id,name

# 2) Páginas administradas directamente por el usuario (incluye Page Access Token)
me/accounts?fields=id,name,access_token

# 3) Portafolios comerciales (Business Manager) a los que pertenece el usuario
me/businesses?fields=id,name

# 4) Páginas dentro de un portafolio (requiere business_management)
#    Reemplazar {business-id} por el id que devolvió la consulta anterior
{business-id}/owned_pages?fields=id,name,access_token

# 5) Datos de la Página + cuenta de Instagram vinculada
#    Reemplazar {page-id} por el id de la Página
{page-id}?fields=id,name,instagram_business_account{id,username},access_token

# 6) Confirmar la cuenta de Instagram y su tipo
#    Reemplazar {ig-user-id} por el id de instagram_business_account
{ig-user-id}?fields=id,username,account_type
```

Equivalencia fuera del Explorador (curl / código / Postman):

```http
GET https://graph.facebook.com/v20.0/me/businesses?fields=id,name&access_token=TOKEN
```

Resultados esperados (ejemplo real de Autopub, tokens omitidos):

```json
// Consulta: me/businesses
{ "data": [ { "id": "1642148112901469", "name": "Clientes T" } ] }

// Consulta: 1642148112901469/owned_pages?fields=id,name,access_token
{ "data": [ { "id": "101356978670742", "name": "Fundación Codeins", "access_token": "EAA..." } ] }

// Consulta: 101356978670742?fields=id,name,instagram_business_account{id,username}
{ "id": "101356978670742", "name": "Fundación Codeins",
  "instagram_business_account": { "id": "17841445726861569", "username": "fcodeins" } }
```

- De la consulta 4 (o 2) se copia el **`access_token`** de la Página → `META_PAGE_ACCESS_TOKEN`, y el **`id`** → `META_PAGE_ID`.
- De la consulta 5 se copia el **`instagram_business_account.id`** → `META_IG_USER_ID`.
- El **token de Instagram** (`META_IG_ACCESS_TOKEN`) se genera en el caso de uso de Instagram: **Casos de uso → Administrar mensajes y contenido en Instagram → API setup with Unified login / Configurar → Generar tokens de acceso → Agregar cuenta (fcodeins) → Generar token**. Ese token es el específico de Content Publishing; si no se configura, `config.php` usa `META_PAGE_ACCESS_TOKEN` como respaldo (puede o no alcanzar según el caso).
- Para revisar los permisos y vencimiento de cualquier token: https://developers.facebook.com/tools/debug/accesstoken/ (pegarlo ahí; no compartirlo).
- El token de usuario generado en el Explorador es de corta duración: sirve para **consultar** y para obtener el Page token; para producción guardar en `.env` los tokens indicados en la sección 4.

---

## 4. Tokens e IDs

| Variable `.env` | Qué es | Dónde se obtiene |
|---|---|---|
| `META_API_VERSION` | Versión de Graph API (por defecto `v20.0`) | Manual |
| `META_PAGE_ID` | ID numérico de la Página de Facebook | `owned_pages` / `accounts` |
| `META_PAGE_ACCESS_TOKEN` | Page Access Token de la Página | `owned_pages?fields=access_token` |
| `META_IG_USER_ID` | ID de la cuenta de Instagram Business | Bloque Instagram del caso de uso o `GET /{page-id}?fields=instagram_business_account` |
| `META_IG_ACCESS_TOKEN` | Token para Instagram Content Publishing | **Generar token** en el caso de uso de Instagram (cuenta `fcodeins`) |

En Autopub los tokens están **separados**:
- `META_IG_ACCESS_TOKEN` → Instagram (si está vacío, `config.php` usa `META_PAGE_ACCESS_TOKEN` como respaldo).
- `META_PAGE_ACCESS_TOKEN` → Facebook (feed e historias).

> Los tokens son credenciales sensibles: **nunca** se pegan en el chat, en el repo ni en documentación. Si se filtran, regenerarlos.
> El Page Access Token puede caducar; si empieza a fallar, regenerarlo desde el Explorador de Graph API y actualizar el `.env`.

### 4.1 Configuración en el servidor (`.env`)

Agregar al `.env`:

```env
# --- Meta Graph API (Facebook / Instagram: feed e historias) ---
META_API_VERSION=v20.0
META_PAGE_ID=ID_DE_LA_PAGINA
META_PAGE_ACCESS_TOKEN=TOKEN_DE_LA_PAGINA
META_IG_USER_ID=ID_DE_LA_CUENTA_IG
META_IG_ACCESS_TOKEN=TOKEN_DE_IG
```

**Ubicación recomendada del `.env`:** fuera de `public_html`, en `../autopub-config/.env` (o `../.env`). `config.php` busca en este orden:
1. `__DIR__ . '/../autopub-config/.env'`
2. `__DIR__ . '/../.env'`
3. `__DIR__ . '/.env'`

Si el `.env` queda dentro de `public_html`, el deploy de Git de Hostinger puede borrarlo o pisarlo (fue la causa de errores tipo *"Falta META_PAGE_ID o META_PAGE_ACCESS_TOKEN"*). Ante cualquier falla rara de configuración, lo primero es verificar que el `.env` siga existiendo tras el redeploy.

`config.php` ya define las constantes (`META_API_VERSION`, `META_PAGE_ID`, `META_PAGE_ACCESS_TOKEN`, `META_IG_USER_ID`, `META_IG_ACCESS_TOKEN`). La plantilla está en `gitignore/config.example.php` y `gitignore/.env.example` (no se versionan).

### 4.2 Renovar tokens desde la interfaz (`admin-meta.php`)

Los tokens también se pueden guardar en la tabla `configuracion` desde **Administración → Meta** (`admin-meta.php`), que tiene prioridad sobre el `.env`:

1. En Meta for Developers, generar un token de usuario con permisos `pages_show_list`, `pages_read_engagement`, `pages_manage_posts`, `business_management`, `instagram_basic` e `instagram_content_publish`.
2. Obtener el Page Access Token y el token de Instagram (ver secciones anteriores) y los IDs.
3. En **Administración → Meta**, pegar los valores nuevos (los campos vacíos conservan el valor actual; los tokens se muestran enmascarados).
4. Pulsar **Probar conexión**: consulta Graph API sin publicar y avisa si cada token es válido; si aparece `Session has expired`, hay que regenerarlo.
5. Pulsar **Guardar credenciales**. Las publicaciones (`editar.php`, `publicar-feed.php`, `publicar-historia.php`) usan primero estos valores y, si no hay, vuelven al `.env`.

---

## 5. Flujos de publicación (Graph API)

Todos los llamados van a `https://graph.facebook.com/{META_API_VERSION}/...`. Los errores de Meta vienen como `{"error": {"message": ..., "code": ..., "error_subcode": ...}}`.

### 5.1 Facebook — Publicación en el feed (foto + texto)

```
POST /{META_PAGE_ID}/photos
Content-Type: multipart/form-data
  source       = archivo de imagen (CURLFile)
  caption      = texto de la pieza
  published    = true
  access_token = META_PAGE_ACCESS_TOKEN
```

Respuesta típica:
```json
{ "id": "1515618897341242", "post_id": "101356978670742_1515618917341240" }
```
Se guarda `post_id` (se usa `post_id` si viene, si no `id`).

### 5.2 Facebook — Historia (Stories) — **en 2 pasos**

Meta **no** acepta subir la imagen directamente como historia en un solo POST (`POST /{page-id}/photo_stories` con `source` devuelve `OAuthException code 1 / "An unknown error has occurred"`). El flujo correcto es:

**Paso 1 — subir la foto sin publicarla:**
```
POST /{META_PAGE_ID}/photos   (multipart)
  source       = archivo de imagen
  published    = false
  access_token = META_PAGE_ACCESS_TOKEN
→ responde { "id": "<photo_id>" }
```

**Paso 2 — crear la historia con ese `photo_id`:**
```
POST /{META_PAGE_ID}/photo_stories
  photo_id     = <photo_id>
  access_token = META_PAGE_ACCESS_TOKEN
→ responde { "success": true, "post_id": "..." }
```

### 5.3 Instagram — Feed (imagen + caption) y Historias (imagen)

Instagram Content Publishing es siempre en **3 etapas**: crear contenedor → esperar que esté listo → publicar.

**Paso 1 — crear el contenedor:**
```
POST /{META_IG_USER_ID}/media
  image_url    = URL pública HTTPS de la imagen
  media_type   = IMAGE        (feed)   |  STORIES (historia)
  caption      = texto        (solo feed; en historias no se envía)
  access_token = META_IG_ACCESS_TOKEN
→ responde { "id": "<creation_id>" }
```
Requisitos de `image_url`: URL pública accesible sin login, HTTPS, imagen JPEG/PNG válida.
- Feed: 1080×1080 (1:1) o 1080×1350 (4:5).
- Historias: 1080×1920 (9:16), dejando libres las zonas de UI de Meta arriba y abajo.

**Paso 2 — sondear estado del contenedor:**
```
GET /{creation_id}?fields=status_code&access_token=META_IG_ACCESS_TOKEN
```
Esperar hasta `status_code = FINISHED` (o `PUBLISHED`). Si `ERROR` o `EXPIRED`, abortar. En Autopub: hasta 10 intentos con `sleep(2)` (~20 s máx.).

**Paso 3 — publicar:**
```
POST /{META_IG_USER_ID}/media_publish
  creation_id  = <creation_id>
  access_token = META_IG_ACCESS_TOKEN
→ responde { "id": "<media_id>" }
```
Si `media_publish` devuelve error **9007** o subcódigo **2207027** (*"Media ID is not available"* — Meta todavía está procesando), reintentar hasta 3 veces con `sleep(3)`.

Este mismo flujo sirve para feed (`media_type=IMAGE` + `caption`) y para historias (`media_type=STORIES`, sin caption).

---

## 6. Código en Autopub

### 6.1 `clases/MetaClient.php`

Cliente estático sin dependencias externas (solo cURL). Métodos públicos:

| Método | Firma | Devuelve |
|---|---|---|
| `publicarFeedFacebook` | `(string $imagenPath, string $texto, string $pageId, string $accessToken): array` | `['success','http_code','error','response','id']` |
| `publicarHistoriaFacebook` | `(string $imagenPath, string $pageId, string $accessToken): array` | idem (`id` = `post_id` o `photo_id`) |
| `publicarFeedInstagram` | `(string $imagenUrl, string $texto, string $igUserId, string $accessToken): array` | idem (`id` = media id) |
| `publicarHistoriaInstagram` | `(string $imagenUrl, string $igUserId, string $accessToken): array` | idem |

Helpers privados: `postForm()` (POST `application/x-www-form-urlencoded`) y `getJson()` (GET), ambos con parámetros por referencia `&$httpCode, &$error`.

> **Trampa de PHP 8 (`declare(strict_types=1)`):** las variables pasadas por referencia a `postForm()`/`getJson()` **deben inicializarse antes** (`$code = 0; $err = '';`). Si no, PHP lanza:
> `MetaClient::postForm(): Argument #3 ($httpCode) must be of type int, null given`.
> Esto pasó dos veces al reescribir el archivo; revisar todas las llamadas al tocar el cliente.

### 6.2 Endpoints HTTP (opcionales, JSON)

- `publicar-feed.php?oferta_id=<id>&plataforma=facebook|instagram`
- `publicar-historia.php?oferta_id=<id>&plataforma=facebook_historia|instagram_historia`

Buscan la última pieza de esa oferta/plataforma, verifican que exista la imagen, llaman a `MetaClient`, marcan `publicado`, registran en `log_ejecucion` y devuelven el JSON de `MetaClient` (con `http_code` igual al de Meta).

### 6.3 Integración en la interfaz (`editar.php`)

- Acción POST `publicar_meta_<red>` para `facebook`, `instagram`, `facebook_historia`, `instagram_historia` (detectada con regex `/^publicar_meta_(facebook|instagram|facebook_historia|instagram_historia)$/`).
- Antes de publicar guarda los cambios del formulario (incluido el texto editado a mano) y recarga las piezas.
- Validaciones: que exista la pieza, que no esté ya `publicado`, que tenga texto, que no contenga `[ENLACE_AL_BLOG]` sin `url_blog`, y que exista el archivo de imagen.
- Si Meta responde OK: `piezas_redes_sociales.estado = 'publicado'`, log en `log_ejecucion` (`meta_feed` / `meta_historia`), modal de éxito con el ID.
- Si falla: modal con el mensaje de Meta (`http_code` + `error`) y el JSON en **«Respuesta de Meta»**.
- Los botones **«Publicar en …»** se muestran solo para las 4 plataformas Meta; **LinkedIn** conserva **«Publicar en Make»** y **«Marcar como publicada»**.
- La UI deshabilita el botón si la pieza ya está publicada, sin texto, con enlace pendiente o sin imagen.

---

## 7. Cómo probar

Con el código desplegado y una oferta con blog publicado, textos e imágenes generados:

```powershell
# Endpoints (publican de verdad)
curl.exe -s --max-time 70 "https://TU-DOMINIO/publicar-historia.php?oferta_id=23&plataforma=instagram_historia"
curl.exe -s --max-time 70 "https://TU-DOMINIO/publicar-historia.php?oferta_id=23&plataforma=facebook_historia"
curl.exe -s --max-time 70 "https://TU-DOMINIO/publicar-feed.php?oferta_id=23&plataforma=facebook"
curl.exe -s --max-time 70 "https://TU-DOMINIO/publicar-feed.php?oferta_id=23&plataforma=instagram"
```

Respuestas reales de éxito obtenidas:

```json
// Historia de Facebook
{"success":true,"http_code":200,"error":"","response":"{\"success\":true,\"post_id\":\"1865325671338169\"}","id":"1865325671338169"}

// Historia de Instagram
{"success":true,"http_code":200,"error":"","response":"{\"id\":\"18117001586630561\"}","id":"18117001586630561"}

// Feed de Facebook
{"success":true,"http_code":200,"error":"","response":"{\"id\":\"1515622057340926\",\"post_id\":\"101356978670742_1515622084007590\"}","id":"101356978670742_1515622084007590"}

// Feed de Instagram
{"success":true,"http_code":200,"error":"","response":"{\"id\":\"18137534254886607\"}","id":"18137534254886607"}
```

**Checklist de prueba end-to-end (interfaz):**
1. Publicar el artículo en el blog → inyecta la URL real en las copias (`BlogPublisher::inyectarUrlPiezas`); sin esto las piezas quedan bloqueadas por `[ENLACE_AL_BLOG]`.
2. Generar las 4 piezas (Facebook, Instagram, Historia FB, Historia IG) → confirmar que las imágenes existen en `generado/social/<plataforma>/`.
3. Pulsar **«Publicar en …»** en cada pestaña → revisar que el modal muestre el ID y que el estado pase a `publicado`.
4. Confirmar visualmente en la Página de Facebook y en el perfil de Instagram.

> Las pruebas publican contenido real e irreversible (más allá de borrarlo a mano en la red). Usar ofertas de prueba o avisar antes.

---

## 8. Errores encontrados y solución

| Síntoma | Causa | Solución |
|---|---|---|
| `Imagen no encontrada` (HTTP 404) | El deploy de Hostinger borró `generado/` (está en `.gitignore`); la BD sigue diciendo `generado` | Regenerar las piezas desde `editar.php` (botón «Generar otro texto con IA») o resguardar `generado/` |
| `Falta META_PAGE_ID o META_PAGE_ACCESS_TOKEN` / `Falta META_IG_USER_ID...` | `.env` borrado o vaciado por el redeploy | Restaurar `.env` y, idealmente, moverlo a `../autopub-config/.env` |
| `MetaClient::postForm(): Argument #3 ($httpCode) must be of type int, null given` | Variable por referencia sin inicializar en PHP 8 estricto | Inicializar `$code = 0; $err = '';` antes de llamar a `postForm()`/`getJson()` |
| IG: `Media ID is not available` (code 9007, subcode 2207027) | `media_publish` antes de que Meta termine de procesar el contenedor | Sondear `status_code` hasta `FINISHED` y reintentar `media_publish` (hasta 3 veces con pausa) |
| FB: `OAuthException code 1` / `"An unknown error has occurred"` al publicar historia | Se intentó subir la imagen directo a `photo_stories` | Flujo en 2 pasos: `POST /{page-id}/photos` con `published=false` y luego `POST /{page-id}/photo_stories` con `photo_id` |
| `owned_pages` vacío o sin páginas del portafolio | Falta permiso `business_management` en el token | Agregar el permiso al caso de uso de Página y regenerar token con ese permiso |
| Rol de Instagram en **Pendiente** | La cuenta de Instagram no aceptó la invitación | Aceptarla en la app de Instagram → Apps y sitios web → Invitaciones para evaluadores |
| Error de permisos al publicar en IG | Cuenta no profesional, no vinculada a la Página, o falta `instagram_content_publish` | Verificar cuenta Business/Creator vinculada y permisos del caso de uso |
| Instagram rechaza la imagen | `image_url` no pública/HTTPS, formato incorrecto o aspecto inválido | Verificar que `APP_URL/generado/social/...` abra sin login; usar 1080×1920 historias y 1080×1080 feed |
| Token de Página caducado | Los Page Access Token pueden expirar | Regenerar token desde el Explorador y actualizar `.env` o guardarlo desde **Administración → Meta** (`admin-meta.php`) |
| `(#200) The permission(s) publish_actions are not available. It has been deprecated` al publicar en una Página | Se está usando el token de Usuario del sistema directo contra `/page-id/photos`; Meta exige el Page access token | `MetaClient::obtenerPageAccessToken()` canjea el token por el Page token automáticamente antes de publicar en Facebook |
| `Error validating access token: Session has expired on ...` | Meta invalidó la sesión del token. Aunque el depurador diga «Nunca vence», un Page token generado con un usuario normal puede vencer cuando expira la sesión de ese usuario (o a los 60 días del token de larga duración) | Generar tokens nuevos y pegarlos en **Administración → Meta** → **Probar conexión** → **Guardar credenciales** (tienen prioridad sobre el `.env`). Para que no vuelva a pasar, usar un **Usuario del sistema** de Business Manager |

---

## 9. Lecciones aprendidas / recomendaciones

1. **`.env` fuera de `public_html`**: en Hostinger el deploy de Git puede borrar archivos no versionados dentro del docroot. `config.php` ya prioriza `../autopub-config/.env`; también conviene mover/versionar lo mínimo y revisar tras cada deploy que el `.env` siga ahí.
2. **`generado/` también se pierde en cada redeploy**: las imágenes no están en Git. Opciones: (a) regenerarlas tras desplegar, (b) guardar las imágenes en una carpeta persistente fuera del deploy (y servirla por symlink/config), o (c) excluir `generado/` del proceso de deploy. Mientras tanto, después de cada redeploy hay que regenerar las piezas que se quieran publicar.
3. **Una sola app de Meta** alcanza para feed e historias de Facebook e Instagram; no hace falta una app por caso.
4. **Tokens separados** (Page vs IG) facilitan el diagnóstico; `META_IG_ACCESS_TOKEN` con fallback a `META_PAGE_ACCESS_TOKEN` mantiene compatibilidad.
5. **Las historias de Facebook son en 2 pasos**; las de Instagram son contenedor + polling + publish. No intentar atajos de un solo POST.
6. **Polling y reintentos en Instagram** son obligatorios en la práctica: el contenedor tarda en estar `FINISHED` y `media_publish` puede devolver 9007.
7. **Verificar `php -l` y las variables by-ref** cada vez que se edite `MetaClient.php`; un rewrite puede reintroducir bugs ya corregidos.
8. **No duplicar publicación**: la UI bloquea piezas en estado `publicado`; si se agregan endpoints para producción, conviene validar también el estado en el endpoint (hoy `publicar-feed.php`/`publicar-historia.php` no lo verifican).
9. **El texto se puede editar a mano** antes de publicar: `editar.php` guarda las ediciones del formulario antes de ejecutar la acción `publicar_meta_*`, y la pieza publicada usa ese texto.
10. **Instagram descarga la imagen por URL**: si el dominio tiene protección, hotlink o `generado/` bloqueado en `.htaccess`, la publicación falla. Debe ser accesible públicamente por HTTP.

---

## 10. Checklist para replicar en un sistema nuevo

- [ ] Crear app en Meta for Developers (tipo Negocio) con los 2 casos de uso.
- [ ] Agregar permisos en **Casos de uso → Personalizar → Permisos** (Página: `pages_show_list`, `pages_read_engagement`, `pages_manage_posts`, `business_management`; Instagram: `instagram_basic`, `instagram_content_publish`, etc.) y verificar que queden **Listo para la prueba**.
- [ ] Vincular Página e Instagram Business al portafolio comercial y asignar roles/evaluador.
- [ ] Aceptar la invitación de evaluador desde Instagram.
- [ ] En el **Explorador de Graph API** (método GET en el desplegable, consulta solo con la ruta): seleccionar la app, agregar los permisos, generar token de usuario y consultar `me/businesses` → `{business-id}/owned_pages?fields=id,name,access_token` → `{page-id}?fields=instagram_business_account{id,username}`.
- [ ] Obtener `META_PAGE_ID`, `META_PAGE_ACCESS_TOKEN` (`owned_pages`/`accounts` con `business_management`).
- [ ] Obtener `META_IG_USER_ID` y generar `META_IG_ACCESS_TOKEN` en el caso de uso de Instagram (Generar tokens de acceso).
- [ ] Guardar todo en `.env` **fuera de `public_html`** y cargar las constantes en tu configuración.
- [ ] Servir las imágenes desde una URL pública HTTPS (aspecto y pesos correctos).
- [ ] Implementar los 4 flujos (feed FB, historia FB en 2 pasos, feed IG, historia IG con polling + reintento 9007) y devolver `success/http_code/error/response/id`.
- [ ] Guardar el ID publicado y marcar la pieza como publicada; registrar log.
- [ ] Probar con una oferta de prueba el flujo completo: blog publicado → generar piezas → publicar los 4 canales → verificar en las redes.

---

## 11. Archivos del proyecto

| Archivo | Rol |
|---|---|
| `clases/MetaClient.php` | Cliente Graph API: feed e historias de Facebook e Instagram |
| `publicar-feed.php` | Endpoint JSON para publicar feed (FB/IG) |
| `publicar-historia.php` | Endpoint JSON para publicar historias (FB/IG) |
| `editar.php` | Acción `publicar_meta_<red>` y botones «Publicar en …» |
| `config.php` | Constantes `META_*` y carga de `.env` (prioriza fuera de `public_html`) |
| `gitignore/config.example.php` | Plantilla de configuración con `META_*` |
| `gitignore/.env.example` | Plantilla de variables de entorno (no versionada) |
| `md/META-GRAPH-API.md` | Esta documentación |
