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
     * Flujo oficial en 2 pasos:
     *   1) POST /{page-id}/photos con source + published=false -> devuelve photo_id
     *   2) POST /{page-id}/photo_stories con photo_id -> publica la historia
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

        // Paso 1: subir la foto como no publicada
        $urlUpload = self::graphBase() . '/' . rawurlencode($pageId) . '/photos';
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $urlUpload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => [
                'source'       => new CURLFile($imagenPath, mime_content_type($imagenPath) ?: 'image/jpeg', basename($imagenPath)),
                'published'    => 'false',
                'access_token' => $accessToken,
            ],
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
        if (!is_array($data) || !isset($data['id'])) {
            $error = is_array($data) && isset($data['error']['message']) ? (string)$data['error']['message'] : ('HTTP ' . $code);
            return ['success' => false, 'http_code' => $code, 'error' => $error, 'response' => (string)$resp, 'id' => null];
        }
        $photoId = (string)$data['id'];

        // Paso 2: publicar la historia con ese photo_id
        $urlStory = self::graphBase() . '/' . rawurlencode($pageId) . '/photo_stories';
        $ch2 = curl_init();
        curl_setopt_array($ch2, [
            CURLOPT_URL            => $urlStory,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'photo_id'     => $photoId,
                'access_token' => $accessToken,
            ]),
            CURLOPT_TIMEOUT        => 60,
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
        $id = null;
        if (is_array($data2)) {
            $id = $data2['post_id'] ?? $data2['id'] ?? null;
        }
        $error = '';
        if (!$ok && is_array($data2) && isset($data2['error']['message'])) {
            $error = (string)$data2['error']['message'];
        } elseif (!$ok) {
            $error = 'HTTP ' . $code2;
        }
        return ['success' => $ok, 'http_code' => $code2, 'error' => $error, 'response' => (string)$resp2, 'id' => $id !== null ? (string)$id : $photoId];
    }

    /**
     * Publica una historia (imagen) en Instagram.
     * Paso 1: crear contenedor media con media_type=STORIES e image_url.
     * Paso 2: esperar que el contenedor esté listo (status_code=FINISHED).
     * Paso 3: publicar con media_publish.
     *
     * @return array{success: bool, http_code: int, error: string, response: string, id: string|null}
     */
    public static function publicarHistoriaInstagram(string $imagenUrl, string $igUserId, string $accessToken): array
    {
        if ($igUserId === '' || $accessToken === '') {
            return ['success' => false, 'http_code' => 0, 'error' => 'Falta META_IG_USER_ID o META_IG_ACCESS_TOKEN.', 'response' => '', 'id' => null];
        }
        if ($imagenUrl === '') {
            return ['success' => false, 'http_code' => 0, 'error' => 'Falta URL pública de la imagen.', 'response' => '', 'id' => null];
        }

        // Paso 1: crear contenedor
        $url = self::graphBase() . '/' . rawurlencode($igUserId) . '/media';
        $code = 0;
        $err = '';
        $resp = self::postForm($url, [
            'image_url'    => $imagenUrl,
            'media_type'   => 'STORIES',
            'access_token' => $accessToken,
        ], $code, $err);
        if ($resp === false) {
            return ['success' => false, 'http_code' => $code, 'error' => $err !== '' ? $err : 'sin respuesta', 'response' => '', 'id' => null];
        }
        $data = json_decode((string)$resp, true);
        if (!is_array($data) || !isset($data['id'])) {
            $error = is_array($data) && isset($data['error']['message']) ? (string)$data['error']['message'] : ('HTTP ' . $code);
            return ['success' => false, 'http_code' => $code, 'error' => $error, 'response' => (string)$resp, 'id' => null];
        }
        $creationId = (string)$data['id'];

        // Paso 2: esperar que el contenedor esté listo (máx. ~20s)
        $estado = '';
        for ($intento = 0; $intento < 10; $intento++) {
            sleep(2);
            $chkCode = 0;
            $chkErr = '';
            $chk = self::getJson(
                self::graphBase() . '/' . rawurlencode($creationId) . '?fields=status_code&access_token=' . rawurlencode($accessToken),
                $chkCode,
                $chkErr
            );
            if ($chk === false) {
                return ['success' => false, 'http_code' => $chkCode, 'error' => $chkErr !== '' ? $chkErr : 'sin respuesta al consultar estado', 'response' => '', 'id' => null];
            }
            $chkData = json_decode((string)$chk, true);
            $estado = is_array($chkData) ? (string)($chkData['status_code'] ?? '') : '';
            if ($estado === 'FINISHED' || $estado === 'PUBLISHED') {
                break;
            }
            if ($estado === 'ERROR' || $estado === 'EXPIRED') {
                return ['success' => false, 'http_code' => 400, 'error' => 'Contenedor de Instagram en estado ' . $estado, 'response' => (string)$chk, 'id' => null];
            }
        }
        if ($estado !== 'FINISHED' && $estado !== 'PUBLISHED') {
            return ['success' => false, 'http_code' => 408, 'error' => 'El contenedor de Instagram no estuvo listo a tiempo (último estado: ' . ($estado !== '' ? $estado : 'desconocido') . ').', 'response' => '', 'id' => null];
        }

        // Paso 3: publicar (reintentar si Meta todavía no lo tiene listo)
        $url2 = self::graphBase() . '/' . rawurlencode($igUserId) . '/media_publish';
        $data2 = null;
        $code2 = 0;
        $err2 = '';
        $resp2 = '';
        for ($intento = 0; $intento < 3; $intento++) {
            $resp2 = self::postForm($url2, [
                'creation_id'  => $creationId,
                'access_token' => $accessToken,
            ], $code2, $err2);
            if ($resp2 === false) {
                return ['success' => false, 'http_code' => $code2, 'error' => $err2 !== '' ? $err2 : 'sin respuesta', 'response' => '', 'id' => null];
            }
            $data2 = json_decode((string)$resp2, true);
            $subcode = is_array($data2) ? (int)($data2['error']['error_subcode'] ?? 0) : 0;
            $errorCode = is_array($data2) ? (int)($data2['error']['code'] ?? 0) : 0;
            // 9007 / 2207027 = "Media ID is not available" (todavía procesando)
            if (($subcode === 2207027 || $errorCode === 9007) && $intento < 2) {
                sleep(3);
                continue;
            }
            break;
        }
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

    private static function postForm(string $url, array $params, int &$httpCode, string &$error): string|false
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($params),
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $resp = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = (string)curl_error($ch);
        curl_close($ch);
        return $resp;
    }

    private static function getJson(string $url, int &$httpCode, string &$error): string|false
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $resp = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = (string)curl_error($ch);
        curl_close($ch);
        return $resp;
    }
}
