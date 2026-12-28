<?php
// ============================================
// Autopub - Vista previa antes de publicar
// Etapa 2: Revisar artículo + imágenes antes de Blogger
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Auth.php';
auth_requerir_login();
require_once __DIR__ . '/clases/Ui.php';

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

    // Piezas redes (última por plataforma, evita duplicados si se regeneró)
    $stmt = $pdo->prepare("
        SELECT p.* FROM piezas_redes_sociales p
        INNER JOIN (
            SELECT plataforma, MAX(id) AS max_id
            FROM piezas_redes_sociales WHERE oferta_id = ?
            GROUP BY plataforma
        ) ult ON p.id = ult.max_id
        ORDER BY p.id
    ");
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
    $publicacion = null;
    $piezas = [];
    $imagenes = [];
}

$accionesHeader = '<a href="index.php" class="btn">← Volver al listado</a>';
if (!empty($publicacion) && $oferta && empty($oferta['url_blog'])) {
    $accionesHeader .= '<a href="publicar.php?oferta_id=' . h($ofertaId) . '" class="btn btn-primary">Publicar en Blogger</a>';
}
ui_start(
    'Autopub · Vista previa oferta #' . $ofertaId,
    'index',
    'Autopub // Control de calidad',
    'Vista previa #' . $ofertaId,
    $oferta ? h($oferta['titulo_puesto'] ?? '') : '',
    $accionesHeader
);
?>

<?php if ($mensaje): ?>
    <div class="alert <?= $tipoMensaje === 'exito' ? 'success' : 'error' ?>"><?= h($mensaje) ?></div>
<?php endif; ?>

<?php if ($oferta && $publicacion): ?>
    <section class="panel" style="--d:.05s">
        <div class="panel-head">
            <h2 class="panel-title">Artículo para el blog</h2>
            <span class="panel-meta">Borrador SEO</span>
        </div>

        <div class="field">
            <span class="label">Título</span>
            <div class="cell-title" style="font-size:1.25rem; letter-spacing:-.015em; line-height:1.3;"><?= h($publicacion['titulo']) ?></div>
        </div>
        <div class="field">
            <span class="label">Resumen SEO</span>
            <p style="margin:0; color:var(--muted); font-size:.92rem;"><?= h($publicacion['resumen_seo']) ?></p>
        </div>
        <div class="field">
            <span class="label">Etiquetas</span>
            <div class="tags">
                <?php
                $etiquetas = explode(',', $publicacion['etiquetas'] ?? '');
                foreach ($etiquetas as $et):
                    $et = trim($et);
                    if ($et === '') continue; ?>
                    <span class="tag"><?= h($et) ?></span>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="field" style="margin-bottom:0;">
            <span class="label">Vista previa del contenido</span>
            <div class="prose"><?= $publicacion['contenido_html'] ?></div>
        </div>
    </section>

    <section class="panel" style="--d:.11s">
        <div class="panel-head">
            <h2 class="panel-title">Imágenes</h2>
            <span class="panel-meta">Portada + redes</span>
        </div>
        <div class="media-grid">
            <figure class="media-card">
                <div class="img-frame">
                    <?php if (file_exists($imagenes['portada'])): ?>
                        <img src="<?= h(str_replace(APP_ROOT, APP_URL, $imagenes['portada'])) ?>?v=<?= filemtime($imagenes['portada']) ?>" alt="Portada del blog" loading="lazy">
                    <?php else: ?>
                        <div class="media-empty">Sin generar</div>
                    <?php endif; ?>
                </div>
                <figcaption><span>Portada</span><span>Blog</span></figcaption>
            </figure>
            <?php foreach ($piezas as $pieza): ?>
                <?php
                $rutaImg = SOCIAL_DIR . '/' . $pieza['plataforma'] . '/' . $pieza['archivo_imagen'];
                $urlImg = str_replace(APP_ROOT, APP_URL, $rutaImg);
                ?>
                <figure class="media-card">
                    <div class="img-frame">
                        <?php if (file_exists($rutaImg)): ?>
                            <img src="<?= h($urlImg) ?>?v=<?= filemtime($rutaImg) ?>" alt="<?= h(ucfirst($pieza['plataforma'])) ?>" loading="lazy">
                        <?php else: ?>
                            <div class="media-empty">Sin generar</div>
                        <?php endif; ?>
                    </div>
                    <figcaption><span><?= h(ucfirst($pieza['plataforma'])) ?></span><span>Redes</span></figcaption>
                </figure>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="panel" style="--d:.17s">
        <div class="panel-head">
            <h2 class="panel-title">Copias para redes sociales</h2>
            <span class="panel-meta">Sin contacto ni postulación</span>
        </div>
        <p class="panel-lead">Estos textos incluyen enlace al blog pero NO muestran cómo postularse ni datos de contacto.</p>
        <?php foreach ($piezas as $i => $pieza): ?>
            <div class="field"<?= $i === array_key_last($piezas) ? ' style="margin-bottom:0;"' : '' ?>>
                <label class="label" for="copia_<?= h($pieza['id']) ?>"><?= h(ucfirst($pieza['plataforma'])) ?></label>
                <textarea id="copia_<?= h($pieza['id']) ?>" readonly rows="4"><?= h($pieza['texto_copia']) ?></textarea>
            </div>
        <?php endforeach; ?>
    </section>

    <?php if (empty($oferta['url_blog'])): ?>
        <section class="action-panel" style="--d:.23s">
            <div>
                <h2>Todo listo para publicar</h2>
                <p>Se envía el artículo por correo a Blogger; al confirmarse se obtiene la URL pública y se inyecta en las copias de redes.</p>
            </div>
            <a href="publicar.php?oferta_id=<?= h($ofertaId) ?>" class="btn btn-primary btn-lg">Publicar en Blogger <span aria-hidden="true">→</span></a>
        </section>
    <?php else: ?>
        <div class="alert success">Ya publicado en el blog: <a href="<?= h($oferta['url_blog']) ?>" target="_blank" rel="noopener"><?= h($oferta['url_blog']) ?></a></div>
    <?php endif; ?>
<?php endif; ?>
<?php ui_end(); ?>
