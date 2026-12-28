<?php
// ============================================
// Autopub - Gestión integral de una oferta
// Datos + artículo del blog + Facebook + Instagram + LinkedIn
// + Historias de Facebook e Instagram
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Auth.php';
auth_requerir_login();
require_once __DIR__ . '/clases/OpenRouterClient.php';
require_once __DIR__ . '/clases/ImageComposer.php';
require_once __DIR__ . '/clases/Mailer.php';
require_once __DIR__ . '/clases/BlogPublisher.php';
require_once __DIR__ . '/clases/Ui.php';
require_once __DIR__ . '/clases/MakeClient.php';
require_once __DIR__ . '/clases/MetaClient.php';
require_once __DIR__ . '/clases/Ajustes.php';

$detalleMake = '';
$detalleLabel = 'Respuesta de Make';
$mensaje = '';
$tipoMensaje = '';

// La generación hace una llamada de IA por canal (blog + 3 redes): ampliamos el límite.
@set_time_limit(180);

$ofertaId = filter_input(INPUT_POST, 'oferta_id', FILTER_VALIDATE_INT);
if (!$ofertaId) {
    $ofertaId = filter_input(INPUT_GET, 'oferta_id', FILTER_VALIDATE_INT);
}
if (!$ofertaId) {
    header('Location: index.php');
    exit;
}

function editar_cargar_oferta(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM ofertas_laborales WHERE id = ?");
    $stmt->execute([$id]);
    $fila = $stmt->fetch();
    return $fila ?: null;
}

function editar_cargar_publicacion(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM publicaciones_blog WHERE oferta_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$id]);
    $fila = $stmt->fetch();
    return $fila ?: null;
}

/**
 * Devuelve la última pieza por plataforma, indexada por plataforma.
 */
function editar_cargar_piezas(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare("
        SELECT p.* FROM piezas_redes_sociales p
        INNER JOIN (
            SELECT plataforma, MAX(id) AS max_id
            FROM piezas_redes_sociales WHERE oferta_id = ?
            GROUP BY plataforma
        ) ult ON p.id = ult.max_id
        ORDER BY p.id
    ");
    $stmt->execute([$id]);
    $resultado = [];
    foreach ($stmt->fetchAll() as $pieza) {
        $resultado[$pieza['plataforma']] = $pieza;
    }
    return $resultado;
}

function editar_url_archivo(string $ruta): string
{
    $rel = str_replace('\\', '/', substr($ruta, strlen(APP_ROOT)));
    return rtrim(APP_URL, '/') . '/' . ltrim($rel, '/');
}

/**
 * URLs de blog ya asociadas a otras ofertas (para no confundir entradas con el mismo título).
 *
 * @return array<string>
 */
function editar_urls_ocupadas(PDO $pdo, int $ofertaId): array
{
    $stmt = $pdo->prepare("SELECT url_blog FROM ofertas_laborales WHERE id <> ? AND url_blog IS NOT NULL AND url_blog <> ''");
    $stmt->execute([$ofertaId]);
    return array_values(array_filter(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN))));
}

/**
 * Amplía el ENUM de piezas_redes_sociales.plataforma para incluir historias.
 * Consulta information_schema antes de alterar y solo ejecuta MODIFY si falta algún valor.
 */
function editar_asegurar_plataformas_historia(PDO $pdo): bool
{
    static $disponible = null;
    if ($disponible !== null) {
        return $disponible;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT COLUMN_TYPE
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'piezas_redes_sociales'
              AND COLUMN_NAME = 'plataforma'
        ");
        $stmt->execute();
        $tipo = (string)$stmt->fetchColumn();
        if (!str_contains($tipo, "'facebook_historia'") || !str_contains($tipo, "'instagram_historia'")) {
            $pdo->exec("ALTER TABLE piezas_redes_sociales MODIFY COLUMN plataforma ENUM('facebook','instagram','linkedin','facebook_historia','instagram_historia') NOT NULL");
        }
        $disponible = true;
    } catch (Throwable $e) {
        logEvent('migracion_error', 'No se pudo ampliar el ENUM de piezas_redes_sociales.plataforma: ' . $e->getMessage());
        $disponible = false;
    }

    return $disponible;
}

/**
 * Asegura que la columna url_publicada exista en piezas_redes_sociales
 * para guardar la URL de la publicación realizada (Meta o Make).
 */
function editar_asegurar_url_publicada(PDO $pdo): bool
{
    static $disponible = null;
    if ($disponible !== null) {
        return $disponible;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT COLUMN_NAME
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'piezas_redes_sociales'
              AND COLUMN_NAME = 'url_publicada'
        ");
        $stmt->execute();
        if (!$stmt->fetchColumn()) {
            $pdo->exec("ALTER TABLE piezas_redes_sociales ADD COLUMN url_publicada VARCHAR(500) NULL DEFAULT NULL AFTER estado");
        }
        $disponible = true;
    } catch (Throwable $e) {
        logEvent('migracion_error', 'No se pudo agregar columna url_publicada a piezas_redes_sociales: ' . $e->getMessage());
        $disponible = false;
    }

    return $disponible;
}

$ordenRedes = ['facebook', 'facebook_historia', 'instagram', 'instagram_historia', 'linkedin'];
$redesFeed = ['facebook', 'instagram', 'linkedin'];
$labelsRed = [
    'facebook'           => 'Facebook',
    'facebook_historia'  => 'Historia de Facebook',
    'instagram'          => 'Instagram',
    'instagram_historia' => 'Historia de Instagram',
    'linkedin'           => 'LinkedIn',
];
$tabsRedes = [
    'facebook'           => 'Facebook',
    'facebook_historia'  => 'Historia de Facebook',
    'instagram'          => 'Instagram',
    'instagram_historia' => 'Historia de Instagram',
    'linkedin'           => 'LinkedIn',
];

// Pestaña activa: se conserva al guardar/generar/publicar (POST) y al recargar con ?tab=...
$tabsValidas = array_merge(['datos', 'blog'], array_keys($tabsRedes));
$tabActivo = 'datos';
$tabSolicitada = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? (string)($_POST['tab_activo'] ?? '')
    : (string)($_GET['tab'] ?? '');
if (!in_array($tabSolicitada, $tabsValidas, true) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Respaldo por si el navegador no envió el campo oculto: deducir la pestaña desde la acción.
    $accionTab = (string)($_POST['accion'] ?? '');
    if (in_array($accionTab, ['generar_blog', 'generar_todo', 'publicar_blog', 'reintentar_url'], true)) {
        $tabSolicitada = 'blog';
    } else {
        foreach (array_keys($tabsRedes) as $redTab) {
            if ($accionTab !== '' && str_ends_with($accionTab, '_' . $redTab)) {
                $tabSolicitada = $redTab;
                break;
            }
        }
    }
}
if (in_array($tabSolicitada, $tabsValidas, true)) {
    $tabActivo = $tabSolicitada;
}

$pdo = null;
$oferta = null;
$publicacion = null;
$piezas = [];

try {
    $pdo = db();
    editar_asegurar_plataformas_historia($pdo);
    editar_asegurar_url_publicada($pdo);
    $oferta = editar_cargar_oferta($pdo, $ofertaId);
    if (!$oferta) {
        header('Location: index.php?msg=oferta_no_encontrada');
        exit;
    }
    $publicacion = editar_cargar_publicacion($pdo, $ofertaId);
    $piezas = editar_cargar_piezas($pdo, $ofertaId);
} catch (PDOException $e) {
    $mensaje = 'Error cargando la oferta: ' . $e->getMessage();
    $tipoMensaje = 'error';
}

