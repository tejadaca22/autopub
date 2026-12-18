<?php
// ============================================
// Autopub - Generar artículo SEO y piezas redes
// Etapa 2: Redacción IA + generación de imágenes
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/OpenRouterClient.php';
require_once __DIR__ . '/clases/ImageComposer.php';
require_once __DIR__ . '/clases/Ui.php';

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

$accionesHeader = '<a href="index.php" class="btn">← Volver al listado</a>';
if ($publicacion) {
    $accionesHeader .= '<a href="vista-previa.php?oferta_id=' . h($ofertaId) . '" class="btn btn-primary">Vista previa</a>';
}
ui_start(
    'Autopub · Generar oferta #' . $ofertaId,
    'index',
    'Autopub // Producción',
    'Generar contenido',
    'Oferta <strong>#' . h($ofertaId) . '</strong> · ' . h($oferta['titulo_puesto'] ?? ''),
    $accionesHeader
);
?>

<?php if ($mensaje): ?>
    <div class="alert <?= $tipoMensaje === 'exito' ? 'success' : 'error' ?>"><?= h($mensaje) ?></div>
<?php endif; ?>

<?php if ($oferta): ?>
    <section class="action-panel" style="--d:.05s">
        <div>
            <?php if (!$publicacion): ?>
                <h2>Listo para redactar</h2>
                <p>OpenRouter escribe el artículo SEO y las copias para redes; PHP GD compone la portada y las tres piezas sociales.</p>
            <?php else: ?>
                <h2>Contenido generado</h2>
                <p>El artículo y las imágenes ya existen. Regenerar reemplaza el contenido actual por uno nuevo.</p>
            <?php endif; ?>
        </div>
        <form method="POST">
            <input type="hidden" name="oferta_id" value="<?= h($ofertaId) ?>">
            <?php if (!$publicacion): ?>
                <button type="submit" name="accion" value="generar_contenido" class="btn btn-primary btn-lg">Generar artículo SEO e imágenes <span aria-hidden="true">→</span></button>
            <?php else: ?>
                <button type="submit" name="accion" value="generar_contenido" class="btn btn-warn" onclick="return confirm('¿Regenerar el contenido y las imágenes? Se reemplaza lo actual.')">Regenerar contenido e imágenes</button>
            <?php endif; ?>
        </form>
    </section>

    <?php if ($publicacion): ?>
    <section class="panel" style="--d:.1s">
        <div class="panel-head">
            <h2 class="panel-title">Artículo para el blog</h2>
            <span class="panel-meta">SEO · HTML</span>
        </div>

        <div class="field">
            <label class="label" for="titulo_seo">Título SEO</label>
            <input class="input" type="text" id="titulo_seo" value="<?= h($publicacion['titulo']) ?>" readonly>
        </div>
        <div class="field">
            <label class="label" for="resumen_seo">Resumen SEO</label>
            <textarea id="resumen_seo" rows="3" readonly><?= h($publicacion['resumen_seo']) ?></textarea>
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
            <label class="label" for="contenido_html">Contenido HTML</label>
            <textarea class="code-area" id="contenido_html" readonly rows="12"><?= h($publicacion['contenido_html']) ?></textarea>
        </div>
    </section>

    <section class="panel" style="--d:.16s">
        <div class="panel-head">
            <h2 class="panel-title">Imágenes generadas</h2>
            <span class="panel-meta">PHP GD</span>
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

    <section class="panel" style="--d:.22s">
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

    <div class="form-actions">
        <a href="vista-previa.php?oferta_id=<?= h($ofertaId) ?>" class="btn btn-primary btn-lg">Ir a vista previa y publicar <span aria-hidden="true">→</span></a>
    </div>
    <?php endif; ?>
<?php endif; ?>
<?php ui_end(); ?>
