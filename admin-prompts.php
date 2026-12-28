<?php
// ============================================
// Autopub - Administración · Prompts de IA
// Un prompt editable por canal: Blog, Facebook, Instagram, LinkedIn e Historias.
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Auth.php';
auth_requerir_login();
require_once __DIR__ . '/clases/Ajustes.php';
require_once __DIR__ . '/clases/Ui.php';

$mensaje = '';
$tipoMensaje = '';
$canales = AJUSTES_CANALES;
$canalActivo = 'blog';

if (isset($_GET['canal']) && is_string($_GET['canal']) && isset($canales[$_GET['canal']])) {
    $canalActivo = $_GET['canal'];
}

// ------------------------------------------------------------------
// Acciones POST (guardar / restaurar)
// ------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = (string)($_POST['accion'] ?? '');
    $canal = (string)($_POST['canal'] ?? '');

    if (!isset($canales[$canal])) {
        $mensaje = 'El canal indicado no es válido.';
        $tipoMensaje = 'error';
    } else {
        $canalActivo = $canal;

        try {
            if ($accion === 'guardar') {
                $prompt = trim((string)($_POST['prompt'] ?? ''));
                if ($prompt === '') {
                    $mensaje = 'El prompt no puede quedar vacío. Si querés volver al original, usá «Restaurar predeterminado».';
                    $tipoMensaje = 'error';
                } else {
                    ajustes_set(ajustes_clave_prompt($canal), $prompt);
                    logEvent('admin_prompt', "Prompt de {$canales[$canal]} actualizado");
                    header('Location: admin-prompts.php?msg=guardado&canal=' . urlencode($canal));
                    exit;
                }
            } elseif ($accion === 'restaurar') {
                ajustes_delete(ajustes_clave_prompt($canal));
                logEvent('admin_prompt', "Prompt de {$canales[$canal]} restaurado al predeterminado");
                header('Location: admin-prompts.php?msg=restaurado&canal=' . urlencode($canal));
                exit;
            } else {
                $mensaje = 'Acción no reconocida.';
                $tipoMensaje = 'error';
            }
        } catch (Throwable $e) {
            $mensaje = 'No se pudo guardar el prompt: ' . $e->getMessage();
            $tipoMensaje = 'error';
        }
    }
}

// Mensajes flash
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'guardado') {
        $mensaje = 'Prompt guardado. La IA lo usará en la próxima generación de ese canal.';
        $tipoMensaje = 'exito';
    } elseif ($_GET['msg'] === 'restaurado') {
        $mensaje = 'Prompt restaurado al texto predeterminado del sistema.';
        $tipoMensaje = 'exito';
    }
}

// Estado de la tabla de configuración
$dbOk = true;
$dbError = '';
try {
    ajustes_tabla_asegurar();
} catch (Throwable $e) {
    $dbOk = false;
    $dbError = $e->getMessage();
}

// Oferta de ejemplo para la vista previa del prompt final
$ofertaDemo = [
    'titulo_puesto'    => 'Auxiliar de Producción',
    'empresa'          => 'Sofía',
    'localidad'        => 'General Güemes, Salta',
    'descripcion'      => 'Sofía busca un Auxiliar de Producción para sumarse a su equipo en la planta de General Güemes.',
    'tareas'           => "Asistir al Gestor de Fábrica en la coordinación de producción.\nVerificar el cumplimiento de las normas de BPM.",
    'requisitos'       => "Estudiante avanzado o graduado en Ingeniería Industrial o carreras afines.\nDisponibilidad para trabajar de forma presencial.",
    'info_extra'       => 'Jornada completa. Beneficios de convenio.',
    'como_postularse'  => 'Enviá tu CV a avicolasofia21@gmail.com con el asunto: Aux. Producción',
    'fuente'           => 'https://www.linkedin.com/feed/',
    'empresa_conocida' => 1,
    'aviso_pago'       => 0,
    'fecha_publicacion'   => '2026-12-22',
    'horario_publicacion' => '09:00',
];

