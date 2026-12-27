<?php
// ============================================
// Autopub - Administración · Meta Graph API
// Configura desde el front-end los IDs y tokens de Facebook e Instagram.
// Se guardan en la tabla configuracion y tienen prioridad sobre el .env.
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Ajustes.php';
require_once __DIR__ . '/clases/Ui.php';

$mensaje = '';
$tipoMensaje = '';
$prueba = null;

// Estado de la tabla de configuración
$dbOk = true;
$dbError = '';
try {
    ajustes_tabla_asegurar();
} catch (Throwable $e) {
    $dbOk = false;
    $dbError = $e->getMessage();
}

// ------------------------------------------------------------------
// Acciones POST
// ------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = (string)($_POST['accion'] ?? '');

    $pageId = trim((string)($_POST['meta_page_id'] ?? ''));
    $pageToken = trim((string)($_POST['meta_page_token'] ?? ''));
    $igUserId = trim((string)($_POST['meta_ig_user_id'] ?? ''));
    $igToken = trim((string)($_POST['meta_ig_token'] ?? ''));

    if ($accion === 'probar') {
        $pageIdProbar = $pageId !== '' ? $pageId : ajustes_meta_page_id();
        $pageTokenProbar = $pageToken !== '' ? $pageToken : ajustes_meta_page_token();
        $igUserIdProbar = $igUserId !== '' ? $igUserId : ajustes_meta_ig_user_id();
        $igTokenProbar = $igToken !== '' ? $igToken : ajustes_meta_ig_token();

        $prueba = ajustes_meta_probar($pageIdProbar, $pageTokenProbar, $igUserIdProbar, $igTokenProbar);
        if ($prueba['ok']) {
            $mensaje = 'Prueba de Meta: ambas credenciales son válidas.';
            $tipoMensaje = 'exito';
        } else {
            $mensaje = 'Prueba de Meta: hay credenciales inválidas o vencidas.';
            $tipoMensaje = 'error';
        }
    } elseif ($accion === 'guardar') {
        try {
            if (!$dbOk) {
                throw new RuntimeException('la tabla de configuración no está disponible.');
            }

            $cambios = [];

            if ($pageId !== '') {
                ajustes_set(AJUSTES_CLAVE_META_PAGE_ID, $pageId);
                $cambios[] = 'ID Fanpage actualizado';
            }

            if ($pageToken !== '') {
                ajustes_set(AJUSTES_CLAVE_META_PAGE_TOKEN, $pageToken);
                $cambios[] = 'Token de Fanpage actualizado';
            }

            if ($igUserId !== '') {
                ajustes_set(AJUSTES_CLAVE_META_IG_USER_ID, $igUserId);
                $cambios[] = 'ID Instagram actualizado';
            }

            if ($igToken !== '') {
                ajustes_set(AJUSTES_CLAVE_META_IG_TOKEN, $igToken);
                $cambios[] = 'Token de Instagram actualizado';
            }

            if (!$cambios) {
                header('Location: admin-meta.php?msg=sin_cambios');
                exit;
            }

            logEvent('admin_meta', implode('; ', $cambios));
            header('Location: admin-meta.php?msg=guardado');
            exit;
        } catch (Throwable $e) {
            $mensaje = 'No se pudieron guardar las credenciales de Meta: ' . $e->getMessage();
            $tipoMensaje = 'error';
        }
    } else {
        $mensaje = 'Acción no reconocida.';
        $tipoMensaje = 'error';
    }
}

// Mensajes flash
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'guardado') {
        $mensaje = 'Credenciales de Meta guardadas. Las próximas publicaciones usarán esta configuración.';
        $tipoMensaje = 'exito';
    } elseif ($_GET['msg'] === 'sin_cambios') {
        $mensaje = 'No ingresaste ninguna credencial nueva.';
        $tipoMensaje = 'error';
    }
}

