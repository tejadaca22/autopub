<?php
// ============================================
// Autopub - Administración · SMTP y correo de Blogger
// Configura desde el front-end el SMTP y el correo secreto de Blogger.
// Se guardan en la tabla configuracion (claves smtp_* y blogger_email_secreto).
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Auth.php';
auth_requerir_login();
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

    $smtpHost = trim((string)($_POST['smtp_host'] ?? ''));
    $smtpPort = trim((string)($_POST['smtp_port'] ?? ''));
    $smtpSecure = trim((string)($_POST['smtp_secure'] ?? ''));
    $smtpUser = trim((string)($_POST['smtp_user'] ?? ''));
    $smtpPass = trim((string)($_POST['smtp_pass'] ?? ''));
    $bloggerEmail = trim((string)($_POST['blogger_email'] ?? ''));

    if ($accion === 'probar') {
        $hostProbar = $smtpHost !== '' ? $smtpHost : SMTP_HOST;
        $portProbar = $smtpPort !== '' ? (int)$smtpPort : SMTP_PORT;
        $secureProbar = $smtpSecure !== '' ? $smtpSecure : SMTP_SECURE;
        $userProbar = $smtpUser !== '' ? $smtpUser : SMTP_USER;
        $passProbar = $smtpPass !== '' ? $smtpPass : SMTP_PASS;

        $prueba = ajustes_smtp_probar($hostProbar, $portProbar, $userProbar, $passProbar, $secureProbar);
        if ($prueba['ok']) {
            $mensaje = 'Prueba SMTP: ' . $prueba['mensaje'];
            $tipoMensaje = 'exito';
        } else {
            $mensaje = 'Prueba SMTP: ' . $prueba['mensaje'];
            $tipoMensaje = 'error';
        }
    } elseif ($accion === 'guardar') {
        try {
            if (!$dbOk) {
                throw new RuntimeException('la tabla de configuración no está disponible.');
            }

            $errorValidacion = '';
            if ($smtpPort !== '' && ((int)$smtpPort < 1 || (int)$smtpPort > 65535 || !ctype_digit($smtpPort))) {
                $errorValidacion = 'El puerto SMTP debe ser un número entre 1 y 65535.';
            } elseif ($smtpSecure !== '' && !in_array($smtpSecure, ['ssl', 'tls', 'none'], true)) {
                $errorValidacion = 'La seguridad SMTP debe ser SSL, TLS o sin cifrado.';
            } elseif ($bloggerEmail !== '' && !filter_var($bloggerEmail, FILTER_VALIDATE_EMAIL)) {
                $errorValidacion = 'El correo de Blogger no tiene un formato válido.';
            }

            if ($errorValidacion !== '') {
                $mensaje = $errorValidacion;
                $tipoMensaje = 'error';
            } else {
                $cambios = [];

                if ($smtpHost !== '') {
                    ajustes_set(AJUSTES_CLAVE_SMTP_HOST, $smtpHost);
                    $cambios[] = 'Servidor SMTP actualizado';
                }
                if ($smtpPort !== '') {
                    ajustes_set(AJUSTES_CLAVE_SMTP_PORT, (string)(int)$smtpPort);
                    $cambios[] = 'Puerto SMTP actualizado';
                }
                if ($smtpSecure !== '') {
                    ajustes_set(AJUSTES_CLAVE_SMTP_SECURE, $smtpSecure);
                    $cambios[] = 'Seguridad SMTP actualizada';
                }
                if ($smtpUser !== '') {
                    ajustes_set(AJUSTES_CLAVE_SMTP_USER, $smtpUser);
                    $cambios[] = 'Usuario SMTP actualizado';
                }
                if ($smtpPass !== '') {
                    ajustes_set(AJUSTES_CLAVE_SMTP_PASS, $smtpPass);
                    $cambios[] = 'Contraseña SMTP actualizada';
                }
                if ($bloggerEmail !== '') {
                    ajustes_set(AJUSTES_CLAVE_BLOGGER_EMAIL, $bloggerEmail);
                    $cambios[] = 'Correo de Blogger actualizado';
                }

                if (!$cambios) {
                    header('Location: admin-smtp.php?msg=sin_cambios');
                    exit;
                }

                logEvent('admin_smtp', implode('; ', $cambios));
                header('Location: admin-smtp.php?msg=guardado');
                exit;
            }
        } catch (Throwable $e) {
            $mensaje = 'No se pudo guardar la configuración SMTP: ' . $e->getMessage();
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
        $mensaje = 'Configuración SMTP guardada. Las próximas publicaciones en el blog usarán estos datos.';
        $tipoMensaje = 'exito';
    } elseif ($_GET['msg'] === 'sin_cambios') {
        $mensaje = 'No ingresaste ningún dato nuevo.';
        $tipoMensaje = 'error';
    }
}

