<?php
// ============================================
// Autopub - Publicar en Blogger por correo
// Etapa 3: Envío SMTP + obtención de URL publicada
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Auth.php';
auth_requerir_login();
require_once __DIR__ . '/clases/Mailer.php';
require_once __DIR__ . '/clases/Ui.php';

$mensaje = '';
$tipoMensaje = '';

/**
 * Descarga el feed de Blogger (cURL con fallback a file_get_contents).
 */
function autopub_descargar_feed(string $url): string
{
    $contenido = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_USERAGENT      => 'Autopub/1.0',
        ]);
        $res = curl_exec($ch);
        if (is_string($res)) {
            $contenido = $res;
        }
        curl_close($ch);
    }
    if ($contenido === '' && ini_get('allow_url_fopen')) {
        $ctx = stream_context_create([
            'http' => ['timeout' => 15, 'user_agent' => 'Autopub/1.0'],
        ]);
        $res = @file_get_contents($url, false, $ctx);
        if (is_string($res)) {
            $contenido = $res;
        }
    }
    return $contenido;
}

function autopub_normalizar_titulo(string $texto): string
{
    $texto = html_entity_decode(strip_tags($texto), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $texto = preg_replace('/\s+/u', ' ', $texto) ?? $texto;
    $texto = trim($texto);
    return function_exists('mb_strtolower') ? mb_strtolower($texto, 'UTF-8') : strtolower($texto);
}

/**
 * Busca en el feed la entrada cuyo título coincide con el artículo enviado.
 * Devuelve '' si todavía no aparece (Blogger puede tardar unos segundos).
 */
function autopub_buscar_url_publicada(string $tituloBuscado): string
{
    $urlFeed = BLOG_FEED_URL . (str_contains(BLOG_FEED_URL, '?') ? '&' : '?') . 'max-results=5';
    $xmlStr = autopub_descargar_feed($urlFeed);
    if ($xmlStr === '') {
        return '';
    }

    $erroresPrevios = libxml_use_internal_errors(true);
    $xml = simplexml_load_string($xmlStr);
    libxml_clear_errors();
    libxml_use_internal_errors($erroresPrevios);
    if ($xml === false) {
        return '';
    }

    $buscado = autopub_normalizar_titulo($tituloBuscado);
    if ($buscado === '') {
        return '';
    }

    foreach ($xml->entry as $entry) {
        $titulo = autopub_normalizar_titulo((string)$entry->title);
        $coincide = $titulo === $buscado
            || str_contains($titulo, $buscado)
            || str_contains($buscado, $titulo);
        if (!$coincide) {
            continue;
        }
        foreach ($entry->link as $link) {
            $attrs = $link->attributes();
            $rel = (string)($attrs['rel'] ?? '');
            $href = (string)($attrs['href'] ?? '');
            if (($rel === '' || $rel === 'alternate') && $href !== '') {
                return $href;
            }
        }
    }
    return '';
}

/**
 * Reemplaza el placeholder del enlace en las copias de redes por la URL real.
 * También cubre el placeholder viejo "[BLOG_URL?oferta=ID]".
 */
function autopub_inyectar_url_piezas(PDO $pdo, int $ofertaId, string $urlPublicada): void
{
    if ($urlPublicada === '') {
        return;
    }
    $legacy = BLOG_URL . '?oferta=' . $ofertaId;
    $marcadores = ['[ENLACE_AL_BLOG]', '[' . $legacy . ']', $legacy];

    $stmt = $pdo->prepare("SELECT id, texto_copia FROM piezas_redes_sociales WHERE oferta_id = ?");
    $stmt->execute([$ofertaId]);
    $piezas = $stmt->fetchAll();

    $update = $pdo->prepare("
        UPDATE piezas_redes_sociales
        SET texto_copia = ?, estado = 'enviado_make'
        WHERE id = ?
    ");

    foreach ($piezas as $pieza) {
        $texto = (string)$pieza['texto_copia'];
        $texto = str_replace($marcadores, $urlPublicada, $texto);
        if (strpos($texto, $urlPublicada) === false) {
            $texto = rtrim($texto) . ' ' . $urlPublicada;
        }
        $update->execute([$texto, $pieza['id']]);
    }
}

/**
 * Guarda la URL publicada en publicación y copias de redes (dentro de la transacción actual).
 */
function autopub_guardar_url_publicada(PDO $pdo, int $ofertaId, string $urlPublicada): void
{
    $pdo->prepare("UPDATE publicaciones_blog SET url_publicado = ? WHERE oferta_id = ?")
        ->execute([$urlPublicada, $ofertaId]);
    autopub_inyectar_url_piezas($pdo, $ofertaId, $urlPublicada);
}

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

    // Ya publicada con URL?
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

// Reintentar obtener la URL desde el feed si el correo ya se envió antes
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['reintentar']) && $oferta && $publicacion
    && $publicacion['estado_blogger'] === 'publicado' && empty($oferta['url_blog'])) {

    $urlEncontrada = autopub_buscar_url_publicada((string)$publicacion['titulo']);
    if ($urlEncontrada !== '') {
        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE ofertas_laborales SET url_blog = ?, estado = 'publicado' WHERE id = ?")
                ->execute([$urlEncontrada, $ofertaId]);
            autopub_guardar_url_publicada($pdo, $ofertaId, $urlEncontrada);
            $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                ->execute(['publicar_exito', "Oferta #$ofertaId URL obtenida tras reintento: $urlEncontrada"]);
            $pdo->commit();

            $mensaje = 'URL obtenida: ' . $urlEncontrada;
            $tipoMensaje = 'exito';

            $stmt = $pdo->prepare("SELECT * FROM ofertas_laborales WHERE id = ?");
            $stmt->execute([$ofertaId]);
            $oferta = $stmt->fetch();
            $stmt = $pdo->prepare("SELECT * FROM publicaciones_blog WHERE oferta_id = ? ORDER BY id DESC LIMIT 1");
            $stmt->execute([$ofertaId]);
            $publicacion = $stmt->fetch();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $mensaje = 'Error guardando la URL: ' . $e->getMessage();
            $tipoMensaje = 'error';
        }
    } else {
        $mensaje = 'La entrada todavía no aparece en el feed del blog. Esperá unos segundos y reintentá.';
        $tipoMensaje = 'error';
    }
}

