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

// Eliminar oferta individual o lote (POST + redirect)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accionEliminar = (string)($_POST['accion'] ?? '');
    $idsLote = [];

    if ($accionEliminar === 'eliminar') {
        $idUnico = filter_input(INPUT_POST, 'oferta_id', FILTER_VALIDATE_INT);
        if ($idUnico) {
            $idsLote = [$idUnico];
        }
    } elseif ($accionEliminar === 'eliminar_lote') {
        $idsCrudos = $_POST['ids'] ?? [];
        if (is_array($idsCrudos)) {
            foreach ($idsCrudos as $idCrudo) {
                $id = filter_var($idCrudo, FILTER_VALIDATE_INT);
                if ($id !== false && $id > 0) {
                    $idsLote[] = $id;
                }
            }
        }
    }

    if ($accionEliminar === 'eliminar' && !$idsLote) {
        $mensaje = 'No se indicó una oferta válida para eliminar.';
        $tipoMensaje = 'error';
    }

    if ($accionEliminar === 'eliminar_lote' && !$idsLote) {
        $mensaje = 'No se indicó ninguna oferta válida para el lote.';
        $tipoMensaje = 'error';
    }

    if ($idsLote) {
        try {
            $pdo = db();
            $idsUnicos = array_values(array_unique($idsLote));
            $plazos = implode(',', array_fill(0, count($idsUnicos), '?'));
            $stmt = $pdo->prepare("SELECT id, titulo_puesto, imagen_original FROM ofertas_laborales WHERE id IN ($plazos)");
            $stmt->execute($idsUnicos);
            $ofertasEliminar = $stmt->fetchAll();

            if (!$ofertasEliminar) {
                header('Location: index.php?msg=oferta_no_encontrada');
                exit;
            }

            // Eliminar primero las tablas hijas (por si el hosting no aplicó las FK ON DELETE CASCADE)
            $pdo->beginTransaction();
            foreach ($ofertasEliminar as $ofertaEliminar) {
                $pdo->prepare("DELETE FROM piezas_redes_sociales WHERE oferta_id = ?")->execute([$ofertaEliminar['id']]);
                $pdo->prepare("DELETE FROM publicaciones_blog WHERE oferta_id = ?")->execute([$ofertaEliminar['id']]);
                $pdo->prepare("DELETE FROM ofertas_laborales WHERE id = ?")->execute([$ofertaEliminar['id']]);
                $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
                    ->execute(['eliminar_oferta', "Oferta #{$ofertaEliminar['id']} eliminada: " . $ofertaEliminar['titulo_puesto']]);
            }
            $pdo->commit();

            // Limpieza de archivos asociados
            foreach ($ofertasEliminar as $ofertaEliminar) {
                if (!empty($ofertaEliminar['imagen_original'])) {
                    @unlink(UPLOADS_DIR . '/' . basename((string)$ofertaEliminar['imagen_original']));
                }
                @unlink(COVERS_DIR . '/' . $ofertaEliminar['id'] . '_portada.jpg');
                foreach (['facebook', 'instagram', 'linkedin'] as $red) {
                    @unlink(SOCIAL_DIR . '/' . $red . '/' . $ofertaEliminar['id'] . '_' . $red . '.jpg');
                }
                @unlink(TEMP_DIR . '/feed_baseline_' . $ofertaEliminar['id'] . '.json');
            }

            if (count($ofertasEliminar) === 1) {
                header('Location: index.php?msg=eliminada');
            } else {
                header('Location: index.php?msg=eliminadas&n=' . count($ofertasEliminar));
            }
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
        case 'eliminadas':
            $mensaje = 'Ofertas eliminadas correctamente: ' . max(0, (int)($_GET['n'] ?? 0)) . '.';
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
        <form method="post" action="index.php" id="form-lote">
            <div class="batch-bar" role="toolbar" aria-label="Selección y acciones del lote">
                <label class="select-all" for="check-todo">
                    <input type="checkbox" class="select-all" id="check-todo">
                    <span>Seleccionar todo</span>
                </label>
                <button type="button" class="btn btn-sm" id="limpiar-filtros">Limpiar filtros</button>
                <span class="batch-count" id="batch-count" aria-live="polite">0 seleccionadas</span>
                <button type="submit" name="accion" value="eliminar_lote" class="btn btn-sm btn-danger" id="btn-lote" disabled>Eliminar lote</button>
            </div>

            <div class="table-wrap">
                <table class="table" id="tabla-ofertas">
                    <thead>
                        <tr>
                            <th class="th-check" scope="col"><span class="sr-only">Seleccionar fila</span></th>
                            <th scope="col">
                                <button type="button" class="sort-btn" data-col="puesto" aria-label="Ordenar por puesto">
                                    <span>Puesto</span><span class="sort-arrow" aria-hidden="true"></span>
                                </button>
                                <div class="th-filter">
                                    <label class="sr-only" for="filtro-puesto">Buscar por puesto</label>
                                    <input id="filtro-puesto" class="filter-input" type="search" placeholder="Buscar puesto" data-filtro="puesto" autocomplete="off">
                                </div>
                            </th>
                            <th scope="col">
                                <button type="button" class="sort-btn" data-col="empresa" aria-label="Ordenar por empresa">
                                    <span>Empresa</span><span class="sort-arrow" aria-hidden="true"></span>
                                </button>
                                <div class="th-filter">
                                    <label class="sr-only" for="filtro-empresa">Buscar por empresa</label>
                                    <input id="filtro-empresa" class="filter-input" type="search" placeholder="Buscar empresa" data-filtro="empresa" autocomplete="off">
                                </div>
                            </th>
                            <th scope="col">
                                <button type="button" class="sort-btn" data-col="fecha" aria-label="Ordenar por fecha">
                                    <span>Fecha de registro</span><span class="sort-arrow" aria-hidden="true"></span>
                                </button>
                                <div class="th-filter">
                                    <label class="sr-only" for="filtro-fecha">Buscar por fecha</label>
                                    <input id="filtro-fecha" class="filter-input" type="search" placeholder="Buscar fecha (dd/mm/aaaa)" data-filtro="fecha" autocomplete="off">
                                </div>
                            </th>
                            <th scope="col" class="ta-r">
                                <button type="button" class="sort-btn" data-col="acciones" aria-label="Ordenar por acciones">
                                    <span>Acciones</span><span class="sort-arrow" aria-hidden="true"></span>
                                </button>
                                <div class="th-filter">
                                    <label class="sr-only" for="filtro-acciones">Filtrar por estado de publicación</label>
                                    <select id="filtro-acciones" class="filter-input filter-select" data-filtro="acciones">
                                        <option value="todas">Todas</option>
                                        <option value="publicadas">Publicadas en blog</option>
                                        <option value="sin_publicar">Sin publicar</option>
                                    </select>
                                </div>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <?php
                            $fechaRaw = !empty($r['fecha_creacion']) ? (string)$r['fecha_creacion'] : '';
                            $fecha = $fechaRaw !== '' ? date('d/m/Y H:i', strtotime($fechaRaw)) : '—';
                            $fechaIso = $fechaRaw !== '' ? date('Y-m-d H:i:s', strtotime($fechaRaw)) : '';
                            $publicada = !empty($r['url_blog']) || ($r['estado'] ?? '') === 'publicado';
                            ?>
                            <tr class="row-link" data-href="editar.php?oferta_id=<?= h($r['id']) ?>"
                                data-id="<?= h($r['id']) ?>"
                                data-puesto="<?= h((string)($r['titulo_puesto'] ?? '')) ?>"
                                data-empresa="<?= h((string)($r['empresa'] ?? '')) ?>"
                                data-fecha="<?= h($fechaIso) ?>"
                                data-fecha-visible="<?= h($fecha) ?>"
                                data-publicada="<?= $publicada ? '1' : '0' ?>">
                                <td class="td-check">
                                    <label class="row-check-label">
                                        <input type="checkbox" class="row-check" name="ids[]" value="<?= h($r['id']) ?>"
                                            aria-label="Seleccionar la oferta <?= h((string)($r['titulo_puesto'] ?? '')) ?>">
                                    </label>
                                </td>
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
                                        <button type="button" class="btn btn-sm btn-danger btn-row-del" data-eliminar="<?= h($r['id']) ?>">Eliminar</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="fila-sin-resultados" hidden>
                            <td colspan="5">
                                <div class="no-results">
                                    <strong>No hay ofertas que coincidan con los filtros.</strong>
                                    <span>Ajustá los buscadores o presioná «Limpiar filtros» para ver todas.</span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </form>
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
    var table = document.getElementById('tabla-ofertas');
    if (!table) return;

    var tbody = table.tBodies[0];
    var filas = Array.prototype.slice.call(tbody.querySelectorAll('tr[data-href]'));
    var sinResultados = tbody.querySelector('.fila-sin-resultados');
    var filtros = Array.prototype.slice.call(document.querySelectorAll('[data-filtro]'));
    var selectAll = document.getElementById('check-todo');
    var contador = document.getElementById('batch-count');
    var btnLote = document.getElementById('btn-lote');
    var btnLimpiar = document.getElementById('limpiar-filtros');

    function filasVisibles() {
        return filas.filter(function (f) { return f.style.display !== 'none'; });
    }

    function estadoPublicacion(fila) {
        return fila.dataset.publicada === '1' ? 'publicadas' : 'sin_publicar';
    }

    function seleccionadas() {
        return filas.filter(function (f) {
            var cb = f.querySelector('.row-check');
            return cb && cb.checked && f.style.display !== 'none';
        });
    }

    function actualizarUI() {
        var n = seleccionadas().length;
        var visibles = filasVisibles().length;
        if (contador) {
            contador.textContent = n + (n === 1 ? ' seleccionada' : ' seleccionadas');
        }
        if (btnLote) btnLote.disabled = n === 0;
        if (selectAll) {
            selectAll.checked = visibles > 0 && n === visibles;
            selectAll.indeterminate = n > 0 && n < visibles;
        }
        filas.forEach(function (f) {
            var cb = f.querySelector('.row-check');
            if (cb) f.classList.toggle('fila-seleccionada', cb.checked);
        });
    }

    function limpiarSeleccion() {
        filas.forEach(function (f) {
            var cb = f.querySelector('.row-check');
            if (cb) cb.checked = false;
        });
        if (selectAll) {
            selectAll.checked = false;
            selectAll.indeterminate = false;
        }
    }

    function aplicarFiltros() {
        var q = {};
        filtros.forEach(function (f) {
            q[f.dataset.filtro] = (f.value || '').trim().toLowerCase();
        });

        var visibles = 0;
        filas.forEach(function (fila) {
            var muestra = true;
            if (q.puesto && (fila.dataset.puesto || '').toLowerCase().indexOf(q.puesto) === -1) muestra = false;
            if (q.empresa && (fila.dataset.empresa || '').toLowerCase().indexOf(q.empresa) === -1) muestra = false;
            if (q.fecha) {
                var textoFecha = (fila.dataset.fechaVisible || fila.dataset.fecha || '').toLowerCase();
                if (textoFecha.indexOf(q.fecha) === -1) muestra = false;
            }
            if (q.acciones && q.acciones !== 'todas' && estadoPublicacion(fila) !== q.acciones) muestra = false;

            fila.style.display = muestra ? '' : 'none';
            if (muestra) visibles++;
        });

        if (sinResultados) sinResultados.hidden = visibles !== 0;
    }

    filas.forEach(function (fila) {
        var cb = fila.querySelector('.row-check');
        if (cb) cb.addEventListener('change', actualizarUI);

        fila.addEventListener('click', function (ev) {
            if (ev.target.closest('a, button, input, textarea, select, label, [data-no-row]')) return;
            window.location.href = fila.dataset.href;
        });
    });

    filtros.forEach(function (f) {
        f.addEventListener('input', function () {
            limpiarSeleccion();
            aplicarFiltros();
            actualizarUI();
        });
        f.addEventListener('change', function () {
            limpiarSeleccion();
            aplicarFiltros();
            actualizarUI();
        });
    });

    if (btnLimpiar) {
        btnLimpiar.addEventListener('click', function () {
            filtros.forEach(function (f) { f.value = ''; });
            limpiarSeleccion();
            aplicarFiltros();
            actualizarUI();
        });
    }

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            filasVisibles().forEach(function (fila) {
                var cb = fila.querySelector('.row-check');
                if (cb) cb.checked = selectAll.checked;
            });
            actualizarUI();
        });
    }

    var omitirConfirmLote = false;
    if (btnLote) {
        btnLote.addEventListener('click', function (ev) {
            if (omitirConfirmLote) {
                omitirConfirmLote = false;
                return;
            }
            var n = seleccionadas().length;
            if (n === 0) {
                ev.preventDefault();
                return;
            }
            var msg = '¿Eliminar ' + n + (n === 1 ? ' oferta' : ' ofertas')
                + '? Se eliminarán también sus artículos y piezas generadas.';
            if (!window.confirm(msg)) {
                ev.preventDefault();
            }
        });
    }

    Array.prototype.slice.call(document.querySelectorAll('.btn-row-del')).forEach(function (btn) {
        btn.addEventListener('click', function (ev) {
            ev.preventDefault();
            ev.stopPropagation();

            var fila = btn.closest('tr[data-href]');
            if (!fila) return;

            filas.forEach(function (f) {
                var cb = f.querySelector('.row-check');
                if (cb) cb.checked = (f === fila);
            });
            actualizarUI();

            if (!window.confirm('¿Eliminar la oferta #' + fila.dataset.id + '? Se eliminarán también su artículo y piezas generadas.')) {
                limpiarSeleccion();
                actualizarUI();
                return;
            }
            omitirConfirmLote = true;
            if (btnLote) btnLote.click();
        });
    });

    var orden = { col: '', dir: 'asc' };
    var botonesOrden = Array.prototype.slice.call(document.querySelectorAll('.sort-btn'));

    function valorFecha(fila) {
        var raw = fila.dataset.fecha || '';
        if (!raw) return 0;
        var t = Date.parse(raw.replace(' ', 'T'));
        return isNaN(t) ? 0 : t;
    }

    function ordenar() {
        var dir = orden.dir === 'asc' ? 1 : -1;
        var visibles = filasVisibles().slice().sort(function (a, b) {
            var cmp = 0;
            if (orden.col === 'fecha') {
                cmp = valorFecha(a) - valorFecha(b);
            } else if (orden.col === 'acciones') {
                cmp = (a.dataset.publicada === '1' ? 1 : 0) - (b.dataset.publicada === '1' ? 1 : 0);
            } else {
                cmp = (a.dataset[orden.col] || '').localeCompare(b.dataset[orden.col] || '', 'es', { sensitivity: 'base', numeric: true });
            }
            if (cmp === 0) {
                cmp = (parseInt(a.dataset.id, 10) || 0) - (parseInt(b.dataset.id, 10) || 0);
            }
            return cmp * dir;
        });

        visibles.forEach(function (fila) { tbody.appendChild(fila); });
        if (sinResultados) tbody.appendChild(sinResultados);

        botonesOrden.forEach(function (b) {
            var activo = b.dataset.col === orden.col;
            var th = b.closest('th');
            if (th) {
                th.setAttribute('aria-sort', activo ? (orden.dir === 'asc' ? 'ascending' : 'descending') : 'none');
            }
            var flecha = b.querySelector('.sort-arrow');
            if (flecha) flecha.textContent = activo ? (orden.dir === 'asc' ? '↑' : '↓') : '';
        });

        actualizarUI();
    }

    botonesOrden.forEach(function (b) {
        b.addEventListener('click', function () {
            if (orden.col === b.dataset.col) {
                orden.dir = orden.dir === 'asc' ? 'desc' : 'asc';
            } else {
                orden.col = b.dataset.col;
                orden.dir = (b.dataset.col === 'fecha') ? 'desc' : 'asc';
            }
            ordenar();
        });
    });

    // Orden inicial por fecha descendente (coincide con el orden de la base de datos)
    orden.col = 'fecha';
    orden.dir = 'desc';
    ordenar();
})();
</script>
<?php ui_end(); ?>