$hostEfectivo = SMTP_HOST;
$portEfectivo = SMTP_PORT;
$secureEfectivo = SMTP_SECURE;
$userEfectivo = SMTP_USER;
$passEfectivo = SMTP_PASS;
$bloggerEfectivo = BLOGGER_EMAIL_SECRETO;

$secureEtiqueta = $secureEfectivo === 'ssl' ? 'SSL' : ($secureEfectivo === 'tls' ? 'TLS' : 'Sin cifrado');

// Estado del SMTP (probado automáticamente al cargar si está configurado)
$smtpEstado = 'sin';
if ($hostEfectivo !== '' && $userEfectivo !== '' && $passEfectivo !== '') {
    $chequeoSmtp = $prueba !== null
        ? $prueba
        : ajustes_smtp_probar($hostEfectivo, $portEfectivo, $userEfectivo, $passEfectivo, $secureEfectivo);
    $smtpEstado = !empty($chequeoSmtp['ok']) ? 'ok' : 'error';
}

$hostOrigen = ajustes_origen_config(AJUSTES_CLAVE_SMTP_HOST, 'SMTP_HOST');
$portOrigen = ajustes_origen_config(AJUSTES_CLAVE_SMTP_PORT, 'SMTP_PORT');
$secureOrigen = ajustes_origen_config(AJUSTES_CLAVE_SMTP_SECURE, 'SMTP_SECURE');
$userOrigen = ajustes_origen_config(AJUSTES_CLAVE_SMTP_USER, 'SMTP_USER');
$passOrigen = ajustes_origen_config(AJUSTES_CLAVE_SMTP_PASS, 'SMTP_PASS');
$bloggerOrigen = ajustes_origen_config(AJUSTES_CLAVE_BLOGGER_EMAIL, 'BLOGGER_EMAIL_SECRETO');

