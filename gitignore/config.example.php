<?php
// ============================================
// Autopub - Configuración central
// - .env (mínimo): solo credenciales de MySQL (DB_HOST, DB_NAME, DB_USER, DB_PASS, DB_PORT).
//   Son lo único que no puede vivir en la base de datos: sin ellas no hay conexión.
// - Todo lo demás (SMTP, blog, OpenRouter, webhook, Meta) se guarda en la tabla
//   `configuracion` y se edita desde Administración (panel).
// - Compatibilidad: si una clave no está en la tabla, se usa la variable equivalente
//   del .env como respaldo (instalaciones anteriores). Ver Administración → General → Migración.
// ============================================

declare(strict_types=1);

// Cargar variables de entorno desde .env si existe
$GLOBALS['AUTOPUB_ENV_ARCHIVO'] = [];
$GLOBALS['AUTOPUB_ENV_RUTA'] = '';

function loadEnv(string $path): void
{
    if (!file_exists($path)) {
        return;
    }
    $GLOBALS['AUTOPUB_ENV_RUTA'] = $path;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#') || str_starts_with(trim($line), ';')) {
            continue;
        }
        if (!str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        $value = trim($value, '"\'');
        $GLOBALS['AUTOPUB_ENV_ARCHIVO'][$key] = $value;
        if (!isset($_ENV[$key]) && !getenv($key)) {
            putenv("$key=$value");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}

// Buscar .env: primero fuera de public_html (sobrevive al deploy), luego local
$envCandidatos = [
    __DIR__ . '/../autopub-config/.env',
    __DIR__ . '/../.env',
    __DIR__ . '/.env',
];
foreach ($envCandidatos as $envPath) {
    if (file_exists($envPath)) {
        loadEnv($envPath);
        break;
    }
}

/** Variables leídas del archivo .env (se usan para migrar a la BD y como respaldo). */
function config_env_archivo(): array
{
    return $GLOBALS['AUTOPUB_ENV_ARCHIVO'] ?? [];
}

/** Ruta del .env encontrado (cadena vacía si no hay). */
function config_env_ruta(): string
{
    return (string)($GLOBALS['AUTOPUB_ENV_RUTA'] ?? '');
}

/** Valor de una variable del entorno (.env o variables del hosting). */
function config_env_valor(string $clave, string $default = ''): string
{
    $valor = getenv($clave);
    if ($valor !== false && trim((string)$valor) !== '') {
        return trim((string)$valor);
    }
    if (isset($_ENV[$clave]) && trim((string)$_ENV[$clave]) !== '') {
        return trim((string)$_ENV[$clave]);
    }
    return $default;
}

// --- Constantes de ruta ---
define('APP_ROOT', __DIR__);
define('UPLOADS_DIR', APP_ROOT . '/uploads/originals');
define('GENERADO_DIR', APP_ROOT . '/generado');
define('COVERS_DIR', GENERADO_DIR . '/covers');
define('SOCIAL_DIR', GENERADO_DIR . '/social');
define('TEMP_DIR', APP_ROOT . '/temp');
define('LOGS_DIR', APP_ROOT . '/logs');
define('ASSETS_DIR', APP_ROOT . '/assets');
define('TEMPLATES_DIR', ASSETS_DIR . '/templates');

// --- Base de datos (único bloque que queda en .env) ---
define('DB_HOST', config_env_valor('DB_HOST', 'localhost'));
define('DB_NAME', config_env_valor('DB_NAME', ''));
define('DB_USER', config_env_valor('DB_USER', ''));
define('DB_PASS', config_env_valor('DB_PASS', ''));
define('DB_PORT', (int)config_env_valor('DB_PORT', '3306'));

// --- Conexión PDO a MySQL ---
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    }
    return $pdo;
}

// --- Configuración guardada en la tabla `configuracion` ---
$GLOBALS['AUTOPUB_CONFIG_BD'] = [];
try {
    $tablaConfig = db()->query("SHOW TABLES LIKE 'configuracion'")->fetchAll(PDO::FETCH_COLUMN);
    if ($tablaConfig) {
        foreach (db()->query("SELECT clave, valor FROM configuracion")->fetchAll() as $fila) {
            $GLOBALS['AUTOPUB_CONFIG_BD'][(string)$fila['clave']] = (string)($fila['valor'] ?? '');
        }
    }
} catch (Throwable $e) {
    $GLOBALS['AUTOPUB_CONFIG_BD'] = [];
}

/** Lee un valor de la tabla `configuracion` (cadena vacía si no existe). */
function config_bd_valor(string $clave): string
{
    $valor = $GLOBALS['AUTOPUB_CONFIG_BD'][$clave] ?? '';
    return trim((string)$valor);
}

