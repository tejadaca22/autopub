<?php
// ============================================
// Autopub - Editar / revisar datos extraídos
// Etapa 1: Revisión humana antes de generar
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Ui.php';

$mensaje = '';
$tipoMensaje = '';
$oferta = null;

// Obtener ID de la oferta (por POST desde subir.php o GET directo)
$ofertaId = filter_input(INPUT_POST, 'oferta_id', FILTER_VALIDATE_INT);
if (!$ofertaId) {
    $ofertaId = filter_input(INPUT_GET, 'oferta_id', FILTER_VALIDATE_INT);
}

if (!$ofertaId) {
    header('Location: index.php');
    exit;
}

// Cargar oferta de la BD
try {
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM ofertas_laborales WHERE id = ?");
    $stmt->execute([$ofertaId]);
    $oferta = $stmt->fetch();
    if (!$oferta) {
        header('Location: index.php?msg=oferta_no_encontrada');
        exit;
    }
} catch (PDOException $e) {
    $mensaje = 'Error cargando la oferta: ' . $e->getMessage();
    $tipoMensaje = 'error';
}

// Guardar cambios
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) {
    $accion = $_POST['accion'];

    $datos = [
        'titulo_puesto'  => trim($_POST['titulo_puesto']  ?? ''),
        'empresa'        => trim($_POST['empresa']        ?? ''),
        'localidad'      => trim($_POST['localidad']      ?? ''),
        'descripcion'    => trim($_POST['descripcion']    ?? ''),
        'tareas'         => trim($_POST['tareas']         ?? ''),
        'requisitos'     => trim($_POST['requisitos']     ?? ''),
        'info_extra'     => trim($_POST['info_extra']     ?? ''),
        'como_postularse'=> trim($_POST['como_postularse']?? ''),
        'fuente'         => trim($_POST['fuente']         ?? ''),
    ];

    // Validar campos obligatorios
    if ($datos['titulo_puesto'] === '' || $datos['localidad'] === '') {
        $mensaje = 'Puesto y localidad son obligatorios.';
        $tipoMensaje = 'error';
    } else {
        try {
            $pdo = db();
            $stmt = $pdo->prepare("
                UPDATE ofertas_laborales
                SET titulo_puesto = ?, empresa = ?, localidad = ?, descripcion = ?, tareas = ?,
                    requisitos = ?, info_extra = ?, como_postularse = ?, fuente = ?, estado = 'revisado'
                WHERE id = ?
            ");
            $stmt->execute([
                $datos['titulo_puesto'], $datos['empresa'], $datos['localidad'], $datos['descripcion'],
                $datos['tareas'], $datos['requisitos'], $datos['info_extra'],
                $datos['como_postularse'], $datos['fuente'], $ofertaId
            ]);

            // Log
            $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                ->execute(['revision_humana', "Oferta #$ofertaId revisada por el usuario"]);

            $oferta = array_merge($oferta, $datos);
            $oferta['estado'] = 'revisado';

            if ($accion === 'guardar_y_editar') {
                $mensaje = 'Cambios guardados correctamente.';
                $tipoMensaje = 'exito';
            } else {
                header('Location: generar.php?oferta_id=' . $ofertaId);
                exit;
            }
        } catch (PDOException $e) {
            $mensaje = 'Error guardando cambios: ' . $e->getMessage();
            $tipoMensaje = 'error';
        }
    }
}

$accionesHeader = '<a href="index.php" class="btn">← Volver al listado</a>';
ui_start(
    'Autopub · Editar oferta #' . ($oferta['id'] ?? ''),
    'index',
    'Autopub // Revisión',
    'Editar oferta #' . ($oferta['id'] ?? ''),
    'Ajustá los datos que la IA extrajo de la imagen antes de generar el artículo y las piezas para redes.',
    $accionesHeader
);
?>

<?php if ($mensaje): ?>
    <div class="alert <?= $tipoMensaje === 'exito' ? 'success' : 'error' ?>"><?= h($mensaje) ?></div>
<?php endif; ?>

<?php if ($oferta): ?>
<div class="split">
    <aside class="panel split-side" style="--d:.05s">
        <div class="panel-head">
            <h2 class="panel-title">Imagen original</h2>
        </div>
        <div class="img-frame img-original">
            <img src="uploads/originals/<?= h(rawurlencode((string)$oferta['imagen_original'])) ?>" alt="Foto de la oferta" loading="lazy">
        </div>
        <div class="img-caption">
            <span><?= ui_badge((string)($oferta['estado'] ?? 'extraido')) ?></span>
            <span>#<?= h($oferta['id']) ?></span>
        </div>
    </aside>

    <section class="panel" style="--d:.1s">
        <div class="panel-head">
            <h2 class="panel-title">Datos de la oferta</h2>
            <span class="panel-meta">Revisión humana</span>
        </div>

        <form method="POST">
            <input type="hidden" name="oferta_id" value="<?= h($oferta['id']) ?>">

            <div class="grid-2">
                <div class="field">
                    <label class="label" for="titulo_puesto">Puesto / título <span class="req">Obligatorio</span></label>
                    <input class="input" type="text" id="titulo_puesto" name="titulo_puesto" value="<?= h($oferta['titulo_puesto'] ?? '') ?>" required>
                </div>
                <div class="field">
                    <label class="label" for="empresa">Empresa</label>
                    <input class="input" type="text" id="empresa" name="empresa" value="<?= h($oferta['empresa'] ?? '') ?>">
                </div>
            </div>
            <div class="grid-2">
                <div class="field">
                    <label class="label" for="localidad">Localidad <span class="req">Obligatorio</span></label>
                    <input class="input" type="text" id="localidad" name="localidad" value="<?= h($oferta['localidad'] ?? '') ?>" required>
                </div>
                <div class="field">
                    <label class="label" for="fuente">Fuente (URL)</label>
                    <input class="input" type="url" id="fuente" name="fuente" value="<?= h($oferta['fuente'] ?? '') ?>">
                </div>
            </div>

            <div class="field">
                <label class="label" for="descripcion">Descripción</label>
                <textarea id="descripcion" name="descripcion"><?= h($oferta['descripcion'] ?? '') ?></textarea>
            </div>

            <div class="field">
                <label class="label" for="tareas">Tareas</label>
                <textarea id="tareas" name="tareas"><?= h($oferta['tareas'] ?? '') ?></textarea>
            </div>

            <div class="field">
                <label class="label" for="requisitos">Requisitos</label>
                <textarea id="requisitos" name="requisitos"><?= h($oferta['requisitos'] ?? '') ?></textarea>
            </div>

            <div class="field">
                <label class="label" for="info_extra">Información extra</label>
                <textarea id="info_extra" name="info_extra"><?= h($oferta['info_extra'] ?? '') ?></textarea>
            </div>

            <div class="field">
                <label class="label" for="como_postularse">Cómo postularse</label>
                <textarea id="como_postularse" name="como_postularse"><?= h($oferta['como_postularse'] ?? '') ?></textarea>
                <p class="hint">Este dato se publica SOLO en el blog. NO se muestra en redes sociales.</p>
            </div>

            <div class="form-actions">
                <button type="submit" name="accion" value="guardar_y_editar" class="btn">Guardar cambios</button>
                <button type="submit" name="accion" value="generar" class="btn btn-success">Generar artículo y redes</button>
            </div>
        </form>
    </section>
</div>
<?php endif; ?>
<?php ui_end(); ?>
