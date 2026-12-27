# Autopub - Integración directa con Meta Graph API (Historias FB e IG)

Publicación directa de **Historias de Instagram y Facebook** vía Meta Graph API, **sin usar Make/n8n**.

---

## 1. Crear la app en Meta for Developers

1. Entrá a https://developers.facebook.com/
2. **Mis apps → Crear app** → elegí el tipo de app (Negocio / Consumer).
3. Nombre de la app (ej. `Autopub Historias`) y continuá.
4. En **«Casos de uso»** marcá estos dos:
   - `Administrar mensajes y contenido en Instagram` (historias, publicaciones, comentarios, DM de IG)
   - `Administrar todos los aspectos de tu página` (publicar contenido/videos en Página de Facebook)
5. Seguí el asistente hasta crear la app.
6. Anotá el **App ID** y el **App Secret** (Ajustes → Básico).

> **Importante:** la app queda en modo **Sin publicar** (modo pruebas). Para publicar con cuentas propias alcanza; para uso con terceros se requiere revisión de Meta.

---

## 2. Casos de uso y permisos

Una vez creada la app, entrá a **Casos de uso** y verificá que estén personalizados:

- **API de Instagram → API setup with Unified login**
  - Permisos necesarios: `instagram_basic`, `instagram_content_publish`, `instagram_manage_messages`, `instagram_manage_comments`
  - Crear una configuración (ej. `Autopub Instagram`).
  - Token: `Token de acceso de usuario del sistema (SUAT)` sin caducidad (si está disponible) o token de usuario normal.

- **Página de Facebook**
  - Producto de Facebook conectado.
  - Permisos: `pages_manage_posts`, `pages_read_engagement`.

---

## 3. Roles de la app (Evaluador de Instagram)

1. En el menú lateral de la app: **Configuración de la app → Roles de la app**.
2. Buscá tu cuenta de Facebook/Instagram.
3. Asignale el rol **Evaluador de Instagram**.
4. Guardá.

> Si el estado queda en **Pendiente**, el usuario invitado debe aceptar la invitación desde su cuenta de Instagram antes de generar tokens.

---

## 4. Instagram — aceptar invitación de evaluador

Desde la cuenta de Instagram que va a publicar historias:

1. **Configuración / Ajustes**
2. **Cuentas profesionales / Herramientas para profesionales** (según versión de la app)
3. **Apps y sitios web → Aplicaciones y sitios**
4. Buscá tu app (ej. `Autopub`) en **Invitaciones para evaluadores**
5. Aceptá la invitación.

Después de aceptar, en **Roles de la app** de Meta for Developers el estado debe dejar de decir *Pendiente*.

---

## 5. Portafolio comercial (Meta Business Suite)

Si Meta pide un portfolio comercial (Business Manager):

1. Entrá a https://business.facebook.com/
2. **Configuración → Integraciones → Apps conectadas**
3. Verificá que tu app aparezca conectada al negocio/portfolio.
4. Si no aparece, conectala manualmente.
5. Asigná la **cuenta de Instagram** y la **Página de Facebook** como activos comerciales del portfolio vinculados a la app.

---

## 6. Generar los tokens de acceso

En Meta for Developers, dentro de tu app:

**Para Instagram:**
1. **Casos de uso → API de Instagram → API setup with Unified login → Configurar tu app**
2. Bloque **2. Generar tokens de acceso**
3. Hacé clic en **Agregar cuenta** y seleccioná tu cuenta de Instagram Business (ej. `fcodeins`, ID `17841445726861569`).
4. Hacé clic en **Generar token**.
5. Copiá el token generado (no lo compartas).

**Para Facebook (Página):**
1. En el **Explorador de Graph API** de Meta for Developers:
   ```
   GET /me/accounts
   ```
2. Buscá tu Página de Facebook en la respuesta.
3. Copiá el `access_token` de esa Página (Page Access Token).
4. Copiá el `id` de la Página (`META_PAGE_ID`).

---

## 7. Configuración en `.env` (servidor)

En el archivo `.env` de tu servidor (fuera de `public_html`), agregá al final:

```env
# --- Meta Graph API (Historias de Facebook e Instagram) ---
META_API_VERSION=v20.0
META_PAGE_ID=ID_DE_TU_PAGINA_DE_FACEBOOK
META_PAGE_ACCESS_TOKEN=TOKEN_DE_LA_PAGINA_DE_FACEBOOK
META_IG_USER_ID=17841445726861569   # ID de tu cuenta de Instagram Business
```

- `META_IG_USER_ID`: se obtiene en el bloque "Generar tokens de acceso" de Instagram (ID numérico de la cuenta IG).
- `META_PAGE_ACCESS_TOKEN`: token de la Página de Facebook (no el de usuario).
- `META_PAGE_ID`: ID numérico de la Página de Facebook.

Guardá el `.env` y asegurate de que `config.php` lo esté leyendo (ya incluye las constantes `META_*`).

---

## 8. Probar publicación de historias

Una vez desplegado el código en el servidor, probá desde el navegador:

**Historia de Instagram:**
```
https://autopub.empleosalta12.ar/publicar-historia.php?oferta_id=21&plataforma=instagram_historia
```

**Historia de Facebook:**
```
https://autopub.empleosalta12.ar/publicar-historia.php?oferta_id=21&plataforma=facebook_historia
```

Respuesta esperada (éxito):
```json
{
  "success": true,
  "http_code": 200,
  "error": "",
  "response": "{\"id\":\"18146316475713205\"}",
  "id": "18146316475713205"
}
```

Si falla, el JSON devuelve `"success": false` con el mensaje de error.

---

## 9. Archivos del proyecto modificados/creados

| Archivo | Acción |
|---|---|
| `clases/MetaClient.php` | Nuevo. Cliente Graph API para historias FB e IG. |
| `publicar-historia.php` | Nuevo. Endpoint de publicación directa. |
| `config.php` | Modificado. Agregadas constantes `META_*`. |
| `gitignore/config.example.php` | Modificado. Plantilla con variables `META_*`. |
| `md/META-GRAPH-API.md` | Nuevo. Esta documentación. |

---

## Notas importantes

- Los tokens de acceso son **sensibles**. Nunca los subas a GitHub ni los compartas por chat.
- El `META_PAGE_ACCESS_TOKEN` de Facebook puede caducar; si deja de funcionar, regeneralo desde el Explorador de Graph API.
- La app está en modo pruebas: solo cuentas con rol en la app (Administrador/Evaluador) pueden publicar.
- Para historias de Instagram, la cuenta debe ser **Profesional (Business o Creator)** y estar **vinculada a una Página de Facebook**.