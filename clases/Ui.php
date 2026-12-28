<?php
// ============================================
// Autopub - Helpers de interfaz (layout + componentes)
// ============================================

declare(strict_types=1);

// Bloquear el acceso directo por web a este archivo (solo se incluye desde otras páginas).
if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/Auth.php';

function h(mixed $valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

function ui_badge(string $estado, ?string $texto = null): string
{
    $permitidos = ['pendiente_ia', 'extraido', 'revisado', 'generado', 'publicado', 'error'];
    $clase = in_array($estado, $permitidos, true) ? $estado : 'extraido';
    $texto = $texto ?? ucfirst(str_replace('_', ' ', $estado));
    return '<span class="badge ' . $clase . '">' . h($texto) . '</span>';
}

/**
 * Abre el documento con el shell (rail + topbar).
 * $sub admite HTML simple (ya escapado por quien llama).
 */
function ui_start(string $title, string $active, string $eyebrow, string $heading, string $sub = '', string $actions = '', string $titleClass = ''): void
{
    $nav = [
        'index' => ['href' => 'index.php', 'idx' => '01', 'label' => 'Panel'],
        'subir' => ['href' => 'subir.php', 'idx' => '02', 'label' => 'Nueva oferta'],
    ];
    $navAdmin = [
        'admin-prompts' => ['href' => 'admin-prompts.php', 'idx' => 'A1', 'label' => 'Prompts de IA'],
        'admin-api'     => ['href' => 'admin-api.php', 'idx' => 'A2', 'label' => 'APIs de IA'],
        'admin-webhook' => ['href' => 'admin-webhook.php', 'idx' => 'A3', 'label' => 'Webhook'],
        'admin-meta'    => ['href' => 'admin-meta.php', 'idx' => 'A4', 'label' => 'Meta'],
        'admin-smtp'    => ['href' => 'admin-smtp.php', 'idx' => 'A5', 'label' => 'SMTP'],
        'admin-general' => ['href' => 'admin-general.php', 'idx' => 'A6', 'label' => 'General'],
    ];
    $blogHost = (string)parse_url(BLOG_URL, PHP_URL_HOST);
    if ($blogHost === '') {
        $blogHost = 'cta2022.blogspot.com';
    }
    $favicon = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%23050a10'/%3E%3Cpath d='M18 46 32 16l14 30M23 36h18' stroke='%233ce6c8' stroke-width='5' fill='none' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E";
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="dark">
    <title><?= h($title) ?></title>
    <link rel="icon" href="<?= $favicon ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/app.css?v=<?= (int)@filemtime(ASSETS_DIR . '/app.css') ?>">
</head>
<body>
<div class="shell">
    <aside class="rail">
        <a class="brand" href="index.php">
            <span class="brand-mark" aria-hidden="true">A</span>
            <span>
                <span class="brand-name">Autopub</span>
                <span class="brand-sub">Publishing Console</span>
            </span>
        </a>

        <nav class="rail-nav" aria-label="Navegación principal">
            <span class="rail-label">Operaciones</span>
            <?php foreach ($nav as $key => $item): ?>
                <a class="rail-link<?= $active === $key ? ' active' : '' ?>" href="<?= h($item['href']) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
                    <span class="idx"><?= h($item['idx']) ?></span><?= h($item['label']) ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <nav class="rail-nav" aria-label="Administración">
            <span class="rail-label">Administración</span>
            <?php foreach ($navAdmin as $key => $item): ?>
                <a class="rail-link<?= $active === $key ? ' active' : '' ?>" href="<?= h($item['href']) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
                    <span class="idx"><?= h($item['idx']) ?></span><?= h($item['label']) ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="rail-foot">
            <?php $usuarioActual = auth_usuario_actual(); ?>
            <?php if ($usuarioActual !== null): ?>
                <div class="rail-user">
                    <div class="rail-user-info">
                        <span class="rail-user-name"><?= h($usuarioActual['nombre'] !== '' ? $usuarioActual['nombre'] : $usuarioActual['email']) ?></span>
                        <span class="rail-user-mail"><?= h($usuarioActual['email']) ?></span>
                    </div>
                    <form class="rail-logout-form" method="post" action="logout.php">
                        <?= auth_csrf_campo() ?>
                        <button type="submit" class="rail-logout" title="Cerrar sesión">Salir</button>
                    </form>
                </div>
            <?php endif; ?>
            <span class="status"><span class="status-dot" aria-hidden="true"></span>Sistema operativo</span>
            <span><?= h($blogHost) ?></span>
        </div>
    </aside>

    <main class="main">
        <header class="topbar">
            <div>
                <?php if ($eyebrow !== ''): ?><p class="eyebrow"><?= h($eyebrow) ?></p><?php endif; ?>
                <h1 class="page-title <?= $titleClass ?>"><?= h($heading) ?></h1>
                <?php if ($sub !== ''): ?><p class="page-sub"><?= $sub ?></p><?php endif; ?>
            </div>
            <?php if ($actions !== ''): ?>
                <div class="top-actions"><?= $actions ?></div>
            <?php endif; ?>
        </header>
<?php
}

function ui_end(): void
{
    ?>
    </main>
</div>
</body>
</html>
<?php
}
