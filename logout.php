<?php
// ============================================
// Autopub - Cerrar sesión
// Solo acepta POST con token CSRF válido.
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Auth.php';

auth_sesion_iniciar();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && auth_csrf_valido((string)($_POST['csrf'] ?? ''))) {
    auth_cerrar_sesion();
    header('Location: login.php?msg=sesion_finalizada');
    exit;
}

header('Location: index.php');
exit;
