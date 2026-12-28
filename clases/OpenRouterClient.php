<?php
// ============================================
// Autopub - Cliente OpenRouter (Visión + Texto)
// Envía imágenes y texto a OpenRouter, obtiene JSON estructurado
// ============================================

declare(strict_types=1);

// Bloquear el acceso directo por web a este archivo (solo se incluye desde otras páginas).
if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/Ajustes.php';

class OpenRouterClient
{
    private string $apiKey;
    private string $baseUrl;
    private int $timeout;

    /**
     * @param string|null $apiKey Key de texto. Si es null/vacía, se usa la
     *                            configurada en Administración → APIs de IA
     *                            o, como respaldo, la del .env.
     */
    public function __construct(
        ?string $apiKey = null,
        string $baseUrl = OPENROUTER_BASE_URL,
        int $timeout = 60
    ) {
        $this->apiKey  = ($apiKey !== null && trim($apiKey) !== '') ? trim($apiKey) : ajustes_api_texto();
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->timeout = $timeout;
    }

    /**
     * Envía una imagen al modelo de visión y solicita extracción de datos de oferta laboral.
     * Devuelve un array asociativo con los campos detectados.
     *
     * @param string $imagePath Ruta local de la imagen subida
     * @param string $model     Modelo de visión (ej. google/gemini-1.5-flash)
     * @return array{success: bool, data: array|null, error: string|null}
     */
    public function extraerOfertaDesdeImagen(string $imagePath, string $model = OPENROUTER_MODEL_VISION): array
    {
        if (!file_exists($imagePath)) {
            return ['success' => false, 'data' => null, 'error' => 'La imagen no existe en el servidor'];
        }

        // Codificar imagen en base64 para enviarla por API
        $imageData = file_get_contents($imagePath);
        $mime      = mime_content_type($imagePath);
        $base64    = base64_encode($imageData);
        $dataUri   = "data:$mime;base64,$base64";

        $prompt = <<<PROMPT
Sos un asistente experto en lectura de flyers y fotografías de ofertas laborales.
Analizá la imagen adjunta y extraé ÚNICAMENTE la información que aparezca escrita o visible en ella.
NO inventes datos. Si algún campo no está visible, dejalo en string vacío "".

Respondé EXCLUSIVAMENTE un objeto JSON válido (sin markdown, sin texto antes ni después) con estas claves:
{
  "titulo_puesto": "puesto o cargo que se busca",
  "empresa": "nombre de la empresa que publica la oferta",
  "localidad": "ciudad, barrio o zona donde se trabaja",
  "descripcion": "descripción breve del empleo o empresa (quién busca, contexto)",
  "tareas": "principales tareas o funciones del puesto, una por línea con viñetas",
  "requisitos": "requisitos excluyentes o deseables, uno por línea con viñetas",
  "info_extra": "cualquier otro dato visible (horario, sueldo, experiencia, beneficios, tipo de contrato, etc.)",
  "como_postularse": "cómo se debe postularse (email, teléfono, web, link, presencial, etc.)",
  "fuente": "URL de origen si es visible (LinkedIn, zona de trabajo, portal, etc.)"
}

Ejemplo de salida esperada:
{"titulo_puesto":"Auxiliar de Producción","empresa":"Sofía","localidad":"General Güemes, Salta","descripcion":"Sofía se encuentra en la búsqueda de un Auxiliar de Producción para sumarse a su equipo en la planta de General Güemes. La posición está orientada a estudiantes avanzados o profesionales que brinden soporte en la coordinación operativa, el control de calidad, la seguridad laboral y el seguimiento documental del área.","tareas":"• Asistir al Gestor de Fábrica en la coordinación y seguimiento de las actividades de producción.\n• Verificar el cumplimiento de las normas de BPM.\n• Controlar el uso de EPP y promover las normas de prevención de riesgos laborales.\n• Reportar necesidades de mantenimiento detectadas en los procesos productivos.\n• Controlar la documentación del área.","requisitos":"• Estudiante avanzado o graduado en Ingeniería Industrial, en Alimentos, Agronómica o carreras afines.\n• Manejo intermedio o avanzado de Excel y dominio de herramientas informáticas.\n• Disponibilidad para trabajar de forma presencial en General Güemes.","info_extra":"","como_postularse":"Enviá tu CV a avicolasofia21@gmail.com con el asunto: Aux. Producción","fuente":"https://www.linkedin.com/feed/"}
PROMPT;

        $payload = [
            'model'    => $model,
            'messages' => [
                [
                    'role' => 'user',
                    'content' => [
                        ['type' => 'text', 'text' => $prompt],
                        ['type' => 'image_url', 'image_url' => ['url' => $dataUri]],
                    ],
                ],
            ],
            'temperature' => 0.1,
            'max_tokens'  => 1000,
        ];

        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($jsonPayload === false) {
            return ['success' => false, 'data' => null, 'error' => 'Error codificando el payload'];
        }

        $resultado = $this->requestWithRetry($payload);
        if (!$resultado['success']) {
            return $resultado;
        }

        $data = $resultado['data'];

        // Normalizar claves esperadas
        $normalizado = [
            'titulo_puesto'  => $data['titulo_puesto']  ?? '',
            'empresa'        => $data['empresa']        ?? '',
            'localidad'      => $data['localidad']      ?? '',
            'descripcion'    => $data['descripcion']    ?? '',
            'tareas'         => $data['tareas']         ?? '',
            'requisitos'     => $data['requisitos']     ?? '',
            'info_extra'     => $data['info_extra']     ?? '',
            'como_postularse'=> $data['como_postularse'] ?? '',
            'fuente'         => $data['fuente']         ?? '',
        ];

        return ['success' => true, 'data' => $normalizado, 'error' => null];
    }

