<?php
// ============================================
// Autopub - Administración · APIs de IA
// API Key de texto (OpenRouter) y API Key de imágenes (para uso futuro).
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
    $apiTexto = trim((string)($_POST['api_texto'] ?? ''));
    $apiImagen = trim((string)($_POST['api_imagen'] ?? ''));

    if ($accion === 'probar') {
        $claveProbar = $apiTexto !== '' ? $apiTexto : ajustes_api_texto();
        $prueba = ajustes_probar_api_texto($claveProbar);
    } elseif ($accion === 'guardar') {
        try {
            $cambios = [];

            if ($apiTexto !== '') {
                ajustes_set(AJUSTES_CLAVE_API_TEXTO, $apiTexto);
                $cambios[] = 'API Key de texto actualizada';
            }

            if ($apiImagen !== '') {
                ajustes_set(AJUSTES_CLAVE_API_IMAGEN, $apiImagen);
                $cambios[] = 'API Key de imágenes actualizada';
            }

            if (!$cambios) {
                header('Location: admin-api.php?msg=sin_cambios');
                exit;
            }

            logEvent('admin_api', implode('; ', $cambios));
            header('Location: admin-api.php?msg=guardado');
            exit;
        } catch (Throwable $e) {
            $mensaje = 'No se pudieron guardar las claves: ' . $e->getMessage();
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
        $mensaje = 'Claves guardadas correctamente.';
        $tipoMensaje = 'exito';
    } elseif ($_GET['msg'] === 'sin_cambios') {
        $mensaje = 'No ingresaste ninguna clave nueva.';
        $tipoMensaje = 'error';
    }
}

$textoEfectiva = ajustes_api_texto();
$imagenGuardada = trim(ajustes_get(AJUSTES_CLAVE_API_IMAGEN));
$textoOrigen = ajustes_api_texto_origen();
$imagenOrigen = $imagenGuardada !== '' ? 'base de datos' : 'sin configurar';

// Estado de las claves para las etiquetas
$textoEstado = 'sin';
if ($textoEfectiva !== '') {
    $textoChequeo = $prueba !== null ? $prueba : ajustes_probar_api_texto($textoEfectiva);
    $textoEstado = $textoChequeo['ok'] ? 'ok' : 'error';
}
$imagenEstado = $imagenGuardada === '' ? 'sin' : 'ok';

if ($prueba !== null) {
    if ($prueba['ok']) {
        $mensaje = 'Prueba de API Key de texto: ' . $prueba['mensaje'];
        $tipoMensaje = 'exito';
    } else {
        $mensaje = 'Prueba de API Key de texto: ' . $prueba['mensaje'];
        $tipoMensaje = 'error';
    }
}

ui_start(
    'Autopub · APIs de IA',
    'admin-api',
    '',
    'APIs de IA',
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

<div class="tabs-wrap">
    <nav class="tabs" role="tablist" aria-label="APIs de IA">
        <button class="tab-btn active" type="button" role="tab" aria-selected="true" data-tab="texto">Texto</button>
        <button class="tab-btn" type="button" role="tab" aria-selected="false" data-tab="imagenes">Imágenes</button>
    </nav>
</div>

<div class="tab-panels">
    <div class="tab-panel active" id="panel-texto">
        <div class="panel-head">
            <h2 class="panel-title">Texto</h2>
            <span class="panel-meta">OpenRouter</span>
        </div>

        <form method="post" action="admin-api.php">
            <div class="grid-2">
                <div class="field">
                    <label class="label">Clave actual</label>
                    <div class="api-key-value" id="api_texto_actual">
                        <?= $textoEfectiva !== '' ? h(ajustes_mascarar($textoEfectiva) . ' (' . strlen($textoEfectiva) . ' caracteres)') : 'Sin configurar' ?>
                    </div>
                    <div class="api-status" style="margin-top:8px;margin-bottom:0;">
                        <span class="badge <?= $textoEstado === 'ok' ? 'publicado' : ($textoEstado === 'error' ? 'error' : 'pendiente_ia') ?>">
                            <?= $textoEstado === 'ok' ? 'Correcto' : ($textoEstado === 'error' ? 'Con error' : 'Sin configurar') ?>
                        </span>
                    </div>
                    <p class="hint">Modelo actual: <strong><?= h(OPENROUTER_MODEL_TEXT) ?></strong></p>
                </div>
                <div class="field">
                    <label class="label" for="api_texto">Clave nueva</label>
                    <input class="input" type="password" id="api_texto" name="api_texto" autocomplete="off"
                        placeholder="sk-or-... (dejalo vacío para conservar la actual)">
                </div>
            </div>

            <div class="form-actions" style="margin-top:18px;">
                <button type="submit" name="accion" value="guardar" class="btn btn-primary"<?= $dbOk ? '' : ' disabled' ?>>Guardar clave</button>
                <button type="submit" name="accion" value="probar" class="btn" formnovalidate>Probar conexión</button>
            </div>
        </form>
    </div>

    <div class="tab-panel" id="panel-imagenes">
        <div class="panel-head">
            <h2 class="panel-title">Imágenes</h2>
            <span class="panel-meta">Opcional</span>
        </div>

        <form method="post" action="admin-api.php">
            <div class="grid-2">
                <div class="field">
                    <label class="label">Clave actual</label>
                    <div class="api-key-value" id="api_imagen_actual">
                        <?= $imagenGuardada !== '' ? h(ajustes_mascarar($imagenGuardada) . ' (' . strlen($imagenGuardada) . ' caracteres)') : 'Sin configurar' ?>
                    </div>
                    <div class="api-status" style="margin-top:8px;margin-bottom:0;">
                        <span class="badge <?= $imagenEstado === 'ok' ? 'publicado' : ($imagenEstado === 'error' ? 'error' : 'pendiente_ia') ?>">
                            <?= $imagenEstado === 'ok' ? 'Correcto' : ($imagenEstado === 'error' ? 'Con error' : 'Sin configurar') ?>
                        </span>
                    </div>
                    <p class="hint">Modelo actual: <strong>PHP GD</strong></p>
                </div>
                <div class="field">
                    <label class="label" for="api_imagen">Clave nueva</label>
                    <input class="input" type="password" id="api_imagen" name="api_imagen" autocomplete="off"
                        placeholder="Dejalo vacío para conservar la actual">
                </div>
            </div>

            <div class="form-actions" style="margin-top:18px;">
                <button type="submit" name="accion" value="guardar" class="btn btn-primary"<?= $dbOk ? '' : ' disabled' ?>>Guardar clave</button>
            </div>
        </form>
    </div>
</div>

<p class="hint" style="margin-top:18px;">
    <strong>Almacenamiento actual</strong><br>
    Texto: <?= h(ajustes_ubicacion($textoOrigen, AJUSTES_CLAVE_API_TEXTO, 'OPENROUTER_API_KEY')) ?> ·
    Imágenes: <?= h(ajustes_ubicacion($imagenOrigen, AJUSTES_CLAVE_API_IMAGEN)) ?>
</p>

<script>
(function () {
    var tabs = document.querySelectorAll('.tab-btn');
    var panels = document.querySelectorAll('.tab-panel');
    function show(tabId) {
        tabs.forEach(function (t) {
            var active = t.dataset.tab === tabId;
            t.classList.toggle('active', active);
            t.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        panels.forEach(function (p) {
            p.classList.toggle('active', p.id === 'panel-' + tabId);
        });
    }
    tabs.forEach(function (t) {
        t.addEventListener('click', function () { show(t.dataset.tab); });
    });
})();
</script>

<?php ui_end(); ?>