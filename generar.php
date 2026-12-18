<?php
// ============================================
// Autopub - Generar artículo SEO y piezas redes
// Etapa 2: Redacción IA + generación de imágenes
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/OpenRouterClient.php';
require_once __DIR__ . '/clases/ImageComposer.php';

$mensaje = '';
$tipoMensaje = '';
$ofertaId = filter_input(INPUT_GET, 'oferta_id', FILTER_VALIDATE_INT);
if (!$ofertaId) {
    $ofertaId = filter_input(INPUT_POST, 'oferta_id', FILTER_VALIDATE_INT);
}

if (!$ofertaId) {
    header('Location: index.php');
    exit;
}

// Cargar oferta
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
    $oferta = null;
}

// Si ya se generó antes, cargar datos existentes
$publicacion = null;
$piezas = [];
$imagenes = [];

if ($oferta) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM publicaciones_blog WHERE oferta_id = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$ofertaId]);
        $publicacion = $stmt->fetch();

        $stmt = $pdo->prepare("SELECT * FROM piezas_redes_sociales WHERE oferta_id = ?");
        $stmt->execute([$ofertaId]);
        $piezas = $stmt->fetchAll();

        // Rutas de imágenes esperadas
        $imagenes['portada'] = COVERS_DIR . '/' . $ofertaId . '_portada.jpg';
        $imagenes['facebook'] = SOCIAL_DIR . '/facebook/' . $ofertaId . '_facebook.jpg';
        $imagenes['instagram'] = SOCIAL_DIR . '/instagram/' . $ofertaId . '_instagram.jpg';
        $imagenes['linkedin'] = SOCIAL_DIR . '/linkedin/' . $ofertaId . '_linkedin.jpg';
    } catch (PDOException $e) {
        $mensaje = 'Error cargando publicaciones: ' . $e->getMessage();
        $tipoMensaje = 'error';
    }
}

