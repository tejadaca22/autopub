<?php
// ============================================
// Autopub - Webhook para Make / n8n / otras
// Envía datos de una oferta a una URL de webhook
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

$ofertaId = filter_input(INPUT_GET, 'oferta_id', FILTER_VALIDATE_INT);
if (!$ofertaId) {
    $ofertaId = filter_input(INPUT_POST, 'oferta_id', FILTER_VALIDATE_INT);
}

if (!$ofertaId || WEBHOOK_URL === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'oferta_id requerido o WEBHOOK_URL no configurado']);
    exit;
}

try {
    $pdo = db();

    // Oferta
    $stmt = $pdo->prepare("SELECT * FROM ofertas_laborales WHERE id = ?");
    $stmt->execute([$ofertaId]);
    $oferta = $stmt->fetch();
    if (!$oferta) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Oferta no encontrada']);
        exit;
    }

    // Publicación
    $stmt = $pdo->prepare("SELECT * FROM publicaciones_blog WHERE oferta_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$ofertaId]);
    $publicacion = $stmt->fetch();

    // Piezas redes
    $stmt = $pdo->prepare("SELECT * FROM piezas_redes_sociales WHERE oferta_id = ?");
    $stmt->execute([$ofertaId]);
    $piezas = $stmt->fetchAll();

    $piezasFormateadas = [];
    foreach ($piezas as $pieza) {
        $rutaImg = SOCIAL_DIR . '/' . $pieza['plataforma'] . '/' . $pieza['archivo_imagen'];
        $piezasFormateadas[] = [
            'plataforma'   => $pieza['plataforma'],
            'texto_copia'  => $pieza['texto_copia'],
            'archivo_imagen' => $pieza['archivo_imagen'],
            'url_imagen'   => file_exists($rutaImg) ? str_replace(APP_ROOT, APP_URL, $rutaImg) : null,
            'estado'       => $pieza['estado'],
        ];
    }

    $payload = [
        'oferta_id'      => (int)$ofertaId,
        'titulo_puesto'  => $oferta['titulo_puesto'],
        'localidad'      => $oferta['localidad'],
        'descripcion'    => $oferta['descripcion'],
        'tareas'         => $oferta['tareas'],
        'requisitos'     => $oferta['requisitos'],
        'info_extra'     => $oferta['info_extra'],
        'como_postularse'=> $oferta['como_postularse'],
        'estado'         => $oferta['estado'],
        'url_blog'       => $oferta['url_blog'],
        'fecha_creacion' => $oferta['fecha_creacion'],
        'articulo'       => $publicacion ? [
            'titulo'   => $publicacion['titulo'],
            'resumen'  => $publicacion['resumen_seo'],
            'etiquetas'=> $publicacion['etiquetas'],
            'contenido'=> $publicacion['contenido_html'],
        ] : null,
        'piezas_redes'   => $piezasFormateadas,
        'portada_url'    => file_exists(COVERS_DIR . '/' . $ofertaId . '_portada.jpg')
            ? str_replace(APP_ROOT, APP_URL, COVERS_DIR . '/' . $ofertaId . '_portada.jpg')
            : null,
    ];

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => WEBHOOK_URL,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $json,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'X-Autopub-Signature: ' . hash_hmac('sha256', $json, WEBHOOK_SECRET),
        ],
    ]);

    $respuesta = curl_exec($ch);
    $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error     = curl_error($ch);
    curl_close($ch);

    if ($respuesta === false) {
        http_response_code(502);
        echo json_encode(['success' => false, 'error' => 'Error conectando al webhook: ' . $error]);
        exit;
    }

    // Marcar piezas como enviadas a Make
    try {
        $pdo->prepare("UPDATE piezas_redes_sociales SET estado = 'enviado_make' WHERE oferta_id = ?")
            ->execute([$ofertaId]);
        $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
            ->execute(['webhook_make', "Oferta #$ofertaId enviada a Make (HTTP $httpCode)"]);
    } catch (PDOException $e) {
        // ignorar
    }

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'http_code' => $httpCode,
        'response' => $respuesta,
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
