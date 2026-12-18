<?php
// ============================================
// Autopub - Editar / revisar datos extraídos
// Etapa 1: Revisión humana antes de generar
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';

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
        'localidad'      => trim($_POST['localidad']      ?? ''),
        'descripcion'    => trim($_POST['descripcion']    ?? ''),
        'tareas'         => trim($_POST['tareas']         ?? ''),
        'requisitos'     => trim($_POST['requisitos']     ?? ''),
        'info_extra'     => trim($_POST['info_extra']     ?? ''),
        'como_postularse'=> trim($_POST['como_postularse']?? ''),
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
                SET titulo_puesto = ?, localidad = ?, descripcion = ?, tareas = ?,
                    requisitos = ?, info_extra = ?, como_postularse = ?, estado = 'revisado'
                WHERE id = ?
            ");
            $stmt->execute([
                $datos['titulo_puesto'], $datos['localidad'], $datos['descripcion'],
                $datos['tareas'], $datos['requisitos'], $datos['info_extra'],
                $datos['como_postularse'], $ofertaId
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
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Autopub - Editar oferta #<?= $oferta['id'] ?? '' ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background: #f5f7fa; color: #1f2937; line-height: 1.6; padding: 20px; }
        .max-w { max-width: 800px; margin: 0 auto; }
        .card { background: #fff; border-radius: 12px; padding: 28px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); margin-bottom: 24px; }
        h1 { font-size: 1.5rem; margin-bottom: 8px; color: #111827; }
        h2 { font-size: 1.125rem; margin-top: 0; color: #374151; margin-bottom: 16px; }
        p.subtitle { color: #6b7280; font-size: 0.95rem; margin-bottom: 20px; }
        label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.9rem; color: #374151; }
        input[type="text"], textarea { width: 100%; padding: 10px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 0.95rem; }
        textarea { min-height: 100px; resize: vertical; font-family: inherit; }
        .campo { margin-bottom: 16px; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        @media (max-width: 640px) { .grid-2 { grid-template-columns: 1fr; } }
        .btn-group { display: flex; gap: 12px; margin-top: 8px; flex-wrap: wrap; }
        button { padding: 12px 20px; border-radius: 8px; border: none; font-weight: 600; font-size: 0.95rem; cursor: pointer; }
        button.primary { background: #2563eb; color: #fff; }
        button.primary:hover { background: #1d4ed8; }
        button.success { background: #059669; color: #fff; }
        button.success:hover { background: #047857; }
        button.secondary { background: #6b7280; color: #fff; }
        button.secondary:hover { background: #4b5563; }
        .alerta { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 0.95rem; }
        .alerta.exito { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .alerta.error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .preview { border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden; max-width: 100%; max-height: 400px; margin-bottom: 16px; }
        .preview img { width: 100%; height: auto; display: block; }
        .badge { display: inline-block; font-size: 0.75rem; padding: 2px 8px; border-radius: 4px; background: #e0e7ff; color: #1d4ed8; margin-left: 8px; }
        a { color: #2563eb; text-decoration: none; }
        a:hover { text-decoration: underline; }
        .small { font-size: 0.85rem; color: #6b7280; }
    </style>
</head>
<body>
<div class="max-w">
    <div class="card">
        <h1>Editar oferta #<?= htmlspecialchars($oferta['id'] ?? '') ?></h1>
        <p class="subtitle">Revisá y corrigí los datos que la IA extrajo de la imagen.</p>

        <?php if ($mensaje): ?>
            <div class="alerta <?= $tipoMensaje ?>"><?= htmlspecialchars($mensaje) ?></div>
        <?php endif; ?>

        <?php if ($oferta): ?>
        <div class="preview">
            <img src="uploads/originals/<?= htmlspecialchars($oferta['imagen_original']) ?>" alt="Foto de la oferta">
        </div>

        <form method="POST">
            <input type="hidden" name="oferta_id" value="<?= htmlspecialchars($oferta['id']) ?>">

            <div class="grid-2">
                <div class="campo">
                    <label>Puesto / Título <span class="badge">Obligatorio</span></label>
                    <input type="text" name="titulo_puesto" value="<?= htmlspecialchars($oferta['titulo_puesto'] ?? '') ?>" required>
                </div>
                <div class="campo">
                    <label>Localidad <span class="badge">Obligatorio</span></label>
                    <input type="text" name="localidad" value="<?= htmlspecialchars($oferta['localidad'] ?? '') ?>" required>
                </div>
            </div>

            <div class="campo">
                <label>Descripción</label>
                <textarea name="descripcion"><?= htmlspecialchars($oferta['descripcion'] ?? '') ?></textarea>
            </div>

            <div class="campo">
                <label>Tareas</label>
                <textarea name="tareas"><?= htmlspecialchars($oferta['tareas'] ?? '') ?></textarea>
            </div>

            <div class="campo">
                <label>Requisitos</label>
                <textarea name="requisitos"><?= htmlspecialchars($oferta['requisitos'] ?? '') ?></textarea>
            </div>

            <div class="campo">
                <label>Información extra</label>
                <textarea name="info_extra"><?= htmlspecialchars($oferta['info_extra'] ?? '') ?></textarea>
            </div>

            <div class="campo">
                <label>Cómo postularse</label>
                <textarea name="como_postularse"><?= htmlspecialchars($oferta['como_postularse'] ?? '') ?></textarea>
                <p class="small">Este dato se publica SOLO en el blog. NO se muestra en redes sociales.</p>
            </div>

            <div class="btn-group">
                <button type="submit" name="accion" value="guardar_y_editar" class="primary">Guardar cambios</button>
                <button type="submit" name="accion" value="generar" class="success">Generar artículo y redes</button>
                <a href="index.php" class="secondary" style="display:inline-flex; align-items:center; justify-content:center; height:46px; text-decoration:none;">Volver al listado</a>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
