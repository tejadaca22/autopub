<?php
// ============================================
// Autopub - Ajustes administrables
// Prompts de IA por canal + API Keys, guardados en MySQL.
// La tabla `configuracion` se crea sola en el primer uso.
// ============================================

declare(strict_types=1);

// Bloquear el acceso directo por web a este archivo (solo se incluye desde otras páginas).
if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../config.php';

const AJUSTES_CLAVE_API_TEXTO  = 'ia_api_key_texto';
const AJUSTES_CLAVE_API_IMAGEN = 'ia_api_key_imagen';
const AJUSTES_CLAVE_WEBHOOK_URL    = 'webhook_url';
const AJUSTES_CLAVE_WEBHOOK_SECRET = 'webhook_secret';

// SMTP / Blogger por correo
const AJUSTES_CLAVE_SMTP_HOST       = 'smtp_host';
const AJUSTES_CLAVE_SMTP_PORT       = 'smtp_port';
const AJUSTES_CLAVE_SMTP_USER       = 'smtp_user';
const AJUSTES_CLAVE_SMTP_PASS       = 'smtp_pass';
const AJUSTES_CLAVE_SMTP_SECURE     = 'smtp_secure';
const AJUSTES_CLAVE_BLOGGER_EMAIL   = 'blogger_email_secreto';

// Blog / sistema
const AJUSTES_CLAVE_BLOG_URL        = 'blog_url';
const AJUSTES_CLAVE_BLOG_FEED_URL   = 'blog_feed_url';
const AJUSTES_CLAVE_HOSTING_URL     = 'hosting_url';
const AJUSTES_CLAVE_MODEL_TEXTO     = 'openrouter_model_texto';
const AJUSTES_CLAVE_MODEL_VISION    = 'openrouter_model_vision';
const AJUSTES_CLAVE_OPENROUTER_BASE = 'openrouter_base_url';
const AJUSTES_CLAVE_META_API_VERSION = 'meta_api_version';

const AJUSTES_CANALES = [
    'blog'               => 'Blog',
    'facebook'           => 'Facebook',
    'instagram'          => 'Instagram',
    'linkedin'           => 'LinkedIn',
    'facebook_historia'  => 'Historia de Facebook',
    'instagram_historia' => 'Historia de Instagram',
];

/**
 * Crea la tabla de configuración si no existe.
 * Lanza PDOException si el usuario de BD no tiene permisos de CREATE TABLE.
 */
