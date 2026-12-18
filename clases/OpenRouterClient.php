<?php
// ============================================
// Autopub - Cliente OpenRouter (Visión + Texto)
// Envía imágenes y texto a OpenRouter, obtiene JSON estructurado
// ============================================

declare(strict_types=1);

require_once __DIR__ . '/../config.php';

class OpenRouterClient
{
    private string $apiKey;
    private string $baseUrl;
    private int $timeout;

    public function __construct(
        string $apiKey = OPENROUTER_API_KEY,
        string $baseUrl = OPENROUTER_BASE_URL,
        int $timeout = 60
    ) {
        $this->apiKey  = $apiKey;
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
  "localidad": "ciudad, barrio o zona donde se trabaja",
  "descripcion": "descripción breve del empleo o empresa",
  "tareas": "principales tareas o funciones del puesto",
  "requisitos": "requisitos excluyentes o deseables",
  "info_extra": "cualquier otro dato visible (horario, sueldo, experiencia, beneficios, etc.)",
  "como_postularse": "cómo se debe postularse (email, teléfono, web, presencial, etc.)"
}

Ejemplo de salida esperada:
{"titulo_puesto":"Vendedor","localidad":"Capital Federal","descripcion":"Empresa de retail busca vendedor","tareas":"Atención al cliente, reposición, caja","requisitos":"Secundario completo, experiencia en retail","info_extra":"Turnos rotativos, sueldo a convenir","como_postularse":"Enviar CV a rrhh@empresa.com"}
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

        if ($response === false) {
            return ['success' => false, 'data' => null, 'error' => 'Error de cURL: ' . $curlError];
        }

        if ($httpCode !== 200) {
            return ['success' => false, 'data' => null, 'error' => "OpenRouter respondió HTTP $httpCode: $response"];
        }

        $decoded = json_decode($response, true);
        if ($decoded === null || !isset($decoded['choices'][0]['message']['content'])) {
            return ['success' => false, 'data' => null, 'error' => 'Respuesta inesperada de OpenRouter: ' . $response];
        }

        $content = trim($decoded['choices'][0]['message']['content']);

        // Remover posibles bloques de markdown ```json ... ```
        $content = preg_replace('/^```(?:json)?\s*/i', '', $content);
        $content = preg_replace('/\s*```$/i', '', $content);
        $content = trim($content);

        $data = json_decode($content, true);
        if ($data === null) {
            return ['success' => false, 'data' => null, 'error' => 'La IA no devolvió JSON válido: ' . $content];
        }

        // Normalizar claves esperadas
        $normalizado = [
            'titulo_puesto'  => $data['titulo_puesto']  ?? '',
            'localidad'      => $data['localidad']      ?? '',
            'descripcion'    => $data['descripcion']    ?? '',
            'tareas'         => $data['tareas']         ?? '',
            'requisitos'     => $data['requisitos']     ?? '',
            'info_extra'     => $data['info_extra']     ?? '',
            'como_postularse'=> $data['como_postularse'] ?? '',
        ];

        return ['success' => true, 'data' => $normalizado, 'error' => null];
    }

    /**
     * Redacta el artículo SEO para el blog y la copia para redes sociales.
     * Usa el modelo de texto (no visión).
     *
     * @param array $oferta Datos de la oferta laboral
     * @param string $urlBlog URL del artículo publicado (para enlazar desde redes)
     * @return array{success: bool, data: array|null, error: string|null}
     */
    public function redactarContenido(array $oferta, string $urlBlog = '', string $model = OPENROUTER_MODEL_TEXT): array
    {
        $prompt = <<<PROMPT
Sos un redactor SEO especializado en ofertas laborales para blogs.
Con los siguientes datos de una oferta laboral, redactá:

1) TÍTULO SEO para el blog (máx. 60 caracteres, incluir puesto y localidad)
2) RESUMEN SEO (máx. 160 caracteres, para meta descripción)
3) ETIQUETAS (5-8 etiquetas separadas por comas)
4) CONTENIDO HTML del artículo (usar <h1>, <h2>, <p>, <ul>, <li>; no usar <script>, <iframe> ni formularios)
5) COPIA PARA REDES SOCIALES: resumen atractivo del puesto + localidad + el enlace al blog escribiendo EXACTAMENTE $urlBlog (en texto plano, sin agregar corchetes ni formato markdown)
   IMPORTANTE: la copia para redes NO debe incluir cómo postularse ni datos de contacto. El objetivo es que la persona entre al blog para ver eso.

Datos de la oferta (solo usar lo que está aquí, no inventar):
- Puesto: {$oferta['titulo_puesto']}
- Localidad: {$oferta['localidad']}
- Descripción: {$oferta['descripcion']}
- Tareas: {$oferta['tareas']}
- Requisitos: {$oferta['requisitos']}
- Info extra: {$oferta['info_extra']}
- Cómo postularse: {$oferta['como_postularse']}

Respondé EXCLUSIVAMENTE JSON válido con claves: titulo_seo, resumen_seo, etiquetas, contenido_html, copia_redes
PROMPT;

        $payload = [
            'model'    => $model,
            'messages' => [
                ['role' => 'user', 'content' => $prompt],
            ],
            'temperature' => 0.3,
            'max_tokens'  => 2000,
        ];

        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($jsonPayload === false) {
            return ['success' => false, 'data' => null, 'error' => 'Error codificando el payload'];
        }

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

        if ($response === false) {
            return ['success' => false, 'data' => null, 'error' => 'Error de cURL: ' . $curlError];
        }

        if ($httpCode !== 200) {
            return ['success' => false, 'data' => null, 'error' => "OpenRouter respondió HTTP $httpCode: $response"];
        }

        $decoded = json_decode($response, true);
        if ($decoded === null || !isset($decoded['choices'][0]['message']['content'])) {
            return ['success' => false, 'data' => null, 'error' => 'Respuesta inesperada de OpenRouter: ' . $response];
        }

        $content = trim($decoded['choices'][0]['message']['content']);
        $content = preg_replace('/^```(?:json)?\s*/i', '', $content);
        $content = preg_replace('/\s*```$/i', '', $content);
        $content = trim($content);

        $data = json_decode($content, true);
        if ($data === null) {
            return ['success' => false, 'data' => null, 'error' => 'La IA no devolvió JSON válido: ' . $content];
        }

        return ['success' => true, 'data' => $data, 'error' => null];
    }
}
