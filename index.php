<?php
// ============================================
// Autopub - Panel principal
// Listado de ofertas registradas
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Ui.php';

$mensaje = '';
$tipoMensaje = '';

// Eliminar oferta (POST + redirect)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'eliminar') {
    $eliminarId = filter_input(INPUT_POST, 'oferta_id', FILTER_VALIDATE_INT);
    if (!$eliminarId) {
        $mensaje = 'No se indicó una oferta válida para eliminar.';
        $tipoMensaje = 'error';
    } else {
        try {
            $pdo = db();
            $stmt = $pdo->prepare("SELECT id, titulo_puesto, imagen_original FROM ofertas_laborales WHERE id = ?");
            $stmt->execute([$eliminarId]);
            $ofertaEliminar = $stmt->fetch();

            if (!$ofertaEliminar) {
                header('Location: index.php?msg=oferta_no_encontrada');
                exit;
            }

            // Eliminar primero las tablas hijas (por si el hosting no aplicó las FK ON DELETE CASCADE)
            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM piezas_redes_sociales WHERE oferta_id = ?")->execute([$eliminarId]);
            $pdo->prepare("DELETE FROM publicaciones_blog WHERE oferta_id = ?")->execute([$eliminarId]);
            $pdo->prepare("DELETE FROM ofertas_laborales WHERE id = ?")->execute([$eliminarId]);
            $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                ->execute(['eliminar_oferta', "Oferta #$eliminarId eliminada: " . $ofertaEliminar['titulo_puesto']]);
            $pdo->commit();

            // Limpieza de archivos asociados
            if (!empty($ofertaEliminar['imagen_original'])) {
                @unlink(UPLOADS_DIR . '/' . basename((string)$ofertaEliminar['imagen_original']));
            }
            @unlink(COVERS_DIR . '/' . $eliminarId . '_portada.jpg');
            foreach (['facebook', 'instagram', 'linkedin'] as $red) {
                @unlink(SOCIAL_DIR . '/' . $red . '/' . $eliminarId . '_' . $red . '.jpg');
            }
            @unlink(TEMP_DIR . '/feed_baseline_' . $eliminarId . '.json');

            header('Location: index.php?msg=eliminada');
            exit;
        } catch (PDOException $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $mensaje = 'Error eliminando la oferta: ' . $e->getMessage();
            $tipoMensaje = 'error';
        }
    }
}

// Mensajes flash vía GET (por redirección)
if (isset($_GET['msg'])) {
    switch ($_GET['msg']) {
        case 'eliminada':
            $mensaje = 'Oferta eliminada correctamente.';
            $tipoMensaje = 'exito';
            break;
        case 'guardado':
            $mensaje = 'Cambios guardados correctamente.';
            $tipoMensaje = 'exito';
            break;
        case 'oferta_no_encontrada':
            $mensaje = 'La oferta no se encontró.';
            $tipoMensaje = 'error';
            break;
    }
}

