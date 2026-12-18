<?php
// ============================================
// Autopub - Vista previa antes de publicar
// Etapa 2: Revisar artículo + imágenes antes de Blogger
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';

$mensaje = '';
$tipoMensaje = '';
$ofertaId = filter_input(INPUT_GET, 'oferta_id', FILTER_VALIDATE_INT);

if (!$ofertaId) {
    header('Location: index.php');
    exit;
}

try {
    $pdo = db();

    // Oferta
    $stmt = $pdo->prepare("SELECT * FROM ofertas_laborales WHERE id = ?");
    $stmt->execute([$ofertaId]);
    $oferta = $stmt->fetch();
    if (!$oferta) {
        header('Location: index.php?msg=oferta_no_encontrada');
        exit;
    }

    // Publicación
    $stmt = $pdo->prepare("SELECT * FROM publicaciones_blog WHERE oferta_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$ofertaId]);
    $publicacion = $stmt->fetch();

    // Piezas redes
    $stmt = $pdo->prepare("SELECT * FROM piezas_redes_sociales WHERE oferta_id = ?");
    $stmt->execute([$ofertaId]);
    $piezas = $stmt->fetchAll();

    // Rutas de imágenes
    $imagenes = [
        'portada'   => COVERS_DIR . '/' . $ofertaId . '_portada.jpg',
        'facebook'  => SOCIAL_DIR . '/facebook/' . $ofertaId . '_facebook.jpg',
        'instagram' => SOCIAL_DIR . '/instagram/' . $ofertaId . '_instagram.jpg',
        'linkedin'  => SOCIAL_DIR . '/linkedin/' . $ofertaId . '_linkedin.jpg',
    ];

} catch (PDOException $e) {
    $mensaje = 'Error cargando datos: ' . $e->getMessage();
    $tipoMensaje = 'error';
    $oferta = null;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Autopub - Vista previa oferta #<?= htmlspecialchars($ofertaId) ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background: #f5f7fa; color: #1f2937; line-height: 1.6; padding: 20px; }
        .max-w { max-width: 1100px; margin: 0 auto; }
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
        textarea { width: 100%; padding: 10px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 0.95rem; resize: vertical; font-family: inherit; }
        .campo { margin-bottom: 16px; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .grid-3 { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 16px; }
        @media (max-width: 640px) { .grid-2, .grid-3 { grid-template-columns: 1fr; } }
        .imagen-preview { border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden; margin-bottom: 12px; }
        .imagen-preview img { width: 100%; height: auto; display: block; }
        .imagen-card { border: 1px solid #e5e7eb; border-radius: 8px; padding: 12px; background: #fff; }
        .imagen-card img { width: 100%; height: auto; border-radius: 4px; margin-bottom: 8px; }
        .imagen-card h4 { font-size: 0.9rem; margin-bottom: 6px; color: #111827; }
        .etiquetas { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
        .etiqueta { background: #e0e7ff; color: #1d4ed8; padding: 4px 10px; border-radius: 20px; font-size: 0.85rem; }
        .badge { font-size: 0.75rem; padding: 2px 8px; border-radius: 4px; background: #e0e7ff; color: #1d4ed8; margin-left: 6px; }
        .html-preview { border: 1px solid #e5e7eb; border-radius: 6px; padding: 16px; background: #fafafa; max-height: 400px; overflow-y: auto; font-size: 0.9rem; }
        .html-preview h1 { font-size: 1.4rem; margin-bottom: 12px; }
        .html-preview h2 { font-size: 1.2rem; margin-top: 16px; margin-bottom: 8px; }
        .html-preview p { margin-bottom: 12px; }
        .html-preview ul { margin-bottom: 12px; padding-left: 20px; }
        .small { font-size: 0.85rem; color: #6b7280; }
        a { color: #2563eb; text-decoration: none; }
        a:hover { text-decoration: underline; }
    </style>
</head>
<body>
<div class="max-w">
    <header>
        <div>
            <h1>Vista previa</h1>
            <p class="small">Oferta #<?= htmlspecialchars($ofertaId) ?> - <?= htmlspecialchars($oferta['titulo_puesto'] ?? '') ?></p>
        </div>
        <div>
            <a href="index.php" class="btn secondary">Volver al listado</a>
            <?php if ($publicacion && !$oferta['url_blog']): ?>
                <a href="publicar.php?oferta_id=<?= $ofertaId ?>" class="btn success">Publicar en Blogger</a>
            <?php endif; ?>
        </div>
    </header>

    <?php if ($mensaje): ?>
        <div class="alerta <?= $tipoMensaje ?>"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <?php if ($oferta && $publicacion): ?>
    <div class="card">
        <h2>Artículo para el blog</h2>
        <div class="campo">
            <label>Título</label>
            <div style="font-size:1.2rem; font-weight:600;"><?= htmlspecialchars($publicacion['titulo']) ?></div>
        </div>
        <div class="campo">
            <label>Resumen SEO</label>
            <div style="color:#6b7280;"><?= htmlspecialchars($publicacion['resumen_seo']) ?></div>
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
            <label>Vista previa del contenido</label>
            <div class="html-preview"><?= $publicacion['contenido_html'] ?></div>
        </div>
    </div>

    <div class="card">
        <h2>Imágenes</h2>
        <div class="grid-3">
            <div class="imagen-card">
                <h4>Portada del blog</h4>
                <div class="imagen-preview">
                    <?php if (file_exists($imagenes['portada'])): ?>
                        <img src="<?= str_replace(APP_ROOT, APP_URL, $imagenes['portada']) ?>?v=<?= filemtime($imagenes['portada']) ?>" alt="Portada">
                    <?php else: ?>
                        <div style="height:200px; background:#f3f4f6; border-radius:4px; display:flex; align-items:center; justify-content:center; color:#9ca3aa; font-size:0.85rem;">Sin generar</div>
                    <?php endif; ?>
                </div>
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
                        <div style="height:200px; background:#f3f4f6; border-radius:4px; display:flex; align-items:center; justify-content:center; color:#9ca3aa; font-size:0.85rem;">Sin generar</div>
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
                <textarea readonly rows="5"><?= htmlspecialchars($pieza['texto_copia']) ?></textarea>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if (!$oferta['url_blog']): ?>
        <div style="margin-top: 8px;">
            <a href="publicar.php?oferta_id=<?= $ofertaId ?>" class="btn success">Publicar en Blogger</a>
        </div>
    <?php else: ?>
        <div class="alerta exito">Ya publicado en el blog: <a href="<?= htmlspecialchars($oferta['url_blog']) ?>" target="_blank"><?= htmlspecialchars($oferta['url_blog']) ?></a></div>
    <?php endif; ?>
    <?php endif; ?>
</div>
</body>
</html>
