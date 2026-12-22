<?php
// ============================================
// Autopub - Administración · Webhook
// Configura desde el front-end la URL y el secreto HMAC de Make / n8n.
// Se guardan en la tabla configuracion y tienen prioridad sobre el .env.
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Ajustes.php';
require_once __DIR__ . '/clases/Ui.php';

$mensaje = '';
$tipoMensaje = '';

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

    if ($accion === 'guardar') {
        $webhookUrl = trim((string)($_POST['webhook_url'] ?? ''));
        $webhookSecret = trim((string)($_POST['webhook_secret'] ?? ''));
        $borrarUrl = !empty($_POST['borrar_url']);
        $borrarSecret = !empty($_POST['borrar_secret']);

        try {
            if (!$dbOk) {
                throw new RuntimeException('la tabla de configuración no está disponible.');
            }

            if (!$borrarUrl && $webhookUrl !== '' && !ajustes_webhook_url_valida($webhookUrl)) {
                $mensaje = 'La URL del webhook debe empezar con http:// o https:// e incluir un dominio válido.';
                $tipoMensaje = 'error';
            } else {
                $cambios = [];

                if ($borrarUrl) {
                    ajustes_delete(AJUSTES_CLAVE_WEBHOOK_URL);
                    $cambios[] = 'URL del webhook eliminada (vuelve a usar la del .env)';
                } elseif ($webhookUrl !== '') {
                    ajustes_set(AJUSTES_CLAVE_WEBHOOK_URL, $webhookUrl);
                    $cambios[] = 'URL del webhook actualizada';
                }

                if ($borrarSecret) {
                    ajustes_delete(AJUSTES_CLAVE_WEBHOOK_SECRET);
                    $cambios[] = 'Secreto HMAC eliminado (vuelve a usar el del .env)';
                } elseif ($webhookSecret !== '') {
                    ajustes_set(AJUSTES_CLAVE_WEBHOOK_SECRET, $webhookSecret);
                    $cambios[] = 'Secreto HMAC actualizado';
                }

                if (!$cambios) {
                    header('Location: admin-webhook.php?msg=sin_cambios');
                    exit;
                }

                logEvent('admin_webhook', implode('; ', $cambios));
                header('Location: admin-webhook.php?msg=guardado');
                exit;
            }
        } catch (Throwable $e) {
            $mensaje = 'No se pudo guardar el webhook: ' . $e->getMessage();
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
        $mensaje = 'Webhook guardado. Las próximas publicaciones usarán esta configuración.';
        $tipoMensaje = 'exito';
    } elseif ($_GET['msg'] === 'sin_cambios') {
        $mensaje = 'No ingresaste una URL o secreto nuevo ni marcaste nada para borrar.';
        $tipoMensaje = 'error';
    }
}

$urlGuardada = trim(ajustes_get(AJUSTES_CLAVE_WEBHOOK_URL));
$secretGuardado = trim(ajustes_get(AJUSTES_CLAVE_WEBHOOK_SECRET));
$urlEfectiva = ajustes_webhook_url();
$urlOrigen = ajustes_webhook_url_origen();
$secretEfectivo = ajustes_webhook_secret();
$secretOrigen = ajustes_webhook_secret_origen();

ui_start(
    'Autopub · Webhook',
    'admin-webhook',
    'Administración',
    'Webhook',
    'Configurá la URL y el secreto HMAC de Make o n8n sin editar el .env del servidor.',
    '<a href="admin-prompts.php" class="btn btn-sm">Prompts de IA</a><a href="admin-api.php" class="btn btn-sm">APIs de IA</a>',
    'title-sm'
);
?>

<?php if ($mensaje): ?>
    <div class="alert <?= $tipoMensaje === 'exito' ? 'success' : 'error' ?>"><?= h($mensaje) ?></div>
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

<form method="post" action="admin-webhook.php" class="panel api-card">
    <div class="panel-head">
        <h2 class="panel-title">Webhook de automatización</h2>
        <span class="panel-meta">Make / n8n</span>
    </div>

    <p class="panel-lead">
        Cada pieza que se envía a publicar (Facebook, Instagram, LinkedIn y sus historias) se manda a esta URL
        con el header <code>X-Autopub-Signature</code> (HMAC SHA-256). Si guardás una configuración acá,
        tiene prioridad sobre las variables <code>WEBHOOK_URL</code> y <code>WEBHOOK_SECRET</code> del
        <code>.env</code>; si las borrás, el sistema vuelve a usar el <code>.env</code>.
    </p>

    <div class="api-status">
        <span class="badge <?= $urlEfectiva !== '' ? 'publicado' : 'error' ?>">
            <?= $urlEfectiva !== '' ? 'Activo' : 'Sin configurar' ?>
        </span>
        <span class="api-origin">Origen de la URL: <strong><?= h(ucfirst($urlOrigen)) ?></strong></span>
        <span class="api-origin">Origen del secreto: <strong><?= h(ucfirst($secretOrigen)) ?></strong></span>
    </div>

    <div class="field">
        <label class="label">URL actual del webhook</label>
        <div class="api-key-value" id="webhook_url_actual">
            <?= $urlEfectiva !== ''
                ? h(ajustes_mascarar_url($urlEfectiva) . ' (' . strlen($urlEfectiva) . ' caracteres)')
                : 'Sin configurar' ?>
        </div>
    </div>

    <div class="field">
        <label class="label" for="webhook_url">Nueva URL de webhook <span class="req" aria-hidden="true">(*)</span></label>
        <input class="input" type="url" id="webhook_url" name="webhook_url" autocomplete="off"
            placeholder="https://hook.us1.make.com/... o https://tu-n8n.com/webhook/...">
        <p class="hint">Pegá la URL pública del webhook de Make o n8n. Dejala vacía para conservar la actual.</p>
        <label class="check-inline" for="borrar_url">
            <input type="checkbox" id="borrar_url" name="borrar_url" value="1"<?= $urlGuardada !== '' ? '' : ' disabled' ?>>
            Borrar la URL guardada y volver a usar la del <code>.env</code>
        </label>
    </div>

    <div class="field">
        <label class="label">Secreto HMAC actual</label>
        <div class="api-key-value" id="webhook_secret_actual">
            <?= $secretEfectivo !== ''
                ? h(ajustes_mascarar($secretEfectivo) . ' (' . strlen($secretEfectivo) . ' caracteres)')
                : 'Sin configurar' ?>
        </div>
    </div>

    <div class="field">
        <label class="label" for="webhook_secret">Nuevo secreto HMAC</label>
        <input class="input" type="password" id="webhook_secret" name="webhook_secret" autocomplete="off"
            placeholder="Dejalo vacío para conservar el actual">
        <p class="hint">Se guarda en la base de datos y nunca se vuelve a mostrar completo.</p>
        <label class="check-inline" for="borrar_secret">
            <input type="checkbox" id="borrar_secret" name="borrar_secret" value="1"<?= $secretGuardado !== '' ? '' : ' disabled' ?>>
            Borrar el secreto guardado y volver a usar el del <code>.env</code>
        </label>
    </div>

    <div class="form-actions">
        <button type="submit" name="accion" value="guardar" class="btn btn-primary"<?= $dbOk ? '' : ' disabled' ?>>Guardar webhook</button>
    </div>

    <p class="hint" style="margin-top:10px;">
        Si un campo queda vacío no se modifica. Para volver al valor del <code>.env</code>, marcá la casilla correspondiente.
        Si el webhook no está configurado, el botón «Publicar en Make» muestra el aviso correspondiente.
    </p>
</form>

<?php ui_end(); ?>