// Obtener ofertas para el listado
try {
    $pdo = db();
    $rows = $pdo->query("
        SELECT id, titulo_puesto, empresa, fecha_creacion, estado, url_blog
        FROM ofertas_laborales
        ORDER BY fecha_creacion DESC
    ")->fetchAll();
} catch (PDOException $e) {
    $rows = [];
    $mensaje = 'Error cargando ofertas: ' . $e->getMessage();
    $tipoMensaje = 'error';
}

// Conteo por estado para estadísticas
$estadisticas = [];
try {
    $pdo = db();
    $stats = $pdo->query("
        SELECT estado, COUNT(*) as cantidad
        FROM ofertas_laborales
        GROUP BY estado
    ")->fetchAll();
    foreach ($stats as $s) {
        $estadisticas[$s['estado']] = (int)$s['cantidad'];
    }
} catch (PDOException $e) {
    // Ignorar si falla las estadísticas
}
$total = array_sum($estadisticas);
$pendientes = (int)($estadisticas['pendiente_ia'] ?? 0);
$listas = (int)(($estadisticas['extraido'] ?? 0) + ($estadisticas['revisado'] ?? 0));
$publicadas = (int)($estadisticas['publicado'] ?? 0);
$pct = static fn(int $n): int => $total > 0 ? (int)round($n / $total * 100) : 0;

$acciones = '<a href="subir.php" class="btn btn-primary"><span aria-hidden="true">+</span> Nueva oferta</a>';
ui_start(
    'Autopub · Panel de ofertas',
    'index',
    'Autopub // Panel',
    'Centro de control',
    'Ofertas laborales del <strong>Blog CTA 2022</strong>. Extraé, revisá, generá y publicá desde un solo lugar.',
    $acciones
);
?>

<?php if ($mensaje): ?>
    <div class="alert <?= $tipoMensaje === 'exito' ? 'success' : 'error' ?>"><?= h($mensaje) ?></div>
<?php endif; ?>

<section class="stat-grid" aria-label="Estadísticas">
    <article class="stat" style="--d:.05s">
        <div class="stat-k"><span>01 // Total</span><span>Ofertas</span></div>
        <div class="stat-v accent"><?= $total ?></div>
        <div class="stat-bar"><i style="--w:100%"></i></div>
    </article>
    <article class="stat" style="--d:.11s">
        <div class="stat-k"><span>02 // Cola</span><span>Pendiente IA</span></div>
        <div class="stat-v amber"><?= $pendientes ?></div>
        <div class="stat-bar"><i style="--w:<?= $pct($pendientes) ?>%; --bar:linear-gradient(90deg,#ffb454,#ffd08a)"></i></div>
    </article>
    <article class="stat" style="--d:.17s">
        <div class="stat-k"><span>03 // Listas</span><span>Para generar</span></div>
        <div class="stat-v cyan"><?= $listas ?></div>
        <div class="stat-bar"><i style="--w:<?= $pct($listas) ?>%; --bar:linear-gradient(90deg,#7de3ff,#a5ecff)"></i></div>
    </article>
    <article class="stat" style="--d:.23s">
        <div class="stat-k"><span>04 // En vivo</span><span>Publicadas</span></div>
        <div class="stat-v green"><?= $publicadas ?></div>
        <div class="stat-bar"><i style="--w:<?= $pct($publicadas) ?>%; --bar:linear-gradient(90deg,#6ff2b4,#b7ffd8)"></i></div>
    </article>
</section>

<section class="panel" style="--d:.3s">
    <div class="panel-head">
        <h2 class="panel-title">Ofertas registradas</h2>
        <span class="panel-meta"><?= count($rows) ?> en registro</span>
    </div>

    <?php if ($rows): ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Puesto</th>
                        <th style="width:220px;">Empresa</th>
                        <th style="width:180px;">Fecha de registro</th>
                        <th class="ta-r" style="width:190px;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                        <?php
                        $fecha = !empty($r['fecha_creacion'])
                            ? date('d/m/Y H:i', strtotime((string)$r['fecha_creacion']))
                            : '—';
                        ?>
                        <tr class="row-link" data-href="editar.php?oferta_id=<?= h($r['id']) ?>">
                            <td>
                                <a class="cell-title link-title" href="editar.php?oferta_id=<?= h($r['id']) ?>">
                                    <?= h($r['titulo_puesto']) ?>
                                </a>
                            </td>
                            <td class="cell-sub"><?= h($r['empresa'] ?? '') !== '' ? h($r['empresa']) : '—' ?></td>
                            <td class="cell-mono"><?= h($fecha) ?></td>
                            <td>
                                <div class="row-actions">
                                    <a href="editar.php?oferta_id=<?= h($r['id']) ?>" class="btn btn-sm">Ver</a>
                                    <form method="POST" action="index.php" style="display:inline;" onsubmit="return confirm('¿Eliminar la oferta #<?= (int)$r['id'] ?>? Se eliminarán también su artículo y piezas generadas.')">
                                        <input type="hidden" name="accion" value="eliminar">
                                        <input type="hidden" name="oferta_id" value="<?= h($r['id']) ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Eliminar</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty">
            <strong>Sin ofertas todavía</strong>
            Subí la foto de un flyer o aviso laboral para que la IA extraiga los datos.
            <div class="empty-action">
                <a href="subir.php" class="btn btn-primary">Subir primera oferta</a>
            </div>
        </div>
    <?php endif; ?>
</section>

<script>
(function () {
    document.querySelectorAll('tr[data-href]').forEach(function (tr) {
        tr.addEventListener('click', function (ev) {
            if (ev.target.closest('a, button, form, input, label')) return;
            window.location.href = tr.dataset.href;
        });
    });
})();
</script>
<?php ui_end(); ?>
