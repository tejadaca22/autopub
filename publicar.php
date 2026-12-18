<?php
// ============================================
// Autopub - Publicar en Blogger por correo
// Etapa 3: Envío SMTP + obtención de URL publicada
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Mailer.php';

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
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Autopub - Publicar oferta #<?= htmlspecialchars($ofertaId) ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background: #f5f7fa; color: #1f2937; line-height: 1.6; padding: 20px; }
        .max-w { max-width: 800px; margin: 0 auto; }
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
        .alerta { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 0.95rem; }
        .alerta.exito { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .alerta.error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .campo { margin-bottom: 16px; }
        label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.9rem; color: #374151; }
        input[type="text"], textarea { width: 100%; padding: 10px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 0.95rem; }
        textarea { min-height: 120px; resize: vertical; font-family: inherit; }
        .small { font-size: 0.85rem; color: #6b7280; }
        .badge { font-size: 0.75rem; padding: 2px 8px; border-radius: 4px; background: #e0e7ff; color: #1d4ed8; margin-left: 6px; }
        a { color: #2563eb; text-decoration: none; }
        a:hover { text-decoration: underline; }
    </style>
</head>
<body>
<div class="max-w">
    <header>
        <div>
            <h1>Publicar en Blogger</h1>
            <p class="small">Oferta #<?= htmlspecialchars($ofertaId) ?> - <?= htmlspecialchars($oferta['titulo_puesto'] ?? '') ?></p>
        </div>
        <div>
            <a href="index.php" class="btn secondary">Volver al listado</a>
        </div>
    </header>

    <?php if ($mensaje): ?>
        <div class="alerta <?= $tipoMensaje ?>"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <?php if ($oferta && $publicacion): ?>
    <div class="card">
        <h2>Resumen de publicación</h2>
        <div class="campo">
            <label>Título del artículo</label>
            <input type="text" value="<?= htmlspecialchars($publicacion['titulo']) ?>" readonly>
        </div>
        <div class="campo">
            <label>Destinatario (Blogger)</label>
            <input type="text" value="<?= htmlspecialchars(BLOGGER_EMAIL_SECRETO) ?>" readonly>
            <p class="small">Se envía por SMTP a la dirección secreta de Blogger configurada en .env</p>
        </div>
        <div class="campo">
            <label>Portada adjunta</label>
            <span><?= file_exists(COVERS_DIR . '/' . $ofertaId . '_portada.jpg') ? 'Sí (portada.jpg)' : 'No encontrada' ?></span>
        </div>
    </div>

    <div class="card">
        <h2>Vista rápida del contenido</h2>
        <div style="border:1px solid #e5e7eb; border-radius:6px; padding:16px; background:#fafafa; max-height:300px; overflow-y:auto; font-size:0.9rem;">
            <?= $publicacion['contenido_html'] ?>
        </div>
    </div>

    <?php if (empty($oferta['url_blog'])): ?>
        <form method="POST" onsubmit="return confirm('¿Confirmás publicar este artículo en Blogger? Se enviará por correo electrónico.')">
            <input type="hidden" name="oferta_id" value="<?= htmlspecialchars($ofertaId) ?>">
            <button type="submit" class="btn success">Publicar en Blogger ahora</button>
        </form>
    <?php else: ?>
        <div class="alerta exito">
            <strong>¡Publicado!</strong><br>
            URL: <a href="<?= htmlspecialchars($oferta['url_blog']) ?>" target="_blank"><?= htmlspecialchars($oferta['url_blog']) ?></a>
        </div>
        <div style="margin-top: 16px;">
            <a href="descargar.php?oferta_id=<?= $ofertaId ?>" class="btn primary">Descargar paquete (ZIP + CSV)</a>
        </div>
    <?php endif; ?>
    <?php endif; ?>
</div>
</body>
</html>