ui_start(
    'Autopub · Prompts de IA',
    'admin-prompts',
    '',
    'Prompts de IA',
    '',
    '',
    'title-sm'
);
?>

<?php if ($mensaje): ?>
    <div class="alert <?= $tipoMensaje === 'exito' ? 'success' : 'error' ?>"><?= h($mensaje) ?></div>
<?php endif; ?>

<?php if (!$dbOk): ?>
    <div class="alert error">
        No se pudo preparar la tabla de configuración: <?= h($dbError) ?>
        <br>Ejecutá este SQL en phpMyAdmin y recargá la página:
        <pre class="sql-box">CREATE TABLE IF NOT EXISTS `configuracion` (
  `clave` VARCHAR(100) NOT NULL,
  `valor` LONGTEXT DEFAULT NULL,
  `actualizado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`clave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;</pre>
    </div>
<?php endif; ?>

<div class="tabs-wrap">
    <div class="tabs" role="tablist" aria-label="Prompts por canal">
        <?php foreach ($canales as $canal => $label): ?>
            <button type="button"
                class="tab-btn<?= $canalActivo === $canal ? ' active' : '' ?>"
                data-tab="<?= h($canal) ?>"
                role="tab"
                aria-selected="<?= $canalActivo === $canal ? 'true' : 'false' ?>"
                aria-controls="panel-<?= h($canal) ?>">
                <?= h($label) ?>
            </button>
        <?php endforeach; ?>
    </div>
</div>

<div class="tab-panels">
    <?php foreach ($canales as $canal => $label): ?>
        <?php
        $prompt = ajustes_prompt($canal);
        $esPersonalizado = ajustes_prompt_personalizado($canal);
        $promptFinal = ajustes_prompt_completo($canal, $ofertaDemo, '[ENLACE_AL_BLOG]');
        $demoValores = ajustes_valores_prompt($ofertaDemo, $canal, '[ENLACE_AL_BLOG]');
        $demoDatos = ajustes_bloque_datos($ofertaDemo, $canal, '[ENLACE_AL_BLOG]');
        $demoRespuesta = ajustes_bloque_respuesta($canal);
        $demoJson = json_encode(
            ['valores' => $demoValores, 'datos' => $demoDatos, 'respuesta' => $demoRespuesta],
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        ?>
        <section class="tab-panel<?= $canalActivo === $canal ? ' active' : '' ?>" id="panel-<?= h($canal) ?>" role="tabpanel">
            <div class="panel-head">
                <h2 class="panel-title">Prompt · <?= h($label) ?></h2>
                <span class="panel-meta">
                    <?= $esPersonalizado ? 'Personalizado' : 'Predeterminado' ?>
                </span>
            </div>

            <form method="post" action="admin-prompts.php" class="prompt-form">
                <input type="hidden" name="canal" value="<?= h($canal) ?>">

                <div class="ph-chips ph-chips--row" data-target="prompt-<?= h($canal) ?>">
                    <span class="ph-label">Insertar:</span>
                    <?php foreach (ajustes_placeholders() as $placeholder => $descripcion): ?>
                        <button type="button" class="ph-chip" data-ph="<?= h($placeholder) ?>" title="<?= h($descripcion) ?>">
                            <?= h($placeholder) ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <div class="grid-2">
                    <div class="field">
                        <label class="label" for="prompt-<?= h($canal) ?>">Instrucciones para la IA</label>

                        <textarea class="input code-area prompt-area prompt-box"
                            id="prompt-<?= h($canal) ?>"
                            name="prompt"
                            data-preview="preview-<?= h($canal) ?>"
                            rows="22"
                            spellcheck="false"><?= h($prompt) ?></textarea>
                    </div>

                    <div class="field">
                        <label class="label">Prompt final</label>
                        <pre class="editor-preview prompt-box" id="preview-<?= h($canal) ?>" style="margin:0;"><?= h($promptFinal) ?></pre>
                    </div>
                </div>

                <script type="application/json" class="prompt-demo" data-canal="<?= h($canal) ?>"><?= $demoJson ?></script>

                <div class="form-actions">
                    <button type="submit" name="accion" value="guardar" class="btn btn-primary"<?= $dbOk ? '' : ' disabled' ?>>
                        Guardar prompt
                    </button>
                    <button type="submit" name="accion" value="restaurar" class="btn"<?= $dbOk ? '' : ' disabled' ?>
                        onclick="return confirm('¿Restaurar el prompt de <?= h($label) ?> al texto predeterminado? Se perderán los cambios guardados.');">
                        Restaurar predeterminado
                    </button>
                </div>
            </form>
        </section>
    <?php endforeach; ?>
</div>

<script>
(function () {
    var botones = Array.prototype.slice.call(document.querySelectorAll('.tab-btn'));
    var paneles = Array.prototype.slice.call(document.querySelectorAll('.tab-panel'));

    function mostrar(canal) {
        botones.forEach(function (b) {
            var activo = b.dataset.tab === canal;
            b.classList.toggle('active', activo);
            b.setAttribute('aria-selected', activo ? 'true' : 'false');
        });
        paneles.forEach(function (p) {
            p.classList.toggle('active', p.id === 'panel-' + canal);
        });
    }

    botones.forEach(function (b) {
        b.addEventListener('click', function () {
            mostrar(b.dataset.tab);
            if (window.history && window.history.replaceState) {
                var url = new URL(window.location.href);
                url.searchParams.set('canal', b.dataset.tab);
                window.history.replaceState({}, '', url);
            }
        });
    });

    // Sincronización en vivo: Instrucciones -> Prompt final
    var demos = {};
    Array.prototype.slice.call(document.querySelectorAll('script.prompt-demo')).forEach(function (el) {
        try {
            demos[el.dataset.canal] = JSON.parse(el.textContent);
        } catch (e) {}
    });

    function renderPreview(textarea) {
        var previewId = textarea.dataset.preview;
        var preview = previewId ? document.getElementById(previewId) : null;
        if (!preview) return;
        var panel = textarea.closest('.tab-panel');
        var canal = panel ? panel.id.replace('panel-', '') : '';
        var demo = demos[canal];
        if (!demo) return;

        var texto = textarea.value;
        Object.keys(demo.valores).forEach(function (ph) {
            texto = texto.split(ph).join(demo.valores[ph]);
        });
        texto = texto.replace(/\s+$/, '');
        preview.textContent = texto + "\n\n" + demo.datos + "\n\n" + demo.respuesta;
    }

    Array.prototype.slice.call(document.querySelectorAll('textarea[data-preview]')).forEach(function (textarea) {
        textarea.addEventListener('input', function () { renderPreview(textarea); });
    });

    // Insertar placeholder en la posición del cursor
    Array.prototype.slice.call(document.querySelectorAll('.ph-chips')).forEach(function (grupo) {
        var textarea = document.getElementById(grupo.dataset.target);
        if (!textarea) return;

        grupo.addEventListener('click', function (ev) {
            var chip = ev.target.closest('.ph-chip');
            if (!chip) return;
            ev.preventDefault();

            var ph = chip.dataset.ph || '';
            var inicio = typeof textarea.selectionStart === 'number' ? textarea.selectionStart : textarea.value.length;
            var fin = typeof textarea.selectionEnd === 'number' ? textarea.selectionEnd : inicio;

            textarea.value = textarea.value.slice(0, inicio) + ph + textarea.value.slice(fin);
            textarea.focus();
            var pos = inicio + ph.length;
            textarea.setSelectionRange(pos, pos);
            renderPreview(textarea);
        });
    });
})();
</script>

<?php ui_end(); ?>
