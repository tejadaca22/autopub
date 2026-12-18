<?php
// ============================================
// Autopub - Subir foto y extraer datos con IA
// Etapa 1: Subida → OpenRouter → Guardado en BD
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/OpenRouterClient.php';
require_once __DIR__ . '/clases/Ui.php';

$mensaje = '';
$tipoMensaje = ''; // 'exito' | 'error'
$ofertaExtraida = null;
$ofertaId = null;

// Procesar subida de imagen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['imagen'])) {
    $archivo = $_FILES['imagen'];

    // Validaciones básicas
    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        $mensaje = 'Error al subir la imagen. Código: ' . $archivo['error'];
        $tipoMensaje = 'error';
    } else {
        $mime = mime_content_type($archivo['tmp_name']);
        $permitidos = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
        if (!in_array($mime, $permitidos, true)) {
            $mensaje = 'Tipo de archivo no permitido. Usá JPG, PNG o WEBP.';
            $tipoMensaje = 'error';
        } else {
            // Nombre único para el archivo
            $nombreArchivo = uniqid('oferta_', true) . '.' . pathinfo($archivo['name'], PATHINFO_EXTENSION);
            $rutaDestino   = UPLOADS_DIR . '/' . $nombreArchivo;

            if (!is_dir(UPLOADS_DIR)) {
                @mkdir(UPLOADS_DIR, 0755, true);
            }

            if (move_uploaded_file($archivo['tmp_name'], $rutaDestino)) {
                // Llamar a OpenRouter para extraer datos
                $cliente = new OpenRouterClient();
                $resultado = $cliente->extraerOfertaDesdeImagen($rutaDestino);

                if ($resultado['success']) {
                    // Guardar en base de datos
                    try {
                        $pdo = db();
                        $stmt = $pdo->prepare("
                            INSERT INTO ofertas_laborales
                            (titulo_puesto, empresa, localidad, descripcion, tareas, requisitos, info_extra, como_postularse, fuente, imagen_original, estado)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'extraido')
                        ");
                        $stmt->execute([
                            $resultado['data']['titulo_puesto'],
                            $resultado['data']['empresa'],
                            $resultado['data']['localidad'],
                            $resultado['data']['descripcion'],
                            $resultado['data']['tareas'],
                            $resultado['data']['requisitos'],
                            $resultado['data']['info_extra'],
                            $resultado['data']['como_postularse'],
                            $resultado['data']['fuente'],
                            $nombreArchivo,
                        ]);
                        $ofertaId = (int)$pdo->lastInsertId();

                        // Log
                        $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                            ->execute(['extraer_ia', "Oferta #$ofertaId extraída desde imagen $nombreArchivo"]);

                        $ofertaExtraida = $resultado['data'];
                        $ofertaExtraida['id'] = $ofertaId;
                        $ofertaExtraida['imagen_original'] = $nombreArchivo;

                        $mensaje = 'Datos extraídos correctamente. Revisalos y corrígelos si es necesario.';
                        $tipoMensaje = 'exito';
                    } catch (PDOException $e) {
                        $mensaje = 'Error guardando en la base de datos: ' . $e->getMessage();
                        $tipoMensaje = 'error';
                    }
                } else {
                    $mensaje = 'Error de OpenRouter: ' . ($resultado['error'] ?? 'desconocido');
                    $tipoMensaje = 'error';
                }
            } else {
                $mensaje = 'No se pudo guardar la imagen en el servidor.';
                $tipoMensaje = 'error';
            }
        }
    }
}
$accionesHeader = '';
if ($ofertaExtraida && $ofertaId) {
    $accionesHeader = '<a href="#datos-extraidos" class="btn btn-primary">Revisar datos extraídos</a>';
}
ui_start(
    'Autopub · Subir oferta laboral',
    'subir',
    'Autopub // Ingesta',
    'Nueva oferta',
    'Subí una foto del flyer o aviso laboral. La IA lee el puesto, la localidad y los requisitos por vos.',
    $accionesHeader
);
?>

<?php if ($mensaje): ?>
    <div class="alert <?= $tipoMensaje === 'exito' ? 'success' : 'error' ?>"><?= h($mensaje) ?></div>
<?php endif; ?>

<section class="panel" style="--d:.05s">
    <div class="panel-head">
        <h2 class="panel-title">01 · Captura de imagen</h2>
        <span class="panel-meta">JPG · PNG · WEBP</span>
    </div>

    <form method="POST" enctype="multipart/form-data" class="upload-form">
        <label class="file-drop" for="imagen">
            <input type="file" name="imagen" id="imagen" accept="image/*" required>
            <span class="fd-icon" aria-hidden="true">↑</span>
            <span class="fd-title" id="fd-title">Arrastrá o tocá para seleccionar una imagen</span>
            <span class="fd-meta">Procesada con OpenRouter Vision</span>
        </label>
        <button type="submit" class="btn btn-primary btn-lg">Extraer datos con IA <span aria-hidden="true">→</span></button>
    </form>