    /**
     * Redacta SOLO el artículo SEO para el blog a partir de los datos de la oferta.
     *
     * @param array $oferta Datos de la oferta laboral
     * @return array{success: bool, data: array|null, error: string|null}
     */
    public function redactarArticuloBlog(array $oferta, string $model = OPENROUTER_MODEL_TEXT): array
    {
        $prompt = ajustes_prompt_completo('blog', $oferta);

        return $this->solicitarJson($prompt, $model, 2200, 0.3);
    }

    /**
     * Redacta SOLO la copia para una red social (Facebook, Instagram o LinkedIn).
     * Nunca incluye datos de postulación ni contacto: solo resumen + localidad + CTA al blog.
     *
     * @param array  $oferta     Datos de la oferta laboral
     * @param string $plataforma facebook | instagram | linkedin | facebook_historia | instagram_historia
     * @param string $urlBlog    URL del artículo en el blog o placeholder [ENLACE_AL_BLOG]
     * @return array{success: bool, data: array|null, error: string|null}
     */
    public function redactarCopiaRed(array $oferta, string $plataforma, string $urlBlog = '[ENLACE_AL_BLOG]', string $model = OPENROUTER_MODEL_TEXT): array
    {
        $canalesRed = ['facebook', 'instagram', 'linkedin', 'facebook_historia', 'instagram_historia'];
        $canal = in_array($plataforma, $canalesRed, true) ? $plataforma : 'facebook';
        $prompt = ajustes_prompt_completo($canal, $oferta, $urlBlog);

        return $this->solicitarJson($prompt, $model, 900, 0.4);
    }

    /**
     * Envía un prompt de texto a OpenRouter y devuelve el JSON parseado.
     * Con reintentos exponenciales + jitter para rate limits (429) y errores 5xx.
     *
     * @return array{success: bool, data: array|null, error: string|null}
     */
    private function solicitarJson(string $prompt, string $model, int $maxTokens = 2000, float $temperature = 0.3): array
    {
        $payload = [
            'model'    => $model,
            'messages' => [
                ['role' => 'user', 'content' => $prompt],
            ],
            'temperature' => $temperature,
            'max_tokens'  => $maxTokens,
        ];

        return $this->requestWithRetry($payload);
    }

