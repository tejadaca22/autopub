<?php
// ============================================
// Autopub - Panel principal
// Listado de ofertas y estados
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';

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
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Autopub - Panel de ofertas laborales</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background: #f5f7fa; color: #1f2937; line-height: 1.6; padding: 20px; }
        .max-w { max-width: 1000px; margin: 0 auto; }
        header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 16px; }
        h1 { font-size: 1.5rem; color: #111827; }
        .card { background: #fff; border-radius: 12px; padding: 24px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); margin-bottom: 24px; }
        .btn { padding: 10px 20px; border-radius: 8px; border: none; font-weight: 600; font-size: 0.95rem; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn.primary { background: #2563eb; color: #fff; }
        .btn.primary:hover { background: #1d4ed8; }
        .btn.secondary { background: #6b7280; color: #fff; }
        .btn.secondary:hover { background: #4b5563; }
        .btn.success { background: #059669; color: #fff; }
        .btn.success:hover { background: #047857; }
        .alerta { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 0.95rem; }
        .alerta.exito { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .alerta.error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        table { width: 100%; border-collapse: collapse; font-size: 0.95rem; }
        th { text-align: left; padding: 12px; border-bottom: 2px solid #e5e7eb; color: #374151; }
        td { padding: 12px; border-bottom: 1px solid #f3f4f6; }
        tr:hover { background: #f9fafb; }
        .badge { display: inline-block; font-size: 0.75rem; padding: 3px 8px; border-radius: 4px; font-weight: 600; }
        .badge.pendiente_ia { background: #fef3c7; color: #92400e; }
        .badge.extraido { background: #dbeafe; color: #1e40af; }
        .badge.revisado { background: #d1fae5; color: #065f46; }
        .badge.generado { background: #e0e7ff; color: #1d4ed8; }
        .badge.publicado { background: #dcfce7; color: #166534; }
        .badge.error { background: #fee2e2; color: #991b1b; }
        .stats { display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
        .stat { background: #fff; padding: 16px 20px; border-radius: 10px; box-shadow: 0 2px 4px -1px rgba(0,0,0,0.04); flex: 1; min-width: 120px; }
        .stat .valor { font-size: 1.75rem; font-weight: 700; color: #111827; }
        .stat .label { font-size: 0.85rem; color: #6b7280; margin-top: 4px; }
        .vacío { color: #6b7280; font-style: italic; padding: 20px 0; text-align: center; }
        .acciones { white-space: nowrap; }
        .acciones a { margin-right: 8px; font-size: 0.85rem; }
        a { color: #2563eb; text-decoration: none; }
        a:hover { text-decoration: underline; }
    </style>
</head>
<body>
<div class="max-w">
    <header>
        <div>
            <h1>Autopub</h1>
            <p style="color:#6b7280; font-size:0.95rem;">Panel de ofertas laborales - Blog CTA 2022</p>
        </div>
        <a href="subir.php" class="btn primary">+ Subir nueva oferta</a>
    </header>

    <?php if ($mensaje): ?>
        <div class="alerta <?= $tipoMensaje ?>"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <div class="card">
        <h2 style="margin-bottom: 12px;">Estadísticas</h2>
        <div class="stats">
            <div class="stat">
                <div class="valor"><?= array_sum($estadisticas) ?? 0 ?></div>
                <div class="label">Total ofertas</div>
            </div>
            <div class="stat">
                <div class="valor"><?= $estadisticas['pendiente_ia'] ?? 0 ?></div>
                <div class="label">Pendiente IA</div>
            </div>
            <div class="stat">
                <div class="valor"><?= ($estadisticas['extraido'] ?? 0) + ($estadisticas['revisado'] ?? 0) ?></div>
                <div class="label">Extraídas / Revisadas</div>
            </div>
            <div class="stat">
                <div class="valor"><?= $estadisticas['publicado'] ?? 0 ?></div>
                <div class="label">Publicadas</div>
            </div>
        </div>
    </div>

    <div class="card">
        <h2 style="margin-bottom: 16px;">Listado de ofertas</h2>
        <?php if ($rows): ?>
            <table>
                <thead>
                    <tr>
                        <th style="width:60px;">ID</th>
                        <th>Puesto</th>
                        <th style="width:160px;">Localidad</th>
                        <th style="width:140px;">Estado</th>
                        <th style="width:160px;">Fecha</th>
                        <th style="width:220px;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><?= htmlspecialchars($r['id']) ?></td>
                            <td><?= htmlspecialchars($r['titulo_puesto']) ?></td>
                            <td><?= htmlspecialchars($r['localidad']) ?></td>
                            <td>
                                <span class="badge <?= htmlspecialchars($r['estado']) ?>">
                                    <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $r['estado']))) ?>
                                </span>
                            </td>
                            <td style="color:#6b7280; font-size:0.9rem;"><?= htmlspecialchars($r['fecha_creacion']) ?></td>
                            <td class="acciones">
                                <a href="editar.php?oferta_id=<?= $r['id'] ?>" class="btn secondary" style="padding:6px 12px; font-size:0.85rem;">Editar</a>
                                <?php if ($r['estado'] === 'revisado' || $r['estado'] === 'generado'): ?>
                                    <a href="generar.php?oferta_id=<?= $r['id'] ?>" class="btn success" style="padding:6px 12px; font-size:0.85rem;">Generar</a>
                                <?php endif; ?>
                                <?php if ($r['url_blog']): ?>
                                    <a href="<?= htmlspecialchars($r['url_blog']) ?>" target="_blank" class="btn secondary" style="padding:6px 12px; font-size:0.85rem;">Ver blog</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="vacío">Aún no hay ofertas registradas. Subí tu primera foto para comenzar.</p>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
