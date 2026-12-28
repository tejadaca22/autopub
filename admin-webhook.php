<?php
// ============================================
// Autopub - Administración · Webhook
// Configura desde el front-end la URL y el secreto HMAC de Make / n8n.
// Se guardan en la tabla configuracion y tienen prioridad sobre el .env.
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Auth.php';
auth_requerir_login();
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

        try {
            if (!$dbOk) {
                throw new RuntimeException('la tabla de configuración no está disponible.');
            }

            if ($webhookUrl !== '' && !ajustes_webhook_url_valida($webhookUrl)) {
                $mensaje = 'La URL del webhook debe empezar con http:// o https:// e incluir un dominio válido.';
                $tipoMensaje = 'error';
            } else {
                $cambios = [];

                if ($webhookUrl !== '') {
                    ajustes_set(AJUSTES_CLAVE_WEBHOOK_URL, $webhookUrl);
                    $cambios[] = 'URL del webhook actualizada';
                }

                if ($webhookSecret !== '') {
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
        $mensaje = 'No ingresaste ninguna credencial nueva.';
        $tipoMensaje = 'error';
    }
}

$urlEfectiva = ajustes_webhook_url();
$secretEfectivo = ajustes_webhook_secret();
$urlOrigen = ajustes_webhook_url_origen();
$secretOrigen = ajustes_webhook_secret_origen();

ui_start(
    'Autopub · Webhook',
    'admin-webhook',
    '',
    'Webhook',
    '',
    '',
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

<form method="post" action="admin-webhook.php">
    <div class="tab-panels">
        <div class="tab-panel active" id="panel-webhook">
            <div class="panel-head">
                <h2 class="panel-title">Webhook</h2>
                <span class="panel-meta">Make / n8n</span>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label class="label">URL actual</label>
                    <div class="api-key-value" id="webhook_url_actual">
                        <?= $urlEfectiva !== ''
                            ? h(ajustes_mascarar_url($urlEfectiva) . ' (' . strlen($urlEfectiva) . ' caracteres)')
                            : 'Sin configurar' ?>
                    </div>
                </div>
                <div class="field">
                    <label class="label" for="webhook_url">URL nueva</label>
                    <input class="input" type="url" id="webhook_url" name="webhook_url" autocomplete="off"
                        placeholder="URL del webhook de Make o n8n (ej. https://hook.us1.make.com/...)">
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
                    <label class="label" for="webhook_secret">Secreto HMAC nuevo</label>
                    <input class="input" type="password" id="webhook_secret" name="webhook_secret" autocomplete="off"
                        placeholder="Secreto HMAC de 32 caracteres (dejalo vacío para conservar el actual)">
                </div>
            </div>

            <div class="form-actions" style="margin-top:18px;">
                <button type="submit" name="accion" value="guardar" class="btn btn-primary"<?= $dbOk ? '' : ' disabled' ?>>Guardar webhook</button>
            </div>
        </div>
    </div>
</form>

<p class="hint" style="margin-top:18px;">
    <strong>Almacenamiento actual</strong><br>
    URL: <?= h(ajustes_ubicacion($urlOrigen, AJUSTES_CLAVE_WEBHOOK_URL, 'WEBHOOK_URL')) ?> ·
    Secreto HMAC: <?= h(ajustes_ubicacion($secretOrigen, AJUSTES_CLAVE_WEBHOOK_SECRET, 'WEBHOOK_SECRET')) ?>
</p>

<?php ui_end(); ?>