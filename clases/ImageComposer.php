<?php
// ============================================
// Autopub - Composición de imágenes con PHP GD
// Portada del blog + piezas para redes sociales
// Paleta alineada al sistema visual (dark + teal)
// ============================================

declare(strict_types=1);

// Bloquear el acceso directo por web a este archivo (solo se incluye desde otras páginas).
if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../config.php';

class ImageComposer
{
    private string $coversDir;
    private string $socialDir;

    public function __construct()
    {
        $this->coversDir = COVERS_DIR;
        $this->socialDir = SOCIAL_DIR;
        $this->asegurarDirectorios();
    }

    private function asegurarDirectorios(): void
    {
        foreach ([COVERS_DIR, SOCIAL_DIR . '/facebook', SOCIAL_DIR . '/instagram', SOCIAL_DIR . '/linkedin', SOCIAL_DIR . '/facebook_historia', SOCIAL_DIR . '/instagram_historia'] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
        }
    }

    /**
     * Genera todas las imágenes para una oferta: portada + 3 redes.
     * Lanza Throwable si GD no está disponible o falla la escritura.
     */
    public function generarTodas(array $oferta, int $ofertaId): void
    {
        $this->generarPortada($oferta, $ofertaId);
        foreach (['facebook', 'instagram', 'linkedin'] as $plataforma) {
            $this->generarRed($oferta, $ofertaId, $plataforma);
        }
    }

