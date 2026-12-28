<?php
// ============================================
// Autopub - Tareas programadas (Cron Job)
// Limpieza de temporales, logs antiguos y reintentos
// Ejecutar cada 15-30 minutos desde Hostinger Cron Jobs
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Auth.php';

// El cron de Hostinger se ejecuta por CLI; si se abre por web exige sesión iniciada.
if (PHP_SAPI !== 'cli') {
    auth_requerir_login();
}

ini_set('display_errors', '0');
error_reporting(E_ALL);

// Función de log para cron
function cronLog(string $mensaje): void
{
    $dir = LOGS_DIR;
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $fecha = date('Y-m-d H:i:s');
    $linea = "[$fecha] CRON: $mensaje" . PHP_EOL;
    file_put_contents($dir . '/cron.log', $linea, FILE_APPEND | LOCK_EX);
}

cronLog('Inicio de tareas programadas');

try {
    $pdo = db();

    // 1. Limpiar archivos temporales (> 24 horas)
    $tempDir = TEMP_DIR;
    if (is_dir($tempDir)) {
        $archivos = glob($tempDir . '/*');
        $eliminados = 0;
        foreach ($archivos as $archivo) {
            if (is_file($archivo) && (time() - filemtime($archivo)) > 86400) {
                @unlink($archivo);
                $eliminados++;
            }
        }
        if ($eliminados > 0) {
            cronLog("Limpieza temp: $eliminados archivos eliminados (>24h)");
        }
    }

    // 2. Limpiar logs antiguos (> 30 días)
    $logsDir = LOGS_DIR;
    if (is_dir($logsDir)) {
        $logs = glob($logsDir . '/*.log');
        $eliminados = 0;
        foreach ($logs as $log) {
            if (is_file($log) && (time() - filemtime($log)) > 2592000) {
                @unlink($log);
                $eliminados++;
            }
        }
        if ($eliminados > 0) {
            cronLog("Limpieza logs: $eliminados archivos eliminados (>30d)");
        }
    }

    // 3. Limpiar uploads originales huérfanos (> 7 días sin oferta asociada)
    $uploadsDir = UPLOADS_DIR;
    if (is_dir($uploadsDir)) {
        $archivos = glob($uploadsDir . '/*');
        $eliminados = 0;
        foreach ($archivos as $archivo) {
            if (!is_file($archivo)) continue;
            $nombre = basename($archivo);
            $stmt = $pdo->prepare("SELECT id FROM ofertas_laborales WHERE imagen_original = ?");
            $stmt->execute([$nombre]);
            if (!$stmt->fetch() && (time() - filemtime($archivo)) > 604800) {
                @unlink($archivo);
                $eliminados++;
            }
        }
        if ($eliminados > 0) {
            cronLog("Limpieza uploads huérfanos: $eliminados archivos eliminados (>7d)");
        }
    }

    // 4. Reintentar publicaciones fallidas en Blogger (máx 3 intentos, cada 1 hora)
    $stmt = $pdo->prepare("
        SELECT pb.*, o.titulo_puesto, o.localidad
        FROM publicaciones_blog pb
        JOIN ofertas_laborales o ON pb.oferta_id = o.id
        WHERE pb.estado_blogger = 'error'
          AND pb.intento_email < 3
          AND (pb.fecha_enviado < DATE_SUB(NOW(), INTERVAL 1 HOUR) OR pb.intento_email = 1)
    ");
    $stmt->execute();
    $fallidas = $stmt->fetchAll();

    if (!empty($fallidas)) {
        require_once __DIR__ . '/clases/Mailer.php';
        $mailer = new Mailer();

        foreach ($fallidas as $pub) {
            $adjuntos = [];
            $portada = COVERS_DIR . '/' . $pub['oferta_id'] . '_portada.jpg';
            if (file_exists($portada)) {
                $adjuntos[] = ['ruta' => $portada, 'nombre' => 'portada.jpg', 'mime' => 'image/jpeg'];
            }

            $resultado = $mailer->enviar(BLOGGER_EMAIL_SECRETO, $pub['titulo'], $pub['contenido_html'], $adjuntos);

            if ($resultado['success']) {
                // Intentar obtener URL del feed
                $urlPublicada = '';
                $xml = @simplexml_load_file(BLOG_FEED_URL . '?max-results=3');
                if ($xml) {
                    foreach ($xml->entry as $entry) {
                        $tituloFeed = (string)$entry->title;
                        if (strpos($tituloFeed, $pub['titulo']) !== false) {
                            foreach ($entry->link as $link) {
                                $attrs = $link->attributes();
                                if ((string)$attrs['rel'] === 'alternate') {
                                    $urlPublicada = (string)$attrs['href'];
                                    break 2;
                                }
                            }
                        }
                    }
                }

                $pdo->prepare("
                    UPDATE publicaciones_blog
                    SET estado_blogger = 'publicado', url_publicado = ?, intento_email = intento_email + 1
                    WHERE id = ?
                ")->execute([$urlPublicada, $pub['id']]);

                $pdo->prepare("
                    UPDATE ofertas_laborales
                    SET url_blog = ?, estado = 'publicado', fecha_publicacion = NOW()
                    WHERE id = ?
                ")->execute([$urlPublicada, $pub['oferta_id']]);

                cronLog("Reintento exitoso: Oferta #{$pub['oferta_id']} publicada en Blogger");
            } else {
                $pdo->prepare("
                    UPDATE publicaciones_blog SET intento_email = intento_email + 1 WHERE id = ?
                ")->execute([$pub['id']]);
                cronLog("Reintento fallido: Oferta #{$pub['oferta_id']} - {$resultado['error']}");
            }
        }
    }

    // 5. Limpieza de log_ejecucion (> 90 días)
    $stmt = $pdo->prepare("DELETE FROM log_ejecucion WHERE fecha < DATE_SUB(NOW(), INTERVAL 90 DAY)");
    $stmt->execute();
    $eliminados = $stmt->rowCount();
    if ($eliminados > 0) {
        cronLog("Limpieza log_ejecucion: $eliminados registros eliminados (>90d)");
    }

    cronLog('Tareas programadas finalizadas correctamente');

} catch (PDOException $e) {
    cronLog('ERROR BD: ' . $e->getMessage());
    exit(1);
} catch (Throwable $e) {
    cronLog('ERROR GENERAL: ' . $e->getMessage());
    exit(1);
}