    /**
     * Ejecuta la petición HTTP con reintentos (exponential backoff + jitter).
     * Reintenta en: 429 (rate limit), 500-599 (server errors), timeout de red.
     *
     * @param array $payload Payload ya codificado como array (se hará json_encode interno)
     * @return array{success: bool, data: array|null, error: string|null}
     */
    private function requestWithRetry(array $payload): array
    {
        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($jsonPayload === false) {
            return ['success' => false, 'data' => null, 'error' => 'Error codificando el payload'];
        }

        $maxRetries = 3;
        $baseDelayMs = 1500; // 1.5s base
        $maxDelayMs = 10000; // cap 10s
        $attempt = 0;

        while (true) {
            $attempt++;

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $this->baseUrl . '/chat/completions',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $jsonPayload,
                CURLOPT_TIMEOUT        => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_HTTPHEADER     => [
                    'Authorization: Bearer ' . $this->apiKey,
                    'Content-Type: application/json',
                    'HTTP-Referer: ' . APP_URL,
                    'X-Title: Autopub Ofertas Laborales',
                ],
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            // Error de red/timeout → reintentar
            if ($response === false) {
                if ($attempt <= $maxRetries && $this->isRetriableCurlError($curlError)) {
                    $this->sleepWithJitter($attempt, $baseDelayMs, $maxDelayMs);
                    continue;
                }
                return ['success' => false, 'data' => null, 'error' => 'Error de cURL: ' . $curlError];
            }

            // HTTP 200 → procesar respuesta
            if ($httpCode === 200) {
                return $this->parseResponse($response);
            }

            // Rate limit (429) o errores 5xx → reintentar
            if ($attempt <= $maxRetries && ($httpCode === 429 || ($httpCode >= 500 && $httpCode < 600))) {
                // Si viene header Retry-After, usarlo (segundos)
                $retryAfter = $this->extractRetryAfter($response);
                if ($retryAfter > 0) {
                    usleep($retryAfter * 1000000);
                } else {
                    $this->sleepWithJitter($attempt, $baseDelayMs, $maxDelayMs);
                }
                continue;
            }

            // Otros HTTP error → no reintentar
            return ['success' => false, 'data' => null, 'error' => "OpenRouter respondió HTTP $httpCode: $response"];
        }
    }

    /**
     * Parsea la respuesta JSON de OpenRouter y extrae el contenido.
     */
    private function parseResponse(string $response): array
    {
        $decoded = json_decode($response, true);
        if ($decoded === null || !isset($decoded['choices'][0]['message']['content'])) {
            return ['success' => false, 'data' => null, 'error' => 'Respuesta inesperada de OpenRouter: ' . $response];
        }

        $content = trim((string)$decoded['choices'][0]['message']['content']);
        $data = $this->decodificarJsonIa($content);
        if (!is_array($data)) {
            return ['success' => false, 'data' => null, 'error' => 'La IA no devolvió JSON válido: ' . $content];
        }

        return ['success' => true, 'data' => $data, 'error' => null];
    }

