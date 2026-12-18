<?php
// ============================================
// Autopub - Composición de imágenes con PHP GD
// Genera portada del blog y piezas para redes sociales
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/../config.php';

class ImageComposer
{
    // Rutas base
    private string $coversDir;
    private string $socialDir;

    // Colores por defecto (paleta profesional)
    private array $colores = [
        'fondo'      => [26, 54, 95],    // azul profundo
        'fondo2'     => [41, 128, 185],  // azul medio
        'texto'      => [255, 255, 255], // blanco
        'texto_claro'=> [200, 220, 240], // azul claro
        'acento'     => [243, 156, 18],  // naranja
        'cta'        => [231, 76, 60],      // rojo para CTA
    ];

    public function __construct()
    {
        $this->coversDir = COVERS_DIR;
        $this->socialDir = SOCIAL_DIR;
        $this->asegurarDirectorios();
    }

    private function asegurarDirectorios(): void
    {
        foreach ([COVERS_DIR, SOCIAL_DIR . '/facebook', SOCIAL_DIR . '/instagram', SOCIAL_DIR . '/linkedin'] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
        }
    }

    /**
     * Genera todas las imágenes para una oferta: portada + 3 redes
     */
    public function generarTodas(array $oferta, int $ofertaId): void
    {
        $puesto   = html_entity_decode($oferta['titulo_puesto'] ?? 'Oferta laboral', ENT_QUOTES, 'UTF-8');
        $localidad = html_entity_decode($oferta['localidad'] ?? '', ENT_QUOTES, 'UTF-8');

        // Portada del blog (1200x630)
        $this->generarPortada($puesto, $localidad, $this->coversDir . '/' . $ofertaId . '_portada.jpg');

        // Redes sociales
        $this->generarFacebook($puesto, $localidad, $this->socialDir . '/facebook/' . $ofertaId . '_facebook.jpg');
        $this->generarInstagram($puesto, $localidad, $this->socialDir . '/instagram/' . $ofertaId . '_instagram.jpg');
        $this->generarLinkedIn($puesto, $localidad, $this->socialDir . '/linkedin/' . $ofertaId . '_linkedin.jpg');
    }

    // -----------------------------------------------------
    // PORTADA DEL BLOG (1200 x 630)
    // -----------------------------------------------------
    private function generarPortada(string $puesto, string $localidad, string $ruta): void
    {
        $w = 1200;
        $h = 630;
        $img = imagecreatetruecolor($w, $h);

        $this->degradadoLineal($img, $w, $h, $this->colores['fondo'], $this->colores['fondo2'], 90);

        // Círculo decorativo
        $colorCircle = imagecolorallocatealpha($img, 255, 255, 255, 180);
        imagefilledellipse($img, $w - 150, $h - 150, 300, 300, $colorCircle);

        // Texto puesto
        $colorTexto = imagecolorallocate($img, ...$this->colores['texto']);
        $colorAcento = imagecolorallocate($img, ...$this->colores['acento']);

        $fuente = $this->buscarFuente(40);
        $textoPuesto = mb_strtoupper($puesto, 'UTF-8');
        $caja = imagettfbbox($fuente ? 40 : 5, 0, $fuente, $textoPuesto);
        $anchoTexto = $caja[2] - $caja[0];
        $x = ($w - $anchoTexto) / 2;
        $y = $h / 2 - 40;

        if ($fuente) {
            imagettftext($img, 40, 0, $x, $y, $colorTexto, $fuente, $textoPuesto);
        } else {
            imagestring($img, 5, $x, $y, $textoPuesto, $colorTexto);
        }

        // Línea decorativa
        $lineaY = $y + 50;
        imageline($img, $w * 0.3, $lineaY, $w * 0.7, $lineaY, $colorAcento);

        // Localidad
        if ($localidad !== '') {
            $textoLocalidad = '📍 ' . $localidad;
            $cajaL = imagettfbbox($fuente ? 24 : 4, 0, $fuente, $textoLocalidad);
            $anchoL = $cajaL[2] - $cajaL[0];
            $xL = ($w - $anchoL) / 2;
            $yL = $lineaY + 70;
            if ($fuente) {
                imagettftext($img, 24, 0, $xL, $yL, imagecolorallocate($img, ...$this->colores['texto_claro']), $fuente, $textoLocalidad);
            } else {
                imagestring($img, 4, $xL, $yL, $textoLocalidad, imagecolorallocate($img, ...$this->colores['texto_claro']));
            }
        }

        // CTA inferior
        $cta = 'VER DETALLES EN EL BLOG';
        $cajaC = imagettfbbox($fuente ? 20 : 4, 0, $fuente, $cta);
        $anchoC = $cajaC[2] - $cajaC[0];
        $xC = ($w - $anchoC) / 2;
        $yC = $h - 60;
        if ($fuente) {
            imagettftext($img, 20, 0, $xC, $yC, $colorTexto, $fuente, $cta);
        } else {
            imagestring($img, 4, $xC, $yC, $cta, $colorTexto);
        }

        imagejpeg($img, $ruta, 85);
        imagedestroy($img);
    }