// Procesar generación
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion']) && $oferta) {
    $accion = $_POST['accion'];

    if ($accion === 'generar_contenido') {
        // 1. Redactar con OpenRouter (modelo de texto)
        $cliente = new OpenRouterClient();
        $urlBlog = BLOG_URL . '?oferta=' . $ofertaId; // URL placeholder, se actualiza al publicar
        $resultado = $cliente->redactarContenido($oferta, $urlBlog);

        if (!$resultado['success']) {
            $mensaje = 'Error de IA generando contenido: ' . ($resultado['error'] ?? 'desconocido');
            $tipoMensaje = 'error';
        } else {
            $datosIA = $resultado['data'];

            // 2. Guardar publicación en BD
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    INSERT INTO publicaciones_blog
                    (oferta_id, titulo, resumen_seo, etiquetas, contenido_html, estado_blogger, intento_email)
                    VALUES (?, ?, ?, ?, ?, 'enviado', 1)
                ");
                $stmt->execute([
                    $ofertaId,
                    $datosIA['titulo_seo'],
                    $datosIA['resumen_seo'],
                    $datosIA['etiquetas'],
                    $datosIA['contenido_html'],
                ]);

                // Actualizar estado de la oferta
                $pdo->prepare("UPDATE ofertas_laborales SET estado = 'generado' WHERE id = ?")
                    ->execute([$ofertaId]);

                // 3. Generar copias para redes (una por plataforma)
                $copiaRedes = $datosIA['copia_redes'] ?? '';
                $plataformas = ['facebook', 'instagram', 'linkedin'];

                foreach ($plataformas as $plataforma) {
                    $textoCopia = $copiaRedes; // mismo texto base para todas (se puede personalizar después)
                    $archivoImagen = $ofertaId . '_' . $plataforma . '.jpg';

                    $pdo->prepare("
                        INSERT INTO piezas_redes_sociales
                        (oferta_id, plataforma, archivo_imagen, texto_copia, estado)
                        VALUES (?, ?, ?, ?, 'generado')
                    ")->execute([$ofertaId, $plataforma, $archivoImagen, $textoCopia]);
                }

                $pdo->commit();

                // 4. Generar imágenes con PHP GD
                $composer = new ImageComposer();
                $composer->generarTodas($oferta, $ofertaId);

                // Log
                $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                    ->execute(['generar_contenido', "Oferta #$ofertaId generada con IA e imágenes"]);

                $mensaje = 'Contenido e imágenes generados correctamente. Revisá en la vista previa.';
                $tipoMensaje = 'exito';

                // Recargar datos
                $stmt = $pdo->prepare("SELECT * FROM publicaciones_blog WHERE oferta_id = ? ORDER BY id DESC LIMIT 1");
                $stmt->execute([$ofertaId]);
                $publicacion = $stmt->fetch();

                $stmt = $pdo->prepare("SELECT * FROM piezas_redes_sociales WHERE oferta_id = ?");
                $stmt->execute([$ofertaId]);
                $piezas = $stmt->fetchAll();

            } catch (PDOException $e) {
                $pdo->rollBack();
                $mensaje = 'Error guardando en base de datos: ' . $e->getMessage();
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
    <title>Autopub - Generar oferta #<?= htmlspecialchars($ofertaId) ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background: #f5f7fa; color: #1f2937; line-height: 1.6; padding: 20px; }
        .max-w { max-width: 1000px; margin: 0 auto; }
        header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 16px; }
        h1 { font-size: 1.5rem; color: #111827; }
        .card { background: #fff; border-radius: 12px; padding: 24px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); margin-bottom: 24px; }
        .btn { padding: 10px 20px; border-radius: 8px; border: none; font-weight: 600; font-size: 0.95rem; cursor: pointer; text-decoration: none; display: inline-block; margin-right: 8px; margin-bottom: 8px; }
        .btn.primary { background: #2563eb; color: #fff; }
        .btn.primary:hover { background: #1d4ed8; }
        .btn.secondary { background: #6b7280; color: #fff; }
        .btn.secondary:hover { background: #4b5563; }
        .btn.success { background: #059669; color: #fff; }
        .btn.success:hover { background: #047857; }
        .btn.warning { background: #d97706; color: #fff; }
        .btn.warning:hover { background: #b45309; }
        .alerta { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 0.95rem; }
        .alerta.exito { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .alerta.error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.9rem; color: #374151; }
        input[type="text"], textarea { width: 100%; padding: 10px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 0.95rem; }
        textarea { min-height: 120px; resize: vertical; font-family: inherit; }
        .campo { margin-bottom: 16px; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        @media (max-width: 640px) { .grid-2 { grid-template-columns: 1fr; } }
        .imagen-preview { border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden; margin-bottom: 16px; max-width: 100%; }
        .imagen-preview img { width: 100%; height: auto; display: block; }
        .imagenes-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-top: 16px; }
        .imagen-card { border: 1px solid #e5e7eb; border-radius: 8px; padding: 12px; background: #fff; }
        .imagen-card img { width: 100%; height: auto; border-radius: 4px; margin-bottom: 8px; }
        .imagen-card h4 { font-size: 0.9rem; margin-bottom: 6px; color: #111827; }
        .imagen-card p { font-size: 0.85rem; color: #6b7280; }
        .etiquetas { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
        .etiqueta { background: #e0e7ff; color: #1d4ed8; padding: 4px 10px; border-radius: 20px; font-size: 0.85rem; }
        .badge { font-size: 0.75rem; padding: 2px 8px; border-radius: 4px; background: #e0e7ff; color: #1d4ed8; margin-left: 6px; }
        a { color: #2563eb; text-decoration: none; }
        a:hover { text-decoration: underline; }
        .small { font-size: 0.85rem; color: #6b7280; }
    </style>
</head>
<body>
<div class="max-w">
    <header>
        <div>
            <h1>Generar contenido</h1>
            <p class="small">Oferta #<?= htmlspecialchars($ofertaId) ?> - <?= htmlspecialchars($oferta['titulo_puesto'] ?? '') ?></p>
        </div>
        <div>
            <a href="index.php" class="btn secondary">Volver al listado</a>
            <?php if ($publicacion): ?>
                <a href="vista-previa.php?oferta_id=<?= $ofertaId ?>" class="btn success">Vista previa</a>
            <?php endif; ?>
        </div>
    </header>

    <?php if ($mensaje): ?>
        <div class="alerta <?= $tipoMensaje ?>"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <?php if ($oferta): ?>
    <div class="card">
        <form method="POST">
            <input type="hidden" name="oferta_id" value="<?= htmlspecialchars($ofertaId) ?>">
            <?php if (!$publicacion): ?>
                <button type="submit" name="accion" value="generar_contenido" class="btn primary">
                    Generar artículo SEO e imágenes con IA
                </button>
                <p class="small">Esto usará OpenRouter para redactar el artículo y PHP GD para crear las imágenes.</p>
            <?php else: ?>
                <p class="small">El contenido ya fue generado. Podés regenerarlo si querés.</p>
                <button type="submit" name="accion" value="generar_contenido" class="btn warning">
                    Regenerar contenido e imágenes
                </button>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($publicacion): ?>
    <div class="card">
        <h2>Artículo para el blog</h2>
        <div class="campo">
            <label>Título SEO</label>
            <input type="text" value="<?= htmlspecialchars($publicacion['titulo']) ?>" readonly>
        </div>
        <div class="campo">
            <label>Resumen SEO</label>
            <textarea readonly><?= htmlspecialchars($publicacion['resumen_seo']) ?></textarea>
        </div>
        <div class="campo">
            <label>Etiquetas</label>
            <div class="etiquetas">
                <?php
                $etiquetas = explode(',', $publicacion['etiquetas'] ?? '');
                foreach ($etiquetas as $et): $et = trim($et); if ($et === '') continue; ?>
                    <span class="etiqueta"><?= htmlspecialchars($et) ?></span>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="campo">
            <label>Contenido HTML</label>
            <textarea readonly rows="12"><?= htmlspecialchars($publicacion['contenido_html']) ?></textarea>
        </div>
    </div>

    <div class="card">
        <h2>Imágenes generadas</h2>
        <div class="imagenes-grid">
            <div class="imagen-card">
                <h4>Portada del blog</h4>
                <?php if (file_exists($imagenes['portada'])): ?>
                    <img src="<?= str_replace(APP_ROOT, APP_URL, $imagenes['portada']) ?>?v=<?= filemtime($imagenes['portada']) ?>" alt="Portada">
                <?php else: ?>
                    <div style="height:150px; background:#f3f4f6; border-radius:4px; display:flex; align-items:center; justify-content:center; color:#9ca3aa; font-size:0.85rem;">Sin generar</div>
                <?php endif; ?>
            </div>
            <?php foreach ($piezas as $pieza): ?>
                <div class="imagen-card">
                    <h4><?= ucfirst($pieza['plataforma']) ?></h4>
                    <?php
                    $rutaImg = SOCIAL_DIR . '/' . $pieza['plataforma'] . '/' . $pieza['archivo_imagen'];
                    $urlImg = str_replace(APP_ROOT, APP_URL, $rutaImg);
                    if (file_exists($rutaImg)): ?>
                        <img src="<?= $urlImg ?>?v=<?= filemtime($rutaImg) ?>" alt="<?= ucfirst($pieza['plataforma']) ?>">
                    <?php else: ?>
                        <div style="height:150px; background:#f3f4f6; border-radius:4px; display:flex; align-items:center; justify-content:center; color:#9ca3aa; font-size:0.85rem;">Sin generar</div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card">
        <h2>Copias para redes sociales</h2>
        <p class="small">Estos textos incluyen enlace al blog pero NO muestran cómo postularse ni datos de contacto.</p>
        <?php foreach ($piezas as $pieza): ?>
            <div class="campo">
                <label><?= ucfirst($pieza['plataforma']) ?></label>
                <textarea readonly rows="4"><?= htmlspecialchars($pieza['texto_copia']) ?></textarea>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($publicacion): ?>
        <div style="margin-top: 8px;">
            <a href="vista-previa.php?oferta_id=<?= $ofertaId ?>" class="btn success">Ir a vista previa y publicar</a>
        </div>
    <?php endif; ?>
    <?php endif; ?>
</div>
</body>
</html>
