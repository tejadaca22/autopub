<?php
// ============================================
// Autopub - Publicador de Blogger
// Búsqueda de URL en el feed + inyección en copias de redes
// ============================================

declare(strict_types=1);

// Bloquear el acceso directo por web a este archivo (solo se incluye desde otras páginas).
if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../config.php';

class BlogPublisher
{
    /**
     * Descarga el feed de Blogger (cURL con fallback a file_get_contents).
     */
    public static function descargarFeed(string $url): string
    {
        $contenido = '';
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_USERAGENT      => 'Autopub/1.0',
            ]);
            $res = curl_exec($ch);
            if (is_string($res)) {
                $contenido = $res;
            }
            curl_close($ch);
        }
        if ($contenido === '' && ini_get('allow_url_fopen')) {
            $ctx = stream_context_create([
                'http' => ['timeout' => 15, 'user_agent' => 'Autopub/1.0'],
            ]);
            $res = @file_get_contents($url, false, $ctx);
            if (is_string($res)) {
                $contenido = $res;
            }
        }
        return $contenido;
    }

    public static function normalizarTitulo(string $texto): string
    {
        $texto = html_entity_decode(strip_tags($texto), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texto = preg_replace('/\s+/u', ' ', $texto) ?? $texto;
        $texto = trim($texto);
        return function_exists('mb_strtolower') ? mb_strtolower($texto, 'UTF-8') : strtolower($texto);
    }

    /**
     * Devuelve las URLs (rel=alternate) de las últimas entradas del feed.
     * Sirve como línea base para no confundir una entrada previa con la recién publicada.
     *
     * @return array<string>
     */
    public static function urlsEnFeed(int $maxResultados = 5): array
    {
        $xml = self::cargarFeedXml($maxResultados);
        if ($xml === null) {
            return [];
        }
        $urls = [];
        foreach ($xml->entry as $entry) {
            foreach ($entry->link as $link) {
                $attrs = $link->attributes();
                $rel = (string)($attrs['rel'] ?? '');
                $href = (string)($attrs['href'] ?? '');
                if (($rel === '' || $rel === 'alternate') && $href !== '') {
                    $urls[] = $href;
                    break;
                }
            }
        }
        return array_values(array_unique($urls));
    }

    /**
     * Busca en el feed la entrada cuyo título coincide con el artículo enviado.
     * Reintenta opcionalmente porque Blogger puede tardar unos segundos en reflejarlo.
     * Si hay varias entradas con el mismo título, devuelve la más reciente.
     *
     * @param array<string> $excluirUrls URLs que no deben aceptarse (entradas previas)
     */
    public static function buscarUrlPublicada(string $tituloBuscado, int $intentos = 1, int $esperaSegundos = 0, array $excluirUrls = []): string
    {
        $intentos = max(1, $intentos);
        for ($i = 0; $i < $intentos; $i++) {
            $url = self::buscarUrlUnaVez($tituloBuscado, $excluirUrls);
            if ($url !== '') {
                return $url;
            }
            if ($i < $intentos - 1 && $esperaSegundos > 0) {
                sleep($esperaSegundos);
            }
        }
        return '';
    }

    private static function cargarFeedXml(int $maxResultados = 5): ?SimpleXMLElement
    {
        $urlFeed = BLOG_FEED_URL . (str_contains(BLOG_FEED_URL, '?') ? '&' : '?')
            . 'max-results=' . max(1, $maxResultados) . '&t=' . time();
        $xmlStr = self::descargarFeed($urlFeed);
        if ($xmlStr === '') {
            return null;
        }

        $erroresPrevios = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlStr);
        libxml_clear_errors();
        libxml_use_internal_errors($erroresPrevios);
        return $xml === false ? null : $xml;
    }

    private static function buscarUrlUnaVez(string $tituloBuscado, array $excluirUrls = []): string
    {
        $buscado = self::normalizarTitulo($tituloBuscado);
        if ($buscado === '') {
            return '';
        }

        $xml = self::cargarFeedXml(5);
        if ($xml === null) {
            return '';
        }

        $excluir = array_flip($excluirUrls);
        $mejorUrl = '';
        $mejorTs = -1;

        foreach ($xml->entry as $entry) {
            $titulo = self::normalizarTitulo((string)$entry->title);
            $coincide = $titulo === $buscado
                || str_contains($titulo, $buscado)
                || str_contains($buscado, $titulo);
            if (!$coincide) {
                continue;
            }

            $href = '';
            foreach ($entry->link as $link) {
                $attrs = $link->attributes();
                $rel = (string)($attrs['rel'] ?? '');
                $candidato = (string)($attrs['href'] ?? '');
                if (($rel === '' || $rel === 'alternate') && $candidato !== '') {
                    $href = $candidato;
                    break;
                }
            }
            if ($href === '' || isset($excluir[$href])) {
                continue;
            }

            $ts = strtotime((string)($entry->published ?? ''));
            if ($ts === false) {
                $ts = strtotime((string)($entry->updated ?? ''));
            }
            if ($ts === false) {
                $ts = 0;
            }

            if ($mejorUrl === '' || $ts > $mejorTs) {
                $mejorUrl = $href;
                $mejorTs = $ts;
            }
        }
        return $mejorUrl;
    }

    /**
     * Guarda la línea base del feed (URLs previas al envío) para que los reintentos
     * de obtención de URL no tomen entradas viejas con el mismo título.
     *
     * @param array<string> $urls
     */
    public static function guardarLineaBase(int $ofertaId, array $urls): void
    {
        if (!is_dir(TEMP_DIR)) {
            @mkdir(TEMP_DIR, 0755, true);
        }
        @file_put_contents(
            self::rutaLineaBase($ofertaId),
            json_encode(array_values(array_unique($urls)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * @return array<string>
     */
    public static function leerLineaBase(int $ofertaId): array
    {
        $ruta = self::rutaLineaBase($ofertaId);
        if (!is_file($ruta)) {
            return [];
        }
        $contenido = @file_get_contents($ruta);
        if (!is_string($contenido) || $contenido === '') {
            return [];
        }
        $datos = json_decode($contenido, true);
        if (!is_array($datos)) {
            return [];
        }
        return array_values(array_filter(
            array_map(static fn($v): string => is_string($v) ? $v : '', $datos),
            static fn(string $v): bool => $v !== ''
        ));
    }

    public static function borrarLineaBase(int $ofertaId): void
    {
        @unlink(self::rutaLineaBase($ofertaId));
    }

    private static function rutaLineaBase(int $ofertaId): string
    {
        return TEMP_DIR . '/feed_baseline_' . $ofertaId . '.json';
    }

    /**
     * Reemplaza el placeholder del enlace en las copias de redes por la URL real,
     * sin modificar el estado de publicación de cada pieza.
     */
    public static function inyectarUrlPiezas(PDO $pdo, int $ofertaId, string $urlPublicada): void
    {
        if ($urlPublicada === '') {
            return;
        }
        $legacy = BLOG_URL . '?oferta=' . $ofertaId;
        $marcadores = ['[ENLACE_AL_BLOG]', '[' . $legacy . ']', $legacy];

        $stmt = $pdo->prepare("SELECT id, texto_copia FROM piezas_redes_sociales WHERE oferta_id = ?");
        $stmt->execute([$ofertaId]);
        $piezas = $stmt->fetchAll();

        $update = $pdo->prepare("UPDATE piezas_redes_sociales SET texto_copia = ? WHERE id = ?");

        foreach ($piezas as $pieza) {
            $texto = (string)$pieza['texto_copia'];
            $texto = str_replace($marcadores, $urlPublicada, $texto);
            if (strpos($texto, $urlPublicada) === false) {
                $texto = rtrim($texto) . ' ' . $urlPublicada;
            }
            $update->execute([$texto, $pieza['id']]);
        }
    }

    /**
     * Guarda la URL publicada en la publicación y en las copias de redes.
     * Debe llamarse dentro de una transacción abierta.
     */
    public static function guardarUrlPublicada(PDO $pdo, int $ofertaId, string $urlPublicada): void
    {
        $pdo->prepare("UPDATE publicaciones_blog SET url_publicado = ? WHERE oferta_id = ?")
            ->execute([$urlPublicada, $ofertaId]);
        self::inyectarUrlPiezas($pdo, $ofertaId, $urlPublicada);
    }
}