$pageIdGuardado = trim(ajustes_get(AJUSTES_CLAVE_META_PAGE_ID));
$pageTokenGuardado = trim(ajustes_get(AJUSTES_CLAVE_META_PAGE_TOKEN));
$igUserIdGuardado = trim(ajustes_get(AJUSTES_CLAVE_META_IG_USER_ID));
$igTokenGuardado = trim(ajustes_get(AJUSTES_CLAVE_META_IG_TOKEN));

$pageIdEfectivo = ajustes_meta_page_id();
$pageTokenEfectivo = ajustes_meta_page_token();
$igUserIdEfectivo = ajustes_meta_ig_user_id();
$igTokenEfectivo = ajustes_meta_ig_token();
$pageIdOrigen = ajustes_meta_page_id_origen();
$pageTokenOrigen = ajustes_meta_page_token_origen();
$igUserIdOrigen = ajustes_meta_ig_user_id_origen();
$igTokenOrigen = ajustes_meta_ig_token_origen();

// Estado de las credenciales para las etiquetas (sin publicar nada)
$paginaEstado = 'sin';
$igEstado = 'sin';
if ($pageTokenEfectivo !== '' || $igTokenEfectivo !== '') {
    $chequeoMeta = $prueba !== null
        ? $prueba
        : ajustes_meta_probar($pageIdEfectivo, $pageTokenEfectivo, $igUserIdEfectivo, $igTokenEfectivo);
    if ($pageTokenEfectivo !== '') {
        $paginaEstado = !empty($chequeoMeta['pagina']['ok']) ? 'ok' : 'error';
    }
    if ($igTokenEfectivo !== '') {
        $igEstado = !empty($chequeoMeta['instagram']['ok']) ? 'ok' : 'error';
    }
}

ui_start(
    'Autopub · Meta Graph API',
    'admin-meta',
    '',
    'Meta Graph API',
    '',
    '',
    'title-sm'
);
?>

<?php if ($mensaje): ?>
    <div class="alert <?= $tipoMensaje === 'exito' ? 'success' : 'error' ?>"><?= h($mensaje) ?></div>
<?php endif; ?>

<?php if ($prueba !== null): ?>
    <div class="alert <?= $prueba['ok'] ? 'success' : 'error' ?>">
        <div>
            <strong>Facebook / Página:</strong> <?= h($prueba['pagina']['mensaje']) ?><br>
            <strong>Instagram:</strong> <?= h($prueba['instagram']['mensaje']) ?>
        </div>
    </div>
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

