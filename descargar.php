<?php
// ============================================
// Autopub - Descargar paquete por oferta
// ZIP con imágenes + CSV con copias para redes
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/clases/Auth.php';
auth_requerir_login();

$ofertaId = filter_input(INPUT_GET, 'oferta_id', FILTER_VALIDATE_INT);

if (!$ofertaId) {
    header('Location: index.php');
    exit;
}

try {
    $pdo = db();

    // Oferta
    $stmt = $pdo->prepare("SELECT * FROM ofertas_laborales WHERE id = ?");
    $stmt->execute([$ofertaId]);
    $oferta = $stmt->fetch();
    if (!$oferta) {
        header('Location: index.php?msg=oferta_no_encontrada');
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

} catch (PDOException $e) {
    die('Error cargando datos: ' . $e->getMessage());
}

// Crear ZIP en temp/
$zipNombre = 'autopub_oferta_' . $ofertaId . '.zip';
$zipRuta   = TEMP_DIR . '/' . $zipNombre;

if (!is_dir(TEMP_DIR)) {
    @mkdir(TEMP_DIR, 0755, true);
}

$zip = new ZipArchive();
if ($zip->open($zipRuta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    die('No se pudo crear el archivo ZIP.');
}

// 1. Agregar imágenes existentes
$imagenes = [
    'portada'   => COVERS_DIR . '/' . $ofertaId . '_portada.jpg',
    'facebook'  => SOCIAL_DIR . '/facebook/' . $ofertaId . '_facebook.jpg',
    'instagram' => SOCIAL_DIR . '/instagram/' . $ofertaId . '_instagram.jpg',
    'linkedin'  => SOCIAL_DIR . '/linkedin/' . $ofertaId . '_linkedin.jpg',
    'original'  => UPLOADS_DIR . '/' . $oferta['imagen_original'],
];

foreach ($imagenes as $nombre => $ruta) {
    if (file_exists($ruta)) {
        $zip->addFile($ruta, 'imagenes/' . $nombre . '.jpg');
    }
}

// 2. Agregar HTML del artículo si existe
if ($publicacion && !empty($publicacion['contenido_html'])) {
    $zip->addFromString('articulo.html', $publicacion['contenido_html']);
}

// 3. Crear CSV con copias para redes
$csvContenido = "plataforma,texto_copia,url_imagen,estado\n";
foreach ($piezas as $pieza) {
    $plataforma = $pieza['plataforma'];
    $texto = '"' . str_replace('"', '""', (string)$pieza['texto_copia']) . '"';
    $estado = $pieza['estado'];
    $rutaImgPieza = SOCIAL_DIR . '/' . $plataforma . '/' . $pieza['archivo_imagen'];
    $urlImagen = file_exists($rutaImgPieza) ? str_replace(APP_ROOT, APP_URL, $rutaImgPieza) : '';
    $csvContenido .= "$plataforma,$texto,\"$urlImagen\",$estado\n";
}
$zip->addFromString('copias_redes.csv', $csvContenido);

// 4. Crear README del paquete
$urlBlogTexto = !empty($oferta['url_blog']) ? $oferta['url_blog'] : 'No publicado todavía';
$readme = <<<README
AUTOPUB - Paquete de oferta laboral #$ofertaId
==============================================
Puesto: {$oferta['titulo_puesto']}
Localidad: {$oferta['localidad']}
Estado: {$oferta['estado']}
URL Blog: $urlBlogTexto

Contenido del ZIP:
- imagenes/portada.jpg      -> Portada para el artículo del blog
- imagenes/facebook.jpg     -> Pieza para Facebook
- imagenes/instagram.jpg    -> Pieza para Instagram
- imagenes/linkedin.jpg     -> Pieza para LinkedIn
- imagenes/original.jpg     -> Foto original subida
- articulo.html             -> Contenido HTML del artículo para Blogger
- copias_redes.csv          -> Copias para redes sociales (plataforma, texto, estado)

IMPORTANTE: Las copias para redes incluyen enlace al blog pero NO muestran
cómo postularse ni datos de contacto. El objetivo es llevar tráfico al blog.
README;
$zip->addFromString('README.txt', $readme);

$zip->close();

// Marcar piezas como descargadas
try {
    $pdo->prepare("UPDATE piezas_redes_sociales SET estado = 'descargado' WHERE oferta_id = ?")
        ->execute([$ofertaId]);
    $pdo->prepare("INSERT INTO log_ejecucion (accion, detalle) VALUES (?, ?)")
        ->execute(['descargar_paquete', "Oferta #$ofertaId: paquete ZIP descargado"]);
} catch (PDOException $e) {
    // ignorar
}

// Forzar descarga
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $zipNombre . '"');
header('Content-Length: ' . filesize($zipRuta));
header('Cache-Control: no-cache');
readfile($zipRuta);
exit;
