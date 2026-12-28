<?php
// ============================================
// Autopub - Autenticación de usuarios
// - Login por sesión (contraseña con password_hash)
// - Recuperación de contraseña por email (token de un uso, 60 min)
// - Protección CSRF para formularios de acceso
// - Tablas propias: usuarios y password_resets
// ============================================

declare(strict_types=1);

// Bloquear el acceso directo por web a este archivo (solo se incluye desde otras páginas).
if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../config.php';

const AUTH_SESION_NOMBRE = 'autopub_sesion';
const AUTH_INACTIVIDAD_SEGUNDOS = 43200; // 12 horas
const AUTH_RESET_EXPIRA_MINUTOS = 60;

/**
 * Crea las tablas de autenticación si no existen.
 * Devuelve false si la base de datos no está disponible o no permite crearlas.
 */
function auth_tabla_asegurar(): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }

    try {
        $pdo = db();
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `usuarios` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `nombre` VARCHAR(120) NOT NULL DEFAULT '',
                `email` VARCHAR(190) NOT NULL,
                `password_hash` VARCHAR(255) NOT NULL,
                `rol` ENUM('admin') NOT NULL DEFAULT 'admin',
                `activo` TINYINT(1) NOT NULL DEFAULT 1,
                `session_version` INT UNSIGNED NOT NULL DEFAULT 1,
                `ultimo_acceso` TIMESTAMP NULL DEFAULT NULL,
                `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `actualizado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_usuarios_email` (`email`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `password_resets` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `usuario_id` INT UNSIGNED NOT NULL,
                `token_hash` CHAR(64) NOT NULL,
                `expira_en` DATETIME NOT NULL,
                `usado_en` DATETIME NULL DEFAULT NULL,
                `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_password_resets_token` (`token_hash`),
                KEY `idx_password_resets_usuario` (`usuario_id`),
                CONSTRAINT `fk_password_resets_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $ok = true;
    } catch (Throwable $e) {
        logEvent('auth_error', 'No se pudieron crear las tablas de autenticación: ' . $e->getMessage());
        // Si ya existen (por ejemplo, usuario MySQL sin permiso CREATE), seguir
        try {
            $tablas = db()->query("SHOW TABLES LIKE 'usuarios'")->fetchAll(PDO::FETCH_COLUMN);
            $ok = !empty($tablas);
        } catch (Throwable $e2) {
            $ok = false;
        }
    }

    return $ok;
}

function auth_es_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

function auth_normalizar_email(string $email): string
{
    $email = trim($email);
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($email, 'UTF-8');
    }
    return strtolower($email);
}

function auth_sesion_iniciar(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name(AUTH_SESION_NOMBRE);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => auth_es_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    @session_start();
}

/** Limpia las claves de autenticación de la sesión actual (sin destruirla). */
function auth_limpiar_sesion_local(): void
{
    unset(
        $_SESSION['auth_usuario_id'],
        $_SESSION['auth_ultima_actividad'],
        $_SESSION['auth_session_version'],
        $_SESSION['auth_csrf']
    );
}

/**
 * Devuelve el usuario autenticado o null.
 * Controla inactividad (12 h) y session_version (cambio de contraseña).
 */