<form method="post" action="admin-meta.php">
    <div class="tabs-wrap">
        <nav class="tabs" role="tablist" aria-label="Credenciales de Meta">
            <button class="tab-btn active" type="button" role="tab" aria-selected="true" data-tab="facebook">Facebook</button>
            <button class="tab-btn" type="button" role="tab" aria-selected="false" data-tab="instagram">Instagram</button>
            <button class="tab-btn" type="button" role="tab" aria-selected="false" data-tab="instructivo">Instructivo</button>
        </nav>
    </div>

    <div class="tab-panels">
        <div class="tab-panel active" id="panel-facebook">
            <div class="panel-head">
                <h2 class="panel-title">Facebook</h2>
                <span class="panel-meta">Fanpage</span>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label class="label">ID Fanpage actual</label>
                    <div class="api-key-value"><?= $pageIdEfectivo !== '' ? h($pageIdEfectivo) : 'Sin configurar' ?></div>
                </div>
                <div class="field">
                    <label class="label" for="meta_page_id">ID Fanpage nuevo</label>
                    <input class="input" type="text" id="meta_page_id" name="meta_page_id" autocomplete="off"
                        placeholder="ID numérico de la Página de Facebook">
                </div>
                <div class="field">
                    <label class="label">Token Fanpage actual</label>
                    <div class="api-key-value">
                        <?= $pageTokenEfectivo !== '' ? h(ajustes_mascarar($pageTokenEfectivo) . ' (' . strlen($pageTokenEfectivo) . ' caracteres)') : 'Sin configurar' ?>
                    </div>
                    <div class="api-status" style="margin-top:8px;margin-bottom:0;">
                        <span class="badge <?= $paginaEstado === 'ok' ? 'publicado' : ($paginaEstado === 'error' ? 'error' : 'pendiente_ia') ?>">
                            <?= $paginaEstado === 'ok' ? 'Correcto' : ($paginaEstado === 'error' ? 'Con error' : 'Sin configurar') ?>
                        </span>
                        <span class="api-origin">Conexión: <strong>Meta Graph API</strong></span>
                    </div>
                </div>
                <div class="field">
                    <label class="label" for="meta_page_token">Token Fanpage nuevo</label>
                    <input class="input" type="password" id="meta_page_token" name="meta_page_token" autocomplete="off"
                        placeholder="EAA... (dejalo vacío para conservar el actual)">
                </div>
            </div>
        </div>

        <div class="tab-panel" id="panel-instagram">
            <div class="panel-head">
                <h2 class="panel-title">Instagram</h2>
                <span class="panel-meta">Content Publishing</span>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label class="label">ID Instagram actual</label>
                    <div class="api-key-value"><?= $igUserIdEfectivo !== '' ? h($igUserIdEfectivo) : 'Sin configurar' ?></div>
                </div>
                <div class="field">
                    <label class="label" for="meta_ig_user_id">ID Instagram nuevo</label>
                    <input class="input" type="text" id="meta_ig_user_id" name="meta_ig_user_id" autocomplete="off"
                        placeholder="ID de la cuenta de Instagram Business">
                </div>
                <div class="field">
                    <label class="label">Token Instagram actual</label>
                    <div class="api-key-value">
                        <?= $igTokenEfectivo !== '' ? h(ajustes_mascarar($igTokenEfectivo) . ' (' . strlen($igTokenEfectivo) . ' caracteres)') : 'Sin configurar' ?>
                    </div>
                    <div class="api-status" style="margin-top:8px;margin-bottom:0;">
                        <span class="badge <?= $igEstado === 'ok' ? 'publicado' : ($igEstado === 'error' ? 'error' : 'pendiente_ia') ?>">
                            <?= $igEstado === 'ok' ? 'Correcto' : ($igEstado === 'error' ? 'Con error' : 'Sin configurar') ?>
                        </span>
                        <span class="api-origin">Conexión: <strong>Meta Graph API</strong></span>
                    </div>
                </div>
                <div class="field">
                    <label class="label" for="meta_ig_token">Token Instagram nuevo (Content Publishing)</label>
                    <input class="input" type="password" id="meta_ig_token" name="meta_ig_token" autocomplete="off"
                        placeholder="EAA... (dejalo vacío para conservar el actual)">
                </div>
            </div>
        </div>

        <div class="tab-panel" id="panel-instructivo">
            <div class="panel-head">
                <h2 class="panel-title">Instructivo</h2>
                <span class="panel-meta">Token permanente</span>
            </div>

            <div class="instructivo-layout">
                <nav class="instructivo-nav" aria-label="Secciones del instructivo">
                    <a href="#inst-app">Crear la app</a>
                    <a href="#inst-permisos">Permisos y roles</a>
                    <a href="#inst-usuario">Usuario del sistema</a>
                    <a href="#inst-token">Generar token</a>
                    <a href="#inst-ids">Obtener IDs</a>
                    <a href="#inst-cargar">Cargar en Autopub</a>
                    <a href="#inst-errores">Errores comunes</a>
                </nav>

                <div class="instructivo-content">
                    <section id="inst-app">
                        <h3><span class="badge revisado">Paso 1</span> Crear la app</h3>
                        <p><strong>Requisitos previos:</strong></p>
                        <ul>
                            <li>Una <strong>Página de Facebook</strong>.</li>
                            <li>Una cuenta de <strong>Instagram profesional</strong> (Business o Creator) vinculada a esa Página.</li>
                            <li>Un <strong>portafolio comercial</strong> de Meta (Business Manager) con la Página y la cuenta de Instagram.</li>
                            <li>Una cuenta de Facebook con rol de <strong>Administrador</strong> en la Página y en el portafolio.</li>
                        </ul>
                        <ol>
                            <li>Entrar a <a href="https://developers.facebook.com/" target="_blank" rel="noopener">developers.facebook.com</a> → <strong>Mis apps → Crear app</strong>.</li>
                            <li>Tipo de app: <strong>Negocio</strong>.</li>
                            <li>Asociar la app al <strong>portafolio comercial</strong> cuando lo pida.</li>
                            <li>En <strong>Casos de uso</strong> agregar:
                                <ul>
                                    <li><strong>Administrar todos los aspectos de tu página</strong></li>
                                    <li><strong>API de Instagram</strong> (inicio de sesión unificado)</li>
                                </ul>
                            </li>
                            <li>Anotar el <strong>App ID</strong> (Ajustes → Básico).</li>
                            <li>Verificar que la app quede vinculada al <strong>portafolio comercial</strong> (Business Manager → Configuración → Cuentas → Apps).</li>
                        </ol>
                    </section>

                    <section id="inst-permisos">
                        <h3><span class="badge revisado">Paso 2</span> Permisos y roles</h3>
                        <ol>
                            <li>En <strong>Casos de uso → Personalizar → Permisos</strong>, agregar y dejar <em>Listo para la prueba</em>:
                                <ul>
                                    <li>Facebook: <code>pages_show_list</code>, <code>pages_read_engagement</code>, <code>pages_manage_posts</code>, <code>business_management</code></li>
                                    <li>Instagram: <code>instagram_basic</code>, <code>instagram_content_publish</code> (opcionales: <code>instagram_manage_comments</code>, <code>instagram_manage_messages</code>)</li>
                                </ul>
                            </li>
                            <li>En <strong>Roles de la app</strong>, agregar la cuenta de Instagram como <strong>Evaluador de Instagram</strong> y aceptar la invitación desde Instagram.</li>
                        </ol>
                    </section>

                    <section id="inst-usuario">
                        <h3><span class="badge revisado">Paso 3</span> Usuario del sistema y activos</h3>
                        <ol>
                            <li>Ir a <a href="https://business.facebook.com/settings" target="_blank" rel="noopener">business.facebook.com/settings</a> → <strong>Usuarios → Usuarios del sistema</strong> → <strong>Agregar</strong> (rol Empleado).</li>
                            <li>Seleccionar el usuario → <strong>Asignar activos</strong> y asignar con <strong>Control total</strong>:
                                <ul>
                                    <li>La Página de Facebook</li>
                                    <li>La cuenta de Instagram</li>
                                    <li>La app (en <strong>Apps</strong>)</li>
                                </ul>
                            </li>
                        </ol>
                        <p class="hint">La pestaña «Apps instaladas» puede quedar vacía hasta generar el primer token; es normal si la app fue asignada como activo.</p>
                    </section>

                    <section id="inst-token">
                        <h3><span class="badge revisado">Paso 4</span> Generar el token permanente</h3>
                        <ol>
                            <li>En <strong>Usuarios del sistema</strong>, seleccionar el usuario → <strong>Generar token</strong>.</li>
                            <li>Elegir la app y caducidad <strong>Nunca</strong>.</li>
                            <li>Marcar los permisos de Página e Instagram del Paso 2.</li>
                            <li>Pulsar <strong>Generar token</strong> y copiarlo en el momento (Meta lo muestra una sola vez).</li>
                            <li>Verificarlo en <a href="https://developers.facebook.com/tools/debug/accesstoken/" target="_blank" rel="noopener">el depurador</a>: <strong>System User</strong>, <strong>Válido</strong>, <strong>Caducidad: Nunca</strong>.</li>
                        </ol>
                    </section>

                    <section id="inst-ids">
                        <h3><span class="badge extraido">Paso 5</span> Obtener los IDs</h3>
                        <p>En el <a href="https://developers.facebook.com/tools/explorer/" target="_blank" rel="noopener">Explorador de Graph API</a> (método GET, consulta solo con la ruta):</p>
                        <ul>
                            <li><code>me/businesses?fields=id,name</code> → ID del portafolio.</li>
                            <li><code>{business-id}/owned_pages?fields=id,name,access_token</code> → <strong>ID Fanpage</strong>.</li>
                            <li><code>{page-id}?fields=instagram_business_account{id,username}</code> → <strong>ID Instagram</strong>.</li>
                        </ul>
                        <p class="hint">Un mismo token de Usuario del sistema sirve para Fanpage e Instagram si incluye los permisos de ambas redes.</p>
                    </section>

                    <section id="inst-cargar">
                        <h3><span class="badge publicado">Paso 6</span> Cargar en Autopub</h3>
                        <ol>
                            <li>Pegar los IDs y tokens en las pestañas <strong>Facebook</strong> e <strong>Instagram</strong>.</li>
                            <li>Pulsar <strong>Guardar credenciales</strong> y luego <strong>Probar conexión</strong>.</li>
                            <li>Verificar que las etiquetas queden en <strong>Correcto</strong>.</li>
                        </ol>
                    </section>

                    <section id="inst-errores">
                        <h3><span class="badge error">Errores comunes</span></h3>
                        <ul>
                            <li><strong>No hay permisos disponibles</strong> al generar token → falta asignar la app al usuario del sistema como activo.</li>
                            <li><strong>publish_actions deprecated</strong> → Autopub ya canjea el token por el Page token al publicar en Facebook.</li>
                            <li><strong>Session has expired</strong> → el token caducó; regenerar el token del Usuario del sistema o revisar los permisos.</li>
                            <li><strong>Cuenta de Instagram sin asignar</strong> → asignar la cuenta de Instagram al usuario del sistema con Control total.</li>
                            <li><strong>El token no incluye un permiso</strong> → el permiso no está en <em>Casos de uso → Personalizar → Permisos</em> o no se marcó al generar.</li>
                        </ul>
                    </section>
                </div>
            </div>
        </div>
    </div>

    <div class="form-actions" id="meta-actions" style="margin-top:18px;">
        <button type="submit" name="accion" value="guardar" class="btn btn-primary"<?= $dbOk ? '' : ' disabled' ?>>Guardar credenciales</button>
        <button type="submit" name="accion" value="probar" class="btn" formnovalidate>Probar conexión</button>
    </div>
