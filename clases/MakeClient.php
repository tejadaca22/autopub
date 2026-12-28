<?php
// ============================================
// Autopub - Cliente del webhook de Make / n8n
// Envía UNA pieza de red con su imagen y su texto.
// Solo entrega el contenido: publica la automatización, no este sistema.
// ============================================

declare(strict_types=1);

// Bloquear el acceso directo por web a este archivo (solo se incluye desde otras páginas).
if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/Ajustes.php';

final class MakeClient
{
    /**
     * Envía una pieza al webhook y devuelve un resultado normalizado.
     *
     * @return array{
     *     success: bool,
     *     http_code: int,
     *     error: string,
     *     response: string,
     *     json: array<string, mixed>|null
     * }
     */
    public static function enviarPieza(array $oferta, string $plataforma, array $pieza): array
    {
        $webhookUrl = ajustes_webhook_url();
        if ($webhookUrl === '') {
            return [
                'success'   => false,
                'http_code' => 0,
                'error'     => 'URL del webhook no configurada (Administración → Webhook).',
                'response'  => '',
                'json'      => null,
            ];
        }

        $rutaImg = SOCIAL_DIR . '/' . $plataforma . '/' . basename((string)$pieza['archivo_imagen']);
        if (!file_exists($rutaImg)) {
            return [
                'success'   => false,
                'http_code' => 0,
                'error'     => 'Falta la imagen de esta pieza.',
                'response'  => '',
                'json'      => null,
            ];
        }

        $payload = [
            'autopub'       => true,
            'modo'          => 'pieza',
            'oferta_id'     => (int)$oferta['id'],
            'plataforma'    => $plataforma,
            'pieza_id'      => (int)$pieza['id'],
            'texto_copia'   => (string)$pieza['texto_copia'],
            'url_imagen'    => self::urlPublica($rutaImg),
            'url_blog'      => (string)($oferta['url_blog'] ?? ''),
            'titulo_puesto' => (string)($oferta['titulo_puesto'] ?? ''),
            'localidad'     => (string)($oferta['localidad'] ?? ''),
            'montado_en'    => date('c'),
        ];

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return [
                'success'   => false,
                'http_code' => 0,
                'error'     => 'No se pudo codificar el JSON para el webhook.',
                'response'  => '',
                'json'      => null,
            ];
        }

        $ch = curl_init();
        $httpCode = 0;
        $error = '';
        $respuesta = false;

        try {
            curl_setopt_array($ch, [
                CURLOPT_URL            => $webhookUrl,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $json,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'X-Autopub-Signature: ' . hash_hmac('sha256', $json, ajustes_webhook_secret()),
                ],
            ]);
            $respuesta = curl_exec($ch);
            $httpCode  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error     = (string)curl_error($ch);
        } finally {
            curl_close($ch);
        }

        if ($respuesta === false) {
            return [
                'success'   => false,
                'http_code' => $httpCode,
                'error'     => $error !== '' ? $error : 'sin respuesta',
                'response'  => '',
                'json'      => null,
            ];
        }

        $datos = json_decode((string)$respuesta, true);
        $ok = $httpCode >= 200 && $httpCode < 300;

        // Si Make responde 2xx pero dice explícitamente que falló, se respeta ese fallo.
        if ($ok && is_array($datos) && array_key_exists('success', $datos) && ($datos['success'] ?? true) === false) {
            $ok = false;
        }

        $errorTexto = '';
        if (is_array($datos) && array_key_exists('error', $datos) && $datos['error'] !== '') {
            $errorTexto = (string)$datos['error'];
        } elseif ($error !== '' && $error !== '404') {
            $errorTexto = $error;
        } elseif (!$ok) {
            $errorTexto = 'La automatización respondió con HTTP ' . $httpCode;
        }

        return [
            'success'   => $ok,
            'http_code' => $httpCode,
            'error'     => $errorTexto,
            'response'  => (string)$respuesta,
            'json'      => is_array($datos) ? $datos : null,
        ];
    }

    /**
     * URL pública absoluta de un archivo bajo APP_ROOT.
     */
    private static function urlPublica(string $ruta): string
    {
        $rel = str_replace('\\', '/', substr($ruta, strlen(APP_ROOT)));
        return rtrim(APP_URL, '/') . '/' . ltrim($rel, '/');
    }
}