/**
 * Valor efectivo: tabla `configuracion` → variable del .env (respaldo) → valor por defecto.
 */
function config_cfg(string $claveBd, string $claveEnv, string $default = ''): string
{
    $bd = config_bd_valor($claveBd);
    if ($bd !== '') {
        return $bd;
    }
    $env = config_env_valor($claveEnv);
    if ($env !== '') {
        return $env;
    }
    return $default;
}

// --- Hosting / Blog ---
$hostingUrl = config_cfg('hosting_url', 'HOSTING_URL', '');
if ($hostingUrl === '' && !empty($_SERVER['HTTP_HOST'])) {
    $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    $hostingUrl = ($esHttps ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'];
}
define('HOSTING_URL', rtrim($hostingUrl, '/'));
define('APP_URL', HOSTING_URL !== '' ? HOSTING_URL . '/' : '');
define('BLOG_URL', rtrim(config_cfg('blog_url', 'BLOG_URL', 'https://cta2022.blogspot.com/'), '/') . '/');
define('BLOG_FEED_URL', config_cfg('blog_feed_url', 'BLOG_FEED_URL', 'https://cta2022.blogspot.com/feeds/posts/default'));

// --- OpenRouter ---
define('OPENROUTER_API_KEY', config_cfg('ia_api_key_texto', 'OPENROUTER_API_KEY'));
define('OPENROUTER_MODEL_VISION', config_cfg('openrouter_model_vision', 'OPENROUTER_MODEL_VISION', 'google/gemini-3.5-flash-lite'));
define('OPENROUTER_MODEL_TEXT', config_cfg('openrouter_model_texto', 'OPENROUTER_MODEL_TEXT', 'openai/gpt-4o-mini'));
define('OPENROUTER_BASE_URL', config_cfg('openrouter_base_url', 'OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'));

// --- SMTP / Blogger por correo ---
define('SMTP_HOST', config_cfg('smtp_host', 'SMTP_HOST', ''));
define('SMTP_PORT', (int)config_cfg('smtp_port', 'SMTP_PORT', '465'));
define('SMTP_USER', config_cfg('smtp_user', 'SMTP_USER', ''));
define('SMTP_PASS', config_cfg('smtp_pass', 'SMTP_PASS', ''));
define('SMTP_SECURE', config_cfg('smtp_secure', 'SMTP_SECURE', 'ssl'));
define('BLOGGER_EMAIL_SECRETO', config_cfg('blogger_email_secreto', 'BLOGGER_EMAIL_SECRETO', ''));

// --- Webhook opcional (Make / n8n) ---
define('WEBHOOK_URL', config_cfg('webhook_url', 'WEBHOOK_URL', ''));
define('WEBHOOK_SECRET', config_cfg('webhook_secret', 'WEBHOOK_SECRET', ''));

// --- Meta Graph API ---
define('META_API_VERSION', config_cfg('meta_api_version', 'META_API_VERSION', 'v20.0'));
define('META_PAGE_ID', config_cfg('meta_page_id', 'META_PAGE_ID', ''));
define('META_PAGE_ACCESS_TOKEN', config_cfg('meta_page_access_token', 'META_PAGE_ACCESS_TOKEN', ''));
define('META_IG_USER_ID', config_cfg('meta_ig_user_id', 'META_IG_USER_ID', ''));
// Token específico de Instagram (Content Publishing). Si está vacío, usa el de la Página.
$metaIgTokenConfig = config_cfg('meta_ig_access_token', 'META_IG_ACCESS_TOKEN', '');
define('META_IG_ACCESS_TOKEN', $metaIgTokenConfig !== '' ? $metaIgTokenConfig : META_PAGE_ACCESS_TOKEN);
unset($metaIgTokenConfig);

// --- Logging simple ---
function logEvent(string $accion, string $detalle = ''): void
{
    $dir = LOGS_DIR;
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $fecha = date('Y-m-d H:i:s');
    $linea = "[$fecha] $accion: $detalle" . PHP_EOL;
    file_put_contents($dir . '/app.log', $linea, FILE_APPEND | LOCK_EX);
}

// --- Asegurar directorios ---
function ensureDirs(): void
{
    foreach ([UPLOADS_DIR, COVERS_DIR, SOCIAL_DIR . '/facebook', SOCIAL_DIR . '/instagram', SOCIAL_DIR . '/linkedin', SOCIAL_DIR . '/facebook_historia', SOCIAL_DIR . '/instagram_historia', TEMP_DIR, LOGS_DIR] as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
    }
}

ensureDirs();