</form>

<p class="hint" style="margin-top:18px;">
    <strong>Almacenamiento actual</strong><br>
    ID Fanpage: <?= h(ajustes_ubicacion($pageIdOrigen, AJUSTES_CLAVE_META_PAGE_ID, 'META_PAGE_ID')) ?> ·
    Token Fanpage: <?= h(ajustes_ubicacion($pageTokenOrigen, AJUSTES_CLAVE_META_PAGE_TOKEN, 'META_PAGE_ACCESS_TOKEN')) ?><br>
    ID Instagram: <?= h(ajustes_ubicacion($igUserIdOrigen, AJUSTES_CLAVE_META_IG_USER_ID, 'META_IG_USER_ID')) ?> ·
    Token Instagram: <?= h(ajustes_ubicacion($igTokenOrigen, AJUSTES_CLAVE_META_IG_TOKEN, 'META_IG_ACCESS_TOKEN')) ?>
</p>

<script>
(function () {
    var tabs = document.querySelectorAll('.tab-btn');
    var panels = document.querySelectorAll('.tab-panel');
    function show(tabId) {
        tabs.forEach(function (t) {
            var active = t.dataset.tab === tabId;
            t.classList.toggle('active', active);
            t.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        panels.forEach(function (p) {
            p.classList.toggle('active', p.id === 'panel-' + tabId);
        });
        var actions = document.getElementById('meta-actions');
        if (actions) actions.style.display = tabId === 'instructivo' ? 'none' : '';
    }
    tabs.forEach(function (t) {
        t.addEventListener('click', function () { show(t.dataset.tab); });
    });
})();
</script>

<?php ui_end(); ?>