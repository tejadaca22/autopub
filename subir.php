<?php
// ============================================
// Autopub - Subir captura y extraer datos con IA
// Subida → OpenRouter → guardar en BD → redirigir a editar.php
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/OpenRouterClient.php';
require_once __DIR__ . '/clases/Ui.php';

$mensaje = '';
$tipoMensaje = '';
$fuenteValor = '';

// La generación hace una llamada de IA por canal (blog + 3 redes): ampliamos el límite.
@set_time_limit(180);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fuenteValor = trim((string)($_POST['fuente'] ?? ''));
    $archivo = $_FILES['imagen'] ?? null;

    if (!$archivo || (int)($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $mensaje = 'Tenés que seleccionar una captura de imagen (JPG, PNG o WEBP).';
        $tipoMensaje = 'error';
    } elseif ($fuenteValor === '') {
        $mensaje = 'La fuente es obligatoria. Escribí una URL, email o texto de donde salió la oferta.';
        $tipoMensaje = 'error';
    } elseif ((int)$archivo['error'] !== UPLOAD_ERR_OK) {
        $mensaje = 'Error al subir la imagen. Código: ' . (int)$archivo['error'];
        $tipoMensaje = 'error';
    } else {
        $mime = mime_content_type($archivo['tmp_name']);
        $extensiones = [
            'image/jpeg' => 'jpg',
            'image/jpg'  => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];

        if ($mime === false || !isset($extensiones[$mime])) {
            $mensaje = 'Tipo de archivo no permitido. Usá JPG, PNG o WEBP.';
            $tipoMensaje = 'error';
        } else {
            if (!is_dir(UPLOADS_DIR)) {
                @mkdir(UPLOADS_DIR, 0755, true);
            }

            $nombreArchivo = uniqid('oferta_', true) . '.' . $extensiones[$mime];
            $rutaDestino = UPLOADS_DIR . '/' . $nombreArchivo;

            if (!move_uploaded_file($archivo['tmp_name'], $rutaDestino)) {
                $mensaje = 'No se pudo guardar la imagen en el servidor.';
                $tipoMensaje = 'error';
            } else {
                $cliente = new OpenRouterClient();
                $resultado = $cliente->extraerOfertaDesdeImagen($rutaDestino);

                if (!$resultado['success']) {
                    @unlink($rutaDestino);
                    $mensaje = 'Error de OpenRouter: ' . ($resultado['error'] ?? 'desconocido');
                    $tipoMensaje = 'error';
                } else {
                    $datosExtraidos = $resultado['data'] ?? [];
                    $fuenteGuardar = function_exists('mb_substr')
                        ? mb_substr($fuenteValor, 0, 500, 'UTF-8')
                        : substr($fuenteValor, 0, 500);

                    try {
                        $pdo = db();
                        $empresaConocida = !empty($_POST['empresa_conocida']) ? 1 : 0;
                        $avisoPago = !empty($_POST['aviso_pago']) ? 1 : 0;
                        $fechaPublicacion = $_POST['fecha_publicacion'] ?? '';
                        $horarioPublicacion = $_POST['horario_publicacion'] ?? '';

                        $stmt = $pdo->prepare("
                            INSERT INTO ofertas_laborales
                            (titulo_puesto, empresa, empresa_conocida, aviso_pago, localidad, descripcion, tareas, requisitos, info_extra, como_postularse, fuente, imagen_original, fecha_publicacion, horario_publicacion, estado)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'extraido')
                        ");
                        $stmt->execute([
                            (string)($datosExtraidos['titulo_puesto'] ?? ''),
                            (string)($datosExtraidos['empresa'] ?? ''),
                            $empresaConocida,
                            $avisoPago,
                            (string)($datosExtraidos['localidad'] ?? ''),
                            (string)($datosExtraidos['descripcion'] ?? ''),
                            (string)($datosExtraidos['tareas'] ?? ''),
                            (string)($datosExtraidos['requisitos'] ?? ''),
                            (string)($datosExtraidos['info_extra'] ?? ''),
                            (string)($datosExtraidos['como_postularse'] ?? ''),
                            $fuenteGuardar,
                            $nombreArchivo,
                            $fechaPublicacion !== '' ? $fechaPublicacion : null,
                            $horarioPublicacion !== '' ? $horarioPublicacion : null,
                        ]);
                        $ofertaId = (int)$pdo->lastInsertId();

                        $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                            ->execute(['extraer_ia', "Oferta #$ofertaId extraída desde imagen $nombreArchivo"]);

                        // ---------- GENERAR TODOS LOS TEXTOS CON IA (blog + 3 redes) ----------
                        try {
                            $ofertaIa = array_merge($datosExtraidos, [
                                'fuente'              => $fuenteGuardar,
                                'imagen_original'     => $nombreArchivo,
                                'empresa_conocida'    => $empresaConocida,
                                'aviso_pago'          => $avisoPago,
                                'fecha_publicacion'   => $fechaPublicacion,
                                'horario_publicacion' => $horarioPublicacion,
                            ]);
                            $cliente = new OpenRouterClient();
                            // Una llamada por canal: respeta el prompt configurado en Administración.
                            $resultadoIA = $cliente->redactarTodo($ofertaIa, '[ENLACE_AL_BLOG]');

                            if ($resultadoIA['success']) {
                                $paquete = is_array($resultadoIA['data'] ?? null) ? $resultadoIA['data'] : [];
                                $datosIA = is_array($paquete['blog'] ?? null) ? $paquete['blog'] : [];
                                $copiasRedes = is_array($paquete['redes'] ?? null) ? $paquete['redes'] : [];

                                $tituloSeo = trim((string)($datosIA['titulo_seo'] ?? ''));
                                $resumenSeo = trim((string)($datosIA['resumen_seo'] ?? ''));
                                $etiquetas = trim((string)($datosIA['etiquetas'] ?? ''));
                                $contenidoHtml = trim((string)($datosIA['contenido_html'] ?? ''));

                                if ($tituloSeo !== '' && $contenidoHtml !== '') {
                                    $pdo->prepare("
                                        INSERT INTO publicaciones_blog
                                        (oferta_id, titulo, resumen_seo, etiquetas, contenido_html, estado_blogger, intento_email)
                                        VALUES (?, ?, ?, ?, ?, 'borrador', 0)
                                    ")->execute([$ofertaId, $tituloSeo, $resumenSeo, $etiquetas, $contenidoHtml]);

                                    $pdo->prepare("DELETE FROM piezas_redes_sociales WHERE oferta_id = ?")->execute([$ofertaId]);
                                    foreach (['facebook', 'instagram', 'linkedin'] as $plataforma) {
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

                                    // NOTA: No se generan imágenes aquí desde subir.php.
                                    // Las imágenes se generarán luego desde editar.php (botón "Generar portada" / "Generar todas").
                                    // Esto evita la generación robótica de titulares motion graphic.
                                    // GenerarTodas() queda habilitado en editar.php para control manual.

                                    $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                        ->execute(['generar_todo', "Oferta #$ofertaId: textos generados con IA desde subir.php (blog + 3 redes, sin imágenes)"]);

                                    if (!empty($resultadoIA['errores'])) {
                                        $fallos = [];
                                        foreach ($resultadoIA['errores'] as $red => $detalleError) {
                                            $fallos[] = $red . ': ' . $detalleError;
                                        }
                                        $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                            ->execute(['generar_advertencia', "Oferta #$ofertaId: redes sin texto -> " . implode(' | ', $fallos)]);
                                    }
                                }
                            } else {
                                $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                    ->execute(['generar_advertencia', "Oferta #$ofertaId: IA no devolvió textos (" . ($resultadoIA['error'] ?? 'desconocido') . ")"]);
                            }
                        } catch (Throwable $eGen) {
                            $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                                ->execute(['generar_error', "Oferta #$ofertaId: " . $eGen->getMessage()]);
                        }

                        header('Location: editar.php?oferta_id=' . $ofertaId);
                        exit;
                    } catch (PDOException $e) {
                        @unlink($rutaDestino);
                        $mensaje = 'Error guardando en la base de datos: ' . $e->getMessage();
                        $tipoMensaje = 'error';
                    }
                }
            }
        }
    }
}

ui_start(
    'Autopub · Subir oferta laboral',
    'subir',
    '',
    'Nueva oferta',
    ''
);
?>

<?php if ($mensaje): ?>
    <div class="alert <?= $tipoMensaje === 'exito' ? 'success' : 'error' ?>"><?= h($mensaje) ?></div>
<?php endif; ?>

<section class="panel" style="--d:.05s">
    <div class="panel-head">
        <h2 class="panel-title">Cargar oferta</h2>
        <span class="panel-meta">JPG · PNG · WEBP</span>
    </div>

    <form method="POST" enctype="multipart/form-data" class="upload-form">
        <div class="field" style="width:100%; margin-bottom:0;">
            <label class="label" for="imagen">Captura de imagen <span class="req">Obligatorio</span></label>
            <label class="file-drop" for="imagen">
                <input type="file" name="imagen" id="imagen" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required>
                <span class="fd-icon" aria-hidden="true">↑</span>
                <span class="fd-title" id="fd-title">Arrastrá o tocá para seleccionar una imagen</span>
                <span class="fd-meta">Procesada con OpenRouter Vision</span>
            </label>
        </div>

        <div class="field" style="width:100%; margin-bottom:0;">
            <label class="label" for="fuente">Fuente <span class="req">Obligatorio</span></label>
            <input class="input" type="text" id="fuente" name="fuente" value="<?= h($fuenteValor) ?>" maxlength="500" placeholder="URL, email o texto de donde salió la oferta" required>
        </div>

        <div class="field" style="width:100%; margin-bottom:0;">
            <label class="label" style="display:flex; align-items:center; gap:8px; font-weight:500; color:var(--text);">
                <input type="checkbox" name="empresa_conocida" value="1" style="width:auto; margin:0;">
                Empresa conocida en el medio
            </label>
            <label class="label" style="display:flex; align-items:center; gap:8px; font-weight:500; color:var(--text);">
                <input type="checkbox" name="aviso_pago" value="1" style="width:auto; margin:0;">
                Aviso pago
            </label>
        </div>

        <div class="grid-2" style="width:100%; margin-bottom:0;">
            <div class="field">
                <label class="label" for="fecha_publicacion">Fecha de publicación</label>
                <input class="input" type="date" id="fecha_publicacion" name="fecha_publicacion">
            </div>
            <div class="field">
                <label class="label" for="horario_publicacion">Horario de publicación</label>
                <input class="input" type="time" id="horario_publicacion" name="horario_publicacion">
            </div>
        </div>

        <button type="submit" class="btn btn-primary btn-lg">Procesar con IA</button>
    </form>
</section>

<script>
(function () {
    var input = document.getElementById('imagen');
    var title = document.getElementById('fd-title');
    if (!input || !title) return;
    input.addEventListener('change', function () {
        title.textContent = (input.files && input.files[0])
            ? input.files[0].name
            : 'Arrastrá o tocá para seleccionar una imagen';
    });
})();
</script>
<?php ui_end(); ?>
