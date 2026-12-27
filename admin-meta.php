<?php
// ============================================
// Autopub - Administración · Meta Graph API
// Configura desde el front-end los IDs y tokens de Facebook e Instagram.
// Se guardan en la tabla configuracion y tienen prioridad sobre el .env.
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Ajustes.php';
require_once __DIR__ . '/clases/Ui.php';

$mensaje = '';
$tipoMensaje = '';
$prueba = null;

// Estado de la tabla de configuración
$dbOk = true;
$dbError = '';
try {
    ajustes_tabla_asegurar();
} catch (Throwable $e) {
    $dbOk = false;
    $dbError = $e->getMessage();
}

// ------------------------------------------------------------------
// Acciones POST
// ------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = (string)($_POST['accion'] ?? '');

    $pageId = trim((string)($_POST['meta_page_id'] ?? ''));
    $pageToken = trim((string)($_POST['meta_page_token'] ?? ''));
    $igUserId = trim((string)($_POST['meta_ig_user_id'] ?? ''));
    $igToken = trim((string)($_POST['meta_ig_token'] ?? ''));

    $borrarPageId = !empty($_POST['borrar_page_id']);
    $borrarPageToken = !empty($_POST['borrar_page_token']);
    $borrarIgUserId = !empty($_POST['borrar_ig_user_id']);
    $borrarIgToken = !empty($_POST['borrar_ig_token']);

    if ($accion === 'probar') {
        $pageIdProbar = $pageId !== '' ? $pageId : ajustes_meta_page_id();
        $pageTokenProbar = $pageToken !== '' ? $pageToken : ajustes_meta_page_token();
        $igUserIdProbar = $igUserId !== '' ? $igUserId : ajustes_meta_ig_user_id();
        $igTokenProbar = $igToken !== '' ? $igToken : ajustes_meta_ig_token();

        $prueba = ajustes_meta_probar($pageIdProbar, $pageTokenProbar, $igUserIdProbar, $igTokenProbar);
        if ($prueba['ok']) {
            $mensaje = 'Prueba de Meta: ambas credenciales son válidas.';
            $tipoMensaje = 'exito';
        } else {
            $mensaje = 'Prueba de Meta: hay credenciales inválidas o vencidas.';
            $tipoMensaje = 'error';
        }
    } elseif ($accion === 'guardar') {
        try {
            if (!$dbOk) {
                throw new RuntimeException('la tabla de configuración no está disponible.');
            }

            $cambios = [];

            if ($borrarPageId) {
                ajustes_delete(AJUSTES_CLAVE_META_PAGE_ID);
                $cambios[] = 'META_PAGE_ID eliminado (vuelve a usar el del .env)';
            } elseif ($pageId !== '') {
                ajustes_set(AJUSTES_CLAVE_META_PAGE_ID, $pageId);
                $cambios[] = 'META_PAGE_ID actualizado';
            }

            if ($borrarPageToken) {
                ajustes_delete(AJUSTES_CLAVE_META_PAGE_TOKEN);
                $cambios[] = 'Token de Página eliminado (vuelve a usar el del .env)';
            } elseif ($pageToken !== '') {
                ajustes_set(AJUSTES_CLAVE_META_PAGE_TOKEN, $pageToken);
                $cambios[] = 'Token de Página actualizado';
            }

            if ($borrarIgUserId) {
                ajustes_delete(AJUSTES_CLAVE_META_IG_USER_ID);
                $cambios[] = 'META_IG_USER_ID eliminado (vuelve a usar el del .env)';
            } elseif ($igUserId !== '') {
                ajustes_set(AJUSTES_CLAVE_META_IG_USER_ID, $igUserId);
                $cambios[] = 'META_IG_USER_ID actualizado';
            }

            if ($borrarIgToken) {
                ajustes_delete(AJUSTES_CLAVE_META_IG_TOKEN);
                $cambios[] = 'Token de Instagram eliminado (vuelve a usar el del .env)';
            } elseif ($igToken !== '') {
                ajustes_set(AJUSTES_CLAVE_META_IG_TOKEN, $igToken);
                $cambios[] = 'Token de Instagram actualizado';
            }

            if (!$cambios) {
                header('Location: admin-meta.php?msg=sin_cambios');
                exit;
            }

            logEvent('admin_meta', implode('; ', $cambios));
            header('Location: admin-meta.php?msg=guardado');
            exit;
        } catch (Throwable $e) {
            $mensaje = 'No se pudieron guardar las credenciales de Meta: ' . $e->getMessage();
            $tipoMensaje = 'error';
        }
    } else {
        $mensaje = 'Acción no reconocida.';
        $tipoMensaje = 'error';
    }
}