</section>

<?php if ($ofertaExtraida && $ofertaId): ?>
<section class="panel" id="datos-extraidos" style="--d:.1s">
    <div class="panel-head">
        <h2 class="panel-title">02 · Datos extraídos <span class="id-chip">#<?= h($ofertaId) ?></span></h2>
        <span class="panel-meta">Revisión humana</span>
    </div>
    <p class="panel-lead">Corregí cualquier dato que la IA haya leído mal. Los campos marcados son obligatorios.</p>

    <form method="POST" action="editar.php">
        <input type="hidden" name="oferta_id" value="<?= h($ofertaId) ?>">

        <div class="grid-2">
            <div class="field">
                <label class="label" for="titulo_puesto">Puesto / título <span class="req">Obligatorio</span></label>
                <input class="input" type="text" id="titulo_puesto" name="titulo_puesto" value="<?= h($ofertaExtraida['titulo_puesto']) ?>" required>
            </div>
            <div class="field">
                <label class="label" for="empresa">Empresa</label>
                <input class="input" type="text" id="empresa" name="empresa" value="<?= h($ofertaExtraida['empresa'] ?? '') ?>">
            </div>
        </div>
        <div class="grid-2">
            <div class="field">
                <label class="label" for="localidad">Localidad <span class="req">Obligatorio</span></label>
                <input class="input" type="text" id="localidad" name="localidad" value="<?= h($ofertaExtraida['localidad']) ?>" required>
            </div>
            <div class="field">
                <label class="label" for="fuente">Fuente (URL)</label>
                <input class="input" type="url" id="fuente" name="fuente" value="<?= h($ofertaExtraida['fuente'] ?? '') ?>">
            </div>
        </div>

        <div class="field">
            <label class="label" for="descripcion">Descripción</label>
            <textarea id="descripcion" name="descripcion"><?= h($ofertaExtraida['descripcion']) ?></textarea>
        </div>

        <div class="field">
            <label class="label" for="tareas">Tareas</label>
            <textarea id="tareas" name="tareas"><?= h($ofertaExtraida['tareas']) ?></textarea>
        </div>

        <div class="field">
            <label class="label" for="requisitos">Requisitos</label>
            <textarea id="requisitos" name="requisitos"><?= h($ofertaExtraida['requisitos']) ?></textarea>
        </div>

        <div class="field">
            <label class="label" for="info_extra">Información extra</label>
            <textarea id="info_extra" name="info_extra"><?= h($ofertaExtraida['info_extra']) ?></textarea>
        </div>

        <div class="field">
            <label class="label" for="como_postularse">Cómo postularse</label>
            <textarea id="como_postularse" name="como_postularse"><?= h($ofertaExtraida['como_postularse']) ?></textarea>
            <p class="hint">Este dato NO se muestra en redes sociales, solo en el blog.</p>
        </div>

        <div class="form-actions">
            <button type="submit" name="accion" value="guardar_y_editar" class="btn btn-primary">Guardar y seguir editando</button>
            <a href="generar.php?oferta_id=<?= h($ofertaId) ?>" class="btn btn-success">Generar artículo y redes</a>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="panel" style="--d:.15s">
    <div class="panel-head">
        <h2 class="panel-title">Ofertas recientes</h2>
        <span class="panel-meta">Últimas 8</span>
    </div>
    <?php
    try {
        $pdo = db();
        $rows = $pdo->query("SELECT id, titulo_puesto, localidad, estado, fecha_creacion FROM ofertas_laborales ORDER BY id DESC LIMIT 8")->fetchAll();
        if ($rows): ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:76px;">ID</th>
                            <th>Puesto</th>
                            <th style="width:180px;">Localidad</th>
                            <th style="width:170px;">Estado</th>
                            <th style="width:170px;">Registrada</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><span class="id-chip">#<?= h($r['id']) ?></span></td>
                                <td><div class="cell-title"><?= h($r['titulo_puesto']) ?></div></td>
                                <td class="cell-sub"><?= h($r['localidad']) ?></td>
                                <td><?= ui_badge((string)$r['estado']) ?></td>
                                <td class="cell-mono"><?= h($r['fecha_creacion']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty">
                <strong>Sin ofertas registradas</strong>
                Cuando subas la primera foto, va a aparecer acá.
            </div>
        <?php endif;
    } catch (PDOException $e) {
        echo '<div class="alert error">Error cargando ofertas: ' . h($e->getMessage()) . '</div>';
    }
    ?>
</section>

<script>
(function () {
    var input = document.getElementById('imagen');
    var title = document.getElementById('fd-title');
    if (!input || !title) return;
    input.addEventListener('change', function () {
        title.textContent = (input.files && input.files[0])
            ? input.files[0].name
            : 'Arrastrá o tocá para seleccionar una imagen';
    });
})();
</script>
<?php ui_end(); ?>
