<?php
// ============================================
// Autopub - Crear cuenta (página visual)
// El registro público todavía no está habilitado:
// el formulario se muestra deshabilitado y no crea usuarios.
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Auth.php';

auth_sesion_iniciar();

auth_pagina_inicio(
    'Crear cuenta · Autopub',
    'Creá tu cuenta',
    'El registro de nuevas cuentas va a estar disponible próximamente.'
);
?>
<div class="auth-notice">
    <span class="badge pendiente_ia">Próximamente</span>
    <p>Por ahora las cuentas se crean solo desde la administración del sistema. Si ya tenés una, ingresá desde el inicio de sesión.</p>
</div>

<form class="auth-form auth-form--locked" novalidate onsubmit="return false" aria-disabled="true" autocomplete="off">
    <div class="field">
        <label class="label" for="cuenta_nombre">Nombre</label>
        <input class="input" type="text" id="cuenta_nombre" name="nombre" placeholder="Tu nombre" tabindex="-1" disabled>
    </div>
    <div class="field">
        <label class="label" for="cuenta_email">Email</label>
        <input class="input" type="email" id="cuenta_email" name="email" placeholder="vos@dominio.com" tabindex="-1" disabled>
    </div>
    <div class="field">
        <label class="label" for="cuenta_password">Contraseña</label>
        <input class="input" type="password" id="cuenta_password" name="password" placeholder="Mínimo 8 caracteres" tabindex="-1" disabled>
    </div>
    <div class="field">
        <label class="label" for="cuenta_password2">Repetir contraseña</label>
        <input class="input" type="password" id="cuenta_password2" name="password2" placeholder="Repetí la contraseña" tabindex="-1" disabled>
    </div>
    <button type="button" class="btn btn-primary btn-lg auth-submit" disabled>Crear cuenta</button>
</form>

<p class="auth-switch">¿Ya tenés cuenta? <a href="login.php">Ingresá</a></p>
<?php
auth_pagina_fin();
