<?php
// ============================================
// Autopub - Ingreso al sistema
// Login con email y contraseña.
// Si todavía no existe ningún usuario, muestra la configuración inicial
// para crear la cuenta de administrador (el registro público está cerrado).
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Auth.php';

auth_sesion_iniciar();

$redirect = auth_redirigir_seguro((string)($_GET['redirect'] ?? $_POST['redirect'] ?? ''), '');

// Si ya hay sesión iniciada, ir directo al panel
if ($_SERVER['REQUEST_METHOD'] === 'GET' && auth_usuario_actual() !== null) {
    header('Location: ' . ($redirect !== '' ? $redirect : 'index.php'));
    exit;
}

$dbOk = auth_tabla_asegurar();
$hayUsuarios = $dbOk ? auth_hay_usuarios() : false;
$mensaje = '';
$tipoMensaje = '';
$emailValor = '';
$nombreValor = '';

$mensajesGet = [
    'sesion_finalizada'      => 'Cerraste sesión correctamente.',
    'sesion_expirada'        => 'Tu sesión expiró. Volvé a ingresar.',
    'contrasena_actualizada' => 'Tu contraseña se actualizó. Ya podés ingresar.',
    'cuenta_creada'          => 'Cuenta creada. Ingresá con tu email y contraseña.',
];

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['msg']) && is_string($_GET['msg']) && isset($mensajesGet[$_GET['msg']])) {
    $mensaje = $mensajesGet[$_GET['msg']];
    $tipoMensaje = 'exito';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = (string)($_POST['accion'] ?? '');
    $csrfValido = auth_csrf_valido((string)($_POST['csrf'] ?? ''));

    if (!$csrfValido) {
        $mensaje = 'El formulario venció. Recargá la página e intentá de nuevo.';
        $tipoMensaje = 'error';
    } elseif (!$dbOk) {
        $mensaje = 'La base de datos no está disponible. Intentá más tarde.';
        $tipoMensaje = 'error';
    } elseif ($accion === 'crear_admin_inicial') {
        if ($hayUsuarios) {
            $mensaje = 'Ya existe una cuenta creada. Ingresá con tu email y contraseña.';
            $tipoMensaje = 'error';
        } else {
            $nombreValor = trim((string)($_POST['nombre'] ?? ''));
            $emailValor = trim((string)($_POST['email'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            $password2 = (string)($_POST['password2'] ?? '');

            $resultado = auth_crear_admin_inicial($nombreValor, $emailValor, $password, $password2);
            if ($resultado['success']) {
                $login = auth_login($emailValor, $password);
                if ($login['success']) {
                    header('Location: ' . ($redirect !== '' ? $redirect : 'index.php'));
                    exit;
                }
                header('Location: login.php?msg=cuenta_creada');
                exit;
            }
            $mensaje = (string)$resultado['error'];
            $tipoMensaje = 'error';
        }
    } elseif ($accion === 'login') {
        $emailValor = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        $resultado = auth_login($emailValor, $password);
        if ($resultado['success']) {
            header('Location: ' . ($redirect !== '' ? $redirect : 'index.php'));
            exit;
        }
        $mensaje = (string)$resultado['error'];
        $tipoMensaje = 'error';
    }

    $hayUsuarios = $dbOk ? auth_hay_usuarios() : false;
}

$h = static fn (string $valor): string => htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');

if (!$dbOk) {
    auth_pagina_inicio('Ingresar · Autopub', 'Base de datos no disponible', 'No se pudo conectar con la base de usuarios.');
    ?>
    <div class="alert error">Revisá la configuración de la base de datos en el servidor (variables MySQL del <code>.env</code>) e intentá de nuevo.</div>
    <a class="btn btn-primary btn-lg auth-submit" href="login.php">Reintentar</a>
    <?php
    auth_pagina_fin();
    exit;
}

if (!$hayUsuarios) {
    auth_pagina_inicio(
        'Configuración inicial · Autopub',
        'Configuración inicial',
        'Creá la cuenta de administrador para empezar a usar Autopub. El registro público está cerrado por el momento.'
    );
    ?>
    <?php if ($mensaje !== ''): ?>
        <div class="alert <?= $tipoMensaje === 'exito' ? 'success' : 'error' ?>"><?= $h($mensaje) ?></div>
    <?php endif; ?>
    <div class="auth-notice">
        <span class="badge pendiente_ia">Primer uso</span>
        <p>Esta cuenta se crea una sola vez. Usá un email al que tengas acceso: ahí van a llegar los enlaces para recuperar la contraseña.</p>
    </div>
    <form class="auth-form" method="post" action="login.php" autocomplete="off">
        <?= auth_csrf_campo() ?>
        <input type="hidden" name="accion" value="crear_admin_inicial">
        <?php if ($redirect !== ''): ?><input type="hidden" name="redirect" value="<?= $h($redirect) ?>"><?php endif; ?>
        <div class="field">
            <label class="label" for="nombre">Nombre</label>
            <input class="input" type="text" id="nombre" name="nombre" maxlength="120" autocomplete="name" placeholder="Tu nombre" value="<?= $h($nombreValor) ?>" autofocus>
        </div>
        <div class="field">
            <label class="label" for="email">Email <span class="req">*</span></label>
            <input class="input" type="email" id="email" name="email" required maxlength="190" autocomplete="email" placeholder="vos@dominio.com" value="<?= $h($emailValor) ?>">
        </div>
        <div class="field">
            <label class="label" for="password">Contraseña <span class="req">*</span></label>
            <input class="input" type="password" id="password" name="password" required minlength="8" autocomplete="new-password" placeholder="Mínimo 8 caracteres">
        </div>
        <div class="field">
            <label class="label" for="password2">Repetir contraseña <span class="req">*</span></label>
            <input class="input" type="password" id="password2" name="password2" required minlength="8" autocomplete="new-password" placeholder="Repetí la contraseña">
        </div>
        <button type="submit" class="btn btn-primary btn-lg auth-submit">Crear administrador y entrar</button>
    </form>
    <?php
    auth_pagina_fin();
    exit;
}

auth_pagina_inicio(
    'Ingresar · Autopub',
    'Ingresá a tu cuenta',
    'Usá el email y la contraseña de tu cuenta de Autopub.'
);
?>
<?php if ($mensaje !== ''): ?>
    <div class="alert <?= $tipoMensaje === 'exito' ? 'success' : 'error' ?>"><?= $h($mensaje) ?></div>
<?php endif; ?>
<form class="auth-form" method="post" action="login.php">
    <?= auth_csrf_campo() ?>
    <input type="hidden" name="accion" value="login">
    <?php if ($redirect !== ''): ?><input type="hidden" name="redirect" value="<?= $h($redirect) ?>"><?php endif; ?>
    <div class="field">
        <label class="label" for="email">Email</label>
        <input class="input" type="email" id="email" name="email" required maxlength="190" autocomplete="username" placeholder="vos@dominio.com" value="<?= $h($emailValor) ?>" autofocus>
    </div>
    <div class="field">
        <label class="label" for="password">Contraseña</label>
        <input class="input" type="password" id="password" name="password" required autocomplete="current-password" placeholder="Tu contraseña">
    </div>
    <button type="submit" class="btn btn-primary btn-lg auth-submit">Ingresar</button>
</form>
<div class="auth-links">
    <a href="recuperar.php">¿Olvidaste tu contraseña?</a>
    <a href="crear-cuenta.php">Crear cuenta</a>
</div>
<?php
auth_pagina_fin();
