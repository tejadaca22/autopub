<?php
// ============================================
// Autopub - Recuperar contraseña
// - Sin token: pide el email y envía un enlace por correo.
// - Con token: permite definir una nueva contraseña.
// El enlace se envía al email de registro del usuario.
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Auth.php';

auth_sesion_iniciar();

$dbOk = auth_tabla_asegurar();
$accion = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string)($_POST['accion'] ?? '') : '';
$token = trim((string)($_POST['token'] ?? $_GET['token'] ?? ''));
$mensaje = '';
$tipoMensaje = '';
$emailValor = '';

$vista = 'solicitar';
if ($token !== '') {
    $vista = auth_validar_token_reset($token) !== null ? 'restablecer' : 'invalido';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!auth_csrf_valido((string)($_POST['csrf'] ?? ''))) {
        $mensaje = 'El formulario venció. Recargá la página e intentá de nuevo.';
        $tipoMensaje = 'error';
    } elseif (!$dbOk) {
        $mensaje = 'La base de datos no está disponible. Intentá más tarde.';
        $tipoMensaje = 'error';
    } elseif ($accion === 'solicitar') {
        $vista = 'solicitar';
        $emailValor = trim((string)($_POST['email'] ?? ''));
        if (!filter_var($emailValor, FILTER_VALIDATE_EMAIL)) {
            $mensaje = 'Ingresá un email válido.';
            $tipoMensaje = 'error';
        } else {
            // El resultado interno no se muestra: siempre la misma respuesta
            // para no revelar si el email está registrado.
            auth_solicitar_reset($emailValor);
            $vista = 'enviado';
        }
    } elseif ($accion === 'restablecer') {
        $password = (string)($_POST['password'] ?? '');
        $password2 = (string)($_POST['password2'] ?? '');
        $resultado = auth_restablecer_password($token, $password, $password2);
        if ($resultado['success']) {
            header('Location: login.php?msg=contrasena_actualizada');
            exit;
        }
        $mensaje = (string)$resultado['error'];
        $tipoMensaje = 'error';
        if (auth_validar_token_reset($token) === null) {
            $vista = 'invalido';
        } else {
            $vista = 'restablecer';
        }
    }
}

$h = static fn (string $valor): string => htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');

if ($vista === 'invalido') {
    auth_pagina_inicio(
        'Enlace no válido · Autopub',
        'El enlace no es válido',
        'Puede haber vencido, ya haberse usado o no existir.'
    );
    ?>
    <div class="alert error">Los enlaces para recuperar la contraseña duran 60 minutos y se pueden usar una sola vez.</div>
    <div class="auth-actions">
        <a class="btn btn-primary btn-lg auth-submit" href="recuperar.php">Pedir un nuevo enlace</a>
        <a class="btn auth-submit" href="login.php">Volver al ingreso</a>
    </div>
    <?php
    auth_pagina_fin();
    exit;
}

if ($vista === 'enviado') {
    auth_pagina_inicio(
        'Revisá tu correo · Autopub',
        'Revisá tu correo',
        'Si el email está registrado, te enviamos un enlace para restablecer tu contraseña.'
    );
    ?>
    <div class="alert success">El enlace vence en 60 minutos y se puede usar una sola vez. Revisá también la carpeta de spam o correo no deseado.</div>
    <div class="auth-actions">
        <a class="btn btn-primary btn-lg auth-submit" href="login.php">Volver al ingreso</a>
        <a class="btn auth-submit" href="recuperar.php">Usar otro email</a>
    </div>
    <?php
    auth_pagina_fin();
    exit;
}

if ($vista === 'restablecer') {
    auth_pagina_inicio(
        'Nueva contraseña · Autopub',
        'Elegí una nueva contraseña',
        'El enlace es válido por 60 minutos y se puede usar una sola vez.'
    );
    ?>
    <?php if ($mensaje !== ''): ?>
        <div class="alert <?= $tipoMensaje === 'exito' ? 'success' : 'error' ?>"><?= $h($mensaje) ?></div>
    <?php endif; ?>
    <form class="auth-form" method="post" action="recuperar.php">
        <?= auth_csrf_campo() ?>
        <input type="hidden" name="accion" value="restablecer">
        <input type="hidden" name="token" value="<?= $h($token) ?>">
        <div class="field">
            <label class="label" for="password">Nueva contraseña <span class="req">*</span></label>
            <input class="input" type="password" id="password" name="password" required minlength="8" autocomplete="new-password" placeholder="Mínimo 8 caracteres" autofocus>
        </div>
        <div class="field">
            <label class="label" for="password2">Repetir contraseña <span class="req">*</span></label>
            <input class="input" type="password" id="password2" name="password2" required minlength="8" autocomplete="new-password" placeholder="Repetí la contraseña">
        </div>
        <button type="submit" class="btn btn-primary btn-lg auth-submit">Guardar nueva contraseña</button>
    </form>
    <div class="auth-links">
        <span></span>
        <a href="login.php">Volver al ingreso</a>
    </div>
    <?php
    auth_pagina_fin();
    exit;
}

auth_pagina_inicio(
    'Recuperar contraseña · Autopub',
    'Recuperar contraseña',
    'Ingresá el email con el que creaste tu cuenta y te enviaremos un enlace para restablecerla.'
);
?>
<?php if ($mensaje !== ''): ?>
    <div class="alert <?= $tipoMensaje === 'exito' ? 'success' : 'error' ?>"><?= $h($mensaje) ?></div>
<?php endif; ?>
<form class="auth-form" method="post" action="recuperar.php">
    <?= auth_csrf_campo() ?>
    <input type="hidden" name="accion" value="solicitar">
    <div class="field">
        <label class="label" for="email">Email de la cuenta</label>
        <input class="input" type="email" id="email" name="email" required maxlength="190" autocomplete="email" placeholder="vos@dominio.com" value="<?= $h($emailValor) ?>" autofocus>
    </div>
    <button type="submit" class="btn btn-primary btn-lg auth-submit">Enviar enlace</button>
</form>
<div class="auth-links">
    <span></span>
    <a href="login.php">Volver al ingreso</a>
</div>
<?php
auth_pagina_fin();
