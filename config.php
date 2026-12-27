<?php
// ============================================
// Autopub - Configuración central
// Este archivo SÍ se sube al repo (no tiene secretos).
// Las credenciales viven en un .env FUERA de public_html
// para que el deploy de Git de Hostinger no las borre.
// ============================================

declare(strict_types=1);

// Cargar variables de entorno desde .env si existe
function loadEnv(string $path): void
{
    if (!file_exists($path)) {
        return;
    }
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

// --- Constantes de ruta ---
define('APP_ROOT', __DIR__);
// URL pública de ESTE sistema (no del blog). Prioridad: HOSTING_URL del .env; si falta, se detecta del request.
$hostingUrl = trim((string)($_ENV['HOSTING_URL'] ?? ''));
if ($hostingUrl === '' && !empty($_SERVER['HTTP_HOST'])) {
    $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    $hostingUrl = ($esHttps ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'];
}
define('APP_URL', rtrim($hostingUrl, '/') . '/');

// --- Blog ---
define('BLOG_URL', rtrim((string)($_ENV['BLOG_URL'] ?? 'https://cta2022.blogspot.com/'), '/') . '/');
define('BLOG_FEED_URL', $_ENV['BLOG_FEED_URL'] ?? 'https://cta2022.blogspot.com/feeds/posts/default');

define('UPLOADS_DIR', APP_ROOT . '/uploads/originals');
define('GENERADO_DIR', APP_ROOT . '/generado');
define('COVERS_DIR', GENERADO_DIR . '/covers');
define('SOCIAL_DIR', GENERADO_DIR . '/social');
define('TEMP_DIR', APP_ROOT . '/temp');
define('LOGS_DIR', APP_ROOT . '/logs');
define('ASSETS_DIR', APP_ROOT . '/assets');
define('TEMPLATES_DIR', ASSETS_DIR . '/templates');

// --- Base de datos ---
define('DB_HOST', $_ENV['DB_HOST'] ?? 'localhost');
define('DB_NAME', $_ENV['DB_NAME'] ?? '');
define('DB_USER', $_ENV['DB_USER'] ?? '');
define('DB_PASS', $_ENV['DB_PASS'] ?? '');
define('DB_PORT', (int)($_ENV['DB_PORT'] ?? 3306));

// --- OpenRouter ---
define('OPENROUTER_API_KEY', $_ENV['OPENROUTER_API_KEY'] ?? '');
define('OPENROUTER_MODEL_VISION', $_ENV['OPENROUTER_MODEL_VISION'] ?? 'google/gemini-3.5-flash-lite');
define('OPENROUTER_MODEL_TEXT', $_ENV['OPENROUTER_MODEL_TEXT'] ?? 'openai/gpt-4o-mini');
define('OPENROUTER_BASE_URL', $_ENV['OPENROUTER_BASE_URL'] ?? 'https://openrouter.ai/api/v1');

// --- SMTP / Blogger por correo ---
define('SMTP_HOST', $_ENV['SMTP_HOST'] ?? '');
define('SMTP_PORT', (int)($_ENV['SMTP_PORT'] ?? 465));
define('SMTP_USER', $_ENV['SMTP_USER'] ?? '');
define('SMTP_PASS', $_ENV['SMTP_PASS'] ?? '');
define('SMTP_SECURE', $_ENV['SMTP_SECURE'] ?? 'ssl');
define('BLOGGER_EMAIL_SECRETO', $_ENV['BLOGGER_EMAIL_SECRETO'] ?? '');

// --- Webhook opcional (Make / n8n) ---
define('WEBHOOK_URL', $_ENV['WEBHOOK_URL'] ?? '');
define('WEBHOOK_SECRET', $_ENV['WEBHOOK_SECRET'] ?? '');

// --- Meta Graph API (historias de Facebook e Instagram) ---
define('META_API_VERSION', $_ENV['META_API_VERSION'] ?? 'v20.0');
define('META_PAGE_ID', $_ENV['META_PAGE_ID'] ?? '');
define('META_PAGE_ACCESS_TOKEN', $_ENV['META_PAGE_ACCESS_TOKEN'] ?? '');
define('META_IG_USER_ID', $_ENV['META_IG_USER_ID'] ?? '');
// Token específico de Instagram (Content Publishing). Si está vacío, usa META_PAGE_ACCESS_TOKEN.
define('META_IG_ACCESS_TOKEN', ($_ENV['META_IG_ACCESS_TOKEN'] ?? '') !== '' ? $_ENV['META_IG_ACCESS_TOKEN'] : ($_ENV['META_PAGE_ACCESS_TOKEN'] ?? ''));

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
