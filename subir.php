<?php
// ============================================
// Autopub - Subir foto y extraer datos con IA
// Etapa 1: Subida → OpenRouter → Guardado en BD
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/OpenRouterClient.php';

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
                            (titulo_puesto, localidad, descripcion, tareas, requisitos, info_extra, como_postularse, imagen_original, estado)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'extraido')
                        ");
                        $stmt->execute([
                            $resultado['data']['titulo_puesto'],
                            $resultado['data']['localidad'],
                            $resultado['data']['descripcion'],
                            $resultado['data']['tareas'],
                            $resultado['data']['requisitos'],
                            $resultado['data']['info_extra'],
                            $resultado['data']['como_postularse'],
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
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Autopub - Subir oferta laboral</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background: #f5f7fa; color: #1f2937; line-height: 1.6; padding: 20px; }
        .max-w { max-width: 720px; margin: 0 auto; }
        .card { background: #fff; border-radius: 12px; padding: 28px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); margin-bottom: 24px; }
        h1 { font-size: 1.5rem; margin-bottom: 8px; color: #111827; }
        h2 { font-size: 1.125rem; margin-top: 0; color: #374151; }
        p.subtitle { color: #6b7280; font-size: 0.95rem; margin-bottom: 20px; }
        label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.9rem; color: #374151; }
        input[type="file"] { width: 100%; padding: 10px; border: 2px dashed #d1d5db; border-radius: 8px; background: #f9fafb; cursor: pointer; font-size: 0.95rem; }
        input[type="file"]:hover { border-color: #2563eb; }
        button { background: #2563eb; color: #fff; border: none; padding: 12px 24px; border-radius: 8px; font-weight: 600; font-size: 1rem; cursor: pointer; margin-top: 12px; }
        button:hover { background: #1d4ed8; }
        button:disabled { opacity: 0.6; cursor: not-allowed; }
        .alerta { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 0.95rem; }
        .alerta.exito { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .alerta.error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .preview-img { max-width: 100%; max-height: 400px; border: 1px solid #e5e7eb; border-radius: 8px; margin-top: 12px; display: block; }
        .campo { margin-bottom: 14px; }
        input[type="text"], textarea { width: 100%; padding: 10px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 0.95rem; }
        textarea { min-height: 100px; resize: vertical; font-family: inherit; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        @media (max-width: 640px) { .grid-2 { grid-template-columns: 1fr; } }
        .btn-secundo { background: #6b7280; }
        .btn-secundo:hover { background: #4b5563; }
        a.btn { text-decoration: none; display: inline-block; }
    </style>
</head>
<body>
<div class="max-w">
    <div class="card">
        <h1>Subir foto de oferta laboral</h1>
        <p class="subtitle">Subí una imagen (flyer o foto del empleo) y el sistema leerá los datos con IA.</p>

        <?php if ($mensaje): ?>
            <div class="alerta <?= $tipoMensaje ?>"><?= htmlspecialchars($mensaje) ?></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <div class="campo">
                <label for="imagen">Seleccionar imagen</label>
                <input type="file" name="imagen" id="imagen" accept="image/*" required>
            </div>
            <button type="submit">Extraer datos con IA</button>
        </form>
    </div>

    <?php if ($ofertaExtraida && $ofertaId): ?>
    <div class="card">
        <h2>Datos extraídos (revisar antes de continuar)</h2>
        <p class="subtitle">Corregí cualquier dato que la IA haya leído mal. Los campos marcados son obligatorios.</p>

        <form method="POST" action="editar.php">
            <input type="hidden" name="oferta_id" value="<?= $ofertaId ?>">

            <div class="grid-2">
                <div class="campo">
                    <label>Puesto / Título</label>
                    <input type="text" name="titulo_puesto" value="<?= htmlspecialchars($ofertaExtraida['titulo_puesto']) ?>" required>
                </div>
                <div class="campo">
                    <label>Localidad</label>
                    <input type="text" name="localidad" value="<?= htmlspecialchars($ofertaExtraida['localidad']) ?>" required>
                </div>
            </div>

            <div class="campo">
                <label>Descripción</label>
                <textarea name="descripcion"><?= htmlspecialchars($ofertaExtraida['descripcion']) ?></textarea>
            </div>

            <div class="campo">
                <label>Tareas</label>
                <textarea name="tareas"><?= htmlspecialchars($ofertaExtraida['tareas']) ?></textarea>
            </div>

            <div class="campo">
                <label>Requisitos</label>
                <textarea name="requisitos"><?= htmlspecialchars($ofertaExtraida['requisitos']) ?></textarea>
            </div>

            <div class="campo">
                <label>Información extra</label>
                <textarea name="info_extra"><?= htmlspecialchars($ofertaExtraida['info_extra']) ?></textarea>
            </div>

            <div class="campo">
                <label>Cómo postularse</label>
                <textarea name="como_postularse"><?= htmlspecialchars($ofertaExtraida['como_postularse']) ?></textarea>
                <small style="color:#6b7280;">Este dato NO se mostrará en redes sociales, solo en el blog.</small>
            </div>

            <div style="margin-top: 20px;">
                <button type="submit" name="accion" value="guardar_y_editar">Guardar y seguir editando</button>
                <a href="generar.php?oferta_id=<?= $ofertaId ?>" class="btn">
                    <button type="button" style="background:#059669; border:none; padding:12px 24px; border-radius:8px; color:white; cursor:pointer; font-weight:600;">Generar artículo y redes</button>
                </a>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="card" style="margin-top: 24px;">
        <h2>Ofertas recientes</h2>
        <?php
        try {
            $pdo = db();
            $rows = $pdo->query("SELECT id, titulo_puesto, localidad, estado, fecha_creacion FROM ofertas_laborales ORDER BY id DESC LIMIT 8")->fetchAll();
            if ($rows): ?>
                <table style="width:100%; border-collapse:collapse; font-size:0.9rem;">
                    <thead>
                        <tr style="text-align:left; border-bottom:1px solid #e5e7eb;">
                            <th style="padding:8px;">ID</th>
                            <th style="padding:8px;">Puesto</th>
                            <th style="padding:8px;">Localidad</th>
                            <th style="padding:8px;">Estado</th>
                            <th style="padding:8px;">Fecha</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr style="border-bottom:1px solid #f3f4f6;">
                                <td style="padding:8px;"><?= $r['id'] ?></td>
                                <td style="padding:8px;"><?= htmlspecialchars($r['titulo_puesto']) ?></td>
                                <td style="padding:8px;"><?= htmlspecialchars($r['localidad']) ?></td>
                                <td style="padding:8px;"><span style="font-size:0.8rem; padding:2px 6px; border-radius:4px; background:#e0e7ff; color:#1d4ed8;"><?= htmlspecialchars($r['estado']) ?></span></td>
                                <td style="padding:8px; color:#6b7280;"><?= htmlspecialchars($r['fecha_creacion']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p style="color:#6b7280; font-size:0.9rem;">Aún no hay ofertas registradas.</p>
            <?php endif;
        } catch (PDOException $e) {
            echo '<p style="color:#991b1b;">Error cargando ofertas: ' . htmlspecialchars($e->getMessage()) . '</p>';
        }
        ?>
    </div>
</div>
</body>
</html>
