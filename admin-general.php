<?php
// ============================================
// Autopub - Administración · General
// Blog, sistema (hosting, modelos OpenRouter, versión Meta) y migración del .env.
// Todo se guarda en la tabla configuracion. Las credenciales de MySQL quedan en el .env.
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Auth.php';
auth_requerir_login();
require_once __DIR__ . '/clases/Ajustes.php';
require_once __DIR__ . '/clases/Ui.php';

$mensaje = '';
$tipoMensaje = '';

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

    if ($accion === 'guardar_blog') {
        $blogUrl = trim((string)($_POST['blog_url'] ?? ''));
        $blogFeedUrl = trim((string)($_POST['blog_feed_url'] ?? ''));

        try {
            if (!$dbOk) {
                throw new RuntimeException('la tabla de configuración no está disponible.');
            }

            $errorValidacion = '';
            if ($blogUrl !== '' && !ajustes_webhook_url_valida($blogUrl)) {
                $errorValidacion = 'La URL del blog debe empezar con http:// o https:// e incluir un dominio válido.';
            } elseif ($blogFeedUrl !== '' && !ajustes_webhook_url_valida($blogFeedUrl)) {
                $errorValidacion = 'La URL del feed debe empezar con http:// o https:// e incluir un dominio válido.';
            }

            if ($errorValidacion !== '') {
                $mensaje = $errorValidacion;
                $tipoMensaje = 'error';
            } else {
                $cambios = [];
                if ($blogUrl !== '') {
                    ajustes_set(AJUSTES_CLAVE_BLOG_URL, rtrim($blogUrl, '/') . '/');
                    $cambios[] = 'URL del blog actualizada';
                }
                if ($blogFeedUrl !== '') {
                    ajustes_set(AJUSTES_CLAVE_BLOG_FEED_URL, $blogFeedUrl);
                    $cambios[] = 'URL del feed actualizada';
                }

                if (!$cambios) {
                    header('Location: admin-general.php?msg=sin_cambios&tab=blog');
                    exit;
                }

                logEvent('admin_general', implode('; ', $cambios));
                header('Location: admin-general.php?msg=guardado&tab=blog');
                exit;
            }
        } catch (Throwable $e) {
            $mensaje = 'No se pudo guardar la configuración del blog: ' . $e->getMessage();
            $tipoMensaje = 'error';
        }
    } elseif ($accion === 'guardar_sistema') {
        $hostingUrl = trim((string)($_POST['hosting_url'] ?? ''));
        $modeloTexto = trim((string)($_POST['modelo_texto'] ?? ''));
        $modeloVision = trim((string)($_POST['modelo_vision'] ?? ''));
        $openrouterBase = trim((string)($_POST['openrouter_base_url'] ?? ''));
        $metaVersion = trim((string)($_POST['meta_api_version'] ?? ''));

        try {
            if (!$dbOk) {
                throw new RuntimeException('la tabla de configuración no está disponible.');
            }

            $errorValidacion = '';
            if ($hostingUrl !== '' && !ajustes_webhook_url_valida($hostingUrl)) {
                $errorValidacion = 'La URL del hosting debe empezar con http:// o https:// e incluir un dominio válido.';
            } elseif ($openrouterBase !== '' && !ajustes_webhook_url_valida($openrouterBase)) {
                $errorValidacion = 'La URL base de OpenRouter debe empezar con http:// o https:// e incluir un dominio válido.';
            } elseif ($metaVersion !== '' && !preg_match('/^v\d+\.\d+$/', $metaVersion)) {
                $errorValidacion = 'La versión de Meta API debe tener el formato v20.0.';
            }

            if ($errorValidacion !== '') {
                $mensaje = $errorValidacion;
                $tipoMensaje = 'error';
            } else {
                $cambios = [];
                if ($hostingUrl !== '') {
                    ajustes_set(AJUSTES_CLAVE_HOSTING_URL, rtrim($hostingUrl, '/'));
                    $cambios[] = 'URL del hosting actualizada';
                }
                if ($modeloTexto !== '') {
                    ajustes_set(AJUSTES_CLAVE_MODEL_TEXTO, $modeloTexto);
                    $cambios[] = 'Modelo de texto actualizado';
                }
                if ($modeloVision !== '') {
                    ajustes_set(AJUSTES_CLAVE_MODEL_VISION, $modeloVision);
                    $cambios[] = 'Modelo de visión actualizado';
                }
                if ($openrouterBase !== '') {
                    ajustes_set(AJUSTES_CLAVE_OPENROUTER_BASE, rtrim($openrouterBase, '/'));
                    $cambios[] = 'URL base de OpenRouter actualizada';
                }
                if ($metaVersion !== '') {
                    ajustes_set(AJUSTES_CLAVE_META_API_VERSION, $metaVersion);
                    $cambios[] = 'Versión de Meta API actualizada';
                }

                if (!$cambios) {
                    header('Location: admin-general.php?msg=sin_cambios&tab=sistema');
                    exit;
                }

                logEvent('admin_general', implode('; ', $cambios));
                header('Location: admin-general.php?msg=guardado&tab=sistema');
                exit;
            }
        } catch (Throwable $e) {
            $mensaje = 'No se pudo guardar la configuración del sistema: ' . $e->getMessage();
            $tipoMensaje = 'error';
        }
    } elseif ($accion === 'importar_env') {
        try {
            if (!$dbOk) {
                throw new RuntimeException('la tabla de configuración no está disponible.');
            }
            $resultado = ajustes_importar_env();
            logEvent('admin_general', 'Importación del .env: ' . count($resultado['importadas']) . ' variables importadas');
            header('Location: admin-general.php?msg=importado&tab=migracion&n=' . count($resultado['importadas']) . '&e=' . count($resultado['existentes']));
            exit;
        } catch (Throwable $e) {
            $mensaje = 'No se pudo importar el .env: ' . $e->getMessage();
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
        $mensaje = 'Configuración guardada. Las próximas ejecuciones usarán estos valores.';
        $tipoMensaje = 'exito';
    } elseif ($_GET['msg'] === 'sin_cambios') {
        $mensaje = 'No ingresaste ningún dato nuevo.';
        $tipoMensaje = 'error';
    } elseif ($_GET['msg'] === 'importado') {
        $n = (int)($_GET['n'] ?? 0);
        $e = (int)($_GET['e'] ?? 0);
        $mensaje = "Importación del .env: {$n} valores copiados a la tabla configuracion"
            . ($e > 0 ? " ({$e} ya existían y no se pisaron)" : '')
            . '. Ya podés dejar en el .env solo las credenciales DB_*.';
        $tipoMensaje = $n > 0 ? 'exito' : 'error';
        if ($n === 0 && $e === 0) {
            $mensaje = 'El .env no tiene variables para importar (o no se encontró el archivo).';
        }
    }
}