// Mensajes flash
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'guardado') {
        $mensaje = 'Credenciales de Meta guardadas. Las próximas publicaciones usarán esta configuración.';
        $tipoMensaje = 'exito';
    } elseif ($_GET['msg'] === 'sin_cambios') {
        $mensaje = 'No ingresaste ninguna credencial nueva ni marcaste nada para borrar.';
        $tipoMensaje = 'error';
    }
}

$pageIdGuardado = trim(ajustes_get(AJUSTES_CLAVE_META_PAGE_ID));
$pageTokenGuardado = trim(ajustes_get(AJUSTES_CLAVE_META_PAGE_TOKEN));
$igUserIdGuardado = trim(ajustes_get(AJUSTES_CLAVE_META_IG_USER_ID));
$igTokenGuardado = trim(ajustes_get(AJUSTES_CLAVE_META_IG_TOKEN));

$pageIdEfectivo = ajustes_meta_page_id();
$pageIdOrigen = ajustes_meta_page_id_origen();
$pageTokenEfectivo = ajustes_meta_page_token();
$pageTokenOrigen = ajustes_meta_page_token_origen();
$igUserIdEfectivo = ajustes_meta_ig_user_id();
$igUserIdOrigen = ajustes_meta_ig_user_id_origen();
$igTokenEfectivo = ajustes_meta_ig_token();
$igTokenOrigen = ajustes_meta_ig_token_origen();

ui_start(
    'Autopub · Meta Graph API',
    'admin-meta',
    'Administración',
    'Meta Graph API',
    'Configurá los IDs y tokens de Facebook e Instagram sin editar el .env del servidor.',
    '<a href="admin-prompts.php" class="btn btn-sm">Prompts de IA</a><a href="admin-api.php" class="btn btn-sm">APIs de IA</a><a href="admin-webhook.php" class="btn btn-sm">Webhook</a>',
    'title-sm'
);
?>

<?php if ($mensaje): ?>
    <div class="alert <?= $tipoMensaje === 'exito' ? 'success' : 'error' ?>"><?= h($mensaje) ?></div>
<?php endif; ?>

<?php if ($prueba !== null): ?>
    <div class="alert <?= $prueba['ok'] ? 'success' : 'error' ?>">
        <div>
            <strong>Facebook / Página:</strong> <?= h($prueba['pagina']['mensaje']) ?><br>
            <strong>Instagram:</strong> <?= h($prueba['instagram']['mensaje']) ?>
        </div>
    </div>
<?php endif; ?>

