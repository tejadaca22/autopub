# Escenario Make para Autopub

Archivo: `autopub-publicar-redes.json`

Un solo webhook recibe la pieza enviada desde Autopub y un Router decide la red según el campo `plataforma`:

| Campo `plataforma` | Módulo de Make | Destino |
|---|---|---|
| `facebook` | Facebook Pages → Create a Post with Photos | Página de Facebook |
| `instagram` | Instagram for Business → Create a Photo Post | Cuenta profesional de Instagram |
| `linkedin` | LinkedIn → Create a Company Image Post | Página de empresa de LinkedIn |
| `facebook_historia` | HTTP → Make a request (Meta Graph API, 2 pasos) | Historia de la página de Facebook |
| `instagram_historia` | HTTP → Make a request (Meta Graph API, 2 pasos) | Historia de la cuenta profesional de Instagram |

Cada ruta termina en **Webhooks → Webhook Response** (HTTP 200 + JSON), que es lo que ve el popup de `editar.php` y lo que permite marcar `enviado_make` solo si Make respondió 2xx.

## Importar en Make

1. Entrar a Make.com → **Scenarios**.
2. Menú de tres puntos / **Import Blueprint** → subir `make/autopub-publicar-redes.json` (también se puede abrir el JSON, copiar todo y pegarlo en el editor de escenario con Ctrl+V).
3. Abrir el escenario importado **Autopub - Publicar en Facebook, Instagram y LinkedIn**.

## Conectar las redes

El blueprint trae los módulos sin conexión y con IDs de ejemplo (`REPLACE_...`). Hay que abrir cada módulo y elegir la conexión y la cuenta:

### 1. Webhook (primer módulo)
- Click en el módulo **Webhook**.
- Si no tiene URL, click en **Add** → crear el webhook.
- Copiar la URL (`https://hook.us1.make.com/...` o `eu2...`).
- Pegarla en el `.env` del servidor como `WEBHOOK_URL` (y mantener `WEBHOOK_SECRET`).
- PHP lee el `.env` en cada request; no hay que reiniciar nada.

### 2. Ruta Facebook
- Abrir **Facebook Pages - Create a Post with Photos**.
- **Connection**: crear/elegir la conexión de Facebook (autorizar la página).
- **Page**: elegir la página de Facebook (reemplaza `REPLACE_FACEBOOK_PAGE_ID`).
- No tocar el resto: `Post caption` ya está mapeado a `{{1.texto_copia}}`, y `Photos` usa `{{1.url_imagen}}` con tipo `url`.

### 3. Ruta Instagram
- Abrir **Instagram for Business - Create a Photo Post**.
- **Connection**: la misma cuenta de Facebook/Meta que tenga vinculada la cuenta profesional de Instagram.
- **Page** (Account): elegir la cuenta profesional de Instagram (reemplaza `REPLACE_INSTAGRAM_ACCOUNT_ID`).
- `Photo URL` ya está mapeado a `{{1.url_imagen}}` y `Caption` a `{{1.texto_copia}}`.
- Requisitos de Meta: cuenta Instagram profesional vinculada a la página y URL de imagen pública JPEG (Autopub ya la sirve así).

### 4. Ruta LinkedIn
- Abrir **LinkedIn - Create a Company Image Post**.
- **Connection**: conectar la cuenta de LinkedIn que sea administradora de la página (súper admin o content admin).
- **Company**: elegir la página de empresa (reemplaza `REPLACE_LINKEDIN_ORG_ID`).
- `Image URL` ya está mapeado a `{{1.url_imagen}}`, `Content` a `{{1.texto_copia}}` y `Title` a `{{1.titulo_puesto}}`.
- Si en cambio se quiere publicar en un **perfil personal**, hay que reemplazar este módulo por **LinkedIn → Create a User Image Post** y conectar tu perfil. Ese módulo normalmente pide el archivo binario de la imagen: agregar antes **HTTP → Get a file** con la URL `{{1.url_imagen}}` y mapear ese archivo. (La ruta actual está armada para página de empresa porque acepta directamente la URL pública.)