// Variables del .env que todavía no están en la base de datos
$envArchivo = config_env_archivo();
$envRuta = config_env_ruta();
$envPendientes = [];
$envYaEnBd = [];
foreach (ajustes_mapa_env() as $varEnv => $claveBd) {
    if (trim((string)($envArchivo[$varEnv] ?? '')) === '') {
        continue;
    }
    if (trim(ajustes_get($claveBd)) !== '') {
        $envYaEnBd[] = $varEnv;
    } else {
        $envPendientes[] = $varEnv;
    }
}

// Orígenes para "Almacenamiento actual"
$blogUrlOrigen = ajustes_origen_config(AJUSTES_CLAVE_BLOG_URL, 'BLOG_URL');
$blogFeedOrigen = ajustes_origen_config(AJUSTES_CLAVE_BLOG_FEED_URL, 'BLOG_FEED_URL');
$hostingOrigen = ajustes_origen_config(AJUSTES_CLAVE_HOSTING_URL, 'HOSTING_URL');
$modeloTextoOrigen = ajustes_origen_config(AJUSTES_CLAVE_MODEL_TEXTO, 'OPENROUTER_MODEL_TEXT');
$modeloVisionOrigen = ajustes_origen_config(AJUSTES_CLAVE_MODEL_VISION, 'OPENROUTER_MODEL_VISION');
$openrouterBaseOrigen = ajustes_origen_config(AJUSTES_CLAVE_OPENROUTER_BASE, 'OPENROUTER_BASE_URL');
$metaVersionOrigen = ajustes_origen_config(AJUSTES_CLAVE_META_API_VERSION, 'META_API_VERSION');