// Procesar publicación
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $oferta && $publicacion) {
    if ($publicacion['estado_blogger'] === 'publicado') {
        // Ya se envió el correo antes: no reenviar (evita publicaciones duplicadas)
        $mensaje = 'Este artículo ya fue enviado a Blogger. Si falta la URL, usá "Reintentar obtener URL".';
        $tipoMensaje = 'error';
    } else {
        $mailer = new Mailer();
        $asunto = $publicacion['titulo'];
        $html   = $publicacion['contenido_html'];

        // Adjuntar portada si existe
        $adjuntos = [];
        $portada = COVERS_DIR . '/' . $ofertaId . '_portada.jpg';
        if (file_exists($portada)) {
            $adjuntos[] = [
                'ruta'   => $portada,
                'nombre' => 'portada.jpg',
                'mime'   => 'image/jpeg',
            ];
        }

        $resultado = $mailer->enviar(BLOGGER_EMAIL_SECRETO, $asunto, (string)$html, $adjuntos);

        if (!$resultado['success']) {
            $mensaje = 'Error enviando a Blogger: ' . ($resultado['error'] ?? 'desconocido');
            $tipoMensaje = 'error';

            // Registrar intento fallido
            try {
                $pdo->prepare("UPDATE publicaciones_blog SET estado_blogger = 'error', intento_email = intento_email + 1 WHERE oferta_id = ?")
                    ->execute([$ofertaId]);
                $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                    ->execute(['publicar_error', "Oferta #$ofertaId: " . ($resultado['error'] ?? 'desconocido')]);
                $stmt = $pdo->prepare("SELECT * FROM publicaciones_blog WHERE oferta_id = ? ORDER BY id DESC LIMIT 1");
                $stmt->execute([$ofertaId]);
                $publicacion = $stmt->fetch();
            } catch (PDOException $e) {
                // ignorar
            }
        } else {
            // Correo aceptado por SMTP. Buscar la URL del post en el feed de Blogger.
            $urlPublicada = autopub_buscar_url_publicada((string)$publicacion['titulo']);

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

                // Inyectar URL real en las copias de redes (si se obtuvo)
                autopub_inyectar_url_piezas($pdo, $ofertaId, $urlPublicada);

                // Log
                $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                    ->execute(['publicar_exito', "Oferta #$ofertaId publicada en Blogger: " . ($urlPublicada !== '' ? $urlPublicada : 'URL pendiente')]);

                $pdo->commit();

                if ($urlPublicada !== '') {
                    $mensaje = 'Artículo enviado a Blogger correctamente. URL obtenida: ' . $urlPublicada;
                } else {
                    $mensaje = 'Artículo enviado a Blogger correctamente. La URL todavía no aparece en el feed: reintentá en unos segundos.';
                }
                $tipoMensaje = 'exito';

                // Recargar datos
                $stmt = $pdo->prepare("SELECT * FROM ofertas_laborales WHERE id = ?");
                $stmt->execute([$ofertaId]);
                $oferta = $stmt->fetch();
                $stmt = $pdo->prepare("SELECT * FROM publicaciones_blog WHERE oferta_id = ? ORDER BY id DESC LIMIT 1");
                $stmt->execute([$ofertaId]);
                $publicacion = $stmt->fetch();

            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $mensaje = 'Error guardando la publicación: ' . $e->getMessage();
                $tipoMensaje = 'error';
            }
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
        <p class="hint">Se envía por SMTP a la dirección secreta de Blogger configurada en Administración → SMTP.</p>
    </section>

    <section class="panel" style="--d:.11s">
        <div class="panel-head">
            <h2 class="panel-title">Vista rápida del contenido</h2>
            <span class="panel-meta">HTML</span>
        </div>
        <div class="prose"><?= $publicacion['contenido_html'] ?></div>
    </section>

    <?php if (!empty($oferta['url_blog'])): ?>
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
    <?php elseif ($publicacion['estado_blogger'] === 'publicado'): ?>
        <div class="alert success">
            <div>
                <strong>Artículo enviado a Blogger.</strong><br>
                La URL pública todavía no aparece en el feed del blog. Blogger puede tardar unos segundos en reflejar la entrada.
            </div>
        </div>
        <div class="form-actions">
            <a href="publicar.php?oferta_id=<?= h($ofertaId) ?>&amp;reintentar=1" class="btn btn-primary">Reintentar obtener URL</a>
            <a href="<?= h(BLOG_URL) ?>" target="_blank" rel="noopener" class="btn">Ver el blog</a>
            <a href="vista-previa.php?oferta_id=<?= h($ofertaId) ?>" class="btn">Ver vista previa</a>
        </div>
    <?php else: ?>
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
    <?php endif; ?>
<?php endif; ?>
<?php ui_end(); ?>