    // -----------------------------------------------------
    // FACEBOOK (1200 x 630)
    // -----------------------------------------------------
    private function generarFacebook(string $puesto, string $localidad, string $ruta): void
    {
        $w = 1200;
        $h = 630;
        $img = imagecreatetruecolor($w, $h);

        $this->degradadoLineal($img, $w, $h, [0, 102, 255], [0, 66, 170], 90);

        $colorTexto = imagecolorallocate($img, 255, 255, 255);
        $colorAcento = imagecolorallocate($img, 255, 255, 255);

        $fuente = $this->buscarFuente(36);
        $textoPuesto = mb_strtoupper($puesto, 'UTF-8');
        $caja = imagettfbbox($fuente ? 36 : 5, 0, $fuente, $textoPuesto);
        $ancho = $caja[2] - $caja[0];
        $x = ($w - $ancho) / 2;
        $y = $h / 2 - 20;

        if ($fuente) {
            imagettftext($img, 36, 0, $x, $y, $colorTexto, $fuente, $textoPuesto);
        } else {
            imagestring($img, 5, $x, $y, $textoPuesto, $colorTexto);
        }

        if ($localidad !== '') {
            $textoL = '📍 ' . $localidad;
            $cajaL = imagettfbbox($fuente ? 22 : 4, 0, $fuente, $textoL);
            $anchoL = $cajaL[2] - $cajaL[0];
            $xL = ($w - $anchoL) / 2;
            $yL = $y + 60;
            if ($fuente) {
                imagettftext($img, 22, 0, $xL, $yL, $colorAcento, $fuente, $textoL);
            } else {
                imagestring($img, 4, $xL, $yL, $textoL, $colorAcento);
            }
        }

        $cta = 'Leer más en el blog';
        $cajaC = imagettfbbox($fuente ? 24 : 4, 0, $fuente, $cta);
        $anchoC = $cajaC[2] - $cajaC[0];
        $xC = ($w - $anchoC) / 2;
        $yC = $h - 80;
        if ($fuente) {
            imagettftext($img, 24, 0, $xC, $yC, $colorTexto, $fuente, $cta);
        } else {
            imagestring($img, 4, $xC, $yC, $cta, $colorTexto);
        }

        imagejpeg($img, $ruta, 85);
        imagedestroy($img);
    }

    // -----------------------------------------------------
    // INSTAGRAM (1080 x 1080 cuadrado)
    // -----------------------------------------------------
    private function generarInstagram(string $puesto, string $localidad, string $ruta): void
    {
        $w = 1080;
        $h = 1080;
        $img = imagecreatetruecolor($w, $h);

        $this->degradadoLineal($img, $w, $h, [193, 53, 132], [245, 222, 179], 45);

        $colorTexto = imagecolorallocate($img, 255, 255, 255);
        $colorAcento = imagecolorallocate($img, 255, 240, 200);

        $fuente = $this->buscarFuente(44);
        $textoPuesto = mb_strtoupper($puesto, 'UTF-8');
        $caja = imagettfbbox($fuente ? 44 : 5, 0, $fuente, $textoPuesto);
        $ancho = $caja[2] - $caja[0];
        $x = ($w - $ancho) / 2;
        $y = $h / 2 - 30;

        if ($fuente) {
            imagettftext($img, 44, 0, $x, $y, $colorTexto, $fuente, $textoPuesto);
        } else {
            imagestring($img, 5, $x, $y, $textoPuesto, $colorTexto);
        }

        if ($localidad !== '') {
            $textoL = '📍 ' . $localidad;
            $cajaL = imagettfbbox($fuente ? 28 : 4, 0, $fuente, $textoL);
            $anchoL = $cajaL[2] - $cajaL[0];
            $xL = ($w - $anchoL) / 2;
            $yL = $y + 80;
            if ($fuente) {
                imagettftext($img, 28, 0, $xL, $yL, $colorAcento, $fuente, $textoL);
            } else {
                imagestring($img, 4, $xL, $yL, $textoL, $colorAcento);
            }
        }

        $cta = 'Link en el blog';
        $cajaC = imagettfbbox($fuente ? 30 : 4, 0, $fuente, $cta);
        $anchoC = $cajaC[2] - $cajaC[0];
        $xC = ($w - $anchoC) / 2;
        $yC = $h - 120;
        if ($fuente) {
            imagettftext($img, 30, 0, $xC, $yC, $colorTexto, $fuente, $cta);
        } else {
            imagestring($img, 4, $xC, $yC, $cta, $colorTexto);
        }

        imagejpeg($img, $ruta, 85);
        imagedestroy($img);
    }