function auth_usuario_actual(): ?array
{
    auth_sesion_iniciar();
    $id = (int)($_SESSION['auth_usuario_id'] ?? 0);
    if ($id <= 0) {
        return null;
    }

    $ultima = (int)($_SESSION['auth_ultima_actividad'] ?? 0);
    if ($ultima > 0 && (time() - $ultima) > AUTH_INACTIVIDAD_SEGUNDOS) {
        $GLOBALS['AUTH_MOTIVO_EXPIRACION'] = 'sesion_expirada';
        auth_limpiar_sesion_local();
        session_regenerate_id(true);
        return null;
    }

    if (!auth_tabla_asegurar()) {
        return null;
    }

    try {
        $stmt = db()->prepare("SELECT id, nombre, email, rol, activo, session_version, ultimo_acceso FROM usuarios WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $usuario = $stmt->fetch();
    } catch (Throwable $e) {
        return null;
    }

    if (!$usuario || (int)$usuario['activo'] !== 1) {
        auth_limpiar_sesion_local();
        return null;
    }

    $versionSesion = (int)($_SESSION['auth_session_version'] ?? 0);
    if ($versionSesion !== (int)$usuario['session_version']) {
        $GLOBALS['AUTH_MOTIVO_EXPIRACION'] = 'sesion_expirada';
        auth_limpiar_sesion_local();
        session_regenerate_id(true);
        return null;
    }

    $_SESSION['auth_ultima_actividad'] = time();
    return $usuario;
}

/** Cierra la sesión por completo (logout). */
function auth_cerrar_sesion(): void
{
    auth_sesion_iniciar();
    $_SESSION = [];
    if (PHP_SAPI !== 'cli' && !headers_sent() && ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'] ?? '/', $params['domain'] ?? '', (bool)($params['secure'] ?? false), (bool)($params['httponly'] ?? true));
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Valida un destino interno de redirección (solo páginas .php conocidas).
 * Devuelve la ruta segura o $default.
 */
function auth_redirigir_seguro(string $destino, string $default = 'index.php'): string
{
    $destino = trim($destino);
    if ($destino === '' || preg_match('/[\r\n\\\\]/', $destino)) {
        return $default;
    }
    $partes = @parse_url($destino);
    if ($partes === false || isset($partes['scheme']) || isset($partes['host'])) {
        return $default;
    }
    $path = (string)($partes['path'] ?? '');
    if ($path === '' || str_contains($path, '..')) {
        return $default;
    }
    if (str_starts_with($path, '//')) {
        return $default;
    }
    $limpio = ltrim($path, '/');
    $permitidas = [
        'index.php', 'subir.php', 'editar.php', 'generar.php', 'vista-previa.php',
        'publicar.php', 'descargar.php',
        'admin-prompts.php', 'admin-api.php', 'admin-webhook.php', 'admin-meta.php',
        'admin-smtp.php', 'admin-general.php',
        'publicar-feed.php', 'publicar-historia.php', 'webhook-make.php',
    ];
    if (!in_array(strtolower($limpio), $permitidas, true)) {
        return $default;
    }
    $query = (string)($partes['query'] ?? '');
    return '/' . $limpio . ($query !== '' ? '?' . $query : '');
}

/**
 * Exige sesión iniciada. Si no hay, redirige a login.php (o responde 401 JSON).
 */
function auth_requerir_login(bool $json = false): void
{
    $usuario = auth_usuario_actual();
    if ($usuario !== null) {
        return;
    }

    if ($json) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'Sesión no iniciada. Iniciá sesión en Autopub.']);
        exit;
    }

    $destino = (string)($_SERVER['REQUEST_URI'] ?? '');
    $motivo = (string)($GLOBALS['AUTH_MOTIVO_EXPIRACION'] ?? '');
    $query = [];
    if ($destino !== '' && auth_redirigir_seguro($destino, '') !== '') {
        $query['redirect'] = $destino;
    }
    if ($motivo !== '') {
        $query['msg'] = $motivo;
    }
    header('Location: login.php' . ($query ? '?' . http_build_query($query) : ''));
    exit;
}

function auth_requerir_login_json(): void
{
    auth_requerir_login(true);
}

