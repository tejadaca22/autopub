<?php
// ============================================
// Autopub - Cliente de Meta Graph API
// Publica historias (Stories) directamente en Facebook (Page) e Instagram,
// sin depender de Make/n8n. Requiere credenciales en .env / config.
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/../config.php';

final class MetaClient
{
    private static function version(): string
    {
        return defined('META_API_VERSION') ? META_API_VERSION : 'v20.0';
    }

    private static function graphBase(): string
    {
        return 'https://graph.facebook.com/' . self::version();
    }

    /**
     * Publica una historia (imagen) en una Página de Facebook.
     * Endpoint: POST /{page-id}/photo_stories con source (multipart).
     *
     * @return array{success: bool, http_code: int, error: string, response: string, id: string|null}
     */
    public static function publicarHistoriaFacebook(string $imagenPath, string $pageId, string $accessToken): array
    {
        if ($pageId === '' || $accessToken === '') {
            return ['success' => false, 'http_code' => 0, 'error' => 'Falta META_PAGE_ID o META_PAGE_ACCESS_TOKEN.', 'response' => '', 'id' => null];
        }
        if (!is_file($imagenPath) || !is_readable($imagenPath)) {
            return ['success' => false, 'http_code' => 0, 'error' => 'Imagen no encontrada: ' . $imagenPath, 'response' => '', 'id' => null];
        }

        $url = self::graphBase() . '/' . rawurlencode($pageId) . '/photo_stories';
        $ch = curl_init();
        $postFields = [
            'source'       => new CURLFile($imagenPath, mime_content_type($imagenPath) ?: 'image/jpeg', basename($imagenPath)),
            'access_token' => $accessToken,
        ];
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postFields,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = (string)curl_error($ch);
        curl_close($ch);

        if ($resp === false) {
            return ['success' => false, 'http_code' => $code, 'error' => $err !== '' ? $err : 'sin respuesta', 'response' => '', 'id' => null];
        }
        $data = json_decode((string)$resp, true);
        $ok = $code >= 200 && $code < 300 && is_array($data) && !isset($data['error']);
        $id = is_array($data) ? ($data['id'] ?? $data['story_id'] ?? null) : null;
        $error = '';
        if (!$ok && is_array($data) && isset($data['error']['message'])) {
            $error = (string)$data['error']['message'];
        } elseif (!$ok) {
            $error = 'HTTP ' . $code;
        }
        return ['success' => $ok, 'http_code' => $code, 'error' => $error, 'response' => (string)$resp, 'id' => $id !== null ? (string)$id : null];
    }

    /**
     * Publica una historia (imagen) en Instagram.
     * Paso 1: crear contenedor media con media_type=STORIES e image_url.
     * Paso 2: publicar con media_publish.
     *
     * @return array{success: bool, http_code: int, error: string, response: string, id: string|null}
     */
    public static function publicarHistoriaInstagram(string $imagenUrl, string $igUserId, string $accessToken): array
    {
        if ($igUserId === '' || $accessToken === '') {
            return ['success' => false, 'http_code' => 0, 'error' => 'Falta META_IG_USER_ID o META_PAGE_ACCESS_TOKEN.', 'response' => '', 'id' => null];
        }
        if ($imagenUrl === '') {
            return ['success' => false, 'http_code' => 0, 'error' => 'Falta URL pública de la imagen.', 'response' => '', 'id' => null];
        }

        // Paso 1: crear contenedor
        $url = self::graphBase() . '/' . rawurlencode($igUserId) . '/media';
        $params = http_build_query([
            'image_url'   => $imagenUrl,
            'media_type'  => 'STORIES',
            'access_token'=> $accessToken,
        ]);
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $params,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = (string)curl_error($ch);
        curl_close($ch);

        if ($resp === false) {
            return ['success' => false, 'http_code' => $code, 'error' => $err !== '' ? $err : 'sin respuesta', 'response' => '', 'id' => null];
        }
        $data = json_decode((string)$resp, true);
        if (!is_array($data) || !isset($data['id'])) {
            $error = is_array($data) && isset($data['error']['message']) ? (string)$data['error']['message'] : ('HTTP ' . $code);
            return ['success' => false, 'http_code' => $code, 'error' => $error, 'response' => (string)$resp, 'id' => null];
        }
        $creationId = (string)$data['id'];

        // Paso 2: publicar
        $url2 = self::graphBase() . '/' . rawurlencode($igUserId) . '/media_publish';
        $params2 = http_build_query([
            'creation_id'  => $creationId,
            'access_token' => $accessToken,
        ]);
        $ch2 = curl_init();
        curl_setopt_array($ch2, [
            CURLOPT_URL            => $url2,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $params2,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $resp2 = curl_exec($ch2);
        $code2 = (int)curl_getinfo($ch2, CURLINFO_HTTP_CODE);
        $err2  = (string)curl_error($ch2);
        curl_close($ch2);

        if ($resp2 === false) {
            return ['success' => false, 'http_code' => $code2, 'error' => $err2 !== '' ? $err2 : 'sin respuesta', 'response' => '', 'id' => null];
        }
        $data2 = json_decode((string)$resp2, true);
        $ok = $code2 >= 200 && $code2 < 300 && is_array($data2) && !isset($data2['error']);
        $id = is_array($data2) ? ($data2['id'] ?? null) : null;
        $error = '';
        if (!$ok && is_array($data2) && isset($data2['error']['message'])) {
            $error = (string)$data2['error']['message'];
        } elseif (!$ok) {
            $error = 'HTTP ' . $code2;
        }
        return ['success' => $ok, 'http_code' => $code2, 'error' => $error, 'response' => (string)$resp2, 'id' => $id !== null ? (string)$id : null];
    }
}