$tabInicial = (string)($_GET['tab'] ?? 'blog');
if (!in_array($tabInicial, ['blog', 'sistema', 'migracion', 'novedades'], true)) {
    $tabInicial = 'blog';
}

ui_start(
    'Autopub · General',
    'admin-general',
    '',
    'General',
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
    <nav class="tabs" role="tablist" aria-label="Configuración general">
        <button class="tab-btn<?= $tabInicial === 'blog' ? ' active' : '' ?>" type="button" role="tab" aria-selected="<?= $tabInicial === 'blog' ? 'true' : 'false' ?>" data-tab="blog">Blog</button>
        <button class="tab-btn<?= $tabInicial === 'sistema' ? ' active' : '' ?>" type="button" role="tab" aria-selected="<?= $tabInicial === 'sistema' ? 'true' : 'false' ?>" data-tab="sistema">Sistema</button>
        <button class="tab-btn<?= $tabInicial === 'migracion' ? ' active' : '' ?>" type="button" role="tab" aria-selected="<?= $tabInicial === 'migracion' ? 'true' : 'false' ?>" data-tab="migracion">Migración</button>
        <button class="tab-btn<?= $tabInicial === 'novedades' ? ' active' : '' ?>" type="button" role="tab" aria-selected="<?= $tabInicial === 'novedades' ? 'true' : 'false' ?>" data-tab="novedades">Novedades</button>
    </nav>
</div>

<div class="tab-panels">
    <div class="tab-panel<?= $tabInicial === 'blog' ? ' active' : '' ?>" id="panel-blog">
        <div class="panel-head">
            <h2 class="panel-title">Blog</h2>
            <span class="panel-meta">Blogger</span>
        </div>

        <form method="post" action="admin-general.php">
            <div class="grid-2">
                <div class="field">
                    <label class="label">URL del blog actual</label>
                    <div class="api-key-value"><?= h(BLOG_URL) ?></div>
                </div>
                <div class="field">
                    <label class="label" for="blog_url">URL del blog nueva</label>
                    <input class="input" type="url" id="blog_url" name="blog_url" autocomplete="off"
                        placeholder="ej. https://cta2022.blogspot.com/">
                </div>
                <div class="field">
                    <label class="label">URL del feed actual</label>
                    <div class="api-key-value"><?= h(BLOG_FEED_URL) ?></div>
                </div>
                <div class="field">
                    <label class="label" for="blog_feed_url">URL del feed nueva</label>
                    <input class="input" type="url" id="blog_feed_url" name="blog_feed_url" autocomplete="off"
                        placeholder="ej. https://cta2022.blogspot.com/feeds/posts/default">
                </div>
            </div>

            <div class="form-actions" style="margin-top:18px;">
                <button type="submit" name="accion" value="guardar_blog" class="btn btn-primary"<?= $dbOk ? '' : ' disabled' ?>>Guardar blog</button>
            </div>
        </form>

        <p class="hint" style="margin-top:16px;">
            <strong>Almacenamiento actual</strong><br>
            URL del blog: <?= h(ajustes_ubicacion($blogUrlOrigen, AJUSTES_CLAVE_BLOG_URL, 'BLOG_URL')) ?> ·
            URL del feed: <?= h(ajustes_ubicacion($blogFeedOrigen, AJUSTES_CLAVE_BLOG_FEED_URL, 'BLOG_FEED_URL')) ?>
        </p>
    </div>

    <div class="tab-panel<?= $tabInicial === 'sistema' ? ' active' : '' ?>" id="panel-sistema">
        <div class="panel-head">
            <h2 class="panel-title">Sistema</h2>
            <span class="panel-meta">Hosting · OpenRouter · Meta</span>
        </div>

        <form method="post" action="admin-general.php">
            <div class="grid-2">
                <div class="field">
                    <label class="label">URL del hosting actual</label>
                    <div class="api-key-value"><?= HOSTING_URL !== '' ? h(HOSTING_URL) : 'Se detecta automáticamente' ?></div>
                </div>
                <div class="field">
                    <label class="label" for="hosting_url">URL del hosting nueva</label>
                    <input class="input" type="url" id="hosting_url" name="hosting_url" autocomplete="off"
                        placeholder="ej. https://autopub.empleosalta12.ar">
                </div>
                <div class="field">
                    <label class="label">Modelo de texto actual</label>
                    <div class="api-key-value"><?= h(OPENROUTER_MODEL_TEXT) ?></div>
                </div>
                <div class="field">
                    <label class="label" for="modelo_texto">Modelo de texto nuevo</label>
                    <input class="input" type="text" id="modelo_texto" name="modelo_texto" autocomplete="off"
                        placeholder="ej. openai/gpt-4o-mini">
                </div>
                <div class="field">
                    <label class="label">Modelo de visión actual</label>
                    <div class="api-key-value"><?= h(OPENROUTER_MODEL_VISION) ?></div>
                </div>
                <div class="field">
                    <label class="label" for="modelo_vision">Modelo de visión nuevo</label>
                    <input class="input" type="text" id="modelo_vision" name="modelo_vision" autocomplete="off"
                        placeholder="ej. google/gemini-3.5-flash-lite">
                </div>
                <div class="field">
                    <label class="label">URL base de OpenRouter actual</label>
                    <div class="api-key-value"><?= h(OPENROUTER_BASE_URL) ?></div>
                </div>
                <div class="field">
                    <label class="label" for="openrouter_base_url">URL base de OpenRouter nueva</label>
                    <input class="input" type="url" id="openrouter_base_url" name="openrouter_base_url" autocomplete="off"
                        placeholder="https://openrouter.ai/api/v1">
                </div>
                <div class="field">
                    <label class="label">Versión de Meta API actual</label>
                    <div class="api-key-value"><?= h(META_API_VERSION) ?></div>
                </div>
                <div class="field">
                    <label class="label" for="meta_api_version">Versión de Meta API nueva</label>
                    <input class="input" type="text" id="meta_api_version" name="meta_api_version" autocomplete="off"
                        placeholder="ej. v20.0">
                </div>
            </div>

            <div class="form-actions" style="margin-top:18px;">
                <button type="submit" name="accion" value="guardar_sistema" class="btn btn-primary"<?= $dbOk ? '' : ' disabled' ?>>Guardar sistema</button>
            </div>
        </form>

        <p class="hint" style="margin-top:16px;">
            <strong>Base de datos</strong> (se edita solo en el hosting, archivo .env):<br>
            Host: <?= h(DB_HOST) ?> · Base: <?= h(DB_NAME) ?> · Usuario: <?= h(DB_USER) ?> · Contraseña: <?= DB_PASS !== '' ? h(ajustes_mascarar(DB_PASS)) : 'Sin configurar' ?>
        </p>
        <p class="hint">
            <strong>Almacenamiento actual</strong><br>
            Hosting: <?= h(ajustes_ubicacion($hostingOrigen, AJUSTES_CLAVE_HOSTING_URL, 'HOSTING_URL')) ?> ·
            Modelo de texto: <?= h(ajustes_ubicacion($modeloTextoOrigen, AJUSTES_CLAVE_MODEL_TEXTO, 'OPENROUTER_MODEL_TEXT')) ?> ·
            Modelo de visión: <?= h(ajustes_ubicacion($modeloVisionOrigen, AJUSTES_CLAVE_MODEL_VISION, 'OPENROUTER_MODEL_VISION')) ?><br>
            URL base OpenRouter: <?= h(ajustes_ubicacion($openrouterBaseOrigen, AJUSTES_CLAVE_OPENROUTER_BASE, 'OPENROUTER_BASE_URL')) ?> ·
            Versión Meta API: <?= h(ajustes_ubicacion($metaVersionOrigen, AJUSTES_CLAVE_META_API_VERSION, 'META_API_VERSION')) ?>
        </p>
    </div>

    <div class="tab-panel<?= $tabInicial === 'migracion' ? ' active' : '' ?>" id="panel-migracion">
        <div class="panel-head">
            <h2 class="panel-title">Migración</h2>
            <span class="panel-meta">Importar del .env</span>
        </div>

        <p style="margin:0 0 10px;">
            Archivo .env detectado: <strong><?= $envRuta !== '' ? h($envRuta) : 'No se encontró' ?></strong>
        </p>

        <?php if ($envPendientes): ?>
            <p style="margin:0 0 8px;">Variables del .env que todavía no están en la tabla <code>configuracion</code> (se copian sin mostrar los valores):</p>
            <pre class="sql-box"><?= h(implode("\n", array_map(static fn(string $v): string => $v . ' → ' . (ajustes_mapa_env()[$v] ?? ''), $envPendientes))) ?></pre>
            <div class="form-actions" style="margin-top:14px;">
                <form method="post" action="admin-general.php" style="display:inline;">
                    <button type="submit" name="accion" value="importar_env" class="btn btn-primary"<?= $dbOk ? '' : ' disabled' ?>>Importar del .env</button>
                </form>
            </div>
        <?php elseif ($envRuta === ''): ?>
            <p class="hint">No se encontró el archivo .env en el servidor.</p>
        <?php elseif ($envYaEnBd): ?>
            <p class="hint">Las variables del .env ya están guardadas en la tabla <code>configuracion</code>: <?= h(implode(', ', $envYaEnBd)) ?>.</p>
        <?php else: ?>
            <p class="hint">El .env no contiene variables para importar.</p>
        <?php endif; ?>

        <p class="hint" style="margin-top:14px;">
            La importación copia solo los valores que faltan en la base (no pisa los guardados) y no toca las variables <code>DB_*</code>.<br>
            Después de importar, el .env puede quedar solo con <code>DB_HOST</code>, <code>DB_NAME</code>, <code>DB_USER</code>, <code>DB_PASS</code> y <code>DB_PORT</code>.
        </p>
    </div>

    <div class="tab-panel<?= $tabInicial === 'novedades' ? ' active' : '' ?>" id="panel-novedades">
        <div class="panel-head">
            <h2 class="panel-title">Novedades</h2>
            <span class="panel-meta">Registro de cambios</span>
        </div>

        <div class="novedades">
            <section>
                <h3>Seguridad: ingreso obligatorio</h3>
                <p class="hint">28/12/2026 · Todas las pantallas del panel y de Administración piden sesión iniciada.</p>
                <ul>
                    <li><strong>login.php</strong>: ingreso con email y contraseña. Si todavía no existe ningún usuario, muestra la creación de la cuenta de administrador inicial (se hace una sola vez).</li>
                    <li><strong>crear-cuenta.php</strong>: página visible con el formulario deshabilitado. El registro público se habilitará más adelante: hoy no crea usuarios.</li>
                    <li><strong>recuperar.php</strong>: envía por SMTP (Administración → SMTP) un enlace de un solo uso al email de registro. Vence a los 60 minutos y permite definir una contraseña nueva.</li>
                    <li><strong>Cerrar sesión</strong> desde el pie del menú lateral (POST + token CSRF). La sesión vence a las 12 horas de inactividad y se invalida al cambiar la contraseña.</li>
                    <li>Contraseñas con <code>password_hash()</code>; tokens de recuperación guardados como hash SHA-256; formularios de acceso con token CSRF.</li>
                    <li>Los endpoints JSON (<code>publicar-feed.php</code>, <code>publicar-historia.php</code>, <code>webhook-make.php</code>) responden <code>401</code> sin sesión. <code>cron.php</code> sigue funcionando por CLI (Hostinger Cron Jobs) y por web pide sesión.</li>
                    <li>Tablas nuevas: <code>usuarios</code> y <code>password_resets</code> (se crean solas; también están en <code>gitignore/database.sql</code>).</li>
                </ul>
            </section>

            <section>
                <h3>OpenRouter: «La IA no devolvió JSON válido»</h3>
                <p class="hint">28/12/2026 · Optimización del intérprete de respuestas de IA (<code>clases/OpenRouterClient.php</code>).</p>
                <ul>
                    <li>El error aparecía cuando el modelo devolvía saltos de línea o tabulaciones literales dentro de los textos del JSON, texto antes o después del JSON, BOM, bloques <code>```json</code> o comas finales.</li>
                    <li>Ahora <code>decodificarJsonIa()</code> limpia BOM y backticks, recorta el objeto o array, escapa caracteres de control dentro de los strings (<code>escaparControlesEnStringsJson()</code>), elimina comas finales (<code>quitarComasFinalesJson()</code>) y reintenta sustituyendo UTF-8 inválido.</li>
                    <li>Solo si todos los intentos fallan se devuelve el error con el contenido original para diagnosticar.</li>
                </ul>
            </section>

            <section>
                <h3>Administración y configuración</h3>
                <ul>
                    <li><code>.env</code> mínimo: solo las 5 credenciales de MySQL. El resto (SMTP, Blogger, OpenRouter, Webhook, Meta, prompts) vive en la tabla <code>configuracion</code> y se edita desde estas pantallas.</li>
                    <li><strong>General</strong> suma la pestaña <strong>Novedades</strong> (esta pantalla) y <strong>Migración</strong> importa del <code>.env</code> las variables heredadas sin pisar las guardadas.</li>
                    <li>Las claves y tokens se muestran siempre enmascarados; los campos vacíos conservan el valor guardado.</li>
                    <li>Documentación completa en <code>md/ADMIN-PANEL.md</code> y <code>md/README.md</code>.</li>
                </ul>
            </section>

            <section>
                <h3>Cuenta de usuario</h3>
                <p class="hint">28/12/2026 · Bloque de cuenta en el menú lateral y páginas de acceso (commit <code>f5b7318</code>).</p>
                <ul>
                    <li>El pie del menú lateral muestra la cuenta conectada en una columna y tres filas: <strong>nombre completo</strong>, <strong>email</strong> y <strong>Salir</strong> en rojo (POST a <code>logout.php</code> con token CSRF).</li>
                    <li><strong>login.php</strong>: ingreso con email y contraseña. Si no existe ningún usuario, crea la cuenta de administrador inicial una sola vez.</li>
                    <li><strong>crear-cuenta.php</strong>: solo visual, con el formulario deshabilitado; todavía no crea usuarios.</li>
                    <li><strong>recuperar.php</strong>: envía por SMTP un enlace de un solo uso al email registrado (vence en 60 minutos) y permite definir una nueva contraseña.</li>
                    <li>La sesión vence a las 12 horas de inactividad y se invalida al cambiar la contraseña. El primer administrador se crea desde <strong>login.php</strong>.</li>
                </ul>
            </section>

            <section>
                <h3>Editor de ofertas y listado</h3>
                <p class="hint">28/12/2026 · Ajustes de interfaz en <code>index.php</code> y <code>editar.php</code> (commit <code>f5b7318</code>).</p>
                <ul>
                    <li><strong>index.php</strong>: se eliminó el botón <strong>Ver</strong> de la columna Acciones; la fila de la oferta sigue abriendo la gestión al hacer clic.</li>
                    <li><strong>editar.php</strong>: en todos los canales los botones (Generar otro texto con IA, Guardar cambios, Publicar, Ver ↗) quedaron al final del panel y la barra <code>.toolbar</code> ahora es transparente, sin fondo ni borde.</li>
                    <li><strong>editar.php</strong>: los campos de Blog, Facebook, Instagram, LinkedIn e Historias se distribuyen en dos columnas (texto/metadatos a la izquierda e imagen a la derecha).</li>
                    <li><strong>editar.php</strong> (Blog): <strong>Bloque de código HTML</strong> y <strong>Vista previa HTML</strong> tienen la misma altura fija (<code>460px</code>, con scroll en la vista previa).</li>
                    <li><strong>editar.php</strong>: al guardar, generar o publicar se conserva la pestaña activa (por ejemplo Facebook) mediante el campo <code>tab_activo</code> y <code>?tab=…</code> en la URL.</li>
                </ul>
            </section>

            <section>
                <h3>Editor de ofertas y LinkedIn</h3>
                <ul>
                    <li>Restaurado el botón <strong>Marcar como publicada</strong> en la pestaña LinkedIn para piezas enviadas a Make; si la pieza ya está publicada muestra <strong>Publicada ✓</strong>.</li>
                    <li>Al eliminar una oferta se limpian también sus imágenes generadas (portada, piezas de feed e historias).</li>
                </ul>
            </section>
        </div>
    </div>
</div>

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
    }
    tabs.forEach(function (t) {
        t.addEventListener('click', function () { show(t.dataset.tab); });
    });
})();
</script>

<?php ui_end(); ?>