    /**
     * Interpreta el JSON devuelto por la IA tolerando los formatos habituales:
     * bloques markdown ```json, texto antes/después, BOM y saltos de línea o
     * tabulaciones literales dentro de los strings (JSON inválido según RFC,
     * frecuente en algunos modelos de visión).
     */
    private function decodificarJsonIa(string $content): ?array
    {
        $content = ltrim($content, "\xEF\xBB\xBF \t\r\n");
        $content = preg_replace('/^```(?:json)?\s*/i', '', $content);
        $content = preg_replace('/\s*```$/i', '', (string)$content);
        $content = trim((string)$content);

        $data = json_decode($content, true);
        if (is_array($data)) {
            return $data;
        }

        // Recortar texto que la IA agregue antes o después del objeto/array JSON
        $inicio = null;
        $fin = null;
        foreach (['{' => '}', '[' => ']'] as $abre => $cierra) {
            $pos = strpos($content, $abre);
            if ($pos !== false && ($inicio === null || $pos < $inicio)) {
                $inicio = $pos;
                $fin = strrpos($content, $cierra);
            }
        }
        if ($inicio === null || $fin === false || $fin < $inicio) {
            return null;
        }

        $candidato = substr($content, $inicio, $fin - $inicio + 1);
        $data = json_decode($candidato, true);
        if (is_array($data)) {
            return $data;
        }

        // Escapar controles literales dentro de strings y quitar comas finales
        $candidato = $this->escaparControlesEnStringsJson($candidato);
        $candidato = $this->quitarComasFinalesJson($candidato);
        $data = json_decode($candidato, true);
        if (is_array($data)) {
            return $data;
        }

        // Último intento: sustituir UTF-8 inválido
        $data = json_decode($candidato, true, 512, JSON_INVALID_UTF8_SUBSTITUTE);
        return is_array($data) ? $data : null;
    }

    /**
     * Convierte saltos de línea, tabs y otros caracteres de control literales
     * dentro de strings JSON en sus escapes válidos (\n, \t, \u00XX).
     */
    private function escaparControlesEnStringsJson(string $json): string
    {
        $salida = '';
        $enString = false;
        $escapado = false;
        $largo = strlen($json);
        for ($i = 0; $i < $largo; $i++) {
            $c = $json[$i];
            if ($enString) {
                if ($escapado) {
                    $escapado = false;
                    $salida .= $c;
                    continue;
                }
                if ($c === '\\') {
                    $escapado = true;
                    $salida .= $c;
                    continue;
                }
                if ($c === '"') {
                    $enString = false;
                    $salida .= $c;
                    continue;
                }
                $ord = ord($c);
                if ($ord < 0x20) {
                    if ($c === "\n") {
                        $salida .= '\\n';
                    } elseif ($c === "\r") {
                        if ($i + 1 < $largo && $json[$i + 1] === "\n") {
                            $i++;
                        }
                        $salida .= '\\n';
                    } elseif ($c === "\t") {
                        $salida .= '\\t';
                    } else {
                        $salida .= sprintf('\\u%04x', $ord);
                    }
                    continue;
                }
                $salida .= $c;
            } else {
                if ($c === '"') {
                    $enString = true;
                }
                $salida .= $c;
            }
        }
        return $salida;
    }

    /**
     * Quita comas antes de "}" o "]" (fuera de strings), otro error común de la IA.
     */
    private function quitarComasFinalesJson(string $json): string
    {
        $salida = '';
        $enString = false;
        $escapado = false;
        $largo = strlen($json);
        for ($i = 0; $i < $largo; $i++) {
            $c = $json[$i];
            if ($enString) {
                if ($escapado) {
                    $escapado = false;
                } elseif ($c === '\\') {
                    $escapado = true;
                } elseif ($c === '"') {
                    $enString = false;
                }
                $salida .= $c;
                continue;
            }
            if ($c === '"') {
                $enString = true;
                $salida .= $c;
                continue;
            }
            if ($c === ',') {
                $j = $i + 1;
                while ($j < $largo && ctype_space($json[$j])) {
                    $j++;
                }
                if ($j < $largo && ($json[$j] === '}' || $json[$j] === ']')) {
                    continue;
                }
            }
            $salida .= $c;
        }
        return $salida;
    }

    /**
     * Determina si un error de cURL es reintentable (timeout, conexión, DNS, etc.)
     */
    private function isRetriableCurlError(string $curlError): bool
    {
        if ($curlError === '') return false;
        $retriableCodes = [CURLE_OPERATION_TIMEOUTED, CURLE_COULDNT_CONNECT, CURLE_COULDNT_RESOLVE_HOST, CURLE_RECV_ERROR, CURLE_SEND_ERROR, CURLE_SSL_CONNECT_ERROR];
        // curl_errno no disponible aquí; usamos string matching
        $retriableStrings = ['timeout', 'connection timed out', 'could not resolve', 'connection refused', 'network is unreachable', 'ssl connect error'];
        $lower = strtolower($curlError);
        foreach ($retriableStrings as $s) {
            if (str_contains($lower, $s)) return true;
        }
        return false;
    }

