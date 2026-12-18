<?php
// ============================================
// Autopub - Panel principal
// Listado de ofertas y estados
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Ui.php';

$mensaje = '';
$tipoMensaje = '';

// Mensajes flash vía GET (por redirección)
if (isset($_GET['msg'])) {
    switch ($_GET['msg']) {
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
        SELECT id, titulo_puesto, localidad, estado, fecha_creacion, url_blog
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
        <div class="stat-k"><span>03 // Revisión</span><span>Extraídas / Revisadas</span></div>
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
                        <th style="width:76px;">ID</th>
                        <th>Puesto</th>
                        <th style="width:170px;">Localidad</th>
                        <th style="width:170px;">Estado</th>
                        <th style="width:170px;">Registrada</th>
                        <th class="ta-r" style="width:240px;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><span class="id-chip">#<?= h($r['id']) ?></span></td>
                            <td><div class="cell-title"><?= h($r['titulo_puesto']) ?></div></td>
                            <td class="cell-sub"><?= h($r['localidad']) ?></td>
                            <td><?= ui_badge((string)$r['estado']) ?></td>
                            <td class="cell-mono"><?= h($r['fecha_creacion']) ?></td>
                            <td>
                                <div class="row-actions">
                                    <a href="editar.php?oferta_id=<?= h($r['id']) ?>" class="btn btn-sm">Editar</a>
                                    <?php if ($r['estado'] === 'revisado' || $r['estado'] === 'generado'): ?>
                                        <a href="generar.php?oferta_id=<?= h($r['id']) ?>" class="btn btn-sm btn-success">Generar</a>
                                    <?php endif; ?>
                                    <?php if ($r['url_blog']): ?>
                                        <a href="<?= h($r['url_blog']) ?>" target="_blank" rel="noopener" class="btn btn-sm">Ver blog ↗</a>
                                    <?php endif; ?>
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
<?php ui_end(); ?>
