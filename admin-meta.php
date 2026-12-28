<?php
// ============================================
// Autopub - Administración · Meta Graph API
// Configura desde el front-end los IDs y tokens de Facebook e Instagram.
// Se guardan en la tabla configuracion y tienen prioridad sobre el .env.
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Auth.php';
auth_requerir_login();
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

                        <p><strong>Requisitos previos</strong></p>
                        <ul>
                            <li>Una <strong>Página de Facebook</strong> con contenido publicado (se necesita para vincular una cuenta de Instagram).</li>
                            <li>Una cuenta de <strong>Instagram profesional</strong> (Business o Creator) vinculada a esa Página.</li>
                            <li>Un <strong>portafolio comercial</strong> de Meta (Business Manager) con la Página y la cuenta de Instagram. Es el recomendado para producción: el token permanente se genera desde el portafolio.</li>
                            <li>Una cuenta de Facebook con rol de <strong>Administrador</strong> en la Página y en el portafolio (necesaria para crear la app, asignar activos y generar el token del usuario del sistema).</li>
                            <li>Un <strong>usuario del sistema</strong> en el portafolio comercial (Paso 3), sin cuenta personal, para generar el token permanente.</li>
                            <li>Un servidor con <strong>HTTPS público</strong> para alojar las imágenes que consume Instagram (Meta las descarga por URL).</li>
                        </ul>

                        <p><strong>Pasos</strong></p>
                        <ol>
                            <li>
                                Entrar a <a href="https://developers.facebook.com/" target="_blank" rel="noopener">developers.facebook.com</a>.
                                <ol type="a">
                                    <li>Iniciar sesión con la cuenta de Facebook que es Administrador del portafolio y de la Página.</li>
                                    <li>Ir a <strong>Mis apps</strong> (menú superior, o <em>Mis apps</em> en el menú lateral) y pulsar <strong>Crear app</strong>.</li>
                                </ol>
                            </li>
                            <li>Elegir el tipo de app:
                                <ol type="a">
                                    <li>Seleccionar <strong>Negocio</strong> (Business).</li>
                                    <li>Nombre: el que se prefiera (una sola app sirve para Facebook e Instagram).</li>
                                    <li>Confirmar con <strong>Crear app</strong>.</li>
                                </ol>
                            </li>
                            <li>Asociar la app al <strong>portafolio comercial</strong> cuando Meta lo pida (campo de portafolio / <em>Add to portfolio</em>).</li>
                            <li>En <strong>Casos de uso</strong> agregar:
                                <ul>
                                    <li><strong>Administrar todos los aspectos de tu página</strong> (Facebook Page).</li>
                                    <li><strong>Administrar mensajes y contenido en Instagram</strong> (en la interfaz actual aparece como <strong>API de Instagram</strong> con inicio de sesión unificado).</li>
                                </ul>
                            </li>
                            <li>Anotar el <strong>App ID</strong> en <em>Ajustes → Básico</em>. El <strong>App Secret</strong> no se necesita para publicar con tokens propios, pero es secreto: nunca subirlo a repositorios ni compartirlo.</li>
                            <li>Verificar que la app quede vinculada al <strong>portafolio comercial</strong>: Business Manager → <em>Configuración → Cuentas → Apps → [app]</em>. Esto es necesario para asignarla al usuario del sistema (Paso 3).</li>
                        </ol>

                        <p class="hint"><strong>Qué verificar:</strong> la app existe con su App ID, está vinculada al portafolio y los dos casos de uso aparecen en <em>Casos de uso</em>.</p>
                        <p class="hint">La app puede quedar en modo <strong>Sin publicar / Desarrollo</strong>: alcanza para Páginas y cuentas propias o de personas con rol en la app. Para que terceros usen la app hay que pasar por el proceso de revisión (App Review) de Meta.</p>
                    </section>

                    <section id="inst-permisos">
                        <h3><span class="badge revisado">Paso 2</span> Permisos y roles</h3>

                        <p>Los permisos <strong>no</strong> se agregan en <em>Ajustes → Básico</em>: se agregan dentro de cada caso de uso.</p>

                        <ol>
                            <li>
                                Abrir el menú lateral <strong>Casos de uso</strong>.
                                <ol type="a">
                                    <li>Seleccionar el caso de uso de Página (<em>Administrar todos los aspectos de tu página</em>).</li>
                                    <li>Pulsar <strong>Personalizar</strong> en esa tarjeta.</li>
                                    <li>En la sección <strong>Permisos</strong>, pulsar <strong>Agregar / Agregar permisos</strong>, tildar los necesarios y guardar.</li>
                                </ol>
                            </li>
                            <li>
                                Repetir con el caso de uso de Instagram (<em>API de Instagram</em> o <em>Administrar mensajes y contenido en Instagram</em>).
                                <ol type="a">
                                    <li><strong>Personalizar</strong> → <strong>Permisos</strong> → agregar y guardar.</li>
                                </ol>
                            </li>
                            <li>Verificar que cada permiso quede como <strong>Listo para la prueba</strong> (Ready for testing). Si no está agregado o no está listo, el token no lo incluye y la API responde error de permisos.</li>
                        </ol>

                        <h4>Permisos recomendados</h4>
                        <table>
                            <thead>
                                <tr><th>Red</th><th>Permiso</th><th>Para qué sirve</th></tr>
                            </thead>
                            <tbody>
                                <tr><td rowspan="4">Facebook / Página</td><td><code>pages_show_list</code></td><td>Listar las Páginas que administra el usuario (<code>me/accounts</code>)</td></tr>
                                <tr><td><code>pages_read_engagement</code></td><td>Leer datos de la Página y de su cuenta de Instagram vinculada (<code>instagram_business_account</code>)</td></tr>
                                <tr><td><code>pages_manage_posts</code></td><td>Publicar fotos en el feed (<code>/{page-id}/photos</code>) e historias (<code>/{page-id}/photo_stories</code>)</td></tr>
                                <tr><td><code>business_management</code></td><td>Acceder al portafolio y listar sus páginas (<code>{business-id}/owned_pages</code>)</td></tr>
                                <tr><td rowspan="2">Instagram</td><td><code>instagram_basic</code></td><td>Leer datos de la cuenta de Instagram (<code>{ig-user-id}</code>)</td></tr>
                                <tr><td><code>instagram_content_publish</code></td><td>Publicar feed e historias (<code>/media</code> + <code>/media_publish</code>)</td></tr>
                                <tr><td colspan="3" class="hint" style="padding:8px 12px;">Opcionales, solo si se necesitan: <code>instagram_manage_messages</code> (mensajes directos) y <code>instagram_manage_comments</code> (comentarios).</td></tr>
                            </tbody>
                        </table>

                        <h4>Roles de la app</h4>
                        <ol>
                            <li>En <em>Configuración de la app → Roles de la app</em>, agregar la cuenta de Facebook administradora como <strong>Administrador</strong>.</li>
                            <li>Agregar la cuenta de Instagram como <strong>Evaluador de Instagram</strong>.</li>
                            <li>Si el rol de Instagram queda <strong>Pendiente</strong>, iniciar sesión en Instagram y aceptar la invitación: <em>Configuración → Herramientas para profesionales → Apps y sitios web → Invitaciones para evaluadores</em>.</li>
                        </ol>

                        <p class="hint">El <strong>usuario del sistema</strong> no se agrega en «Roles de la app»: se le asigna la app como activo en Business Manager (Paso 3). El rol <strong>Evaluador de Instagram</strong> de la cuenta es necesario en modo desarrollo para generar el token de Instagram de esa cuenta.</p>

                        <p class="hint"><strong>No hace falta configurar</strong> URL de redireccionamiento, URL de inicio de sesión, webhooks ni completar la revisión de la app (App Review) para publicar en activos propios. Eso es para login con Instagram, mensajería/comentarios en tiempo real y cuentas de terceros.</p>
                    </section>

                    <section id="inst-usuario">
                        <h3><span class="badge revisado">Paso 3</span> Usuario del sistema y activos</h3>

                        <ol>
                            <li>
                                Ir a <a href="https://business.facebook.com/settings" target="_blank" rel="noopener">business.facebook.com/settings</a> → <strong>Usuarios → Usuarios del sistema</strong> → <strong>Agregar</strong>.
                                <ol type="a">
                                    <li>Nombre (ej. <code>CODEINS IA</code>), rol <strong>Empleado</strong> (Employee) y crear.</li>
                                    <li>El usuario del sistema es solo una identidad: <strong>no tiene permisos por sí mismo</strong>. Los permisos salen de la app (casos de uso) y los activos se asignan en este paso.</li>
                                </ol>
                            </li>
                            <li>Seleccionar el usuario → <strong>Asignar activos</strong> (o menú <strong>… → Asignar activos</strong>) y asignar con <strong>Control total</strong>:
                                <table>
                                    <thead>
                                        <tr><th>Tipo de activo</th><th>Activo</th><th>Acceso</th></tr>
                                    </thead>
                                    <tbody>
                                        <tr><td>Página</td><td>La Página de Facebook</td><td>Control total</td></tr>
                                        <tr><td>Cuenta de Instagram</td><td>La cuenta profesional de Instagram</td><td>Control total</td></tr>
                                        <tr><td>Apps</td><td>La app creada (ej. <code>ES12</code>)</td><td>Control total / Administrar app</td></tr>
                                    </tbody>
                                </table>
                            </li>
                            <li>Si la asignación de la app falla, repetirla desde <em>Cuentas → Apps → [app] → Asignar personas → usuario del sistema → Administrar app</em>.</li>
                        </ol>

                        <ul class="hint" style="padding-left:18px;">
                            <li>La pestaña <strong>Apps instaladas</strong> del usuario del sistema puede quedar vacía hasta generar el primer token: <strong>es normal, no bloquea</strong> si la app fue asignada como activo.</li>
                            <li>Si la cuenta de Instagram no aparece como activo asignable, primero vincularla a la Página/portafolio.</li>
                            <li>Si la app no aparece para asignar, verificar que esté vinculada al portafolio comercial (<em>Configuración → Cuentas → Apps → Agregar app</em>).</li>
                        </ul>

                        <p class="hint"><strong>Qué verificar:</strong> el usuario del sistema existe, tiene rol Empleado y está asignado con Control total a la Página, la cuenta de Instagram y la app.</p>
                    </section>

                    <section id="inst-token">
                        <h3><span class="badge revisado">Paso 4</span> Generar el token permanente</h3>

                        <ol>
                            <li>En <strong>Usuarios del sistema</strong>, seleccionar el usuario → <strong>Generar token</strong>.</li>
                            <li>Elegir la app y caducidad <strong>Nunca</strong>.</li>
                            <li>Marcar los permisos de Página e Instagram del Paso 2:
                                <ul>
                                    <li><strong>Facebook / Página:</strong> <code>pages_show_list</code>, <code>pages_read_engagement</code>, <code>pages_manage_posts</code>, <code>business_management</code></li>
                                    <li><strong>Instagram:</strong> <code>instagram_basic</code>, <code>instagram_content_publish</code> (opcionales: <code>instagram_manage_comments</code>, <code>instagram_manage_messages</code>)</li>
                                </ul>
                            </li>
                            <li>Pulsar <strong>Generar token</strong> y copiarlo en el momento (Meta lo muestra una sola vez). No pegarlo en chats, repositorios ni documentación.</li>
                            <li>Verificarlo en <a href="https://developers.facebook.com/tools/debug/accesstoken/" target="_blank" rel="noopener">el depurador</a>: <strong>System User</strong>, <strong>Válido</strong>, <strong>Caducidad: Nunca</strong>.</li>
                        </ol>

                        <p class="hint"><strong>Qué verificar en el depurador:</strong> Tipo <code>System User</code>, Válido <code>Verdadero</code>, Caducidad <code>Nunca</code> y ámbitos (scopes) con los permisos del Paso 2.</p>
                        <p class="hint">Un mismo token de Usuario del sistema sirve para Fanpage e Instagram si incluye los permisos de ambas redes. Si solo marcó permisos de Página, para Instagram hay que generar un token desde el caso de uso de Instagram (<em>API de Instagram → Personalizar caso de uso → Generar token de acceso</em>) con el usuario del sistema, caducidad <strong>Nunca</strong> y la cuenta de Instagram como activo.</p>
                    </section>

                    <section id="inst-ids">
                        <h3><span class="badge extraido">Paso 5</span> Obtener los IDs</h3>

                        <p>En el <a href="https://developers.facebook.com/tools/explorer/" target="_blank" rel="noopener">Explorador de Graph API</a> (método GET, consultar solo con la ruta):</p>

                        <ol>
                            <li>Abrir el Explorador.</li>
                            <li>Arriba a la derecha, elegir la <strong>Aplicación de Meta</strong> (la app creada).</li>
                            <li>En <strong>Usuario o página</strong>, dejar <strong>Token de usuario</strong> para las consultas iniciales.</li>
                            <li>Abrir <strong>Permisos</strong> y agregar los permisos del Paso 2.</li>
                            <li>Pulsar <strong>Generar token de acceso</strong> → iniciar sesión con la cuenta administradora → aceptar permisos.</li>
                            <li>En el campo <strong>Consulta</strong>, escribir <strong>solo la ruta</strong> (sin <code>GET</code>, sin <code>/</code> inicial, sin dominio) con el método <strong>GET</strong> en el desplegable. El Explorador antepone <code>https://graph.facebook.com/{version}/</code> y agrega el <code>access_token</code>.</li>
                        </ol>

                        <table>
                            <thead>
                                <tr><th>Consulta (solo la ruta)</th><th>Qué obtienes</th><th>Para qué</th></tr>
                            </thead>
                            <tbody>
                                <tr><td><code>me/businesses?fields=id,name</code></td><td>ID del portafolio</td><td>Base para listar Páginas del portafolio</td></tr>
                                <tr><td><code>{business-id}/owned_pages?fields=id,name,access_token</code></td><td><strong>ID Fanpage</strong> y su Page token</td><td>Datos de la Página y token de Página</td></tr>
                                <tr><td><code>{page-id}?fields=instagram_business_account{id,username}</code></td><td><strong>ID Instagram</strong> y usuario</td><td>Cuenta de Instagram a publicar</td></tr>
                            </tbody>
                        </table>

                        <p class="hint"><strong>Qué copiar:</strong> <code>PAGE_ID</code> = <code>id</code> de la Página; <code>IG_USER_ID</code> = <code>instagram_business_account.id</code>. El Page token se obtiene en el mismo response; en Autopub se canjea automáticamente por el token del sistema (no hace falta pegarlo).</p>

                        <p class="hint"><strong>Equivalencia HTTP real</strong> (curl / código / Postman):</p>
                        <pre class="sql-box">curl -s "https://graph.facebook.com/v20.0/me/businesses?fields=id,name&amp;access_token=TOKEN"</pre>

                        <p class="hint">El token de usuario del Explorador es de corta duración: sirve para consultar y obtener el Page token. Para producción usar los tokens definitivos del Paso 4. Para revisar permisos y vencimiento de un token: <a href="https://developers.facebook.com/tools/debug/accesstoken/" target="_blank" rel="noopener">el depurador</a> (pegar el token ahí; no compartirlo).</p>
                    </section>

                    <section id="inst-cargar">
                        <h3><span class="badge publicado">Paso 6</span> Cargar en Autopub</h3>

                        <ol>
                            <li>En la pantalla <strong>Meta Graph API</strong>, ir a la pestaña <strong>Facebook</strong> y pegar el <strong>ID Fanpage</strong> nuevo.</li>
                            <li>En la pestaña <strong>Instagram</strong>, pegar el <strong>ID Instagram</strong> nuevo.</li>
                            <li>Los tokens se usan el del sistema: si querés guardar uno nuevo, pegarlo en <em>Token Fanpage nuevo</em> / <em>Token Instagram nuevo</em>; si no, dejar vacío para conservar el actual.</li>
                            <li>Pulsar <strong>Guardar credenciales</strong> y luego <strong>Probar conexión</strong>.</li>
                            <li>Verificar que las etiquetas queden en <strong>Correcto</strong> (verde).</li>
                        </ol>

                        <p class="hint"><strong>Dónde quedan guardados:</strong> en la tabla MySQL <code>configuracion</code> de phpMyAdmin (claves <code>meta_page_id</code>, <code>meta_page_access_token</code>, <code>meta_ig_user_id</code>, <code>meta_ig_access_token</code>), con prioridad sobre el <code>.env</code>. El panel muestra ese origen bajo cada campo (<em>Almacenamiento actual</em>).</p>
                        <p class="hint">Si una etiqueta queda en <strong>Con error</strong>, revisar los permisos del token (Paso 2/4) y que el ID corresponda a la Página o cuenta correcta. Si está en <strong>Sin configurar</strong>, faltó pegar el dato o guardarlo.</p>
                    </section>

                    <section id="inst-errores">
                        <h3><span class="badge error">Errores comunes</span></h3>

                        <table>
                            <thead>
                                <tr><th>Error</th><th>Causa</th><th>Solución</th></tr>
                            </thead>
                            <tbody>
                                <tr><td><strong>No hay permisos disponibles</strong> al generar token</td><td>Falta asignar la app al usuario del sistema como activo, o el permiso no está en el caso de uso.</td><td>Asignar la app al usuario con Control total (Paso 3) y completar <em>Casos de uso → Personalizar → Permisos</em> (Paso 2).</td></tr>
                                <tr><td><strong>publish_actions deprecated</strong></td><td>Se usa el token de Usuario del sistema directo contra <code>/{page-id}/photos</code>; Meta exige el Page Access Token.</td><td>Autopub ya canjea el token por el Page token antes de publicar en Facebook.</td></tr>
                                <tr><td><strong>Session has expired</strong></td><td>El token caducó o la sesión terminó.</td><td>Regenerar el token del Usuario del sistema con caducidad <strong>Nunca</strong> y revisar permisos.</td></tr>
                                <tr><td><strong>Cuenta de Instagram sin asignar</strong></td><td>La cuenta de Instagram no está asignada al usuario del sistema con Control total.</td><td>Asignarla como activo (Paso 3) y, si hace falta, generar el token desde el caso de uso de Instagram.</td></tr>
                                <tr><td><strong>El token no incluye un permiso</strong></td><td>El permiso no está en <em>Casos de uso → Personalizar → Permisos</em> o no se marcó al generar el token.</td><td>Agregar el permiso, regenerar el token y volver a probar.</td></tr>
                                <tr><td><strong>Invalid OAuth access token / token expirado</strong></td><td>Token mal copiado, con espacios, o ya venció.</td><td>Copiar completo el token y regenerarlo; verificar en el depurador.</td></tr>
                            </tbody>
                        </table>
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