    // -----------------------------------------------------
    // LINKEDIN (1200 x 628)
    // -----------------------------------------------------
    private function generarLinkedIn(string $puesto, string $localidad, string $ruta): void
    {
        $w = 1200;
        $h = 628;
        $img = imagecreatetruecolor($w, $h);

        $this->degradadoLineal($img, $w, $h, [0, 119, 181], [0, 77, 117], 90);

        $colorTexto = imagecolorallocate($img, 255, 255, 255);
        $colorAcento = imagecolorallocate($img, 255, 255, 255);

        $fuente = $this->buscarFuente(34);
        $textoPuesto = mb_strtoupper($puesto, 'UTF-8');
        $caja = imagettfbbox($fuente ? 34 : 5, 0, $fuente, $textoPuesto);
        $ancho = $caja[2] - $caja[0];
        $x = ($w - $ancho) / 2;
        $y = $h / 2 - 10;

        if ($fuente) {
            imagettftext($img, 34, 0, $x, $y, $colorTexto, $fuente, $textoPuesto);
        } else {
            imagestring($img, 5, $x, $y, $textoPuesto, $colorTexto);
        }

        if ($localidad !== '') {
            $textoL = '📍 ' . $localidad;
            $cajaL = imagettfbbox($fuente ? 22 : 4, 0, $fuente, $textoL);
            $anchoL = $cajaL[2] - $cajaL[0];
            $xL = ($w - $anchoL) / 2;
            $yL = $y + 60;
            if ($fuente) {
                imagettftext($img, 22, 0, $xL, $yL, $colorAcento, $fuente, $textoL);
            } else {
                imagestring($img, 4, $xL, $yL, $textoL, $colorAcento);
            }
        }

        $cta = 'Oferta laboral publicada en el blog';
        $cajaC = imagettfbbox($fuente ? 24 : 4, 0, $fuente, $cta);
        $anchoC = $cajaC[2] - $cajaC[0];
        $xC = ($w - $anchoC) / 2;
        $yC = $h - 80;
        if ($fuente) {
            imagettftext($img, 24, 0, $xC, $yC, $colorTexto, $fuente, $cta);
        } else {
            imagestring($img, 4, $xC, $yC, $cta, $colorTexto);
        }

        imagejpeg($img, $ruta, 85);
        imagedestroy($img);
    }

    // -----------------------------------------------------
    // Utilidades internas
    // -----------------------------------------------------

    private function buscarFuente(int $tamano): ?string
    {
        // Intentar fuentes comunes en Linux (Hostinger) y Windows (desarrollo local)
        $candidatos = [
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
            'C:\\Windows\\Fonts\\arialbd.ttf',
            'C:\\Windows\\Fonts\\arial.ttf',
            'C:\\Windows\\Fonts\\calibri.ttf',
        ];
        foreach ($candidatos as $fuente) {
            if (file_exists($fuente)) {
                return $fuente;
            }
        }
        return null;
    }

    private function degradadoLineal($img, int $w, int $h, array $color1, array $color2, int $angulo = 90): void
    {
        // Degradado simple línea por línea
        for ($i = 0; $i <= $h; $i++) {
            $ratio = $i / $h;
            $r = (int)($color1[0] + ($color2[0] - $color1[0]) * $ratio);
            $g = (int)($color1[1] + ($color2[1] - $color1[1]) * $ratio);
            $b = (int)($color1[2] + ($color2[2] - $color1[2]) * $ratio);
            $color = imagecolorallocate($img, $r, $g, $b);
            imageline($img, 0, $i, $w, $i, $color);
        }
    }
}
