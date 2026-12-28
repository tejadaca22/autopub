<?php
// ============================================
// Autopub - Publicar historia directamente vía Meta Graph API
// Uso: publicar-historia.php?oferta_id=123&plataforma=facebook_historia|instagram_historia
// ============================================
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Auth.php';
auth_requerir_login_json();
require_once __DIR__ . '/clases/MetaClient.php';
require_once __DIR__ . '/clases/Ajustes.php';
header('Content-Type: application/json; charset=utf-8');

$ofertaId = filter_input(INPUT_GET, 'oferta_id', FILTER_VALIDATE_INT);
$plataforma = (string)(filter_input(INPUT_GET, 'plataforma', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
if (!$ofertaId || !in_array($plataforma, ['facebook_historia', 'instagram_historia'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'oferta_id y plataforma (facebook_historia|instagram_historia) requeridos']);
    exit;
}

try {
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM piezas_redes_sociales WHERE oferta_id = ? AND plataforma = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$ofertaId, $plataforma]);
    $pieza = $stmt->fetch();
    if (!$pieza) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Pieza no encontrada']);
        exit;
    }

    $imagenPath = SOCIAL_DIR . '/' . $plataforma . '/' . basename((string)$pieza['archivo_imagen']);
    if (!is_file($imagenPath)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Imagen no encontrada']);
        exit;
    }

    if ($plataforma === 'facebook_historia') {
        $res = MetaClient::publicarHistoriaFacebook($imagenPath, ajustes_meta_page_id(), ajustes_meta_page_token());
    } else {
        $imagenUrl = rtrim(APP_URL, '/') . '/generado/social/' . $plataforma . '/' . basename((string)$pieza['archivo_imagen']);
        $res = MetaClient::publicarHistoriaInstagram($imagenUrl, ajustes_meta_ig_user_id(), ajustes_meta_ig_token());
    }

    if ($res['success']) {
        $pdo->prepare("UPDATE piezas_redes_sociales SET estado = 'publicado' WHERE id = ?")->execute([(int)$pieza['id']]);
        if (!empty($res['id'])) {
            $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")->execute(['meta_historia', "Oferta #$ofertaId: $plataforma publicada (id " . $res['id'] . ")"]);
        }
    }

    http_response_code($res['http_code'] ?: 200);
    echo json_encode($res);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
