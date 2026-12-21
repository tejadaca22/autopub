<?php
// ============================================
// Autopub - Administración · APIs de IA
// API Key de texto (OpenRouter) y API Key de imágenes (para uso futuro).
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
    $apiTexto = trim((string)($_POST['api_texto'] ?? ''));
    $apiImagen = trim((string)($_POST['api_imagen'] ?? ''));
    $borrarTexto = !empty($_POST['borrar_texto']);
    $borrarImagen = !empty($_POST['borrar_imagen']);

    if ($accion === 'probar') {
        $claveProbar = $apiTexto !== '' ? $apiTexto : ajustes_api_texto();
        $prueba = ajustes_probar_api_texto($claveProbar);
    } elseif ($accion === 'guardar') {
        try {
            $cambios = [];

            if ($borrarTexto) {
                ajustes_delete(AJUSTES_CLAVE_API_TEXTO);
                $cambios[] = 'API Key de texto eliminada (vuelve a usar la del .env)';
            } elseif ($apiTexto !== '') {
                ajustes_set(AJUSTES_CLAVE_API_TEXTO, $apiTexto);
                $cambios[] = 'API Key de texto actualizada';
            }

            if ($borrarImagen) {
                ajustes_delete(AJUSTES_CLAVE_API_IMAGEN);
                $cambios[] = 'API Key de imágenes eliminada';
            } elseif ($apiImagen !== '') {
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
        $mensaje = 'No ingresaste ninguna clave nueva ni marcaste ninguna para borrar.';
        $tipoMensaje = 'error';
    }
}

$textoGuardado = trim(ajustes_get(AJUSTES_CLAVE_API_TEXTO));
$imagenGuardada = trim(ajustes_get(AJUSTES_CLAVE_API_IMAGEN));
$textoEfectiva = ajustes_api_texto();
$textoOrigen = ajustes_api_texto_origen();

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
    'Administración',
    'APIs de IA',
    'Administrá las claves con las que el sistema se conecta a los modelos de IA.',
    '<a href="admin-prompts.php" class="btn btn-sm">Prompts de IA</a>',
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

<div class="api-grid">
    <form method="post" action="admin-api.php" class="panel api-card">
        <div class="panel-head">
            <h2 class="panel-title">IA para generar texto</h2>
            <span class="panel-meta">OpenRouter</span>
        </div>

        <p class="panel-lead">
            Se usa para leer las fotos de las ofertas (visión) y para redactar el artículo del blog y las copias de
            Facebook, Instagram y LinkedIn. Si no guardás una clave acá, el sistema usa la variable
            <code>OPENROUTER_API_KEY</code> del <code>.env</code>.
        </p>

        <div class="api-status">
            <span class="badge <?= $textoOrigen === 'sin configurar' ? 'error' : 'publicado' ?>">
                <?= $textoOrigen === 'sin configurar' ? 'Sin configurar' : 'Activa' ?>
            </span>
            <span class="api-origin">Origen: <strong><?= h(ucfirst($textoOrigen)) ?></strong></span>
        </div>

        <div class="field">
            <label class="label">Clave actual</label>
            <div class="api-key-value" id="api_texto_actual">
                <?= $textoEfectiva !== '' ? h(ajustes_mascarar($textoEfectiva) . ' (' . strlen($textoEfectiva) . ' caracteres)') : 'Sin configurar' ?>
            </div>
        </div>

        <div class="field">
            <label class="label" for="api_texto">Nueva API Key de texto</label>
            <input class="input" type="password" id="api_texto" name="api_texto" autocomplete="off"
                placeholder="sk-or-... (dejalo vacío para no cambiarla)">
            <p class="hint">Se guarda en la base de datos. Por seguridad, nunca se vuelve a mostrar completa.</p>
            <label class="check-inline" for="borrar_texto">
                <input type="checkbox" id="borrar_texto" name="borrar_texto" value="1"<?= $textoGuardado !== '' ? '' : ' disabled' ?>>
                Borrar la clave guardada y volver a usar la del <code>.env</code>
            </label>
        </div>

        <div class="form-actions">
            <button type="submit" name="accion" value="guardar" class="btn btn-primary"<?= $dbOk ? '' : ' disabled' ?>>Guardar clave de texto</button>
            <button type="submit" name="accion" value="probar" class="btn" formnovalidate>Probar clave de texto</button>
        </div>

        <p class="hint" style="margin-top:10px;">
            «Probar» consulta a OpenRouter sin generar texto (no consume créditos). Si escribiste una clave nueva arriba, prueba esa.
        </p>
    </form>

    <form method="post" action="admin-api.php" class="panel api-card">
        <div class="panel-head">
            <h2 class="panel-title">IA para generar imágenes</h2>
            <span class="panel-meta">Reservada</span>
        </div>

        <p class="panel-lead">
            Espacio para la API Key del modelo de imágenes. <strong>Hoy las imágenes se generan con PHP GD</strong>
            (portada y piezas sociales), por lo que esta clave todavía no se utiliza en la generación:
            queda guardada y lista para cuando se incorpore un modelo de imágenes por IA.
        </p>

        <div class="api-status">
            <span class="badge <?= $imagenGuardada !== '' ? 'publicado' : 'pendiente_ia' ?>">
                <?= $imagenGuardada !== '' ? 'Guardada' : 'Sin configurar' ?>
            </span>
            <span class="api-origin">Uso actual: <strong>PHP GD</strong></span>
        </div>

        <div class="field">
            <label class="label">Clave actual</label>
            <div class="api-key-value" id="api_imagen_actual">
                <?= $imagenGuardada !== '' ? h(ajustes_mascarar($imagenGuardada) . ' (' . strlen($imagenGuardada) . ' caracteres)') : 'Sin configurar' ?>
            </div>
        </div>

        <div class="field">
            <label class="label" for="api_imagen">Nueva API Key de imágenes</label>
            <input class="input" type="password" id="api_imagen" name="api_imagen" autocomplete="off"
                placeholder="Pegá la clave del modelo de imágenes (opcional)">
            <p class="hint">Se guarda en la base de datos y se muestra siempre enmascarada.</p>
            <label class="check-inline" for="borrar_imagen">
                <input type="checkbox" id="borrar_imagen" name="borrar_imagen" value="1"<?= $imagenGuardada !== '' ? '' : ' disabled' ?>>
                Borrar la clave de imágenes guardada
            </label>
        </div>

        <div class="form-actions">
            <button type="submit" name="accion" value="guardar" class="btn btn-primary"<?= $dbOk ? '' : ' disabled' ?>>Guardar clave de imágenes</button>
        </div>
    </form>
</div>

<section class="panel" style="margin-top:22px;">
    <div class="panel-head">
        <h2 class="panel-title">Modelos en uso</h2>
        <span class="panel-meta">Definidos en .env</span>
    </div>
    <dl class="kv">
        <div class="kv-row">
            <dt>Modelo de texto</dt>
            <dd class="mono"><?= h(OPENROUTER_MODEL_TEXT) ?></dd>
        </div>
        <div class="kv-row">
            <dt>Modelo de visión (leer fotos)</dt>
            <dd class="mono"><?= h(OPENROUTER_MODEL_VISION) ?></dd>
        </div>
        <div class="kv-row">
            <dt>URL base de OpenRouter</dt>
            <dd class="mono"><?= h(OPENROUTER_BASE_URL) ?></dd>
        </div>
    </dl>
    <p class="hint">Los modelos y la URL base se configuran en el archivo <code>.env</code> del hosting.</p>
</section>

<?php ui_end(); ?>