// ------------------------------------------------------------------
// Acciones POST
// ------------------------------------------------------------------
if ($oferta && $pdo && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) {
    $accion = (string)$_POST['accion'];
    $accionesSimples = ['guardar_datos', 'generar_blog', 'generar_todo', 'publicar_blog', 'reintentar_url'];
    $esAccionRed = preg_match('/^(generar|publicar|enviar_make)_(facebook|instagram|linkedin|facebook_historia|instagram_historia)$/', $accion, $matchRed) === 1;
    // Publicación directa por Meta Graph API (Facebook / Instagram, feed e historias)
    $esAccionMeta = preg_match('/^publicar_meta_(facebook|instagram|facebook_historia|instagram_historia)$/', $accion, $matchMeta) === 1;
    $accionConocida = in_array($accion, $accionesSimples, true) || $esAccionRed || $esAccionMeta;

    if ($accionConocida) {
        // Guardar datos de la oferta (también al generar/publicar desde el mismo formulario)
        $datos = [
            'titulo_puesto'      => trim((string)($_POST['titulo_puesto'] ?? '')),
            'empresa'            => trim((string)($_POST['empresa'] ?? '')),
            'empresa_conocida'   => !empty($_POST['empresa_conocida']) ? 1 : 0,
            'aviso_pago'         => !empty($_POST['aviso_pago']) ? 1 : 0,
            'localidad'          => trim((string)($_POST['localidad'] ?? '')),
            'descripcion'        => trim((string)($_POST['descripcion'] ?? '')),
            'tareas'             => trim((string)($_POST['tareas'] ?? '')),
            'requisitos'         => trim((string)($_POST['requisitos'] ?? '')),
            'info_extra'         => trim((string)($_POST['info_extra'] ?? '')),
            'como_postularse'    => trim((string)($_POST['como_postularse'] ?? '')),
            'fuente'             => trim((string)($_POST['fuente'] ?? '')),
            'fecha_publicacion'  => trim((string)($_POST['fecha_publicacion'] ?? '')),
            'horario_publicacion'=> trim((string)($_POST['horario_publicacion'] ?? '')),
        ];

        // Las columnas TIMESTAMP/TIME rechazan cadenas vacías en modo estricto (MySQL/MariaDB).
        $fechaPublicacionSql = preg_match('/^\d{4}-\d{2}-\d{2}$/', $datos['fecha_publicacion']) === 1
            ? $datos['fecha_publicacion']
            : null;
        $horarioPublicacionSql = preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $datos['horario_publicacion']) === 1
            ? $datos['horario_publicacion']
            : null;

        if ($datos['titulo_puesto'] === '' || $datos['localidad'] === '') {
            $mensaje = 'Puesto y localidad son obligatorios.';
            $tipoMensaje = 'error';
        } else {
            $guardadoOk = true;
            try {
                $pdo->prepare("
                    UPDATE ofertas_laborales
                    SET titulo_puesto = ?, empresa = ?, empresa_conocida = ?, aviso_pago = ?,
                        localidad = ?, descripcion = ?, tareas = ?,
                        requisitos = ?, info_extra = ?, como_postularse = ?, fuente = ?,
                        fecha_publicacion = ?, horario_publicacion = ?,
                        estado = IF(estado IN ('generado','publicado'), estado, 'revisado')
                    WHERE id = ?
                ")->execute([
                    $datos['titulo_puesto'], $datos['empresa'],
                    $datos['empresa_conocida'], $datos['aviso_pago'],
                    $datos['localidad'], $datos['descripcion'],
                    $datos['tareas'], $datos['requisitos'], $datos['info_extra'],
                    $datos['como_postularse'], $datos['fuente'],
                    $fechaPublicacionSql, $horarioPublicacionSql,
                    $ofertaId,
                ]);
                $oferta = array_merge($oferta, $datos);
            } catch (PDOException $e) {
                $guardadoOk = false;
                $mensaje = 'Error guardando los datos de la oferta: ' . $e->getMessage();
                $tipoMensaje = 'error';
            }

            // Persistir ediciones manuales de los textos generados (no en acciones de generación con IA)
            if ($guardadoOk && !str_starts_with($accion, 'generar_')) {
                try {
                    if ($publicacion) {
                        $tituloPost = trim((string)($_POST['titulo_seo'] ?? ''));
                        $resumenPost = trim((string)($_POST['resumen_seo'] ?? ''));
                        $etiquetasPost = trim((string)($_POST['etiquetas'] ?? ''));
                        $htmlPost = (string)($_POST['contenido_html'] ?? '');
                        $publicacion['titulo'] = $tituloPost !== '' ? $tituloPost : (string)$publicacion['titulo'];
                        $publicacion['resumen_seo'] = $resumenPost;
                        $publicacion['etiquetas'] = $etiquetasPost;
                        $publicacion['contenido_html'] = $htmlPost;
                        $pdo->prepare("
                            UPDATE publicaciones_blog
                            SET titulo = ?, resumen_seo = ?, etiquetas = ?, contenido_html = ?
                            WHERE id = ?
                        ")->execute([
                            $publicacion['titulo'], $publicacion['resumen_seo'],
                            $publicacion['etiquetas'], $publicacion['contenido_html'],
                            $publicacion['id'],
                        ]);
                    }
                    foreach ($ordenRedes as $redPersist) {
                        if (!array_key_exists('copia_' . $redPersist, $_POST)) {
                            continue;
                        }
                        $copiaPost = trim((string)$_POST['copia_' . $redPersist]);
                        $piezaPersist = $piezas[$redPersist] ?? null;
                        if ($piezaPersist) {
                            $piezas[$redPersist]['texto_copia'] = $copiaPost;
                            $pdo->prepare("UPDATE piezas_redes_sociales SET texto_copia = ? WHERE id = ?")
                                ->execute([$copiaPost, $piezaPersist['id']]);
                        }
                    }
                } catch (PDOException $e) {
                    $guardadoOk = false;
                    $mensaje = 'Error guardando las ediciones de los textos generados: ' . $e->getMessage();
                    $tipoMensaje = 'error';
                }
            }

            if ($guardadoOk && $accion === 'guardar_datos') {
                try {
                    $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                        ->execute(['revision_humana', "Oferta #$ofertaId revisada por el usuario"]);
                } catch (PDOException $e) {
                    // log opcional
                }
                $mensaje = 'Datos de la oferta guardados correctamente.';
                $tipoMensaje = 'exito';
            } elseif ($guardadoOk) {
                // ---------- GENERAR ARTÍCULO DEL BLOG ----------
                if ($accion === 'generar_blog') {
                    $blogBloqueado = !empty($oferta['url_blog'])
                        || ($publicacion && ($publicacion['estado_blogger'] ?? '') === 'publicado');

                    if ($blogBloqueado) {
                        $mensaje = 'El artículo ya fue enviado o publicado en Blogger; no se puede regenerar.';
                        $tipoMensaje = 'error';
                    } else {
                        try {
                            $cliente = new OpenRouterClient();
                            $resultado = $cliente->redactarArticuloBlog($oferta);

                            if (!$resultado['success']) {
                                $mensaje = 'Error de IA generando el artículo: ' . ($resultado['error'] ?? 'desconocido');
                                $tipoMensaje = 'error';
                            } else {
                                $datosIA = is_array($resultado['data']) ? $resultado['data'] : [];
                                $tituloSeo = trim((string)($datosIA['titulo_seo'] ?? ''));
                                $resumenSeo = trim((string)($datosIA['resumen_seo'] ?? ''));
                                $etiquetas = trim((string)($datosIA['etiquetas'] ?? ''));
                                $contenidoHtml = trim((string)($datosIA['contenido_html'] ?? ''));

                                if ($tituloSeo === '' || $contenidoHtml === '') {
                                    $mensaje = 'La IA no devolvió el título SEO o el bloque HTML del artículo.';
                                    $tipoMensaje = 'error';
                                } else {
                                    if ($publicacion) {
                                        $pdo->prepare("
                                            UPDATE publicaciones_blog
                                            SET titulo = ?, resumen_seo = ?, etiquetas = ?, contenido_html = ?,
                                                estado_blogger = 'borrador', url_publicado = NULL, intento_email = 0,
                                                fecha_enviado = NOW()
                                            WHERE id = ?
                                        ")->execute([$tituloSeo, $resumenSeo, $etiquetas, $contenidoHtml, $publicacion['id']]);
                                    } else {
                                        $pdo->prepare("
                                            INSERT INTO publicaciones_blog
                                            (oferta_id, titulo, resumen_seo, etiquetas, contenido_html, estado_blogger, intento_email)
                                            VALUES (?, ?, ?, ?, ?, 'borrador', 0)
                                        ")->execute([$ofertaId, $tituloSeo, $resumenSeo, $etiquetas, $contenidoHtml]);
                                    }

                                    $pdo->prepare("UPDATE ofertas_laborales SET estado = IF(estado = 'publicado', 'publicado', 'generado') WHERE id = ?")
                                        ->execute([$ofertaId]);

                                    $errorImagenes = null;
                                    try {
                                        $composer = new ImageComposer();
                                        $composer->generarPortada($oferta, $ofertaId);
                                    } catch (Throwable $e) {
                                        $errorImagenes = $e->getMessage();
                                    }

                                    if ($errorImagenes === null) {
                                        $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                            ->execute(['generar_blog', "Oferta #$ofertaId artículo del blog generado con IA e imagen de portada"]);
                                        $mensaje = 'Artículo del blog generado con IA e imagen de portada.';
                                        $tipoMensaje = 'exito';
                                    } else {
                                        $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                            ->execute(['generar_error', "Oferta #$ofertaId: portada no generada: $errorImagenes"]);
                                        $mensaje = 'El artículo del blog se generó y guardó, pero falló la imagen de portada: ' . $errorImagenes;
                                        $tipoMensaje = 'error';
                                    }
                                }
                            }
                        } catch (Throwable $e) {
                            $mensaje = 'Error generando el artículo del blog: ' . $e->getMessage();
                            $tipoMensaje = 'error';
                        }
                    }
                }

                // ---------- GENERAR BLOG + 3 REDES EN UNA SOLA LLAMADA ----------
                elseif ($accion === 'generar_todo') {
                    if (!empty($oferta['url_blog'])
                        || ($publicacion && ($publicacion['estado_blogger'] ?? '') === 'publicado')
                    ) {
                        $mensaje = 'El artículo ya fue enviado o publicado en Blogger; no se puede regenerar.';
                        $tipoMensaje = 'error';
                    } else {
                        try {
                            $cliente = new OpenRouterClient();
                            // Una llamada por canal: respeta los prompts configurados en Administración.
                            $resultado = $cliente->redactarTodo($oferta, '[ENLACE_AL_BLOG]');

                            if (!$resultado['success']) {
                                $mensaje = 'Error de IA generando el contenido: ' . ($resultado['error'] ?? 'desconocido');
                                $tipoMensaje = 'error';
                            } else {
                                $paquete = is_array($resultado['data'] ?? null) ? $resultado['data'] : [];
                                $datosIA = is_array($paquete['blog'] ?? null) ? $paquete['blog'] : [];
                                $copiasRedes = is_array($paquete['redes'] ?? null) ? $paquete['redes'] : [];
                                $tituloSeo = trim((string)($datosIA['titulo_seo'] ?? ''));
                                $resumenSeo = trim((string)($datosIA['resumen_seo'] ?? ''));
                                $etiquetas = trim((string)($datosIA['etiquetas'] ?? ''));
                                $contenidoHtml = trim((string)($datosIA['contenido_html'] ?? ''));

                                if ($tituloSeo === '' || $contenidoHtml === '') {
                                    $mensaje = 'La IA no devolvió el título SEO o el bloque HTML del artículo.';
                                    $tipoMensaje = 'error';
                                } else {
                                    $pdo->beginTransaction();

                                    if ($publicacion) {
                                        $pdo->prepare("
                                            UPDATE publicaciones_blog
                                            SET titulo = ?, resumen_seo = ?, etiquetas = ?, contenido_html = ?,
                                                estado_blogger = 'borrador', url_publicado = NULL, intento_email = 0,
                                                fecha_enviado = NOW()
                                            WHERE id = ?
                                        ")->execute([$tituloSeo, $resumenSeo, $etiquetas, $contenidoHtml, $publicacion['id']]);
                                    } else {
                                        $pdo->prepare("
                                            INSERT INTO publicaciones_blog
                                            (oferta_id, titulo, resumen_seo, etiquetas, contenido_html, estado_blogger, intento_email)
                                            VALUES (?, ?, ?, ?, ?, 'borrador', 0)
                                        ")->execute([$ofertaId, $tituloSeo, $resumenSeo, $etiquetas, $contenidoHtml]);
                                    }

                                    // Una pieza por plataforma de feed con el mismo copy (se puede personalizar después).
                                    // Las historias no se tocan: se generan desde su propia pestaña.
                                    $pdo->prepare("DELETE FROM piezas_redes_sociales WHERE oferta_id = ? AND plataforma IN ('facebook','instagram','linkedin')")->execute([$ofertaId]);
                                    foreach ($redesFeed as $plataforma) {
                                        $copia = trim((string)($copiasRedes[$plataforma] ?? ''));
                                        if ($copia === '') {
                                            $copia = '[ENLACE_AL_BLOG]';
                                        }
                                        $pdo->prepare("
                                            INSERT INTO piezas_redes_sociales
                                            (oferta_id, plataforma, archivo_imagen, texto_copia, estado)
                                            VALUES (?, ?, ?, ?, 'generado')
                                        ")->execute([
                                            $ofertaId,
                                            $plataforma,
                                            $ofertaId . '_' . $plataforma . '.jpg',
                                            $copia,
                                        ]);
                                    }

                                    $pdo->prepare("UPDATE ofertas_laborales SET estado = 'generado' WHERE id = ?")
                                        ->execute([$ofertaId]);
                                    $pdo->commit();

                                    $errorImagenes = null;
                                    try {
                                        $composer = new ImageComposer();
                                        $composer->generarTodas($oferta, $ofertaId);
                                    } catch (Throwable $e) {
                                        $errorImagenes = $e->getMessage();
                                    }

                                    $avisoRedes = !empty($resultado['errores'])
                                        ? ' Algunas redes no devolvieron texto: ' . implode(', ', array_keys($resultado['errores'])) . '.'
                                        : '';

                                    if ($errorImagenes === null) {
                                        $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                            ->execute(['generar_todo', "Oferta #$ofertaId contenido completo (blog + 3 redes) generado con prompts por canal"]);
                                        $mensaje = 'Blog y las 3 redes generados con IA (un prompt por canal). Revisá cada pieza y publicá.' . $avisoRedes;
                                        $tipoMensaje = $avisoRedes !== '' ? 'error' : 'exito';
                                    } else {
                                        $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                            ->execute(['generar_error', "Oferta #$ofertaId: imágenes no generadas: $errorImagenes"]);
                                        $mensaje = 'El contenido se generó y guardó, pero falló la creación de imágenes: ' . $errorImagenes;
                                        $tipoMensaje = 'error';
                                    }
                                }
                            }
                        } catch (Throwable $e) {
                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }
                            $mensaje = 'Error generando el contenido completo: ' . $e->getMessage();
                            $tipoMensaje = 'error';
                        }
                    }
                }

                // ---------- GENERAR TEXTO + IMAGEN DE RED ----------
                elseif ($esAccionRed && $matchRed[1] === 'generar') {
                    $plataforma = $matchRed[2];
                    $labelRed = $labelsRed[$plataforma];
                    $urlParaRed = !empty($oferta['url_blog']) ? (string)$oferta['url_blog'] : '[ENLACE_AL_BLOG]';

                    try {
                        $cliente = new OpenRouterClient();
                        $resultado = $cliente->redactarCopiaRed($oferta, $plataforma, $urlParaRed);

                        if (!$resultado['success']) {
                            $mensaje = 'Error de IA generando el texto para ' . $labelRed . ': ' . ($resultado['error'] ?? 'desconocido');
                            $tipoMensaje = 'error';
                        } else {
                            $copia = trim((string)($resultado['data']['copia_redes'] ?? ''));
                            if ($copia === '') {
                                $mensaje = 'La IA no devolvió la descripción o copy para ' . $labelRed . '.';
                                $tipoMensaje = 'error';
                            } else {
                                // Asegurar que el enlace al blog quede presente
                                if ($urlParaRed === '[ENLACE_AL_BLOG]') {
                                    if (!str_contains($copia, '[ENLACE_AL_BLOG]')) {
                                        $copia = rtrim($copia) . "\n\n[ENLACE_AL_BLOG]";
                                    }
                                } elseif (!str_contains($copia, $urlParaRed)) {
                                    $copia = rtrim($copia) . "\n\n" . $urlParaRed;
                                }

                                $archivoImagen = $ofertaId . '_' . $plataforma . '.jpg';
                                $piezaExistente = $piezas[$plataforma] ?? null;

                                if ($piezaExistente) {
                                    $pdo->prepare("
                                        UPDATE piezas_redes_sociales
                                        SET archivo_imagen = ?, texto_copia = ?, estado = 'generado', fecha_generacion = NOW()
                                        WHERE id = ?
                                    ")->execute([$archivoImagen, $copia, $piezaExistente['id']]);
                                } else {
                                    $pdo->prepare("
                                        INSERT INTO piezas_redes_sociales
                                        (oferta_id, plataforma, archivo_imagen, texto_copia, estado)
                                        VALUES (?, ?, ?, ?, 'generado')
                                    ")->execute([$ofertaId, $plataforma, $archivoImagen, $copia]);
                                }

                                $pdo->prepare("UPDATE ofertas_laborales SET estado = IF(estado IN ('generado','publicado'), estado, 'generado') WHERE id = ?")
                                    ->execute([$ofertaId]);

                                $errorImagenes = null;
                                try {
                                    $composer = new ImageComposer();
                                    $composer->generarRed($oferta, $ofertaId, $plataforma);
                                } catch (Throwable $e) {
                                    $errorImagenes = $e->getMessage();
                                }

                                if ($errorImagenes === null) {
                                    $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                        ->execute(['generar_red', "Oferta #$ofertaId: texto e imagen para $plataforma generados con IA"]);
                                    $mensaje = 'Texto e imagen para ' . $labelRed . ' generados correctamente.';
                                    $tipoMensaje = 'exito';
                                } else {
                                    $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                        ->execute(['generar_error', "Oferta #$ofertaId: imagen $plataforma no generada: $errorImagenes"]);
                                    $mensaje = 'El texto para ' . $labelRed . ' se generó, pero falló la imagen: ' . $errorImagenes;
                                    $tipoMensaje = 'error';
                                }
                            }
                        }
                    } catch (Throwable $e) {
                        $mensaje = 'Error generando el contenido para ' . $labelRed . ': ' . $e->getMessage();
                        $tipoMensaje = 'error';
                    }
                }

                // ---------- MARCAR COMO PUBLICADA (manual, solo tras enviar a Make) ----------
                elseif ($esAccionRed && $matchRed[1] === 'publicar') {
                    $plataforma = $matchRed[2];
                    $labelRed = $labelsRed[$plataforma];
                    $pieza = $piezas[$plataforma] ?? null;
                    $estadoActual = (string)($pieza['estado'] ?? '');

                    if (!$pieza || trim((string)$pieza['texto_copia']) === '') {
                        $mensaje = 'Primero generá el texto con IA para ' . $labelRed . '.';
                        $tipoMensaje = 'error';
                    } elseif (empty($oferta['url_blog']) && str_contains((string)$pieza['texto_copia'], '[ENLACE_AL_BLOG]')) {
                        $mensaje = 'La copia de ' . $labelRed . ' todavía tiene el enlace pendiente del blog. Publicá primero el artículo en el blog.';
                        $tipoMensaje = 'error';
                    } elseif ($estadoActual === 'publicado') {
                        $mensaje = 'La pieza de ' . $labelRed . ' ya está marcada como publicada.';
                        $tipoMensaje = 'exito';
                    } elseif ($estadoActual !== 'enviado_make') {
                        $mensaje = 'La pieza de ' . $labelRed . ' todavía no fue enviada a Make. Usá "Publicar en Make" primero y, cuando Make confirme la publicación, marcá la pieza como publicada.';
                        $tipoMensaje = 'error';
                    } else {
                        try {
                            $pdo->prepare("UPDATE piezas_redes_sociales SET estado = 'publicado' WHERE id = ?")
                                ->execute([$pieza['id']]);
                            $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                ->execute(['publicar_red', "Oferta #$ofertaId: pieza de $plataforma marcada como publicada (confirmación manual tras Make)"]);
                            $mensaje = 'Publicación en ' . $labelRed . ' marcada como publicada.';
                            $tipoMensaje = 'exito';
                        } catch (PDOException $e) {
                            $mensaje = 'Error marcando la publicación en ' . $labelRed . ': ' . $e->getMessage();
                            $tipoMensaje = 'error';
                        }
                    }
                }

                // ---------- PUBLICAR DIRECTO EN META (Facebook / Instagram: feed e historias) ----------
                elseif ($esAccionMeta) {
                    $plataforma = $matchMeta[1];
                    $labelRed = $labelsRed[$plataforma];
                    $esHistoria = in_array($plataforma, ['facebook_historia', 'instagram_historia'], true);
                    // Refrescar tras guardar los textos editados en el formulario
                    $piezas = editar_cargar_piezas($pdo, $ofertaId);
                    $pieza = $piezas[$plataforma] ?? null;

                    if (!$pieza) {
                        $mensaje = 'No existe una pieza para ' . $labelRed . '. Generá primero el texto con IA.';
                        $tipoMensaje = 'error';
                    } elseif (($pieza['estado'] ?? '') === 'publicado') {
                        $mensaje = 'La pieza de ' . $labelRed . ' ya está marcada como publicada.';
                        $tipoMensaje = 'error';
                    } elseif (trim((string)$pieza['texto_copia']) === '') {
                        $mensaje = 'La pieza de ' . $labelRed . ' no tiene texto. Generá primero el texto con IA.';
                        $tipoMensaje = 'error';
                    } elseif (empty($oferta['url_blog']) && str_contains((string)$pieza['texto_copia'], '[ENLACE_AL_BLOG]')) {
                        $mensaje = 'La copia de ' . $labelRed . ' todavía tiene el enlace pendiente del blog. Publicá primero el artículo en el blog.';
                        $tipoMensaje = 'error';
                    } else {
                        $nombreArchivo = basename((string)$pieza['archivo_imagen']);
                        $imagenPath = SOCIAL_DIR . '/' . $plataforma . '/' . $nombreArchivo;
                        if (!is_file($imagenPath)) {
                            $mensaje = 'Falta la imagen de ' . $labelRed . '. Regenerala con «Generar otro texto con IA».';
                            $tipoMensaje = 'error';
                        } else {
                            try {
                                $texto = (string)$pieza['texto_copia'];
                                $imagenUrl = rtrim(APP_URL, '/') . '/generado/social/' . $plataforma . '/' . rawurlencode($nombreArchivo);
                                if ($plataforma === 'facebook') {
                                    $res = MetaClient::publicarFeedFacebook($imagenPath, $texto, ajustes_meta_page_id(), ajustes_meta_page_token());
                                } elseif ($plataforma === 'instagram') {
                                    $res = MetaClient::publicarFeedInstagram($imagenUrl, $texto, ajustes_meta_ig_user_id(), ajustes_meta_ig_token());
                                } elseif ($plataforma === 'facebook_historia') {
                                    $res = MetaClient::publicarHistoriaFacebook($imagenPath, ajustes_meta_page_id(), ajustes_meta_page_token());
                                } else {
                                    $res = MetaClient::publicarHistoriaInstagram($imagenUrl, ajustes_meta_ig_user_id(), ajustes_meta_ig_token());
                                }

                                $detalleLabel = 'Respuesta de Meta';
                                $detalleMake = (string)($res['response'] ?? '');

                                if ($res['success']) {
                                    $pdo->prepare("UPDATE piezas_redes_sociales SET estado = 'publicado' WHERE id = ?")
                                        ->execute([$pieza['id']]);
                                    $idPublicacion = (string)($res['id'] ?? '');
                                    $urlMeta = '';
                                    if ($idPublicacion !== '') {
                                        if (in_array($plataforma, ['facebook', 'facebook_historia'], true)) {
                                            $urlMeta = 'https://www.facebook.com/' . ajustes_meta_page_id() . '/posts/' . $idPublicacion;
                                        } elseif ($plataforma === 'instagram') {
                                            $permalink = MetaClient::obtenerPermalinkInstagram($idPublicacion, ajustes_meta_ig_token());
                                            if ($permalink !== null) {
                                                $urlMeta = $permalink;
                                            }
                                        } elseif ($plataforma === 'instagram_historia') {
                                            $permalink = MetaClient::obtenerPermalinkInstagram($idPublicacion, ajustes_meta_ig_token());
                                            if ($permalink !== null) {
                                                $urlMeta = $permalink;
                                            } else {
                                                $usernameIg = MetaClient::obtenerUsernameInstagram(ajustes_meta_ig_user_id(), ajustes_meta_ig_token());
                                                if ($usernameIg !== null) {
                                                    $urlMeta = 'https://www.instagram.com/stories/' . rawurlencode($usernameIg) . '/' . rawurlencode($idPublicacion) . '/';
                                                }
                                            }
                                        }
                                    }
                                    if ($urlMeta !== '') {
                                        $pdo->prepare("UPDATE piezas_redes_sociales SET url_publicada = ? WHERE id = ?")
                                            ->execute([$urlMeta, $pieza['id']]);
                                    }
                                    $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                        ->execute([$esHistoria ? 'meta_historia' : 'meta_feed', "Oferta #$ofertaId: pieza de $plataforma publicada directo por Meta Graph API" . ($idPublicacion !== '' ? " (ID $idPublicacion)" : '')]);

                                    $mensaje = 'Pieza de ' . $labelRed . ' publicada directamente en Meta' . ($idPublicacion !== '' ? ' (ID ' . $idPublicacion . ')' : '') . '. Estado marcado como publicado.';
                                    $tipoMensaje = 'exito';
                                } else {
                                    $mensaje = 'No se pudo publicar la pieza de ' . $labelRed . ' en Meta (' . (($res['http_code'] ?? 0) ?: 'sin HTTP') . '): ' . ($res['error'] ?? 'sin detalle');
                                    $tipoMensaje = 'error';
                                }
                            } catch (Throwable $e) {
                                $mensaje = 'Error publicando en Meta: ' . $e->getMessage();
                                $tipoMensaje = 'error';
                            }
                        }
                    }
                }

                // ---------- ENVIAR A MAKE / N8N (solo esta pieza) ----------
                elseif ($esAccionRed && $matchRed[1] === 'enviar_make') {
                    $plataforma = $matchRed[2];
                    $labelRed = $labelsRed[$plataforma];
                    // Refrescar tras guardar los textos del formulario (pueden haber cambiado a mano)
                    $piezas = editar_cargar_piezas($pdo, $ofertaId);
                    $pieza = $piezas[$plataforma] ?? null;

                    if (!$pieza) {
                        $mensaje = 'No existe una pieza para ' . $labelRed . '. Generá primero el texto con IA.';
                        $tipoMensaje = 'error';
                    } elseif (($pieza['estado'] ?? '') === 'publicado') {
                        $mensaje = 'La pieza de ' . $labelRed . ' ya está marcada como publicada.';
                        $tipoMensaje = 'error';
                    } elseif (trim((string)$pieza['texto_copia']) === '') {
                        $mensaje = 'La pieza de ' . $labelRed . ' no tiene texto. Generá primero el texto con IA.';
                        $tipoMensaje = 'error';
                    } elseif (empty($oferta['url_blog']) && str_contains((string)$pieza['texto_copia'], '[ENLACE_AL_BLOG]')) {
                        $mensaje = 'La copia de ' . $labelRed . ' todavía tiene el enlace pendiente del blog. Publicá primero el artículo en el blog (o revisá el texto para quitar el marcador).';
                        $tipoMensaje = 'error';
                    } else {
                        try {
                            $respuesta = MakeClient::enviarPieza($oferta, $plataforma, $pieza);
                            $respuestaOk = ($respuesta['success'] ?? false) === true;

                            // ¿Make confirmó la publicación real? (Webhook Response con success + id/post_id/urn)
                            $publicacionConfirmada = false;
                            $idPublicacion = '';
                            $urlPublicacion = '';
                            $datosMake = is_array($respuesta['json'] ?? null) ? $respuesta['json'] : null;
                            if ($respuestaOk && $datosMake !== null) {
                                $plataformaResp = (string)($datosMake['plataforma'] ?? '');
                                $coincidePlataforma = $plataformaResp === '' || $plataformaResp === $plataforma;
                                $diceExito = !array_key_exists('success', $datosMake) || $datosMake['success'] === true;
                                if ($diceExito && $coincidePlataforma) {
                                    foreach (['post_id', 'id', 'urn', 'publicacion_id'] as $campoId) {
                                        $valorId = $datosMake[$campoId] ?? '';
                                        if (is_scalar($valorId) && trim((string)$valorId) !== '') {
                                            $idPublicacion = trim((string)$valorId);
                                            $publicacionConfirmada = true;
                                            break;
                                        }
                                    }
                                }
                                foreach (['url', 'url_publicada', 'permalink', 'post_url'] as $campoUrl) {
                                    if (isset($datosMake[$campoUrl]) && is_scalar($datosMake[$campoUrl]) && trim((string)$datosMake[$campoUrl]) !== '') {
                                        $urlPublicacion = trim((string)$datosMake[$campoUrl]);
                                        break;
                                    }
                                }
                            }

                            if ($respuestaOk && $publicacionConfirmada) {
                                $pdo->prepare("UPDATE piezas_redes_sociales SET estado = 'publicado' WHERE id = ?")
                                    ->execute([$pieza['id']]);
                                if ($urlPublicacion !== '') {
                                    $pdo->prepare("UPDATE piezas_redes_sociales SET url_publicada = ? WHERE id = ?")
                                        ->execute([$urlPublicacion, $pieza['id']]);
                                }
                                $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                    ->execute(['webhook_make_pieza', "Oferta #$ofertaId: pieza de $plataforma PUBLICADA vía Make (HTTP " . ($respuesta['http_code'] ?? '') . ", ID " . $idPublicacion . ($urlPublicacion !== '' ? ", URL " . $urlPublicacion : '') . ")"]);

                                $mensaje = 'Pieza de ' . $labelRed . ' publicada vía Make (ID ' . $idPublicacion . '). Estado marcado como publicado.';
                                $tipoMensaje = 'exito';
                            } elseif ($respuestaOk) {
                                $pdo->prepare("UPDATE piezas_redes_sociales SET estado = 'enviado_make' WHERE id = ?")
                                    ->execute([$pieza['id']]);
                                $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                    ->execute(['webhook_make_pieza', "Oferta #$ofertaId: pieza de $plataforma enviada a Make (HTTP " . ($respuesta['http_code'] ?? '') . "), sin ID de publicación en la respuesta"]);

                                $mensaje = 'Pieza de ' . $labelRed . ' enviada a Make (HTTP ' . ($respuesta['http_code'] ?? '?') . '), pero la respuesta no trajo el ID de publicación. Quedó como "enviado_make": verificá en la red y usá "Marcar como publicada".';
                                $tipoMensaje = 'exito';
                            } else {
                                $mensaje = 'No se pudo enviar la pieza de ' . $labelRed . ' a Make (' . ($respuesta['http_code'] ?? 'sin respuesta') . '): '
                                    . ($respuesta['error'] ?? 'sin detalle');
                                $tipoMensaje = 'error';
                            }
                            $detalleMake = (string)($respuesta['response'] ?? '');
                        } catch (Throwable $e) {
                            $mensaje = 'Error enviando a Make: ' . $e->getMessage();
                            $tipoMensaje = 'error';
                        }
                    }
                }

                // ---------- PUBLICAR EN BLOG (SMTP → Blogger) ----------
                elseif ($accion === 'publicar_blog') {
                    if (!$publicacion || trim((string)($publicacion['contenido_html'] ?? '')) === '') {
                        $mensaje = 'Primero generá el texto del artículo del blog con IA.';
                        $tipoMensaje = 'error';
                    } elseif (!empty($oferta['url_blog'])) {
                        $mensaje = 'Esta oferta ya está publicada en el blog: ' . $oferta['url_blog'];
                        $tipoMensaje = 'error';
                    } elseif (($publicacion['estado_blogger'] ?? '') === 'publicado') {
                        $mensaje = 'Este artículo ya fue enviado a Blogger. Si falta la URL, usá "Reintentar obtener URL".';
                        $tipoMensaje = 'error';
                    } else {
                        try {
                            $mailer = new Mailer();
                            $asunto = (string)$publicacion['titulo'];
                            $html = (string)$publicacion['contenido_html'];

                            $adjuntos = [];
                            $rutaPortada = COVERS_DIR . '/' . $ofertaId . '_portada.jpg';
                            if (file_exists($rutaPortada)) {
                                $adjuntos[] = [
                                    'ruta'   => $rutaPortada,
                                    'nombre' => 'portada.jpg',
                                    'mime'   => 'image/jpeg',
                                ];
                            }

                            $urlsBloqueadas = array_values(array_unique(array_merge(
                                editar_urls_ocupadas($pdo, $ofertaId),
                                BlogPublisher::urlsEnFeed(5)
                            )));
                            // Persistir la línea base para que un reintento posterior no tome entradas viejas
                            BlogPublisher::guardarLineaBase($ofertaId, $urlsBloqueadas);

                            $resultado = $mailer->enviar(BLOGGER_EMAIL_SECRETO, $asunto, $html, $adjuntos);

                            if (!$resultado['success']) {
                                $pdo->prepare("UPDATE publicaciones_blog SET estado_blogger = 'error', intento_email = intento_email + 1 WHERE id = ?")
                                    ->execute([$publicacion['id']]);
                                $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                    ->execute(['publicar_error', "Oferta #$ofertaId: " . ($resultado['error'] ?? 'desconocido')]);
                                $mensaje = 'Error enviando a Blogger: ' . ($resultado['error'] ?? 'desconocido');
                                $tipoMensaje = 'error';
                            } else {
                                // Correo aceptado por SMTP: buscar la URL en el feed (reintentos cortos)
                                $urlPublicada = BlogPublisher::buscarUrlPublicada($asunto, 3, 2, $urlsBloqueadas);

                                $pdo->beginTransaction();
                                $pdo->prepare("
                                    UPDATE ofertas_laborales
                                    SET url_blog = ?, estado = 'publicado', fecha_publicacion = NOW()
                                    WHERE id = ?
                                ")->execute([$urlPublicada, $ofertaId]);

                                $pdo->prepare("
                                    UPDATE publicaciones_blog
                                    SET estado_blogger = 'publicado', url_publicado = ?, intento_email = intento_email + 1
                                    WHERE id = ?
                                ")->execute([$urlPublicada, $publicacion['id']]);

                                if ($urlPublicada !== '') {
                                    BlogPublisher::inyectarUrlPiezas($pdo, $ofertaId, $urlPublicada);
                                    BlogPublisher::borrarLineaBase($ofertaId);
                                }

                                $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                    ->execute(['publicar_exito', "Oferta #$ofertaId publicada en Blogger: " . ($urlPublicada !== '' ? $urlPublicada : 'URL pendiente')]);
                                $pdo->commit();

                                if ($urlPublicada !== '') {
                                    $mensaje = 'Artículo enviado a Blogger correctamente. URL obtenida: ' . $urlPublicada;
                                } else {
                                    $mensaje = 'Artículo enviado a Blogger correctamente. La URL todavía no aparece en el feed: usá "Reintentar obtener URL" en unos segundos.';
                                }
                                $tipoMensaje = 'exito';
                            }
                        } catch (Throwable $e) {
                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }
                            $mensaje = 'Error publicando en Blogger: ' . $e->getMessage();
                            $tipoMensaje = 'error';
                        }
                    }
                }

                // ---------- REINTENTAR OBTENER URL DEL BLOG ----------
                elseif ($accion === 'reintentar_url') {
                    if (!empty($oferta['url_blog'])) {
                        $mensaje = 'La URL ya está guardada: ' . $oferta['url_blog'];
                        $tipoMensaje = 'exito';
                    } elseif (!$publicacion || ($publicacion['estado_blogger'] ?? '') !== 'publicado') {
                        $mensaje = 'Todavía no se envió el artículo a Blogger.';
                        $tipoMensaje = 'error';
                    } else {
                        try {
                            $urlEncontrada = BlogPublisher::buscarUrlPublicada(
                                (string)$publicacion['titulo'],
                                2,
                                2,
                                array_values(array_unique(array_merge(
                                    editar_urls_ocupadas($pdo, $ofertaId),
                                    BlogPublisher::leerLineaBase($ofertaId)
                                )))
                            );
                            if ($urlEncontrada === '') {
                                $mensaje = 'La entrada todavía no aparece en el feed del blog. Esperá unos segundos y reintentá.';
                                $tipoMensaje = 'error';
                            } else {
                                $pdo->beginTransaction();
                                $pdo->prepare("
                                    UPDATE ofertas_laborales
                                    SET url_blog = ?, estado = 'publicado', fecha_publicacion = COALESCE(fecha_publicacion, NOW())
                                    WHERE id = ?
                                ")->execute([$urlEncontrada, $ofertaId]);
                                $pdo->prepare("UPDATE publicaciones_blog SET url_publicado = ? WHERE id = ?")
                                    ->execute([$urlEncontrada, $publicacion['id']]);
                                BlogPublisher::inyectarUrlPiezas($pdo, $ofertaId, $urlEncontrada);
                                BlogPublisher::borrarLineaBase($ofertaId);
                                $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                    ->execute(['publicar_exito', "Oferta #$ofertaId URL obtenida tras reintento: $urlEncontrada"]);
                                $pdo->commit();

                                $mensaje = 'URL obtenida: ' . $urlEncontrada;
                                $tipoMensaje = 'exito';
                            }
                        } catch (Throwable $e) {
                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }
                            $mensaje = 'Error obteniendo la URL: ' . $e->getMessage();
                            $tipoMensaje = 'error';
                        }
                    }
                }
            }
        }
    }
}

// Recargar estado actualizado desde la BD
if ($oferta && $pdo) {
    try {
        $oferta = editar_cargar_oferta($pdo, $ofertaId);
        $publicacion = editar_cargar_publicacion($pdo, $ofertaId);
        $piezas = editar_cargar_piezas($pdo, $ofertaId);
    } catch (PDOException $e) {
        $mensaje = 'Error recargando los datos: ' . $e->getMessage();
        $tipoMensaje = 'error';
    }
}

$accionesHeader = '';
if ($oferta) {
    $btnsHeader = [];
    if (!empty($oferta['url_blog'])) {
        $btnsHeader[] = '<a href="' . h($oferta['url_blog']) . '" target="_blank" rel="noopener" class="btn btn-primary">Blog ↗</a>';
    }
    $labelsHeader = ['facebook' => 'FB', 'instagram' => 'IG', 'linkedin' => 'LI'];
    foreach ($labelsHeader as $redH => $labelH) {
        $piezaH = $piezas[$redH] ?? null;
        $urlH = !empty($piezaH['url_publicada']) ? (string)$piezaH['url_publicada'] : '';
        if ($urlH !== '') {
            $btnsHeader[] = '<a href="' . h($urlH) . '" target="_blank" rel="noopener" class="btn btn-primary">' . h($labelH) . ' ↗</a>';
        }
    }
    if ($btnsHeader) {
        $accionesHeader = implode(' ', $btnsHeader);
    }
}
ui_start(
    'Autopub · Gestionar oferta #' . $ofertaId,
    'index',
    '',
    'Oferta #' . $ofertaId,
    '',
    $accionesHeader,
    'title-sm'
);
?>

<?php if ($mensaje): ?>
    <div class="alert <?= $tipoMensaje === 'exito' ? 'success' : 'error' ?>" style="display:none;"><?= h($mensaje) ?></div>
    <div class="modal" id="msg-modal" aria-hidden="true">
        <div class="modal-overlay"></div>
        <div class="modal-card">
            <div class="modal-body">
                <span class="modal-icon"><?= $tipoMensaje === 'exito' ? '✓' : '!' ?></span>
                <p class="modal-text"><?= h($mensaje) ?></p>
            </div>
            <?php if (!empty($detalleMake)): ?>
                <div style="padding: 0 24px 12px;">
                    <span class="label" style="font-size:.72rem; text-transform:uppercase; letter-spacing:.08em; color:var(--dim);"><?= h($detalleLabel) ?></span>
                    <pre class="modal-pre"><?= h($detalleMake) ?></pre>
                </div>
            <?php endif; ?>
            <button class="btn btn-primary modal-close" type="button"><?= !empty($detalleMake) ? 'Cerrar' : 'Aceptar' ?></button>
        </div>
    </div>
<?php endif; ?>

<?php if ($oferta): ?>
<?php
$blogEnviado = $publicacion && ($publicacion['estado_blogger'] ?? '') === 'publicado';
$blogBloqueado = !empty($oferta['url_blog']) || $blogEnviado;
$portadaRuta = COVERS_DIR . '/' . $ofertaId . '_portada.jpg';
$portadaExiste = file_exists($portadaRuta);
$imagenOriginalRuta = UPLOADS_DIR . '/' . basename((string)($oferta['imagen_original'] ?? ''));
$imagenOriginalExiste = !empty($oferta['imagen_original']) && file_exists($imagenOriginalRuta);
?>
<form method="POST" action="editar.php?oferta_id=<?= h($oferta['id']) ?>" id="oferta-form">
    <input type="hidden" name="oferta_id" value="<?= h($oferta['id']) ?>">
    <input type="hidden" name="tab_activo" id="tab_activo" value="<?= h($tabActivo) ?>">

    <div class="tabs-wrap">
        <nav class="tabs" role="tablist" aria-label="Secciones de la oferta">
            <button class="tab-btn<?= $tabActivo === 'datos' ? ' active' : '' ?>" type="button" role="tab" aria-selected="<?= $tabActivo === 'datos' ? 'true' : 'false' ?>" data-tab="datos">Oferta laboral</button>
            <button class="tab-btn<?= $tabActivo === 'blog' ? ' active' : '' ?>" type="button" role="tab" aria-selected="<?= $tabActivo === 'blog' ? 'true' : 'false' ?>" data-tab="blog">Blog</button>
            <?php foreach ($tabsRedes as $tabId => $tabLabel): ?>
                <button class="tab-btn<?= $tabActivo === $tabId ? ' active' : '' ?>" type="button" role="tab" aria-selected="<?= $tabActivo === $tabId ? 'true' : 'false' ?>" data-tab="<?= h($tabId) ?>"><?= h($tabLabel) ?></button>
            <?php endforeach; ?>
        </nav>
    </div>

        <div class="tab-panels">
            <!-- ================= DATOS DE LA OFERTA (incluye imagen original) ================= -->
            <div class="tab-panel<?= $tabActivo === 'datos' ? ' active' : '' ?>" id="panel-datos">
                <div class="panel-head">
                    <h2 class="panel-title">Datos crudos de la oferta</h2>
                    <span class="panel-meta">Revisión humana</span>
                </div>

                <div class="datos-layout">
                    <aside class="datos-media">
                        <div class="datos-media-head">
                            <h3 class="datos-media-title">Imagen original</h3>
                            <span class="panel-meta">#<?= h($oferta['id']) ?> · <?= h((string)($oferta['estado'] ?? 'extraido')) ?></span>
                        </div>
                        <div class="img-frame img-original">
                            <?php if ($imagenOriginalExiste): ?>
                                <img src="<?= h(editar_url_archivo($imagenOriginalRuta)) ?>" alt="Foto de la oferta" loading="lazy">
                            <?php else: ?>
                                <div class="media-empty">Imagen no disponible</div>
                            <?php endif; ?>
                        </div>
                        <div class="img-caption">
                            <span><?= ui_badge((string)($oferta['estado'] ?? 'extraido')) ?></span>
                            <span>#<?= h($oferta['id']) ?></span>
                        </div>
                    </aside>

                    <div class="datos-form">
                        <div class="grid-2">
                    <div class="field">
                        <label class="label" for="titulo_puesto">Puesto <span class="req" aria-hidden="true">(*)</span></label>
                        <input class="input" type="text" id="titulo_puesto" name="titulo_puesto" value="<?= h($oferta['titulo_puesto'] ?? '') ?>" aria-required="true">
                    </div>
                    <div class="field">
                        <label class="label" for="empresa">Empresa</label>
                        <input class="input" type="text" id="empresa" name="empresa" value="<?= h($oferta['empresa'] ?? '') ?>">
                    </div>
                    <div class="field">
                        <label class="label" style="display:flex; align-items:center; gap:8px; font-weight:500; color:var(--text);">
                            <input type="checkbox" name="empresa_conocida" value="1" style="width:auto; margin:0;" <?= !empty($oferta['empresa_conocida']) ? 'checked' : '' ?>>
                            Empresa conocida en el medio
                        </label>
                    </div>
                    <div class="field">
                        <label class="label" style="display:flex; align-items:center; gap:8px; font-weight:500; color:var(--text);">
                            <input type="checkbox" name="aviso_pago" value="1" style="width:auto; margin:0;" <?= !empty($oferta['aviso_pago']) ? 'checked' : '' ?>>
                            Aviso pago
                        </label>
                    </div>
                </div>
                <div class="grid-2">
                    <div class="field">
                        <label class="label" for="localidad">Localidad <span class="req" aria-hidden="true">(*)</span></label>
                        <input class="input" type="text" id="localidad" name="localidad" value="<?= h($oferta['localidad'] ?? '') ?>" aria-required="true">
                    </div>
                    <div class="field">
                        <label class="label" for="fuente">Fuente</label>
                        <input class="input" type="text" id="fuente" name="fuente" value="<?= h($oferta['fuente'] ?? '') ?>" maxlength="500" placeholder="URL, email o texto de origen">
                    </div>
                </div>
                <div class="grid-2">
                    <div class="field">
                        <label class="label" for="fecha_publicacion">Fecha de publicación</label>
                        <?php
                        $fechaInputValor = '';
                        if (!empty($oferta['fecha_publicacion'])) {
                            $fechaTs = strtotime((string)$oferta['fecha_publicacion']);
                            $fechaInputValor = $fechaTs !== false ? date('Y-m-d', $fechaTs) : '';
                        }
                        $horarioInputValor = !empty($oferta['horario_publicacion'])
                            ? substr((string)$oferta['horario_publicacion'], 0, 5)
                            : '';
                        ?>
                        <input class="input" type="date" id="fecha_publicacion" name="fecha_publicacion" value="<?= h($fechaInputValor) ?>">
                    </div>
                    <div class="field">
                        <label class="label" for="horario_publicacion">Horario de publicación</label>
                        <input class="input" type="time" id="horario_publicacion" name="horario_publicacion" value="<?= h($horarioInputValor) ?>">
                    </div>
                </div>

                <div class="field">
                    <label class="label" for="descripcion">Descripción</label>
                    <textarea id="descripcion" name="descripcion"><?= h($oferta['descripcion'] ?? '') ?></textarea>
                </div>

                <div class="field">
                    <label class="label" for="tareas">Tareas</label>
                    <textarea id="tareas" name="tareas"><?= h($oferta['tareas'] ?? '') ?></textarea>
                </div>

                <div class="field">
                    <label class="label" for="requisitos">Requisitos</label>
                    <textarea id="requisitos" name="requisitos"><?= h($oferta['requisitos'] ?? '') ?></textarea>
                </div>

                <div class="field">
                    <label class="label" for="info_extra">Información extra</label>
                    <textarea id="info_extra" name="info_extra"><?= h($oferta['info_extra'] ?? '') ?></textarea>
                </div>

                <div class="field">
                    <label class="label" for="como_postularse">Cómo postularse</label>
                    <textarea id="como_postularse" name="como_postularse"><?= h($oferta['como_postularse'] ?? '') ?></textarea>
                    <p class="hint">Este dato se publica SOLO en el blog. NO se muestra en redes sociales.</p>
                </div>

                <div class="form-actions">
                    <button type="submit" name="accion" value="guardar_datos" class="btn btn-primary">Guardar datos</button>
                </div>
                    </div>
                </div>
            </div>

            <!-- ================= ARTÍCULO PARA EL BLOG ================= -->
            <div class="tab-panel<?= $tabActivo === 'blog' ? ' active' : '' ?>" id="panel-blog">
                <div class="panel-head">
                    <h2 class="panel-title">Artículo para el blog</h2>
                    <span class="panel-meta">Blogger · SEO</span>
                </div>

                    <?php if (!empty($oferta['url_blog'])): ?>
                        <div class="alert success">
                            <div>
                                <strong>Publicado en Blogger.</strong><br>
                                URL: <a href="<?= h($oferta['url_blog']) ?>" target="_blank" rel="noopener"><?= h($oferta['url_blog']) ?></a>
                            </div>
                        </div>
                    <?php elseif ($blogEnviado): ?>
                        <div class="alert success">
                            <div>
                                <strong>Artículo enviado a Blogger.</strong><br>
                                La URL pública todavía no aparece en el feed del blog. Probá «Reintentar obtener URL» en unos segundos.
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($publicacion): ?>
                        <div class="blog-layout">
                            <div class="blog-meta">
                                <div class="field">
                                    <label class="label" for="titulo_seo">Título SEO</label>
                                    <input class="input" type="text" id="titulo_seo" name="titulo_seo" value="<?= h($publicacion['titulo'] ?? '') ?>">
                                </div>
                                <div class="field">
                                    <label class="label" for="resumen_seo">Resumen SEO</label>
                                    <textarea id="resumen_seo" name="resumen_seo" rows="4"><?= h($publicacion['resumen_seo'] ?? '') ?></textarea>
                                </div>
                                <div class="field">
                                    <label class="label" for="etiquetas">Etiquetas</label>
                                    <input class="input" type="text" id="etiquetas" name="etiquetas" value="<?= h($publicacion['etiquetas'] ?? '') ?>">
                                </div>
                            </div>
                            <div class="field blog-media">
                                <span class="label">Imágenes generadas</span>
                                <div class="media-grid media-grid--single">
                                    <figure class="media-card">
                                        <div class="img-frame">
                                            <?php if ($portadaExiste): ?>
                                                <img src="<?= h(editar_url_archivo($portadaRuta)) ?>?v=<?= filemtime($portadaRuta) ?>" alt="Portada del blog" loading="lazy">
                                            <?php else: ?>
                                                <div class="media-empty">Sin generar</div>
                                            <?php endif; ?>
                                        </div>
                                        <figcaption><span>Portada</span><span>Blog</span></figcaption>
                                    </figure>
                                </div>
                            </div>
                        </div>
                        <div class="editor-grid">
                            <div class="field">
                                <label class="label" for="contenido_html">Bloque de código HTML</label>
                                <textarea class="code-area" id="contenido_html" name="contenido_html" rows="16"><?= h($publicacion['contenido_html'] ?? '') ?></textarea>
                            </div>
                            <div class="field">
                                <span class="label">Vista previa HTML</span>
                                <div class="prose editor-preview" id="preview_html"><?= $publicacion['contenido_html'] ?? '' ?></div>
                            </div>
                        </div>
                    <?php else: ?>
                        <p class="hint" style="margin-top:0;">Todavía no generaste el artículo. Presioná «Generar otro texto con IA».</p>
                    <?php endif; ?>

                    <div class="toolbar">
                        <?php if (!$publicacion && !$blogBloqueado): ?>
                            <button type="submit" name="accion" value="generar_todo" class="btn btn-primary"
                                onclick="return confirm('¿Generar el artículo del blog y las 3 redes con una sola llamada de IA? Se crean las 4 piezas y las imágenes.')">Generar blog + 3 redes (1 IA)</button>
                        <?php endif; ?>

                        <button type="submit" name="accion" value="generar_blog" class="btn"
                            <?php if ($blogBloqueado): ?>disabled title="Ya fue enviado o publicado en Blogger"<?php endif; ?>>Generar otro texto con IA</button>

                        <button type="submit" name="accion" value="guardar_datos" class="btn btn-primary">Guardar cambios</button>

                        <button type="submit" name="accion" value="publicar_blog" class="btn btn-primary"
                            <?php if (!$publicacion || $blogBloqueado): ?>disabled title="<?= !$publicacion ? 'Primero generá el texto con IA' : 'Ya fue enviado o publicado en Blogger' ?>"<?php else: ?>onclick="return confirm('¿Confirmás publicar este artículo en Blogger? Se enviará por correo electrónico.')"<?php endif; ?>>Publicar</button>

                        <?php if ($blogEnviado && empty($oferta['url_blog'])): ?>
                            <button type="submit" name="accion" value="reintentar_url" class="btn btn-warn">Reintentar obtener URL</button>
                        <?php endif; ?>

                        <?php if (!empty($oferta['url_blog'])): ?>
                            <a href="<?= h($oferta['url_blog']) ?>" target="_blank" rel="noopener" class="btn btn-success">Ver ↗</a>
                        <?php endif; ?>
                    </div>
                </div>

            <!-- ================= REDES SOCIALES ================= -->
            <?php foreach ($ordenRedes as $i => $red): ?>
                <?php
                $labelRed = $labelsRed[$red];
                $esHistoria = in_array($red, ['facebook_historia', 'instagram_historia'], true);
                $pieza = $piezas[$red] ?? null;
                $textoCopia = (string)($pieza['texto_copia'] ?? '');
                $archivoImagen = (string)($pieza['archivo_imagen'] ?? ($ofertaId . '_' . $red . '.jpg'));
                $rutaImagenRed = SOCIAL_DIR . '/' . $red . '/' . basename($archivoImagen);
                $imagenRedExiste = file_exists($rutaImagenRed);
                $estadoPieza = (string)($pieza['estado'] ?? 'sin generar');
                $redPendienteUrl = $textoCopia !== '' && empty($oferta['url_blog']) && str_contains($textoCopia, '[ENLACE_AL_BLOG]');
                $piezaPublicada = $estadoPieza === 'publicado';
                $piezaEnviada = $estadoPieza === 'enviado_make';
                $esMeta = in_array($red, ['facebook', 'instagram', 'facebook_historia', 'instagram_historia'], true);
                ?>
                <div class="tab-panel<?= $esHistoria ? ' tab-panel--historia' : '' ?><?= $tabActivo === $red ? ' active' : '' ?>" id="panel-<?= h($red) ?>">
                    <div class="panel-head">
                        <h2 class="panel-title"><?= $esHistoria ? h($labelRed) : 'Artículo para ' . h($labelRed) ?></h2>
                        <span class="panel-meta"><?= h($labelRed) ?> · <?= h($estadoPieza) ?></span>
                    </div>

                        <div class="red-layout">
                            <div class="field">
                                <label class="label" for="copia_<?= h($red) ?>"><?= $esHistoria ? 'Texto para la historia' : 'Descripción o copy' ?></label>
                                <textarea id="copia_<?= h($red) ?>" name="copia_<?= h($red) ?>" rows="8" placeholder="Generá el texto con IA para ver la descripción o copy."><?= h($textoCopia) ?></textarea>
                            </div>

                            <div class="field red-media">
                                <span class="label">Imágenes generadas</span>
                                <div class="media-grid media-grid--single">
                                    <figure class="media-card">
                                        <div class="img-frame">
                                            <?php if ($imagenRedExiste): ?>
                                                <img src="<?= h(editar_url_archivo($rutaImagenRed)) ?>?v=<?= filemtime($rutaImagenRed) ?>" alt="Imagen para <?= h($labelRed) ?>" loading="lazy">
                                            <?php else: ?>
                                                <div class="media-empty">Sin generar</div>
                                            <?php endif; ?>
                                        </div>
                                        <figcaption><span><?= h($labelRed) ?></span><span><?= $esHistoria ? 'Historia' : 'Redes' ?></span></figcaption>
                                    </figure>
                                </div>
                            </div>
                        </div>

                        <div class="toolbar">
                            <button type="submit" name="accion" value="generar_<?= h($red) ?>" class="btn">Generar otro texto con IA</button>

                            <button type="submit" name="accion" value="guardar_datos" class="btn">Guardar cambios</button>

                            <?php
                            $urlPublicada = (string)($pieza['url_publicada'] ?? '');
                            $urlVer = $urlPublicada !== '' ? $urlPublicada : '';
                            ?>

                            <?php if ($esMeta): ?>
                            <button type="submit" name="accion" value="publicar_meta_<?= h($red) ?>" class="btn btn-warn"
                                <?php if ($piezaPublicada): ?>disabled title="Esta pieza ya está marcada como publicada"
                                <?php elseif (trim($textoCopia) === ''): ?>disabled title="Primero generá el texto con IA"
                                <?php elseif ($redPendienteUrl): ?>disabled title="Publicá primero el artículo en el blog para obtener la URL"
                                <?php elseif (!$imagenRedExiste): ?>disabled title="Falta la imagen de esta pieza"
                                <?php else: ?>onclick="return confirm('¿Publicar ahora la pieza de <?= h($labelRed) ?> directamente en Meta? Se publicarán el texto y la imagen reales. Revisá el texto y la imagen antes.')"<?php endif; ?>><?= $piezaPublicada ? 'Publicada ✓' : 'Publicar' ?></button>
                                <?php if ($urlVer !== ''): ?>
                                    <a href="<?= h($urlVer) ?>" target="_blank" rel="noopener" class="btn btn-sm">Ver ↗</a>
                                <?php endif; ?>
                            <?php else: ?>
                            <button type="submit" name="accion" value="enviar_make_<?= h($red) ?>" class="btn btn-warn"
                                <?php if ($piezaPublicada): ?>disabled title="Esta pieza ya está marcada como publicada"
                                <?php elseif (trim($textoCopia) === ''): ?>disabled title="Primero generá el texto con IA"
                                <?php elseif ($redPendienteUrl): ?>disabled title="Publicá primero el artículo en el blog para obtener la URL"
                                <?php elseif (!$imagenRedExiste): ?>disabled title="Falta la imagen de esta pieza"
                                <?php elseif ($piezaEnviada): ?>onclick="return confirm('Esta pieza ya fue enviada a Make. Reenviar puede duplicar la publicación si Make ya la publicó. ¿Reenviar de todos modos?')"
                                <?php else: ?>onclick="return confirm('¿Publicar la pieza de <?= h($labelRed) ?> vía Make? Se enviará el texto y la imagen pública a la automatización. Revisá el texto y la imagen antes.')"<?php endif; ?>><?= $piezaPublicada ? 'Publicada ✓' : ($piezaEnviada ? 'Reenviar' : 'Publicar') ?></button>

                                <?php if (!$piezaPublicada): ?>
                                <button type="submit" name="accion" value="publicar_<?= h($red) ?>" class="btn"
                                    <?php if (!$piezaEnviada): ?>disabled title="Primero usá «Publicar»; cuando Make confirme, marcá acá"
                                    <?php elseif ($redPendienteUrl): ?>disabled title="Publicá primero el artículo en el blog para obtener la URL"
                                    <?php else: ?>onclick="return confirm('¿Confirmás que Make ya publicó la pieza en <?= h($labelRed) ?>? Esto solo cambia el estado en el sistema, no publica en la red.')"<?php endif; ?>>Marcar como publicada</button>
                                <?php endif; ?>

                                <?php if ($urlVer !== ''): ?>
                                    <a href="<?= h($urlVer) ?>" target="_blank" rel="noopener" class="btn btn-sm">Ver ↗</a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                </div>
            <?php endforeach; ?>
        </div>
</form>
<?php endif; ?>

<script>
(function () {
    var tabs = document.querySelectorAll('.tab-btn');
    var panels = document.querySelectorAll('.tab-panel');
    if (!tabs.length || !panels.length) return;

    var tabInput = document.getElementById('tab_activo');

    function showTab(tabId) {
        tabs.forEach(function (t) {
            var active = t.getAttribute('data-tab') === tabId;
            t.classList.toggle('active', active);
            t.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        panels.forEach(function (p) {
            var active = p.getAttribute('id') === 'panel-' + tabId;
            p.classList.toggle('active', active);
        });
        if (tabInput) tabInput.value = tabId;
        try {
            var url = new URL(window.location.href);
            url.searchParams.set('tab', tabId);
            window.history.replaceState({}, '', url.toString());
        } catch (e) {}
    }

    if (tabInput) {
        var tabInicial = document.querySelector('.tab-btn.active');
        if (tabInicial) {
            var tabIdInicial = tabInicial.getAttribute('data-tab');
            tabInput.value = tabIdInicial;
            try {
                var urlInicial = new URL(window.location.href);
                if (urlInicial.searchParams.get('tab') !== tabIdInicial) {
                    urlInicial.searchParams.set('tab', tabIdInicial);
                    window.history.replaceState({}, '', urlInicial.toString());
                }
            } catch (e) {}
        }
    }

    tabs.forEach(function (btn) {
        btn.addEventListener('click', function () {
            showTab(btn.getAttribute('data-tab'));
        });
    });

    // Auto-abrir popup si hay un mensaje
    var modal = document.getElementById('msg-modal');
    var closeBtn = document.querySelector('.modal-close');
    if (modal) {
        modal.removeAttribute('aria-hidden');
        modal.setAttribute('aria-hidden', 'false');
    }
    if (closeBtn && modal) {
        closeBtn.addEventListener('click', function () {
            modal.setAttribute('aria-hidden', 'true');
        });
    }

    // Sincronización en vivo del editor HTML con la vista previa
    var editorHtml = document.getElementById('contenido_html');
    var previewHtml = document.getElementById('preview_html');
    if (editorHtml && previewHtml) {
        function syncPreview() {
            previewHtml.innerHTML = editorHtml.value || '';
        }
        editorHtml.addEventListener('input', syncPreview);
        editorHtml.addEventListener('keyup', syncPreview);
        syncPreview();
    }
})();
</script>
<?php ui_end(); ?>
