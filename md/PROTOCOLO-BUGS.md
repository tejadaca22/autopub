# Protocolo de resolución de bugs (Autopub / Hostinger)

Objetivo: avanzar rápido sin hacer que el usuario ejecute pasos manuales que el agente puede hacer.

## Regla de oro
Cuando aparezca un error en producción (500, 403, 503, pantalla en blanco, etc.) **el agente**:
1. Reproduce con el navegador y mira consola/red.
2. Investiga y corrige el código localmente.
3. Hace commit + push.
4. Vuelve a probar la URL real con el navegador.
5. Recién pide acción humana si requiere credenciales/panel del hosting que el agente no tiene (ej. SMTP, phpMyAdmin, hPanel).

No pedirle al usuario que edite PHP/HTML a mano ni que “haga de debugger” si se puede resolver desde el repo.

## Checklist ante un 500 / error de producción

### 1. Reproducir con navegador
- Abrir la URL rota y la home.
- Ejecutar `console` level error y `network.list` para ver status real (500, 403, 503).
- Mirar si la home anda y solo falla una página → acota el archivo culpable.

### 2. Lint de todo el PHP (detecta parse errors)
PowerShell desde la raíz del repo:
```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object {
  $out = php -l $_.FullName 2>&1
  if ($LASTEXITCODE -ne 0) { Write-Output "ERROR en $($_.FullName)"; Write-Output $out }
}
Write-Output "LINT OK"
```
Si hay un parse error, esa es la causa casi segura del 500. Corregir, lintear de nuevo y pasar al paso 5.

### 3. Revisar `.htaccess` y rewrite
- Un `<FilesMatch>` o bloque `Deny from all` demasiado amplio (ej. bloqueando `\.php$` en toda la raíz) genera 403 en todo.
- Un `RewriteRule ^ index.php [L]` mal armado puede dar 503/bucles.
- El `.htaccess` del repo bloquea carpetas sensibles y scripts en `uploads/`/`generado/`; no tocarlo salvo necesidad real.
- Si se edita en producción y hay que descartar, renombrar `.htaccess` a `.htaccess.bak` para aislar el problema.

### 4. Esquema de base de datos
Si el error menciona columnas faltantes o se agregaron campos nuevos:
- Verificar en phpMyAdmin del hosting / BD antes de pedir `ALTER`.
- Si dice `#1060 Nombre duplicado de columna`, la columna YA existe → no insistir con el ALTER.
- Las columnas nuevas se documentan en `gitignore/database.sql`.

### 5. Arreglar en local, commit y push
```powershell
cd "D:\OPEN CODE\AUTO PUBLICACION"
git add -A
git commit -m "fix: <causa concreta>"
git push origin main
```
Hostinger puede tardar unos segundos en reflejar el deploy. Si sigue viejo, probar con cache-buster (`?v=timestamp`).

### 6. Verificar en producción con navegador
- Abrir de nuevo la(s) URL(s) afectadas.
- Confirmar `console` sin errores y contenido esperado en `snapshot`.
- Recién entonces avisar al usuario con resumen corto: causa, fix, commit y URLs verificadas.

## Errores ya vistos y su causa

| Error | Causa | Fix |
|-------|-------|-----|
| 500 en `subir.php` | Parse error: `??` dentro de heredoc (`{$oferta['empresa'] ?? ''}`) | Extraer variables antes: `$empresa = $oferta['empresa'] ?? '';` y usar `{$empresa}` en el heredoc |
| 403 en todo el sitio | `.htaccess` con `<FilesMatch>` que bloquea todos los `.php` | Quitar bloque amplio y dejar solo reglas de rewrite / protección por carpeta |
| 503 | `.htaccess` roto o sobrecarga del servidor | Renombrar `.htaccess` a `.bak` y probar; si sigue, ticket a Hostinger |
| `#1060 columna duplicada` | La columna ya existe en BD | No repetir `ALTER`; verificar estructura y continuar |

## Límites del agente
- NO puede editar archivos del hosting que no estén en el repo GitHub (ej. `/home/USUARIO/autopub-config/.env`).
- NO puede entrar a phpMyAdmin ni hPanel sin credenciales.
- Todo cambio de código debe ir por Git: editar local → commit → push → verificar URL real.