function auth_contar_usuarios(): int
{
    if (!auth_tabla_asegurar()) {
        return 0;
    }
    try {
        return (int)db()->query("SELECT COUNT(*) FROM usuarios")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function auth_hay_usuarios(): bool
{
    return auth_contar_usuarios() > 0;
}

/**
 * Crea la primera cuenta de administrador (solo si no existe ningún usuario).
 *
 * @return array{success: bool, error: string|null}
 */
function auth_crear_admin_inicial(string $nombre, string $email, string $password, string $password2): array
{
    $nombre = trim($nombre);
    $email = auth_normalizar_email($email);

    if (!auth_tabla_asegurar()) {
        return ['success' => false, 'error' => 'La base de datos no está disponible.'];
    }
    if ($nombre === '') {
        $nombre = 'Administrador';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'error' => 'Ingresá un email válido.'];
    }
    if (strlen($password) < 8) {
        return ['success' => false, 'error' => 'La contraseña debe tener al menos 8 caracteres.'];
    }
    if ($password !== $password2) {
        return ['success' => false, 'error' => 'Las contraseñas no coinciden.'];
    }

    try {
        $pdo = db();
        $pdo->beginTransaction();
        $existe = $pdo->query("SELECT id FROM usuarios LIMIT 1 FOR UPDATE")->fetchColumn();
        if ($existe !== false) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Ya existe una cuenta creada. Ingresá con tu email y contraseña.'];
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $pdo->prepare("INSERT INTO usuarios (nombre, email, password_hash, rol, activo) VALUES (?, ?, ?, 'admin', 1)")
            ->execute([$nombre, $email, $hash]);
        $pdo->commit();
        logEvent('auth_setup', 'Cuenta de administrador inicial creada: ' . $email);
        return ['success' => true, 'error' => null];
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logEvent('auth_error', 'Error creando administrador inicial: ' . $e->getMessage());
        return ['success' => false, 'error' => 'No se pudo crear la cuenta. Intentá de nuevo.'];
    }
}

/**
 * Inicia sesión con email y contraseña.
 *
 * @return array{success: bool, error: string|null}
 */
function auth_login(string $email, string $password): array
{
    $email = auth_normalizar_email($email);
    if ($email === '' || $password === '') {
        return ['success' => false, 'error' => 'Ingresá tu email y tu contraseña.'];
    }
    if (!auth_tabla_asegurar()) {
        return ['success' => false, 'error' => 'No se pudo acceder a la base de usuarios.'];
    }

    try {
        $pdo = db();
        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();

        if (!$usuario || (int)$usuario['activo'] !== 1 || !password_verify($password, (string)$usuario['password_hash'])) {
            usleep(250000);
            logEvent('auth_login_fallido', 'Intento fallido para ' . $email);
            return ['success' => false, 'error' => 'Email o contraseña incorrectos.'];
        }

        if (password_needs_rehash((string)$usuario['password_hash'], PASSWORD_DEFAULT)) {
            $pdo->prepare("UPDATE usuarios SET password_hash = ? WHERE id = ?")
                ->execute([password_hash($password, PASSWORD_DEFAULT), (int)$usuario['id']]);
        }

        auth_sesion_iniciar();
        session_regenerate_id(true);
        $_SESSION['auth_usuario_id'] = (int)$usuario['id'];
        $_SESSION['auth_ultima_actividad'] = time();
        $_SESSION['auth_session_version'] = (int)$usuario['session_version'];
        $_SESSION['auth_csrf'] = bin2hex(random_bytes(32));
        unset($GLOBALS['AUTH_MOTIVO_EXPIRACION']);

        $pdo->prepare("UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = ?")->execute([(int)$usuario['id']]);
        logEvent('auth_login', 'Inicio de sesión: ' . $email);

        return ['success' => true, 'error' => null];
    } catch (Throwable $e) {
        logEvent('auth_error', 'Error iniciando sesión: ' . $e->getMessage());
        return ['success' => false, 'error' => 'No se pudo iniciar sesión. Intentá de nuevo.'];
    }
}

// ---------- CSRF ----------

function auth_csrf_token(): string
{
    auth_sesion_iniciar();
    if (empty($_SESSION['auth_csrf']) || !is_string($_SESSION['auth_csrf'])) {
        $_SESSION['auth_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['auth_csrf'];
}

function auth_csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(auth_csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function auth_csrf_valido(?string $token): bool
{
    if (!is_string($token) || $token === '') {
        return false;
    }
    auth_sesion_iniciar();
    $esperado = $_SESSION['auth_csrf'] ?? '';
    return is_string($esperado) && $esperado !== '' && hash_equals($esperado, $token);
}

// ---------- Recuperación de contraseña ----------

/**
 * Genera un token de recuperación y envía el email con el enlace.
 * Por seguridad, el resultado visible al usuario es siempre el mismo;
 * los detalles quedan en el log.
 *
 * @return array{procesado: bool, enviado: bool, error: string|null}
 */
function auth_solicitar_reset(string $email): array
{
    $resultado = ['procesado' => false, 'enviado' => false, 'error' => null];
    $email = auth_normalizar_email($email);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return $resultado;
    }
    if (!auth_tabla_asegurar()) {
        $resultado['error'] = 'La base de datos no está disponible.';
        return $resultado;
    }

    try {
        $pdo = db();
        $stmt = $pdo->prepare("SELECT id, nombre, email FROM usuarios WHERE email = ? AND activo = 1 LIMIT 1");
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();
        if (!$usuario) {
            $resultado['procesado'] = true;
            return $resultado;
        }
        $resultado['procesado'] = true;

        // Evitar reenvíos repetidos en menos de 45 segundos
        $stmt = $pdo->prepare("SELECT TIMESTAMPDIFF(SECOND, creado_en, NOW()) FROM password_resets WHERE usuario_id = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([(int)$usuario['id']]);
        $segundos = $stmt->fetchColumn();
        if ($segundos !== false && $segundos !== null && (int)$segundos < 45) {
            $resultado['enviado'] = true;
            return $resultado;
        }

        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);

        $pdo->prepare("UPDATE password_resets SET usado_en = NOW() WHERE usuario_id = ? AND usado_en IS NULL")
            ->execute([(int)$usuario['id']]);
        // El vencimiento se calcula con NOW() de MySQL para no depender de la zona horaria de PHP.
        $pdo->prepare("INSERT INTO password_resets (usuario_id, token_hash, expira_en) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))")
            ->execute([(int)$usuario['id'], $hash, AUTH_RESET_EXPIRA_MINUTOS]);

        $enlace = rtrim(APP_URL, '/') . '/recuperar.php?token=' . $token;
        $html = auth_email_reset_html((string)($usuario['nombre'] !== '' ? $usuario['nombre'] : $usuario['email']), $enlace, AUTH_RESET_EXPIRA_MINUTOS);

        require_once __DIR__ . '/Mailer.php';
        $mailer = new Mailer();
        $envio = $mailer->enviar((string)$usuario['email'], 'Restablecer contraseña · Autopub', $html);

        if (!empty($envio['success'])) {
            $resultado['enviado'] = true;
            logEvent('auth_reset', 'Enlace de recuperación enviado a ' . $usuario['email']);
        } else {
            $resultado['error'] = (string)($envio['error'] ?? 'No se pudo enviar el correo');
            logEvent('auth_reset_error', 'No se pudo enviar la recuperación a ' . $usuario['email'] . ': ' . $resultado['error']);
            // Un token que no se pudo entregar no debe quedar utilizable
            $pdo->prepare("UPDATE password_resets SET usado_en = NOW() WHERE token_hash = ?")->execute([$hash]);
        }
    } catch (Throwable $e) {
        $resultado['error'] = $e->getMessage();
        logEvent('auth_reset_error', 'Error generando la recuperación: ' . $e->getMessage());
    }

    return $resultado;
}

/**
 * Devuelve la fila del token (usuario incluido) si es válido, no usado y no vencido.
 *
 * @return array{id: int, usuario_id: int, email: string, nombre: string}|null
 */
function auth_validar_token_reset(string $token): ?array
{
    $token = trim($token);
    if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
        return null;
    }
    if (!auth_tabla_asegurar()) {
        return null;
    }
    try {
        $hash = hash('sha256', strtolower($token));
        $stmt = db()->prepare("
            SELECT r.id, r.usuario_id, u.email, u.nombre
            FROM password_resets r
            JOIN usuarios u ON u.id = r.usuario_id
            WHERE r.token_hash = ?
              AND r.usado_en IS NULL
              AND r.expira_en > NOW()
              AND u.activo = 1
            LIMIT 1
        ");
        $stmt->execute([$hash]);
        $fila = $stmt->fetch();
        if (!$fila) {
            return null;
        }
        return [
            'id' => (int)$fila['id'],
            'usuario_id' => (int)$fila['usuario_id'],
            'email' => (string)$fila['email'],
            'nombre' => (string)$fila['nombre'],
        ];
    } catch (Throwable $e) {
        logEvent('auth_error', 'Error validando token de recuperación: ' . $e->getMessage());
        return null;
    }
}

/**
 * Cambia la contraseña usando un token de recuperación válido.
 * Invalida el token y las demás sesiones abiertas del usuario.
 *
 * @return array{success: bool, error: string|null}
 */
function auth_restablecer_password(string $token, string $password, string $password2): array
{
    if (strlen($password) < 8) {
        return ['success' => false, 'error' => 'La contraseña debe tener al menos 8 caracteres.'];
    }
    if ($password !== $password2) {
        return ['success' => false, 'error' => 'Las contraseñas no coinciden.'];
    }

    $fila = auth_validar_token_reset($token);
    if ($fila === null) {
        return ['success' => false, 'error' => 'El enlace no es válido o ya venció. Pedí uno nuevo.'];
    }

    try {
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE usuarios SET password_hash = ?, session_version = session_version + 1 WHERE id = ?")
            ->execute([password_hash($password, PASSWORD_DEFAULT), $fila['usuario_id']]);
        $pdo->prepare("UPDATE password_resets SET usado_en = NOW() WHERE usuario_id = ? AND usado_en IS NULL")
            ->execute([$fila['usuario_id']]);
        $pdo->commit();
        logEvent('auth_reset_ok', 'Contraseña restablecida para ' . $fila['email']);
        return ['success' => true, 'error' => null];
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logEvent('auth_error', 'Error restableciendo contraseña: ' . $e->getMessage());
        return ['success' => false, 'error' => 'No se pudo actualizar la contraseña. Intentá de nuevo.'];
    }
}

function auth_email_reset_html(string $nombre, string $enlace, int $minutos): string
{
    $nombreHtml = htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');
    $enlaceHtml = htmlspecialchars($enlace, ENT_QUOTES, 'UTF-8');
    return '<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Restablecer contraseña</title></head>
<body style="margin:0;padding:0;background:#04080d;font-family:Arial,Helvetica,sans-serif;color:#e8f3fa;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#04080d;padding:32px 14px;">
    <tr><td align="center">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#0b1723;border:1px solid rgba(120,200,235,.18);border-radius:16px;overflow:hidden;">
        <tr><td style="padding:26px 30px 0 30px;">
          <span style="display:inline-block;width:38px;height:38px;line-height:38px;text-align:center;border-radius:10px;background:#3ce6c8;color:#031512;font-weight:bold;font-size:20px;">A</span>
          <span style="margin-left:10px;font-size:18px;font-weight:bold;color:#e8f3fa;">Autopub</span>
          <span style="margin-left:8px;font-size:11px;letter-spacing:2px;color:#557086;text-transform:uppercase;">Publishing Console</span>
        </td></tr>
        <tr><td style="padding:24px 30px 8px 30px;">
          <h1 style="margin:0 0 12px 0;font-size:22px;line-height:1.3;color:#e8f3fa;">Restablecer contraseña</h1>
          <p style="margin:0 0 14px 0;font-size:15px;line-height:1.6;color:#b9cbdb;">Hola ' . $nombreHtml . ', recibimos un pedido para restablecer la contraseña de tu cuenta en Autopub.</p>
          <p style="margin:0 0 22px 0;font-size:15px;line-height:1.6;color:#b9cbdb;">Hacé clic en el botón para elegir una nueva contraseña. El enlace vence en ' . (int)$minutos . ' minutos y se puede usar una sola vez.</p>
          <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 22px 0;"><tr><td style="border-radius:10px;background:#3ce6c8;">
            <a href="' . $enlaceHtml . '" style="display:inline-block;padding:13px 24px;font-size:15px;font-weight:bold;color:#031512;text-decoration:none;border-radius:10px;">Crear nueva contraseña</a>
          </td></tr></table>
          <p style="margin:0 0 8px 0;font-size:12px;line-height:1.5;color:#829ab0;">Si el botón no funciona, copiá y pegá este enlace en tu navegador:</p>
          <p style="margin:0 0 22px 0;font-size:12px;line-height:1.5;word-break:break-all;"><a href="' . $enlaceHtml . '" style="color:#7de3ff;">' . $enlaceHtml . '</a></p>
          <p style="margin:0 0 24px 0;font-size:12px;line-height:1.5;color:#829ab0;">Si no pediste este cambio, ignorá este correo: tu contraseña actual sigue funcionando.</p>
        </td></tr>
        <tr><td style="padding:14px 30px;border-top:1px solid rgba(120,200,235,.12);font-size:11px;color:#557086;">Autopub · Acceso restringido</td></tr>
      </table>
    </td></tr>
  </table>
</body>
</html>';
}

// ---------- Layout de páginas de acceso ----------

/**
 * Abre el HTML de una página de acceso (login, crear cuenta, recuperar).
 */
function auth_pagina_inicio(string $titulo, string $heading, string $sub = ''): void
{
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
    }
    $cssVersion = (int)@filemtime(ASSETS_DIR . '/app.css');
    $favicon = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%23050a10'/%3E%3Cpath d='M18 46 32 16l14 30M23 36h18' stroke='%233ce6c8' stroke-width='5' fill='none' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E";
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="dark">
    <meta name="robots" content="noindex, nofollow">
    <title><?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="icon" href="<?= $favicon ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/app.css?v=<?= $cssVersion ?>">
</head>
<body class="auth-body">
<div class="auth-shell">
    <aside class="auth-brand">
        <a class="brand auth-brand-logo" href="login.php">
            <span class="brand-mark" aria-hidden="true">A</span>
            <span>
                <span class="brand-name">Autopub</span>
                <span class="brand-sub">Publishing Console</span>
            </span>
        </a>
        <div class="auth-brand-copy">
            <p class="auth-kicker">Control de acceso</p>
            <h1>Tu consola de publicación, bajo llave.</h1>
            <p class="auth-lead">Ofertas, blog y redes sociales en un solo lugar. Ingresá con tu cuenta para gestionar y publicar.</p>
        </div>
        <div class="auth-channels" aria-hidden="true">
            <span>Blogger</span>
            <span>Facebook</span>
            <span>Instagram</span>
            <span>LinkedIn</span>
        </div>
        <p class="auth-brand-foot">Acceso restringido</p>
    </aside>
    <main class="auth-main">
        <div class="auth-card">
            <div class="auth-card-head">
                <span class="auth-mobile-mark brand-mark" aria-hidden="true">A</span>
                <h2 class="auth-title"><?= htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') ?></h2>
                <?php if ($sub !== ''): ?><p class="auth-sub"><?= htmlspecialchars($sub, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
            </div>
<?php
}

function auth_pagina_fin(): void
{
    ?>
        </div>
        <p class="auth-foot">Autopub · Publishing Console</p>
    </main>
</div>
</body>
</html>
<?php
}