function ajustes_tabla_asegurar(): void
{
    static $ok = false;
    static $errorPrevio = null;
    if ($ok) {
        return;
    }
    if ($errorPrevio !== null) {
        throw $errorPrevio;
    }

    try {
        db()->exec("
            CREATE TABLE IF NOT EXISTS `configuracion` (
                `clave` VARCHAR(100) NOT NULL,
                `valor` LONGTEXT DEFAULT NULL,
                `actualizado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`clave`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $ok = true;
    } catch (Throwable $e) {
        $errorPrevio = $e;
        throw $e;
    }
}

function ajustes_get(string $clave, string $default = ''): string
{
    try {
        ajustes_tabla_asegurar();
        $stmt = db()->prepare("SELECT valor FROM configuracion WHERE clave = ? LIMIT 1");
        $stmt->execute([$clave]);
        $valor = $stmt->fetchColumn();
        if ($valor === false || $valor === null) {
            return $default;
        }
        return (string)$valor;
    } catch (Throwable $e) {
        return $default;
    }
}

function ajustes_set(string $clave, string $valor): void
{
    ajustes_tabla_asegurar();
    $stmt = db()->prepare("
        INSERT INTO configuracion (clave, valor)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE valor = VALUES(valor), actualizado_en = NOW()
    ");
    $stmt->execute([$clave, $valor]);
}

function ajustes_delete(string $clave): void
{
    ajustes_tabla_asegurar();
    db()->prepare("DELETE FROM configuracion WHERE clave = ?")->execute([$clave]);
}

function ajustes_actualizado_en(string $clave): string
{
    try {
        ajustes_tabla_asegurar();
        $stmt = db()->prepare("SELECT actualizado_en FROM configuracion WHERE clave = ? LIMIT 1");
        $stmt->execute([$clave]);
        $valor = $stmt->fetchColumn();
        return $valor === false ? '' : (string)$valor;
    } catch (Throwable $e) {
        return '';
    }
}

// ------------------------------------------------------------------
// Prompts por canal
// ------------------------------------------------------------------

function ajustes_clave_prompt(string $canal): string
{
    return 'prompt_' . $canal;
}

function ajustes_prompt_default(string $canal): string
{
    return match ($canal) {
        'facebook'           => ajustes_prompt_default_facebook(),
        'instagram'          => ajustes_prompt_default_instagram(),
        'linkedin'           => ajustes_prompt_default_linkedin(),
        'facebook_historia'  => ajustes_prompt_default_facebook_historia(),
        'instagram_historia' => ajustes_prompt_default_instagram_historia(),
        default              => ajustes_prompt_default_blog(),
    };
}

/**
 * Prompt guardado por el administrador. Si no hay nada guardado, usa el predeterminado.
 */
function ajustes_prompt(string $canal): string
{
    $guardado = trim(ajustes_get(ajustes_clave_prompt($canal)));
    return $guardado !== '' ? $guardado : ajustes_prompt_default($canal);
}

function ajustes_prompt_personalizado(string $canal): bool
{
    return trim(ajustes_get(ajustes_clave_prompt($canal))) !== '';
}

/**
 * Placeholders disponibles en los prompts (clave => descripción).
 *
 * @return array<string, string>
 */
function ajustes_placeholders(): array
{
    return [
        '{{empresa}}'             => 'Empresa',
        '{{puesto}}'              => 'Puesto o cargo',
        '{{localidad}}'           => 'Localidad',
        '{{localidad_mayusculas}}' => 'Localidad en MAYÚSCULAS',
        '{{descripcion}}'         => 'Descripción',
        '{{tareas}}'              => 'Tareas',
        '{{requisitos}}'          => 'Requisitos',
        '{{info_extra}}'          => 'Información extra',
        '{{como_postularse}}'     => 'Cómo postularse',
        '{{fuente}}'              => 'Fuente',
        '{{url_blog}}'            => 'Enlace al blog',
        '{{plataforma}}'          => 'Nombre de la red social',
        '{{empresa_conocida}}'    => 'Empresa conocida en el medio (Sí/No)',
        '{{aviso_pago}}'          => 'Aviso pago (Sí/No)',
        '{{fecha_publicacion}}'   => 'Fecha de publicación',
        '{{horario_publicacion}}' => 'Horario de publicación',
    ];
}

/**
 * Reemplaza los placeholders de un prompt con los datos de una oferta.
 */
function ajustes_render_prompt(string $plantilla, array $oferta, string $canal, string $urlBlog = ''): string
{
    $valores = ajustes_valores_prompt($oferta, $canal, $urlBlog);
    return strtr($plantilla, $valores);
}

/**
 * @return array<string, string>
 */
function ajustes_valores_prompt(array $oferta, string $canal, string $urlBlog = ''): array
{
    $localidad = trim((string)($oferta['localidad'] ?? ''));
    $localidadMayus = function_exists('mb_strtoupper')
        ? mb_strtoupper($localidad, 'UTF-8')
        : strtoupper($localidad);

    $url = trim($urlBlog) !== '' ? trim($urlBlog) : '[ENLACE_AL_BLOG]';
    $plataforma = AJUSTES_CANALES[$canal] ?? ucfirst($canal);

    $fecha = trim((string)($oferta['fecha_publicacion'] ?? ''));
    $horario = trim((string)($oferta['horario_publicacion'] ?? ''));

    return [
        '{{empresa}}'              => trim((string)($oferta['empresa'] ?? '')),
        '{{puesto}}'               => trim((string)($oferta['titulo_puesto'] ?? '')),
        '{{localidad}}'            => $localidad,
        '{{localidad_mayusculas}}' => $localidadMayus,
        '{{descripcion}}'          => trim((string)($oferta['descripcion'] ?? '')),
        '{{tareas}}'               => trim((string)($oferta['tareas'] ?? '')),
        '{{requisitos}}'           => trim((string)($oferta['requisitos'] ?? '')),
        '{{info_extra}}'           => trim((string)($oferta['info_extra'] ?? '')),
        '{{como_postularse}}'      => trim((string)($oferta['como_postularse'] ?? '')),
        '{{fuente}}'               => trim((string)($oferta['fuente'] ?? '')),
        '{{url_blog}}'             => $url,
        '{{plataforma}}'           => $plataforma,
        '{{empresa_conocida}}'     => !empty($oferta['empresa_conocida']) ? 'Sí' : 'No',
        '{{aviso_pago}}'           => !empty($oferta['aviso_pago']) ? 'Sí' : 'No',
        '{{fecha_publicacion}}'    => $fecha !== '' ? $fecha : 'No especificada',
        '{{horario_publicacion}}'  => $horario !== '' ? $horario : 'No especificado',
    ];
}

/**
 * Bloque de datos que se agrega SIEMPRE al final del prompt editable.
 */
function ajustes_bloque_datos(array $oferta, string $canal, string $urlBlog = ''): string
{
    $valor = static function ($dato, string $vacio = 'No especificado'): string {
        $texto = trim((string)$dato);
        return $texto !== '' ? $texto : $vacio;
    };

    $url = trim($urlBlog) !== '' ? trim($urlBlog) : '[ENLACE_AL_BLOG]';

    $lineas = [
        '===========================================',
        'DATOS DE LA OFERTA (usá solo esta información, no inventes datos):',
        '- Empresa: ' . $valor($oferta['empresa'] ?? '', 'No especificada'),
        '- Puesto: ' . $valor($oferta['titulo_puesto'] ?? ''),
        '- Localidad: ' . $valor($oferta['localidad'] ?? ''),
        '- Descripción: ' . $valor($oferta['descripcion'] ?? ''),
        '- Tareas: ' . $valor($oferta['tareas'] ?? ''),
        '- Requisitos: ' . $valor($oferta['requisitos'] ?? ''),
        '- Info extra: ' . $valor($oferta['info_extra'] ?? ''),
        '- Cómo postularse: ' . $valor($oferta['como_postularse'] ?? ''),
        '- Fuente: ' . $valor($oferta['fuente'] ?? ''),
        '- Empresa conocida en el medio: ' . (!empty($oferta['empresa_conocida']) ? 'Sí' : 'No'),
        '- Aviso pago: ' . (!empty($oferta['aviso_pago']) ? 'Sí' : 'No'),
    ];

    if ($canal !== 'blog') {
        $lineas[] = '- Enlace al blog: ' . $url;
    }

    return implode("\n", $lineas);
}

/**
 * Bloque técnico de respuesta. Se agrega siempre para que el sistema pueda
 * interpretar la salida de la IA sin importar cómo se editó el prompt.
 */
function ajustes_bloque_respuesta(string $canal): string
{
    if ($canal === 'blog') {
        return <<<'TXT'
===========================================
FORMATO DE RESPUESTA OBLIGATORIO:
Respondé EXCLUSIVAMENTE un objeto JSON válido (sin markdown, sin texto antes ni después) con estas claves:
{
  "titulo_seo": "Título para SEO (máximo 60 caracteres)",
  "resumen_seo": "Meta description (máximo 160 caracteres)",
  "etiquetas": "etiqueta1, etiqueta2, etiqueta3, etiqueta4, etiqueta5",
  "contenido_html": "HTML completo del artículo"
}
TXT;
    }

    return <<<'TXT'
===========================================
FORMATO DE RESPUESTA OBLIGATORIO:
Respondé EXCLUSIVAMENTE un objeto JSON válido (sin markdown, sin texto antes ni después) con esta clave:
{
  "copia_redes": "Texto plano exacto para la publicación en la red social"
}
TXT;
}

/**
 * Prompt final: instrucciones editables + datos + formato de respuesta.
 */
function ajustes_prompt_completo(string $canal, array $oferta, string $urlBlog = ''): string
{
    $instrucciones = ajustes_render_prompt(ajustes_prompt($canal), $oferta, $canal, $urlBlog);

    return rtrim($instrucciones)
        . "\n\n" . ajustes_bloque_datos($oferta, $canal, $urlBlog)
        . "\n\n" . ajustes_bloque_respuesta($canal);
}

// ------------------------------------------------------------------
// API Keys
// ------------------------------------------------------------------

/**
 * Key efectiva para texto: la guardada en la BD o, si no hay, la del .env.
 */
function ajustes_api_texto(): string
{
    $guardada = trim(ajustes_get(AJUSTES_CLAVE_API_TEXTO));
    if ($guardada !== '') {
        return $guardada;
    }
    return trim((string)OPENROUTER_API_KEY);
}

function ajustes_api_texto_origen(): string
{
    if (trim(ajustes_get(AJUSTES_CLAVE_API_TEXTO)) !== '') {
        return 'base de datos';
    }
    if (trim((string)OPENROUTER_API_KEY) !== '') {
        return '.env';
    }
    return 'sin configurar';
}

/**
 * Key para imágenes. Hoy no se usa (las imágenes se generan con PHP GD),
 * queda guardada para la futura generación de imágenes por IA.
 */
function ajustes_api_imagen(): string
{
    return trim(ajustes_get(AJUSTES_CLAVE_API_IMAGEN));
}

// ------------------------------------------------------------------
// Configuración general (SMTP, blog, modelos, hosting)
// ------------------------------------------------------------------

/**
 * Origen de un valor guardado: 'base de datos', '.env' (respaldo) o 'sin configurar'.
 */
function ajustes_origen_config(string $claveBd, string $claveEnv): string
{
    if (trim(ajustes_get($claveBd)) !== '') {
        return 'base de datos';
    }
    if (config_env_valor($claveEnv) !== '') {
        return '.env';
    }
    return 'sin configurar';
}

/**
 * Prueba la conexión SMTP y la autenticación sin enviar correo.
 *
 * @return array{ok: bool, mensaje: string}
 */
function ajustes_smtp_probar(string $host, int $port, string $user, string $pass, string $secure): array
{
    $host = trim($host);
    $user = trim($user);
    $secure = strtolower(trim($secure));
    if ($host === '' || $port <= 0) {
        return ['ok' => false, 'mensaje' => 'Falta el servidor o el puerto SMTP.'];
    }
    if ($user === '' || $pass === '') {
        return ['ok' => false, 'mensaje' => 'Falta el usuario o la contraseña SMTP.'];
    }

    $proto = ($secure === 'ssl') ? 'ssl://' : 'tcp://';
    $tiempo = 8;
    $conexion = @fsockopen($proto . $host, $port, $errno, $errstr, $tiempo);
    if (!$conexion) {
        return ['ok' => false, 'mensaje' => "No se pudo conectar a {$proto}{$host}:{$port} ({$errstr} {$errno})."];
    }
    stream_set_timeout($conexion, $tiempo);

    try {
        ajustes_smtp_esperar($conexion, [220], 'saludo');
        ajustes_smtp_comando($conexion, "EHLO localhost\r\n", [250], 'EHLO');
        if ($secure === 'tls') {
            ajustes_smtp_comando($conexion, "STARTTLS\r\n", [220], 'STARTTLS');
            $okTls = @stream_socket_enable_crypto($conexion, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($okTls !== true) {
                throw new RuntimeException('No se pudo iniciar TLS con el servidor SMTP.');
            }
            ajustes_smtp_comando($conexion, "EHLO localhost\r\n", [250], 'EHLO tras TLS');
        }
        ajustes_smtp_comando($conexion, "AUTH LOGIN\r\n", [334], 'AUTH LOGIN');
        ajustes_smtp_comando($conexion, base64_encode($user) . "\r\n", [334], 'usuario SMTP');
        ajustes_smtp_comando($conexion, base64_encode($pass) . "\r\n", [235], 'contraseña SMTP');
        @fwrite($conexion, "QUIT\r\n");
        fclose($conexion);
        return ['ok' => true, 'mensaje' => "Conexión SMTP correcta: {$host}:{$port} (" . ($secure === '' || $secure === 'none' ? 'sin cifrado' : strtoupper($secure)) . ').'];
    } catch (Throwable $e) {
        @fclose($conexion);
        return ['ok' => false, 'mensaje' => $e->getMessage()];
    }
}

function ajustes_smtp_comando($conexion, string $comando, array $codigos, string $etapa): string
{
    if (@fwrite($conexion, $comando) === false) {
        throw new RuntimeException("SMTP {$etapa}: no se pudo enviar el comando.");
    }
    return ajustes_smtp_esperar($conexion, $codigos, $etapa);
}

function ajustes_smtp_esperar($conexion, array $codigosEsperados, string $etapa): string
{
    $respuesta = '';
    $codigo = 0;
    while (!feof($conexion)) {
        $linea = fgets($conexion, 1024);
        if ($linea === false) {
            break;
        }
        $respuesta .= $linea;
        if (strlen($linea) >= 3 && ctype_digit(substr($linea, 0, 3))) {
            $codigo = (int)substr($linea, 0, 3);
        }
        if (strlen($linea) < 4 || $linea[3] !== '-') {
            break;
        }
    }
    if (!in_array($codigo, $codigosEsperados, true)) {
        throw new RuntimeException("SMTP {$etapa} falló ({$codigo}): " . trim($respuesta));
    }
    return $respuesta;
}

/**
 * Mapa variable .env => clave de la tabla configuracion (excluye DB_*: se quedan en .env).
 *
 * @return array<string, string>
 */
function ajustes_mapa_env(): array
{
    return [
        'HOSTING_URL'             => AJUSTES_CLAVE_HOSTING_URL,
        'BLOG_URL'                => AJUSTES_CLAVE_BLOG_URL,
        'BLOG_FEED_URL'           => AJUSTES_CLAVE_BLOG_FEED_URL,
        'OPENROUTER_API_KEY'      => AJUSTES_CLAVE_API_TEXTO,
        'OPENROUTER_MODEL_TEXT'   => AJUSTES_CLAVE_MODEL_TEXTO,
        'OPENROUTER_MODEL_VISION' => AJUSTES_CLAVE_MODEL_VISION,
        'OPENROUTER_BASE_URL'     => AJUSTES_CLAVE_OPENROUTER_BASE,
        'SMTP_HOST'               => AJUSTES_CLAVE_SMTP_HOST,
        'SMTP_PORT'               => AJUSTES_CLAVE_SMTP_PORT,
        'SMTP_USER'               => AJUSTES_CLAVE_SMTP_USER,
        'SMTP_PASS'               => AJUSTES_CLAVE_SMTP_PASS,
        'SMTP_SECURE'             => AJUSTES_CLAVE_SMTP_SECURE,
        'BLOGGER_EMAIL_SECRETO'   => AJUSTES_CLAVE_BLOGGER_EMAIL,
        'WEBHOOK_URL'             => AJUSTES_CLAVE_WEBHOOK_URL,
        'WEBHOOK_SECRET'          => AJUSTES_CLAVE_WEBHOOK_SECRET,
        'META_API_VERSION'        => AJUSTES_CLAVE_META_API_VERSION,
        'META_PAGE_ID'            => AJUSTES_CLAVE_META_PAGE_ID,
        'META_PAGE_ACCESS_TOKEN'  => AJUSTES_CLAVE_META_PAGE_TOKEN,
        'META_IG_USER_ID'         => AJUSTES_CLAVE_META_IG_USER_ID,
        'META_IG_ACCESS_TOKEN'    => AJUSTES_CLAVE_META_IG_TOKEN,
    ];
}

/**
 * Copia a la tabla configuracion los valores del archivo .env que todavía no estén
 * guardados en la base. No pisa valores existentes ni toca las variables DB_*.
 *
 * @return array{importadas: array<int, string>, existentes: array<int, string>}
 */
function ajustes_importar_env(): array
{
    $archivo = config_env_archivo();
    $importadas = [];
    $existentes = [];

    foreach (ajustes_mapa_env() as $varEnv => $claveBd) {
        $valor = trim((string)($archivo[$varEnv] ?? ''));
        if ($valor === '') {
            continue;
        }
        if (trim(ajustes_get($claveBd)) !== '') {
            $existentes[] = $claveBd;
            continue;
        }
        ajustes_set($claveBd, $valor);
        $importadas[] = $claveBd;
    }

    return ['importadas' => $importadas, 'existentes' => $existentes];
}

function ajustes_mascarar(string $valor): string
{
    $valor = trim($valor);
    $largo = strlen($valor);
    if ($largo === 0) {
        return '';
    }
    if ($largo <= 10) {
        return str_repeat('•', $largo);
    }
    return substr($valor, 0, 7) . '…' . substr($valor, -4);
}

/**
 * Describe dónde está guardado un valor según su origen.
 */
function ajustes_ubicacion(string $origen, string $claveBd = '', string $claveEnv = ''): string
{
    if ($origen === 'base de datos') {
        return 'phpMyAdmin · tabla configuracion' . ($claveBd !== '' ? ' (' . $claveBd . ')' : '');
    }
    if ($origen === '.env') {
        return 'archivo .env' . ($claveEnv !== '' ? ' (' . $claveEnv . ')' : '');
    }
    if ($origen === 'sin configurar') {
        return 'Sin configurar';
    }
    return $origen;
}

/**
 * Prueba una API Key de texto contra OpenRouter (endpoint /key, sin costo).
 *
 * @return array{ok: bool, mensaje: string}
 */
function ajustes_probar_api_texto(string $apiKey): array
{
    $apiKey = trim($apiKey);
    if ($apiKey === '') {
        return ['ok' => false, 'mensaje' => 'No hay ninguna API Key para probar.'];
    }

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => rtrim(OPENROUTER_BASE_URL, '/') . '/key',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
            'HTTP-Referer: ' . APP_URL,
            'X-Title: Autopub Ofertas Laborales',
        ],
    ]);

    $respuesta = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errorCurl = curl_error($ch);
    curl_close($ch);

    if ($respuesta === false) {
        return ['ok' => false, 'mensaje' => 'Error de conexión: ' . $errorCurl];
    }

    if ($httpCode === 401 || $httpCode === 403) {
        return ['ok' => false, 'mensaje' => "La API Key fue rechazada (HTTP $httpCode)."];
    }

    if ($httpCode < 200 || $httpCode >= 300) {
        return ['ok' => false, 'mensaje' => "OpenRouter respondió HTTP $httpCode: " . substr((string)$respuesta, 0, 300)];
    }

    $datos = json_decode((string)$respuesta, true);
    $info = is_array($datos['data'] ?? null) ? $datos['data'] : [];
    $etiqueta = trim((string)($info['label'] ?? ''));
    $uso = $info['usage'] ?? null;
    $limite = $info['limit'] ?? null;

    $detalle = 'Clave válida.';
    if ($etiqueta !== '') {
        $detalle .= ' Etiqueta: ' . $etiqueta . '.';
    }
    if ($uso !== null) {
        $detalle .= ' Uso: ' . (is_numeric($uso) ? number_format((float)$uso, 4, '.', '') : (string)$uso) . '.';
    }
    if ($limite !== null && $limite !== '') {
        $detalle .= ' Límite: ' . (is_numeric($limite) ? number_format((float)$limite, 2, '.', '') : (string)$limite) . '.';
    }

    return ['ok' => true, 'mensaje' => $detalle];
}

// ------------------------------------------------------------------
// Webhook (Make / n8n)
// ------------------------------------------------------------------

/**
 * URL del webhook: la guardada en BD o, si no hay, la del .env.
 */
function ajustes_webhook_url(): string
{
    $guardada = trim(ajustes_get(AJUSTES_CLAVE_WEBHOOK_URL));
    if ($guardada !== '') {
        return $guardada;
    }
    return trim((string)WEBHOOK_URL);
}

function ajustes_webhook_url_origen(): string
{
    if (trim(ajustes_get(AJUSTES_CLAVE_WEBHOOK_URL)) !== '') {
        return 'base de datos';
    }
    if (trim((string)WEBHOOK_URL) !== '') {
        return '.env';
    }
    return 'sin configurar';
}

function ajustes_webhook_url_valida(string $url): bool
{
    $url = trim($url);
    if ($url === '') {
        return false;
    }
    $partes = parse_url($url);
    if (!is_array($partes)) {
        return false;
    }
    $scheme = strtolower((string)($partes['scheme'] ?? ''));
    return in_array($scheme, ['http', 'https'], true) && !empty($partes['host']);
}

/**
 * Secreto HMAC: el guardado en BD o, si no hay, el del .env.
 */
function ajustes_webhook_secret(): string
{
    $guardado = trim(ajustes_get(AJUSTES_CLAVE_WEBHOOK_SECRET));
    if ($guardado !== '') {
        return $guardado;
    }
    return trim((string)WEBHOOK_SECRET);
}

function ajustes_webhook_secret_origen(): string
{
    if (trim(ajustes_get(AJUSTES_CLAVE_WEBHOOK_SECRET)) !== '') {
        return 'base de datos';
    }
    if (trim((string)WEBHOOK_SECRET) !== '') {
        return '.env';
    }
    return 'sin configurar';
}

function ajustes_mascarar_url(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    $partes = parse_url($url);
    if (!is_array($partes) || empty($partes['host'])) {
        return ajustes_mascarar($url);
    }
    $scheme = strtolower((string)($partes['scheme'] ?? 'https'));
    $host = (string)$partes['host'];
    $path = (string)($partes['path'] ?? '');
    $cola = $path !== '' ? '…' . substr($path, -4) : '';
    return $scheme . '://' . $host . $cola;
}

// ------------------------------------------------------------------
// Meta Graph API (IDs y tokens)
// ------------------------------------------------------------------

const AJUSTES_CLAVE_META_PAGE_ID    = 'meta_page_id';
const AJUSTES_CLAVE_META_PAGE_TOKEN = 'meta_page_access_token';
const AJUSTES_CLAVE_META_IG_USER_ID = 'meta_ig_user_id';
const AJUSTES_CLAVE_META_IG_TOKEN   = 'meta_ig_access_token';

function ajustes_meta_page_id(): string
{
    $guardado = trim(ajustes_get(AJUSTES_CLAVE_META_PAGE_ID));
    if ($guardado !== '') {
        return $guardado;
    }
    return trim((string)META_PAGE_ID);
}

function ajustes_meta_page_id_origen(): string
{
    if (trim(ajustes_get(AJUSTES_CLAVE_META_PAGE_ID)) !== '') {
        return 'base de datos';
    }
    if (trim((string)META_PAGE_ID) !== '') {
        return '.env';
    }
    return 'sin configurar';
}

function ajustes_meta_page_token(): string
{
    $guardado = trim(ajustes_get(AJUSTES_CLAVE_META_PAGE_TOKEN));
    if ($guardado !== '') {
        return $guardado;
    }
    return trim((string)META_PAGE_ACCESS_TOKEN);
}

function ajustes_meta_page_token_origen(): string
{
    if (trim(ajustes_get(AJUSTES_CLAVE_META_PAGE_TOKEN)) !== '') {
        return 'base de datos';
    }
    if (trim((string)META_PAGE_ACCESS_TOKEN) !== '') {
        return '.env';
    }
    return 'sin configurar';
}

function ajustes_meta_ig_user_id(): string
{
    $guardado = trim(ajustes_get(AJUSTES_CLAVE_META_IG_USER_ID));
    if ($guardado !== '') {
        return $guardado;
    }
    return trim((string)META_IG_USER_ID);
}

function ajustes_meta_ig_user_id_origen(): string
{
    if (trim(ajustes_get(AJUSTES_CLAVE_META_IG_USER_ID)) !== '') {
        return 'base de datos';
    }
    if (trim((string)META_IG_USER_ID) !== '') {
        return '.env';
    }
    return 'sin configurar';
}

function ajustes_meta_ig_token(): string
{
    $guardado = trim(ajustes_get(AJUSTES_CLAVE_META_IG_TOKEN));
    if ($guardado !== '') {
        return $guardado;
    }
    $envIg = trim((string)META_IG_ACCESS_TOKEN);
    if ($envIg !== '') {
        return $envIg;
    }
    return ajustes_meta_page_token();
}

function ajustes_meta_ig_token_origen(): string
{
    if (trim(ajustes_get(AJUSTES_CLAVE_META_IG_TOKEN)) !== '') {
        return 'base de datos';
    }
    if (trim((string)META_IG_ACCESS_TOKEN) !== '') {
        return '.env';
    }
    if (ajustes_meta_page_token() !== '') {
        return 'token de Página (respaldo)';
    }
    return 'sin configurar';
}

/**
 * Prueba las credenciales de Meta contra Graph API (sin publicar nada).
 *
 * @return array{ok: bool, pagina: array{ok: bool, mensaje: string}, instagram: array{ok: bool, mensaje: string}}
 */
function ajustes_meta_probar(string $pageId, string $pageToken, string $igUserId, string $igToken): array
{
    $version = defined('META_API_VERSION') ? META_API_VERSION : 'v20.0';
    $base = 'https://graph.facebook.com/' . $version;

    $consultar = static function (string $url): array {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $respuesta = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errorCurl = curl_error($ch);
        curl_close($ch);

        if ($respuesta === false) {
            return ['ok' => false, 'mensaje' => 'Error de conexión: ' . $errorCurl];
        }
        $datos = json_decode((string)$respuesta, true);
        if (!is_array($datos)) {
            return ['ok' => false, 'mensaje' => 'Respuesta no JSON (HTTP ' . $httpCode . ').'];
        }
        if (isset($datos['error'])) {
            $msg = (string)($datos['error']['message'] ?? 'Error de Meta');
            $code = (string)($datos['error']['code'] ?? '');
            return ['ok' => false, 'mensaje' => $msg . ($code !== '' ? ' (código ' . $code . ')' : '')];
        }
        return ['ok' => true, 'datos' => $datos];
    };

    $pagina = ['ok' => false, 'mensaje' => 'Falta META_PAGE_ID o META_PAGE_ACCESS_TOKEN.'];
    if (trim($pageId) !== '' && trim($pageToken) !== '') {
        $r = $consultar($base . '/' . rawurlencode(trim($pageId)) . '?fields=id,name&access_token=' . rawurlencode(trim($pageToken)));
        if ($r['ok']) {
            $nombre = (string)($r['datos']['name'] ?? $r['datos']['id'] ?? '');
            $pagina = ['ok' => true, 'mensaje' => 'Token de Página válido' . ($nombre !== '' ? ': ' . $nombre : '') . '.'];
        } else {
            $pagina = ['ok' => false, 'mensaje' => 'Token de Página inválido: ' . $r['mensaje']];
        }
    }

    $instagram = ['ok' => false, 'mensaje' => 'Falta META_IG_USER_ID o META_IG_ACCESS_TOKEN.'];
    if (trim($igUserId) !== '' && trim($igToken) !== '') {
        $r = $consultar($base . '/' . rawurlencode(trim($igUserId)) . '?fields=username&access_token=' . rawurlencode(trim($igToken)));
        if ($r['ok']) {
            $usuario = (string)($r['datos']['username'] ?? $r['datos']['id'] ?? '');
            $instagram = ['ok' => true, 'mensaje' => 'Token de Instagram válido' . ($usuario !== '' ? ': @' . $usuario : '') . '.'];
        } else {
            $instagram = ['ok' => false, 'mensaje' => 'Token de Instagram inválido: ' . $r['mensaje']];
        }
    }

    return [
        'ok'        => $pagina['ok'] && $instagram['ok'],
        'pagina'    => $pagina,
        'instagram' => $instagram,
    ];
}

// ------------------------------------------------------------------
// Prompts predeterminados
// ------------------------------------------------------------------

function ajustes_prompt_default_blog(): string
{
    return <<<'TXT'
Sos un redactor SEO especializado en ofertas laborales para blogs.
Con los datos de la oferta, redactá el ARTÍCULO COMPLETO PARA EL BLOG en HTML.

Estructura obligatoria, en este orden:
1. <h1>Título del post</h1> — Formato: "{{empresa}} busca {{puesto}} en {{localidad}}: conocé cómo postularte aquí"
2. <h2>Descripción</h2> + párrafo(s) narrativos sobre la empresa y el rol
3. <h2>Puesto vacante</h2> + <p>Nombre exacto del puesto</p>
4. <h2>Localidad</h2> + <p>Ciudad, provincia</p>
5. <h2>Principales funciones</h2> + <ul><li>Cada función en su li (sin viñetas extra, solo el texto)</li></ul>
6. <h2>Requisitos</h2> + <ul><li>Cada requisito en su li</li></ul>
7. <h2>Cómo postularte</h2> + <p>Instrucciones exactas (email, link, etc.)</p>
8. <h2>Fuente</h2> + <p><a href="URL" target="_blank" rel="noopener">URL</a></p>

Reglas:
- Usar SOLO etiquetas HTML permitidas: h1, h2, p, ul, li, a, strong, em
- NO usar style, class, div, span, script, iframe, form
- El título <h1> debe incluir empresa, puesto y localidad. Si la empresa está vacía, redactalo sin inventar empresa.
- Las funciones y requisitos: cada ítem en su <li> SIN viñetas previas (•, -, *)
- En "Fuente": si hay URL, poner enlace; si no, texto "No especificada"
- Usá SOLO los datos provistos; NO inventes requisitos, tareas, contacto ni fechas.
- Escribí en español neutro de Argentina.
TXT;
}

function ajustes_prompt_default_facebook(): string
{
    return <<<'TXT'
Sos redactor de contenido para Facebook especializado en ofertas laborales.
Generá UNA publicación para Facebook usando SOLO los datos de la oferta.

Formato esperado:
🚨 ¡OPORTUNIDAD LABORAL EN {{localidad_mayusculas}}! 📍

{{empresa}} busca un {{puesto}} para sumarse a su equipo en {{localidad}}. Escribí acá un resumen atractivo de 1-2 líneas. ¡Esta propuesta es para vos! Conocé cómo postularte ingresando al siguiente enlace 👇

{{url_blog}}

#Hashtag1 #Hashtag2 #Hashtag3 #Hashtag4 #Hashtag5

Reglas:
- Emoji 🚨 al inicio y 📍 junto a la localidad del titular.
- Localidad en MAYÚSCULAS en el titular.
- Mencioná empresa, puesto y localidad en la primera frase. Si no hay empresa, redactá sin inventarla.
- Resumen atractivo de 1-2 líneas: NO listes funciones ni requisitos completos.
- CTA fijo: "Conocé cómo postularte ingresando al siguiente enlace 👇"
- Escribí el enlace EXACTAMENTE como {{url_blog}} (si dice [ENLACE_AL_BLOG], dejalo así).
- 5 a 7 hashtags relevantes, sin espacios, con #.
- Tono cercano y entusiasta.
- NUNCA incluyas email, teléfono, instrucciones de postulación ni datos de contacto.
TXT;
}

function ajustes_prompt_default_instagram(): string
{
    return <<<'TXT'
Sos redactor de contenido para Instagram especializado en ofertas laborales.
Generá UNA publicación para Instagram usando SOLO los datos de la oferta.

Formato esperado:
🚨 ¡TRABAJO EN {{localidad_mayusculas}}! 📍

{{empresa}} está buscando {{puesto}} para sumarse a su equipo en {{localidad}}. Escribí acá un resumen corto y atractivo de 1-2 líneas.

💼 Mirá cómo postularte desde el link del blog 👇
{{url_blog}}

#Hashtag1 #Hashtag2 #Hashtag3 #Hashtag4 #Hashtag5 #Hashtag6 #Hashtag7 #Hashtag8

Reglas:
- Tono visual, fresco y directo. Podés usar emojis variados sin saturar.
- Localidad en MAYÚSCULAS en el titular.
- Mencioná empresa, puesto y localidad en la primera frase. Si no hay empresa, redactá sin inventarla.
- Máximo 2 líneas de resumen: NO listes funciones ni requisitos completos.
- Escribí el enlace EXACTAMENTE como {{url_blog}} (si dice [ENLACE_AL_BLOG], dejalo así).
- 8 a 12 hashtags relevantes, sin espacios, con #.
- NUNCA incluyas email, teléfono, instrucciones de postulación ni datos de contacto.
TXT;
}

function ajustes_prompt_default_linkedin(): string
{
    return <<<'TXT'
Sos redactor de contenido para LinkedIn especializado en búsquedas laborales.
Generá UNA publicación para LinkedIn usando SOLO los datos de la oferta.

Formato esperado:
{{empresa}} busca {{puesto}} en {{localidad}}.

Escribí acá un resumen profesional de 2-3 líneas sobre la oportunidad y el perfil buscado.

Conocé cómo postularte ingresando al siguiente enlace 👇
{{url_blog}}

#Hashtag1 #Hashtag2 #Hashtag3 #Hashtag4

Reglas:
- Tono profesional, claro y sobrio. Máximo 2 emojis en total.
- Mencioná empresa, puesto y localidad en la primera frase. Si no hay empresa, redactá sin inventarla.
- Resumen de 2-3 líneas: NO listes funciones ni requisitos completos.
- Escribí el enlace EXACTAMENTE como {{url_blog}} (si dice [ENLACE_AL_BLOG], dejalo así).
- 3 a 5 hashtags relevantes, sin espacios, con #.
- NUNCA incluyas email, teléfono, instrucciones de postulación ni datos de contacto.
TXT;
}

function ajustes_prompt_default_facebook_historia(): string
{
    return <<<'TXT'
Sos redactor de contenido para Historias de Facebook especializado en ofertas laborales.
Generá un texto BREVE para acompañar una historia vertical de una oferta laboral usando SOLO los datos de la oferta.

Formato esperado:
🚨 ¡TRABAJO EN {{localidad_mayusculas}}! 📍

{{empresa}} busca {{puesto}}. Texto de 1-2 líneas, claro y directo.

👉 Mirá la oferta en el blog
{{url_blog}}

Reglas:
- Texto muy corto: máximo 2 líneas de resumen (las historias se leen en segundos).
- Mencioná empresa, puesto y localidad. Si no hay empresa, redactá sin inventarla.
- Tono cercano y entusiasta, podés usar 2-3 emojis.
- Escribí el enlace EXACTAMENTE como {{url_blog}} (si dice [ENLACE_AL_BLOG], dejalo así).
- NUNCA incluyas email, teléfono, instrucciones de postulación ni datos de contacto.
TXT;
}

function ajustes_prompt_default_instagram_historia(): string
{
    return <<<'TXT'
Sos redactor de contenido para Historias de Instagram especializado en ofertas laborales.
Generá un texto BREVE para acompañar una historia vertical de una oferta laboral usando SOLO los datos de la oferta.

Formato esperado:
🚨 ¡TRABAJO EN {{localidad_mayusculas}}! 📍

{{empresa}} está buscando {{puesto}}. Texto de 1-2 líneas, visual y directo.

👉 Link en bio o en el blog
{{url_blog}}

Reglas:
- Texto muy corto: máximo 2 líneas de resumen (las historias se leen en segundos).
- Mencioná empresa, puesto y localidad. Si no hay empresa, redactá sin inventarla.
- Tono visual, fresco y directo, con 2-4 emojis sin saturar.
- Escribí el enlace EXACTAMENTE como {{url_blog}} (si dice [ENLACE_AL_BLOG], dejalo así).
- NUNCA incluyas email, teléfono, instrucciones de postulación ni datos de contacto.
TXT;
}
