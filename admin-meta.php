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

            if ($pageId !== '') {
                ajustes_set(AJUSTES_CLAVE_META_PAGE_ID, $pageId);
                $cambios[] = 'ID Fanpage actualizado';
            }

            if ($pageToken !== '') {
                ajustes_set(AJUSTES_CLAVE_META_PAGE_TOKEN, $pageToken);
                $cambios[] = 'Token de Fanpage actualizado';
            }

            if ($igUserId !== '') {
                ajustes_set(AJUSTES_CLAVE_META_IG_USER_ID, $igUserId);
                $cambios[] = 'ID Instagram actualizado';
            }

            if ($igToken !== '') {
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
        $mensaje = 'No ingresaste ninguna credencial nueva.';
        $tipoMensaje = 'error';
    }
}

$pageIdGuardado = trim(ajustes_get(AJUSTES_CLAVE_META_PAGE_ID));
$pageTokenGuardado = trim(ajustes_get(AJUSTES_CLAVE_META_PAGE_TOKEN));
$igUserIdGuardado = trim(ajustes_get(AJUSTES_CLAVE_META_IG_USER_ID));
$igTokenGuardado = trim(ajustes_get(AJUSTES_CLAVE_META_IG_TOKEN));

$pageIdEfectivo = ajustes_meta_page_id();
$pageTokenEfectivo = ajustes_meta_page_token();
$igUserIdEfectivo = ajustes_meta_ig_user_id();
$igTokenEfectivo = ajustes_meta_ig_token();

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

<style>
.meta-tabs { display: flex; gap: 8px; margin-bottom: 16px; }
.meta-tab { padding: 8px 16px; border: 1px solid #ddd; background: #f5f5f5; cursor: pointer; border-radius: 6px; }
.meta-tab.active { background: #fff; border-color: #4a6cf7; color: #4a6cf7; font-weight: 600; }
.meta-panel { display: none; }
.meta-panel.active { display: block; }
.meta-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
.meta-field .api-key-value { background:#f9f9f9; padding:8px; border-radius:4px; word-break:break-all; }
</style>

<form method="post" action="admin-meta.php" class="panel api-card">
    <div class="panel-head">
        <h2 class="panel-title">Credenciales de Facebook e Instagram</h2>
        <span class="panel-meta">Meta Graph API</span>
    </div>

    <div class="meta-tabs">
        <button type="button" class="meta-tab active" data-tab="facebook">Facebook</button>
        <button type="button" class="meta-tab" data-tab="instagram">Instagram</button>
    </div>

    <div class="meta-panel active" id="tab-facebook">
        <div class="meta-grid">
            <div class="meta-field field">
                <label class="label">ID Fanpage actual</label>
                <div class="api-key-value"><?= $pageIdEfectivo !== '' ? h($pageIdEfectivo) : 'Sin configurar' ?></div>
            </div>
            <div class="meta-field field">
                <label class="label" for="meta_page_id">ID Fanpage nuevo</label>
                <input class="input" type="text" id="meta_page_id" name="meta_page_id" autocomplete="off"
                    placeholder="ID numérico de la Página de Facebook">
            </div>
            <div class="meta-field field">
                <label class="label">Token Fanpage actual</label>
                <div class="api-key-value">
                    <?= $pageTokenEfectivo !== '' ? h(ajustes_mascarar($pageTokenEfectivo) . ' (' . strlen($pageTokenEfectivo) . ' caracteres)') : 'Sin configurar' ?>
                </div>
            </div>
            <div class="meta-field field">
                <label class="label" for="meta_page_token">Token Fanpage nuevo</label>
                <input class="input" type="password" id="meta_page_token" name="meta_page_token" autocomplete="off"
                    placeholder="EAA... (dejalo vacío para conservar el actual)">
            </div>
        </div>
    </div>

    <div class="meta-panel" id="tab-instagram">
        <div class="meta-grid">
            <div class="meta-field field">
                <label class="label">ID Instagram actual</label>
                <div class="api-key-value"><?= $igUserIdEfectivo !== '' ? h($igUserIdEfectivo) : 'Sin configurar' ?></div>
            </div>
            <div class="meta-field field">
                <label class="label" for="meta_ig_user_id">ID Instagram nuevo</label>
                <input class="input" type="text" id="meta_ig_user_id" name="meta_ig_user_id" autocomplete="off"
                    placeholder="ID de la cuenta de Instagram Business">
            </div>
            <div class="meta-field field">
                <label class="label">Token Instagram actual</label>
                <div class="api-key-value">
                    <?= $igTokenEfectivo !== '' ? h(ajustes_mascarar($igTokenEfectivo) . ' (' . strlen($igTokenEfectivo) . ' caracteres)') : 'Sin configurar' ?>
                </div>
            </div>
            <div class="meta-field field">
                <label class="label" for="meta_ig_token">Token Instagram nuevo (Content Publishing)</label>
                <input class="input" type="password" id="meta_ig_token" name="meta_ig_token" autocomplete="off"
                    placeholder="EAA... (dejalo vacío para conservar el actual)">
            </div>
        </div>
    </div>

    <div class="form-actions">
        <button type="submit" name="accion" value="guardar" class="btn btn-primary"<?= $dbOk ? '' : ' disabled' ?>>Guardar credenciales</button>
        <button type="submit" name="accion" value="probar" class="btn" formnovalidate>Probar conexión</button>
    </div>
</form>

<script>
(function () {
    var tabs = document.querySelectorAll('.meta-tab');
    var panels = document.querySelectorAll('.meta-panel');
    tabs.forEach(function (tab) {
        tab.addEventListener('click', function () {
            tabs.forEach(function (t) { t.classList.remove('active'); });
            panels.forEach(function (p) { p.classList.remove('active'); });
            tab.classList.add('active');
            document.getElementById('tab-' + tab.dataset.tab).classList.add('active');
        });
    });
})();
</script>

<?php ui_end(); ?>