    /**
     * Extrae segundos del header Retry-After si viene en el body (OpenRouter a veces lo incluye en JSON error).
     */
    private function extractRetryAfter(string $response): int
    {
        $decoded = json_decode($response, true);
        if ($decoded && isset($decoded['error']['metadata']['retry_after'])) {
            return (int)$decoded['error']['metadata']['retry_after'];
        }
        // También buscar en headers si los tuviéramos (no están en $response)
        return 0;
    }

    /**
     * Sleep exponencial con jitter: base * 2^(attempt-1) + random(0-250ms), cap al maxDelayMs.
     */
    private function sleepWithJitter(int $attempt, int $baseDelayMs, int $maxDelayMs): void
    {
        $delay = min($baseDelayMs * (1 << ($attempt - 1)), $maxDelayMs);
        $jitter = random_int(0, 250);
        usleep(($delay + $jitter) * 1000);
    }

    /**
     * Redacta el artículo del blog y las copias para las 3 redes.
     * Hace una llamada por canal para respetar el prompt configurado
     * en Administración → Prompts de IA.
     *
     * @param array  $oferta  Datos de la oferta laboral
     * @param string $urlBlog URL del artículo publicado (para enlazar desde redes)
     * @return array{success: bool, data: array|null, error: string|null, errores: array<string, string>}
     */
    public function redactarTodo(array $oferta, string $urlBlog = '[ENLACE_AL_BLOG]', string $model = OPENROUTER_MODEL_TEXT): array
    {
        $blog = $this->redactarArticuloBlog($oferta, $model);

        $redes = [];
        $errores = [];
        foreach (['facebook', 'instagram', 'linkedin'] as $plataforma) {
            $resultado = $this->redactarCopiaRed($oferta, $plataforma, $urlBlog, $model);
            $texto = $resultado['success']
                ? trim((string)($resultado['data']['copia_redes'] ?? ''))
                : '';

            if ($texto !== '') {
                $redes[$plataforma] = $texto;
            } else {
                $errores[$plataforma] = (string)($resultado['error'] ?? 'La IA no devolvió texto');
            }
        }

        return [
            'success' => (bool)$blog['success'],
            'data'    => [
                'blog'  => $blog['data'],
                'redes' => $redes,
            ],
            'error'   => $blog['error'] ?? null,
            'errores' => $errores,
        ];
    }

    /**
     * (Legacy) Redacta el artículo del blog y una copia de redes en dos llamadas.
     * Se mantiene para generar.php. La UI actual usa redactarTodo().
     *
     * @param array $oferta Datos de la oferta laboral
     * @param string $urlBlog URL del artículo publicado (para enlazar desde redes)
     * @return array{success: bool, data: array|null, error: string|null}
     */
    public function redactarContenido(array $oferta, string $urlBlog = '', string $model = OPENROUTER_MODEL_TEXT): array
    {
        $blog = $this->redactarArticuloBlog($oferta, $model);
        if (!$blog['success'] || !is_array($blog['data'])) {
            return ['success' => false, 'data' => null, 'error' => $blog['error'] ?? 'Error generando el artículo'];
        }

        $red = $this->redactarCopiaRed($oferta, 'facebook', $urlBlog !== '' ? $urlBlog : '[ENLACE_AL_BLOG]', $model);

        $data = $blog['data'];
        $data['copia_redes'] = $red['success']
            ? trim((string)($red['data']['copia_redes'] ?? ''))
            : '';

        return ['success' => true, 'data' => $data, 'error' => null];
    }
}