## Historias (Facebook e Instagram)

Make no tiene un módulo nativo para publicar historias, por lo que se usan **módulos HTTP → Make a request** contra Meta Graph API en 2 pasos. En el Router del escenario agregar dos rutas nuevas filtrando `{{1.plataforma}}`:

- `facebook_historia`
- `instagram_historia`

### Ruta `instagram_historia`
1. **HTTP → Make a request**: `POST https://graph.facebook.com/v21.0/{{IG_USER_ID}}/media`
   - Query/body: `media_type=STORIES`, `image_url={{1.url_imagen}}`, `access_token={{IG_TOKEN}}`.
   - Guardar el `id` de la respuesta (creation ID).
2. **HTTP → Make a request**: `POST https://graph.facebook.com/v21.0/{{IG_USER_ID}}/media_publish`
   - Body: `creation_id=<id del paso 1>`, `access_token={{IG_TOKEN}}`.
3. **Webhooks → Webhook Response** (HTTP 200 + JSON):
   ```json
   {"success": true, "plataforma": "instagram_historia", "post_id": "<id de media_publish>"}
   ```
   Con `success: true`, `plataforma` coincidente e `id`/`post_id`, Autopub marca la pieza como `publicado` automáticamente.

Requisitos: cuenta profesional de Instagram vinculada a una página de Facebook; imagen JPEG vertical 1080×1920 en URL pública (Autopub la sirve en `/generado/social/instagram_historia/...`). La historia dura 24 h y la API no permite agregar un sticker de enlace clickeable ni un caption: `texto_copia` viaja en el payload como referencia editable (Autopub lo guarda y permite copiarlo), pero la historia se publica con la imagen vertical, que ya incluye puesto, localidad y CTA al blog.

### Ruta `facebook_historia`
1. **HTTP → Make a request**: `POST https://graph.facebook.com/v21.0/{{PAGE_ID}}/photo_stories`
   - Body: `photo_url={{1.url_imagen}}`, `access_token={{PAGE_TOKEN}}` (según la versión vigente de Graph API; alternativamente subir la foto con `published=false` y usar el `photo_id`).
2. **Webhooks → Webhook Response** (HTTP 200 + JSON):
   ```json
   {"success": true, "plataforma": "facebook_historia", "post_id": "<post_id devuelto por Meta>"}
   ```

Requisitos: la imagen debe ser vertical 1080×1920, pública y **no usada previamente en el feed de la página**; permiso `pages_manage_posts` en el token de página. Dura 24 h y no admite sticker de enlace clickeable.

> Nota: los tokens de Meta pueden ser de larga duración o renovarse con un módulo aparte; evitá exponerlos en el blueprint. Ajustá la versión de Graph API (`v21.0` es solo ejemplo) a la vigente en tu app de Meta.

## Activar y probar

1. Activar el escenario con el toggle **ON** (arriba a la izquierda). Si queda apagado solo corre con **Run once**.
2. En Autopub → oferta → pestaña de la red → **Publicar en Make**.
3. Verificar en la red que el post apareció con texto e imagen.
4. Revisar el popup de Autopub: si Make respondió 200 con `success: true` e `id`/`post_id`/`urn`, la pieza pasa automáticamente a `publicado`. Si la respuesta no trae ID (por ejemplo `Accepted`), queda en `enviado_make`.
5. Solo en ese caso (sin ID), cuando se confirmó visualmente el post, volver a Autopub y tocar **Marcar como publicada**.

## Notas

- El payload que envía Autopub por pieza:
  `autopub`, `modo`, `oferta_id`, `plataforma`, `pieza_id`, `texto_copia`, `url_imagen`, `url_blog`, `titulo_puesto`, `localidad`, `montado_en`.
- Si una publicación falla en Make, el escenario queda en rojo en el historial de ejecuciones; la pieza no pasa a `publicado` y se puede reintentar desde Autopub con **Reenviar a Make**.
- Las imágenes sociales deben ser públicas: `https://autopub.empleosalta12.ar/generado/social/<red>/<oferta_id>_<red>.jpg`.
