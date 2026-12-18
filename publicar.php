<?php
// ============================================
// Autopub - Publicar en Blogger por correo
// Etapa 3: Envío SMTP + obtención de URL publicada
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Mailer.php';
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
    if (!$publicacion) {
        header('Location: generar.php?oferta_id=' . $ofertaId . '&msg=sin_contenido');
        exit;
    }

    // Ya publicada?
    if (!empty($oferta['url_blog'])) {
        header('Location: index.php?msg=ya_publicada');
        exit;
    }

} catch (PDOException $e) {
    $mensaje = 'Error cargando datos: ' . $e->getMessage();
    $tipoMensaje = 'error';
    $oferta = null;
    $publicacion = null;
}

// Procesar publicación
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $oferta && $publicacion) {

    $mailer = new Mailer();
    $asunto = $publicacion['titulo'];
    $html   = $publicacion['contenido_html'];

    // Adjuntar portada si existe
    $adjuntos = [];
    $portada = COVERS_DIR . '/' . $ofertaId . '_portada.jpg';
    if (file_exists($portada)) {
        $adjuntos[] = [
            'ruta'  => $portada,
            'nombre'=> 'portada.jpg',
            'mime'  => 'image/jpeg',
        ];
    }

    $resultado = $mailer->enviar(BLOGGER_EMAIL_SECRETO, $asunto, $html, $adjuntos);

    if (!$resultado['success']) {
        $mensaje = 'Error enviando a Blogger: ' . ($resultado['error'] ?? 'desconocido');
        $tipoMensaje = 'error';

        // Registrar intento fallido
        try {
            $pdo->prepare("UPDATE publicaciones_blog SET estado_blogger = 'error', intento_email = intento_email + 1 WHERE oferta_id = ?")
                ->execute([$ofertaId]);
            $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                ->execute(['publicar_error', "Oferta #$ofertaId: " . ($resultado['error'] ?? 'desconocido')]);
        } catch (PDOException $e) {
            // ignorar
        }
    } else {
        // Éxito al enviar. Ahora obtener la URL del post publicado desde el feed de Blogger.
        $urlPublicada = '';
        $feedUrl = BLOG_FEED_URL . '?max-results=3';

        try {
            $xml = simplexml_load_file($feedUrl);
            if ($xml) {
                $ns = $xml->getNamespaces(true);
                // Buscar el primer entry (el más reciente)
                foreach ($xml->entry as $entry) {
                    $tituloFeed = (string)$entry->title;
                    // Comparar título para confirmar que es nuestro post (opcional, por si hay otros posts recientes)
                    if (strpos($tituloFeed, $publicacion['titulo']) !== false || true) {
                        foreach ($entry->link as $link) {
                            $attrs = $link->attributes();
                            if ((string)$attrs['rel'] === 'alternate' && (string)$attrs['type'] === 'text/html') {
                                $urlPublicada = (string)$attrs['href'];
                                break 2;
                            }
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            // No se pudo leer el feed, se continuará sin URL
        }

        try {
            $pdo->beginTransaction();

            // Actualizar oferta con URL y estado
            $pdo->prepare("
                UPDATE ofertas_laborales
                SET url_blog = ?, estado = 'publicado', fecha_publicacion = NOW()
                WHERE id = ?
            ")->execute([$urlPublicada, $ofertaId]);

            // Actualizar publicación
            $pdo->prepare("
                UPDATE publicaciones_blog
                SET estado_blogger = 'publicado', url_publicado = ?
                WHERE oferta_id = ?
            ")->execute([$urlPublicada, $ofertaId]);

            // Inyectar URL real del blog en las copias de redes sociales
            // (reemplazar el placeholder [ENLACE_AL_BLOG] si existe, o agregar al final)
            $stmt = $pdo->prepare("SELECT * FROM piezas_redes_sociales WHERE oferta_id = ?");
            $stmt->execute([$ofertaId]);
            $piezas = $stmt->fetchAll();

            $updatePieza = $pdo->prepare("
                UPDATE piezas_redes_sociales
                SET texto_copia = ?, estado = 'enviado_make'
                WHERE id = ?
            ");

            foreach ($piezas as $pieza) {
                $texto = $pieza['texto_copia'];
                // Reemplazar placeholder si lo tiene
                $texto = str_replace('[ENLACE_AL_BLOG]', $urlPublicada, $texto);
                // Si no tiene placeholder y no termina con la URL, agregar al final
                if (strpos($texto, $urlPublicada) === false) {
                    $texto = rtrim($texto) . ' ' . $urlPublicada;
                }
                $updatePieza->execute([$texto, $pieza['id']]);
            }

            // Log
            $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                ->execute(['publicar_exito', "Oferta #$ofertaId publicada en Blogger: $urlPublicada"]);

            $pdo->commit();

            $mensaje = 'Artículo enviado a Blogger correctamente.' . ($urlPublicada ? ' URL obtenida: ' . $urlPublicada : '');
            $tipoMensaje = 'exito';

            // Recargar oferta para mostrar URL
            $stmt = $pdo->prepare("SELECT * FROM ofertas_laborales WHERE id = ?");
            $stmt->execute([$ofertaId]);
            $oferta = $stmt->fetch();

        } catch (PDOException $e) {
            $pdo->rollBack();
            $mensaje = 'Error guardando la publicación: ' . $e->getMessage();
            $tipoMensaje = 'error';
        }
    }
}
$accionesHeader = '<a href="index.php" class="btn">← Volver al listado</a>';
ui_start(
    'Autopub · Publicar oferta #' . $ofertaId,
    'index',
    'Autopub // Distribución',
    'Publicar en Blogger',
    'Oferta <strong>#' . h($ofertaId) . '</strong> · ' . h($oferta['titulo_puesto'] ?? ''),
    $accionesHeader
);
?>

<?php if ($mensaje): ?>
    <div class="alert <?= $tipoMensaje === 'exito' ? 'success' : 'error' ?>"><?= h($mensaje) ?></div>
<?php endif; ?>

<?php if ($oferta && $publicacion): ?>
    <section class="panel" style="--d:.05s">
        <div class="panel-head">
            <h2 class="panel-title">Resumen de publicación</h2>
            <span class="panel-meta">SMTP → Blogger</span>
        </div>
        <dl class="kv">
            <div class="kv-row">
                <dt>Título del artículo</dt>
                <dd><?= h($publicacion['titulo']) ?></dd>
            </div>
            <div class="kv-row">
                <dt>Destinatario</dt>
                <dd class="mono"><?= h(BLOGGER_EMAIL_SECRETO) ?></dd>
            </div>
            <div class="kv-row">
                <dt>Portada adjunta</dt>
                <dd>
                    <?php if (file_exists(COVERS_DIR . '/' . $ofertaId . '_portada.jpg')): ?>
                        <?= ui_badge('publicado', 'portada.jpg lista') ?>
                    <?php else: ?>
                        <?= ui_badge('error', 'no encontrada') ?>
                    <?php endif; ?>
                </dd>
            </div>
        </dl>
        <p class="hint">Se envía por SMTP a la dirección secreta de Blogger configurada en el .env.</p>
    </section>

    <section class="panel" style="--d:.11s">
        <div class="panel-head">
            <h2 class="panel-title">Vista rápida del contenido</h2>
            <span class="panel-meta">HTML</span>
        </div>
        <div class="prose"><?= $publicacion['contenido_html'] ?></div>
    </section>

    <?php if (empty($oferta['url_blog'])): ?>
        <section class="action-panel" style="--d:.17s">
            <div>
                <h2>Confirmar publicación</h2>
                <p>Se enviará el artículo a Blogger por correo electrónico. Después se obtiene la URL pública desde el feed del blog.</p>
            </div>
            <form method="POST" onsubmit="return confirm('¿Confirmás publicar este artículo en Blogger? Se enviará por correo electrónico.')">
                <input type="hidden" name="oferta_id" value="<?= h($ofertaId) ?>">
                <button type="submit" class="btn btn-primary btn-lg">Publicar en Blogger ahora <span aria-hidden="true">→</span></button>
            </form>
        </section>
    <?php else: ?>
        <div class="alert success">
            <div>
                <strong>¡Publicado!</strong><br>
                URL: <a href="<?= h($oferta['url_blog']) ?>" target="_blank" rel="noopener"><?= h($oferta['url_blog']) ?></a>
            </div>
        </div>
        <div class="form-actions">
            <a href="descargar.php?oferta_id=<?= h($ofertaId) ?>" class="btn btn-primary">Descargar paquete (ZIP + CSV)</a>
            <a href="vista-previa.php?oferta_id=<?= h($ofertaId) ?>" class="btn">Ver vista previa</a>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php ui_end(); ?>