    private function asegurarGd(): void
    {
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
            throw new RuntimeException('La extensión GD de PHP no está activa o no soporta JPEG.');
        }
    }

    /**
     * Genera la portada del blog (1200 x 630) — estilo sala de control.
     */
    public function generarPortada(array $oferta, int $ofertaId): void
    {
        $this->asegurarGd();

        $puesto    = html_entity_decode((string)($oferta['titulo_puesto'] ?? 'Oferta laboral'), ENT_QUOTES, 'UTF-8');
        $localidad = html_entity_decode((string)($oferta['localidad'] ?? ''), ENT_QUOTES, 'UTF-8');

        $this->componerPieza(
            $this->coversDir . '/' . $ofertaId . '_portada.jpg',
            1200, 630,
            [5, 13, 22], [10, 42, 56],
            [60, 230, 200], [200, 240, 250],
            $puesto, $localidad,
            'VER DETALLES EN EL BLOG',
            'AUTOPUB // BLOG CTA 2022',
            [48, 42, 38, 34, 30, 26, 22]
        );
    }

    /**
     * Genera la pieza para una red social específica.
     */
    public function generarRed(array $oferta, int $ofertaId, string $plataforma): void
    {
        $this->asegurarGd();

        $puesto    = html_entity_decode((string)($oferta['titulo_puesto'] ?? 'Oferta laboral'), ENT_QUOTES, 'UTF-8');
        $localidad = html_entity_decode((string)($oferta['localidad'] ?? ''), ENT_QUOTES, 'UTF-8');

        $config = [
            'facebook' => [
                'ruta' => $this->socialDir . '/facebook/' . $ofertaId . '_facebook.jpg',
                'w' => 1200, 'h' => 630,
                'fondo1' => [6, 20, 48], 'fondo2' => [12, 70, 130],
                'acento' => [125, 227, 255], 'claro' => [235, 245, 255],
                'cta' => 'Leer la oferta completa en el blog',
                'eyebrow' => 'OFERTA LABORAL // FACEBOOK',
                'tamanos' => [46, 42, 38, 34, 30, 26, 22],
            ],
            'instagram' => [
                'ruta' => $this->socialDir . '/instagram/' . $ofertaId . '_instagram.jpg',
                'w' => 1080, 'h' => 1080,
                'fondo1' => [12, 10, 30], 'fondo2' => [78, 24, 92],
                'acento' => [255, 180, 84], 'claro' => [250, 235, 250],
                'cta' => 'Link en el blog',
                'eyebrow' => 'OFERTA LABORAL // INSTAGRAM',
                'tamanos' => [52, 46, 40, 36, 32, 28, 24],
            ],
            'linkedin' => [
                'ruta' => $this->socialDir . '/linkedin/' . $ofertaId . '_linkedin.jpg',
                'w' => 1200, 'h' => 628,
                'fondo1' => [6, 18, 32], 'fondo2' => [14, 72, 108],
                'acento' => [125, 227, 255], 'claro' => [232, 243, 250],
                'cta' => 'Oferta laboral publicada en el blog',
                'eyebrow' => 'OPORTUNIDAD LABORAL // LINKEDIN',
                'tamanos' => [44, 40, 36, 32, 28, 24, 20],
            ],
            'facebook_historia' => [
                'ruta' => $this->socialDir . '/facebook_historia/' . $ofertaId . '_facebook_historia.jpg',
                'w' => 1080, 'h' => 1920,
                'fondo1' => [6, 20, 48], 'fondo2' => [12, 70, 130],
                'acento' => [125, 227, 255], 'claro' => [235, 245, 255],
                'cta' => 'Mirá la oferta en el blog',
                'eyebrow' => 'OFERTA LABORAL // HISTORIA FACEBOOK',
                'tamanos' => [72, 64, 56, 48, 42, 36, 30],
            ],
            'instagram_historia' => [
                'ruta' => $this->socialDir . '/instagram_historia/' . $ofertaId . '_instagram_historia.jpg',
                'w' => 1080, 'h' => 1920,
                'fondo1' => [12, 10, 30], 'fondo2' => [78, 24, 92],
                'acento' => [255, 180, 84], 'claro' => [250, 235, 250],
                'cta' => 'Link en el blog',
                'eyebrow' => 'OFERTA LABORAL // HISTORIA INSTAGRAM',
                'tamanos' => [72, 64, 56, 48, 42, 36, 30],
            ],
        ];

        if (!isset($config[$plataforma])) {
            throw new InvalidArgumentException('Plataforma no soportada: ' . $plataforma);
        }

        $c = $config[$plataforma];
        $this->componerPieza(
            $c['ruta'], $c['w'], $c['h'],
            $c['fondo1'], $c['fondo2'],
            $c['acento'], $c['claro'],
            $puesto, $localidad,
            $c['cta'], $c['eyebrow'],
            $c['tamanos']
        );
    }

    // -----------------------------------------------------
    // Composición genérica de una pieza
    // -----------------------------------------------------

    private function componerPieza(
        string $ruta,
        int $w,
        int $h,
        array $fondo1,
        array $fondo2,
        array $colorAcento,
        array $colorClaro,
        string $puesto,
        string $localidad,
        string $cta,
        string $eyebrow,
        array $tamanosTitulo
    ): void {
        $img = imagecreatetruecolor($w, $h);
        if ($img === false) {
            throw new RuntimeException('No se pudo crear el lienzo GD.');
        }

        $this->degradadoLineal($img, $w, $h, $fondo1, $fondo2);

        // Grilla técnica sutil
        $grid = imagecolorallocatealpha($img, 125, 227, 255, 120);
        $paso = max(48, (int)round($w / 20));
        for ($x = 0; $x < $w; $x += $paso) {
            imageline($img, $x, 0, $x, $h, $grid);
        }
        for ($y = 0; $y < $h; $y += $paso) {
            imageline($img, 0, $y, $w, $y, $grid);
        }

        // Halo decorativo (alpha 0-127)
        $halo = imagecolorallocatealpha($img, $colorAcento[0], $colorAcento[1], $colorAcento[2], 108);
        imagefilledellipse($img, (int)($w * 0.9), (int)($h * 0.08), (int)($w * 0.62), (int)($h * 0.95), $halo);

        $cTexto   = imagecolorallocate($img, 245, 250, 252);
        $cAcento  = imagecolorallocate($img, $colorAcento[0], $colorAcento[1], $colorAcento[2]);
        $cClaro   = imagecolorallocate($img, $colorClaro[0], $colorClaro[1], $colorClaro[2]);

        $fuente = $this->buscarFuente();
        $titulo = $this->mayusculas($puesto);

        // Las historias (vertical 9:16) dejan libres las zonas de UI de Meta arriba y abajo.
        $esVertical = $h >= (int)round($w * 1.5);

        // Etiqueta superior
        $eyebrowX = (int)round($w * 0.06);
        $eyebrowY = (int)round($h * ($esVertical ? 0.13 : 0.12));
        $this->dibujarTexto($img, $fuente, 17, 2, $eyebrowX, $eyebrowY, $cAcento, $eyebrow);

        // Título (auto-ajuste de tamaño para que entre en el ancho)
        $maxAncho = $w - 160;
        $tamano = $tamanosTitulo[count($tamanosTitulo) - 1];
        foreach ($tamanosTitulo as $t) {
            [$ancho] = $this->dimensionesTexto($fuente, $t, $this->gdEquivalente($t), $titulo);
            if ($ancho <= $maxAncho) {
                $tamano = $t;
                break;
            }
        }
        $gdTitulo = $this->gdEquivalente($tamano);
        [$anchoTitulo] = $this->dimensionesTexto($fuente, $tamano, $gdTitulo, $titulo);

        $yTitulo = (int)round($h * ($esVertical ? 0.42 : 0.52));
        $xTitulo = (int)round(($w - $anchoTitulo) / 2);
        $this->dibujarTexto($img, $fuente, $tamano, $gdTitulo, $xTitulo, $yTitulo, $cTexto, $titulo);

        // Línea de acento bajo el título
        $lineaY = $yTitulo + (int)round($h * ($esVertical ? 0.035 : 0.045));
        $mitadLinea = (int)round($w * 0.055);
        imagefilledrectangle($img, (int)($w / 2) - $mitadLinea, $lineaY, (int)($w / 2) + $mitadLinea, $lineaY + 3, $cAcento);

        // Localidad
        if ($localidad !== '') {
            $textoLugar = 'Lugar: ' . $localidad;
            $tamanoLugar = 26;
            [$wLugar] = $this->dimensionesTexto($fuente, $tamanoLugar, 4, $textoLugar);
            if ($wLugar > $maxAncho) {
                $tamanoLugar = 22;
                [$wLugar] = $this->dimensionesTexto($fuente, $tamanoLugar, 4, $textoLugar);
            }
            $yLugar = $lineaY + (int)round($h * ($esVertical ? 0.07 : 0.11));
            $this->dibujarTexto($img, $fuente, $tamanoLugar, 4, (int)round(($w - $wLugar) / 2), $yLugar, $cClaro, $textoLugar);
        }

        // CTA inferior
        $tamanoCta = $w >= 1080 ? 22 : 24;
        $gdCta = $this->gdEquivalente($tamanoCta);
        [$anchoCta] = $this->dimensionesTexto($fuente, $tamanoCta, $gdCta, $cta);
        if ($anchoCta > $maxAncho) {
            $tamanoCta = 20;
            $gdCta = 4;
            [$anchoCta] = $this->dimensionesTexto($fuente, $tamanoCta, $gdCta, $cta);
        }
        $yCta = $h - (int)round($h * ($esVertical ? 0.21 : 0.09));
        $this->dibujarTexto($img, $fuente, $tamanoCta, $gdCta, (int)round(($w - $anchoCta) / 2), $yCta, $cAcento, $cta);

        // Guardar
        $ok = imagejpeg($img, $ruta, 88);
        imagedestroy($img);
        if (!$ok || !file_exists($ruta)) {
            throw new RuntimeException('No se pudo escribir la imagen en ' . $ruta);
        }
    }

    // -----------------------------------------------------
    // Utilidades internas
    // -----------------------------------------------------

    private function buscarFuente(): ?string
    {
        $candidatos = [
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/dejavu-sans-fonts/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation2/LiberationSans-Bold.ttf',
            '/usr/share/fonts/liberation/LiberationSans-Bold.ttf',
            __DIR__ . '/../assets/fonts/DejaVuSans-Bold.ttf',
            'C:\\Windows\\Fonts\\arialbd.ttf',
            'C:\\Windows\\Fonts\\arial.ttf',
            'C:\\Windows\\Fonts\\calibri.ttf',
        ];
        foreach ($candidatos as $fuente) {
            if (is_file($fuente)) {
                return $fuente;
            }
        }
        return null;
    }

    private function mayusculas(string $texto): string
    {
        return function_exists('mb_strtoupper') ? mb_strtoupper($texto, 'UTF-8') : strtoupper($texto);
    }

    private function gdEquivalente(int $tamano): int
    {
        if ($tamano >= 40) return 5;
        if ($tamano >= 24) return 4;
        if ($tamano >= 18) return 3;
        return 2;
    }

    /**
     * @return array{0: int, 1: int} [ancho, alto]
     */
    private function dimensionesTexto(?string $fuente, int $tamanoTtf, int $tamanoGd, string $texto): array
    {
        if ($fuente !== null) {
            $caja = imagettfbbox($tamanoTtf, 0, $fuente, $texto);
            if (is_array($caja)) {
                return [(int)($caja[2] - $caja[0]), (int)abs($caja[1] - $caja[7])];
            }
        }
        return [imagefontwidth($tamanoGd) * strlen($texto), imagefontheight($tamanoGd)];
    }

    private function dibujarTexto($img, ?string $fuente, int $tamanoTtf, int $tamanoGd, int $x, int $y, int $color, string $texto): void
    {
        if ($fuente !== null) {
            imagettftext($img, $tamanoTtf, 0, $x, $y, $color, $fuente, $texto);
        } else {
            // Fuente interna: y es línea base → restar la altura para alinear como TTF
            imagestring($img, $tamanoGd, $x, $y - imagefontheight($tamanoGd), $texto, $color);
        }
    }

    private function degradadoLineal($img, int $w, int $h, array $color1, array $color2): void
    {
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