<?php if (!$dbOk): ?>
    <div class="alert error">
        No se pudo preparar la tabla de configuración: <?= h($dbError) ?>
        <br>Ejecutá este SQL en phpMyAdmin y recargá la página:
        <pre class="sql-box">CREATE TABLE IF NOT EXISTS `configuracion` (
  `clave` VARCHAR(100) NOT NULL,
  `valor` LONGTEXT DEFAULT NULL,
  `actualizado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`clave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;</pre>
    </div>
<?php endif; ?>

<form method="post" action="admin-meta.php" class="panel api-card">
    <div class="panel-head">
        <h2 class="panel-title">Credenciales de Facebook e Instagram</h2>
        <span class="panel-meta">Meta Graph API</span>
    </div>

    <p class="panel-lead">
        Si al publicar aparece un error como <em>«Session has expired»</em>, Meta invalidó la sesión del token.
        Aunque el depurador de tokens muestre «Nunca vence», un token generado con un usuario normal puede morir
        cuando vence la sesión de ese usuario (o a los 60 días si es de larga duración). Para un token realmente
        permanente usá un <strong>Usuario del sistema</strong> de Business Manager. Si guardás una configuración acá,
        tiene prioridad sobre las variables del <code>.env</code>; si marcás «Borrar», el sistema vuelve a usar el
        <code>.env</code>.
    </p>

    <div class="api-status">
        <span class="badge <?= $pageTokenEfectivo !== '' ? 'publicado' : 'error' ?>">
            <?= $pageTokenEfectivo !== '' ? 'Token de Página cargado' : 'Token de Página sin configurar' ?>
        </span>
        <span class="api-origin">Origen del token: <strong><?= h(ucfirst($pageTokenOrigen)) ?></strong></span>
    </div>

    <div class="field">
        <label class="label">META_PAGE_ID actual</label>
        <div class="api-key-value"><?= $pageIdEfectivo !== '' ? h($pageIdEfectivo) : 'Sin configurar' ?></div>
        <p class="hint">Origen: <strong><?= h(ucfirst($pageIdOrigen)) ?></strong></p>
    </div>

    <div class="field">
        <label class="label" for="meta_page_id">Nuevo META_PAGE_ID</label>
        <input class="input" type="text" id="meta_page_id" name="meta_page_id" autocomplete="off"
            placeholder="ID numérico de la Página de Facebook">
        <p class="hint">Dejalo vacío para conservar el actual.</p>
        <label class="check-inline" for="borrar_page_id">
            <input type="checkbox" id="borrar_page_id" name="borrar_page_id" value="1"<?= $pageIdGuardado !== '' ? '' : ' disabled' ?>>
            Borrar el ID guardado y volver a usar el del <code>.env</code>
        </label>
    </div>

    <div class="field">
        <label class="label">Token de Página actual</label>
        <div class="api-key-value">
            <?= $pageTokenEfectivo !== '' ? h(ajustes_mascarar($pageTokenEfectivo) . ' (' . strlen($pageTokenEfectivo) . ' caracteres)') : 'Sin configurar' ?>
        </div>
    </div>

    <div class="field">
        <label class="label" for="meta_page_token">Nuevo token de Página (Facebook)</label>
        <input class="input" type="password" id="meta_page_token" name="meta_page_token" autocomplete="off"
            placeholder="EAA... (dejalo vacío para conservar el actual)">
        <p class="hint">Se guarda en la base de datos y nunca se vuelve a mostrar completo.</p>
        <label class="check-inline" for="borrar_page_token">
            <input type="checkbox" id="borrar_page_token" name="borrar_page_token" value="1"<?= $pageTokenGuardado !== '' ? '' : ' disabled' ?>>
            Borrar el token guardado y volver a usar el del <code>.env</code>
        </label>
    </div>

    <div class="api-status" style="margin-top:22px;">
        <span class="badge <?= $igTokenEfectivo !== '' ? 'publicado' : 'error' ?>">
            <?= $igTokenEfectivo !== '' ? 'Token de Instagram cargado' : 'Token de Instagram sin configurar' ?>
        </span>
        <span class="api-origin">Origen del token: <strong><?= h(ucfirst($igTokenOrigen)) ?></strong></span>
    </div>

    <div class="field">
        <label class="label">META_IG_USER_ID actual</label>
        <div class="api-key-value"><?= $igUserIdEfectivo !== '' ? h($igUserIdEfectivo) : 'Sin configurar' ?></div>
        <p class="hint">Origen: <strong><?= h(ucfirst($igUserIdOrigen)) ?></strong></p>
    </div>

    <div class="field">
        <label class="label" for="meta_ig_user_id">Nuevo META_IG_USER_ID</label>
        <input class="input" type="text" id="meta_ig_user_id" name="meta_ig_user_id" autocomplete="off"
            placeholder="ID de la cuenta de Instagram Business">
        <p class="hint">Dejalo vacío para conservar el actual.</p>
        <label class="check-inline" for="borrar_ig_user_id">
            <input type="checkbox" id="borrar_ig_user_id" name="borrar_ig_user_id" value="1"<?= $igUserIdGuardado !== '' ? '' : ' disabled' ?>>
            Borrar el ID guardado y volver a usar el del <code>.env</code>
        </label>
    </div>

    <div class="field">
        <label class="label">Token de Instagram actual</label>
        <div class="api-key-value">
            <?= $igTokenEfectivo !== '' ? h(ajustes_mascarar($igTokenEfectivo) . ' (' . strlen($igTokenEfectivo) . ' caracteres)') : 'Sin configurar' ?>
        </div>
    </div>

    <div class="field">
        <label class="label" for="meta_ig_token">Nuevo token de Instagram (Content Publishing)</label>
        <input class="input" type="password" id="meta_ig_token" name="meta_ig_token" autocomplete="off"
            placeholder="EAA... (dejalo vacío para conservar el actual)">
        <p class="hint">Si queda vacío, el sistema usa el token de Página como respaldo.</p>
        <label class="check-inline" for="borrar_ig_token">
            <input type="checkbox" id="borrar_ig_token" name="borrar_ig_token" value="1"<?= $igTokenGuardado !== '' ? '' : ' disabled' ?>>
            Borrar el token guardado y volver a usar el del <code>.env</code>
        </label>
    </div>

    <div class="form-actions">
        <button type="submit" name="accion" value="guardar" class="btn btn-primary"<?= $dbOk ? '' : ' disabled' ?>>Guardar credenciales</button>
        <button type="submit" name="accion" value="probar" class="btn" formnovalidate>Probar conexión</button>
    </div>

    <p class="hint" style="margin-top:10px;">
        «Probar conexión» consulta Graph API sin publicar nada y muestra si cada token es válido.
        Si un campo queda vacío no se modifica. Para volver al valor del <code>.env</code>, marcá la casilla correspondiente.
    </p>
</form>

<?php ui_end(); ?>