ui_start(
    'Autopub · SMTP',
    'admin-smtp',
    '',
    'SMTP',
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

<form method="post" action="admin-smtp.php">
    <div class="tab-panels">
        <div class="tab-panel active" id="panel-smtp">
            <div class="panel-head">
                <h2 class="panel-title">SMTP</h2>
                <span class="panel-meta">Blogger por correo</span>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label class="label">Servidor SMTP actual</label>
                    <div class="api-key-value"><?= $hostEfectivo !== '' ? h($hostEfectivo) : 'Sin configurar' ?></div>
                    <p class="hint" style="margin-top:6px;">Puerto actual: <strong><?= h((string)$portEfectivo) ?></strong> · Seguridad: <strong><?= h($secureEtiqueta) ?></strong></p>
                    <div class="api-status" style="margin-top:8px;margin-bottom:0;">
                        <span class="badge <?= $smtpEstado === 'ok' ? 'publicado' : ($smtpEstado === 'error' ? 'error' : 'pendiente_ia') ?>">
                            <?= $smtpEstado === 'ok' ? 'Correcto' : ($smtpEstado === 'error' ? 'Con error' : 'Sin configurar') ?>
                        </span>
                        <span class="api-origin">Conexión: <strong>SMTP</strong></span>
                    </div>
                </div>
                <div class="field">
                    <label class="label" for="smtp_host">Servidor SMTP nuevo</label>
                    <input class="input" type="text" id="smtp_host" name="smtp_host" autocomplete="off"
                        placeholder="ej. smtp.hostinger.com (dejalo vacío para conservar el actual)">
                </div>
                <div class="field">
                    <label class="label">Usuario actual</label>
                    <div class="api-key-value"><?= $userEfectivo !== '' ? h($userEfectivo) : 'Sin configurar' ?></div>
                    <p class="hint" style="margin-top:6px;">Contraseña actual: <strong><?= $passEfectivo !== '' ? h(ajustes_mascarar($passEfectivo)) : 'Sin configurar' ?></strong></p>
                </div>
                <div class="field">
                    <label class="label" for="smtp_user">Usuario nuevo</label>
                    <input class="input" type="text" id="smtp_user" name="smtp_user" autocomplete="off"
                        placeholder="ej. tu_correo@tudominio.com">
                </div>
                <div class="field">
                    <label class="label" for="smtp_pass">Contraseña nueva</label>
                    <input class="input" type="password" id="smtp_pass" name="smtp_pass" autocomplete="off"
                        placeholder="Dejala vacía para conservar la actual">
                </div>
                <div class="field">
                    <label class="label" for="smtp_port">Puerto nuevo</label>
                    <input class="input" type="number" id="smtp_port" name="smtp_port" min="1" max="65535" autocomplete="off"
                        placeholder="465 (SSL) o 587 (TLS)">
                </div>
                <div class="field">
                    <label class="label" for="smtp_secure">Seguridad nueva</label>
                    <select class="input" id="smtp_secure" name="smtp_secure">
                        <option value="">Conservar la actual (<?= h($secureEtiqueta) ?>)</option>
                        <option value="ssl">SSL (puerto 465)</option>
                        <option value="tls">TLS / STARTTLS (puerto 587)</option>
                        <option value="none">Sin cifrado</option>
                    </select>
                </div>
                <div class="field">
                    <label class="label">Correo de Blogger actual</label>
                    <div class="api-key-value"><?= $bloggerEfectivo !== '' ? h($bloggerEfectivo) : 'Sin configurar' ?></div>
                </div>
                <div class="field">
                    <label class="label" for="blogger_email">Correo de Blogger nuevo</label>
                    <input class="input" type="email" id="blogger_email" name="blogger_email" autocomplete="off"
                        placeholder="ej. cta2022.xxxxx@blogger.com">
                </div>
            </div>

            <div class="form-actions" style="margin-top:18px;">
                <button type="submit" name="accion" value="guardar" class="btn btn-primary"<?= $dbOk ? '' : ' disabled' ?>>Guardar SMTP</button>
                <button type="submit" name="accion" value="probar" class="btn" formnovalidate>Probar conexión</button>
            </div>
        </div>
    </div>
</form>

<p class="hint" style="margin-top:18px;">
    <strong>Almacenamiento actual</strong><br>
    Servidor: <?= h(ajustes_ubicacion($hostOrigen, AJUSTES_CLAVE_SMTP_HOST, 'SMTP_HOST')) ?> ·
    Puerto: <?= h(ajustes_ubicacion($portOrigen, AJUSTES_CLAVE_SMTP_PORT, 'SMTP_PORT')) ?> ·
    Seguridad: <?= h(ajustes_ubicacion($secureOrigen, AJUSTES_CLAVE_SMTP_SECURE, 'SMTP_SECURE')) ?><br>
    Usuario: <?= h(ajustes_ubicacion($userOrigen, AJUSTES_CLAVE_SMTP_USER, 'SMTP_USER')) ?> ·
    Contraseña: <?= h(ajustes_ubicacion($passOrigen, AJUSTES_CLAVE_SMTP_PASS, 'SMTP_PASS')) ?> ·
    Correo de Blogger: <?= h(ajustes_ubicacion($bloggerOrigen, AJUSTES_CLAVE_BLOGGER_EMAIL, 'BLOGGER_EMAIL_SECRETO')) ?>
</p>

<?php ui_end(); ?>
