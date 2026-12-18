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
        $empresa         = (string)($oferta['empresa'] ?? '');
        $tituloPuesto    = (string)($oferta['titulo_puesto'] ?? '');
        $localidad       = (string)($oferta['localidad'] ?? '');
        $descripcion     = (string)($oferta['descripcion'] ?? '');
        $tareas          = (string)($oferta['tareas'] ?? '');
        $requisitos      = (string)($oferta['requisitos'] ?? '');
        $infoExtra       = (string)($oferta['info_extra'] ?? '');
        $comoPostularse  = (string)($oferta['como_postularse'] ?? '');
        $fuente          = (string)($oferta['fuente'] ?? '');

        $prompt = <<<PROMPT
Sos un redactor SEO especializado en ofertas laborales para blogs.
Con los siguientes datos de una oferta laboral, redactá el ARTÍCULO COMPLETO PARA EL BLOG en HTML.

Estructura OBLIGATORIA con estas secciones en orden:
1. <h1>Título del post</h1> — Formato: "{Empresa} busca {Puesto} en {Localidad}: conocé cómo postularte aquí"
2. <h2>Descripción</h2> + párrafo(s) narrativos sobre la empresa y el rol
3. <h2>Puesto vacante</h2> + <p>Nombre exacto del puesto</p>
4. <h2>Localidad</h2> + <p>Ciudad, provincia</p>
5. <h2>Principales funciones</h2> + <ul><li>Cada función en su li (sin viñetas extra, solo el texto)</li></ul>
6. <h2>Requisitos</h2> + <ul><li>Cada requisito en su li</li></ul>
7. <h2>Cómo postularte</h2> + <p>Instrucciones exactas (email, link, etc.)</p>
8. <h2>Fuente</h2> + <p><a href="URL" target="_blank" rel="noopener">URL</a></p>

Reglas:
- Usar SOLO etiquetas HTML permitidas: h1, h2, p, ul, li, a, strong, em
- NO usar style, class, div, span, script, iframe, form
- El título <h1> debe incluir empresa, puesto y localidad. Si Empresa está vacía, redactalo sin inventar empresa.
- Las funciones y requisitos: cada ítem en su <li> SIN viñetas previas (•, -, *)
- En "Fuente": si hay URL, poner enlace; si no, texto "No especificada"
- Usá SOLO los datos provistos; NO inventes requisitos, tareas, contacto ni fechas.

===========================================
DATOS DE LA OFERTA (usar solo esto, no inventar):
- Empresa: {$empresa}
- Puesto: {$tituloPuesto}
- Localidad: {$localidad}
- Descripción: {$descripcion}
- Tareas: {$tareas}
- Requisitos: {$requisitos}
- Info extra: {$infoExtra}
- Cómo postularse: {$comoPostularse}
- Fuente: {$fuente}

===========================================
RESPUESTA: EXCLUSIVAMENTE JSON VÁLIDO con claves:
{
  "titulo_seo": "Título para SEO (máx 60 chars, para <title>)",
  "resumen_seo": "Meta description (máx 160 chars)",
  "etiquetas": "tag1, tag2, tag3, tag4, tag5, tag6",
  "contenido_html": "HTML completo del artículo con las 8 secciones"
}
PROMPT;

        return $this->solicitarJson($prompt, $model, 2200, 0.3);
    }

    /**
     * Redacta SOLO la copia para una red social (Facebook, Instagram o LinkedIn).
     * Nunca incluye datos de postulación ni contacto: solo resumen + localidad + CTA al blog.
     *
     * @param array  $oferta     Datos de la oferta laboral
     * @param string $plataforma facebook | instagram | linkedin
     * @param string $urlBlog    URL del artículo en el blog o placeholder [ENLACE_AL_BLOG]
     * @return array{success: bool, data: array|null, error: string|null}
     */
    public function redactarCopiaRed(array $oferta, string $plataforma, string $urlBlog = '[ENLACE_AL_BLOG]', string $model = OPENROUTER_MODEL_TEXT): array
    {
        $empresa        = (string)($oferta['empresa'] ?? '');
        $tituloPuesto   = (string)($oferta['titulo_puesto'] ?? '');
        $localidad      = (string)($oferta['localidad'] ?? '');
        $descripcion    = (string)($oferta['descripcion'] ?? '');
        $tareas         = (string)($oferta['tareas'] ?? '');
        $requisitos     = (string)($oferta['requisitos'] ?? '');
        $infoExtra      = (string)($oferta['info_extra'] ?? '');
        $comoPostularse = (string)($oferta['como_postularse'] ?? '');
        $fuente         = (string)($oferta['fuente'] ?? '');

        $plataformas = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn'];
        $plataformaLabel = $plataformas[$plataforma] ?? ucfirst($plataforma);

        $prompt = <<<PROMPT
Sos un redactor de contenido para redes sociales especializado en ofertas laborales.
Generá UNA publicación para {$plataformaLabel} usando SOLO los datos de la oferta.

Formato EXACTO:
🚨 ¡OPORTUNIDAD LABORAL EN {LOCALIDAD EN MAYÚSCULAS}! 📍

{Empresa} busca un {Puesto} para sumarse a su equipo en {localidad}. {Descripción breve atractiva 1-2 líneas}. ¡Esta propuesta es para vos! Conocé cómo postularte ingresando al siguiente enlace 👇

{$urlBlog}

#Hashtag1 #Hashtag2 #Hashtag3 #Hashtag4 #Hashtag5

Reglas:
- EMOCIÓN: emoji al inicio (🚨) y emoji de ubicación (📍)
- Localidad en MAYÚSCULAS en el titular
- Mencionar empresa + puesto + localidad en la primera frase. Si Empresa está vacía, redactá sin inventar empresa.
- Resumen atractivo 1-2 líneas (NO listar funciones/requisitos completos)
- CTA fijo: "Conocé cómo postularte ingresando al siguiente enlace 👇"
- URL del blog: escribir EXACTAMENTE {$urlBlog}
- Hashtags: 5-7 etiquetas relevantes (empleo, localidad, rubro, etc.) SIN espacios, con #
- Adaptá el tono a {$plataformaLabel}, manteniendo el formato exacto
- NUNCA incluir email, teléfono, cómo postularse, ni datos de contacto
- NUNCA mostrar instrucciones de postulación ni mencionar "postulate al correo"

===========================================
DATOS DE LA OFERTA (usar solo esto, no inventar):
- Empresa: {$empresa}
- Puesto: {$tituloPuesto}
- Localidad: {$localidad}
- Descripción: {$descripcion}
- Tareas: {$tareas}
- Requisitos: {$requisitos}
- Info extra: {$infoExtra}
- Cómo postularse: {$comoPostularse}
- Fuente: {$fuente}

===========================================
RESPUESTA: EXCLUSIVAMENTE JSON VÁLIDO con la clave:
{
  "copia_redes": "Texto plano exacto para la publicación en {$plataformaLabel}"
}
PROMPT;

        return $this->solicitarJson($prompt, $model, 800, 0.4);
    }

    /**
     * Envía un prompt de texto a OpenRouter y devuelve el JSON parseado.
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

        $content = trim((string)$decoded['choices'][0]['message']['content']);
        $content = preg_replace('/^```(?:json)?\s*/i', '', $content);
        $content = preg_replace('/\s*```$/i', '', $content);
        $content = trim((string)$content);

        $data = json_decode($content, true);
        if (!is_array($data)) {
            return ['success' => false, 'data' => null, 'error' => 'La IA no devolvió JSON válido: ' . $content];
        }

        return ['success' => true, 'data' => $data, 'error' => null];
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
        $empresa = $oferta['empresa'] ?? '';
        $fuente  = $oferta['fuente'] ?? '';

        $prompt = <<<PROMPT
Sos un redactor SEO especializado en ofertas laborales para blogs.
Con los siguientes datos de una oferta laboral, redactá DOS piezas:

===========================================
PIEZA 1 — ARTÍCULO PARA BLOG (HTML)
===========================================
Estructura OBLIGATORIA con estas secciones en orden:
1. <h1>Título del post</h1> — Formato: "{Empresa} busca {Puesto} en {Localidad}: conocé cómo postularte aquí"
2. <h2>Descripción</h2> + párrafo(s) narrativos sobre la empresa y el rol
3. <h2>Puesto vacante</h2> + <p>Nombre exacto del puesto</p>
4. <h2>Localidad</h2> + <p>Ciudad, provincia</p>
5. <h2>Principales funciones</h2> + <ul><li>Cada función en su li (sin viñetas extra, solo el texto)</li></ul>
6. <h2>Requisitos</h2> + <ul><li>Cada requisito en su li</li></ul>
7. <h2>Cómo postularte</h2> + <p>Instrucciones exactas (email, link, etc.)</p>
8. <h2>Fuente</h2> + <p><a href="URL" target="_blank" rel="noopener">URL</a></p>

Reglas:
- Usar SOLO etiquetas HTML permitidas: h1, h2, p, ul, li, a, strong, em
- NO usar style, class, div, span, script, iframe, form
- El título <h1> debe incluir empresa, puesto y localidad
- Las funciones y requisitos: cada ítem en su <li> SIN viñetas previas (•, -, *)
- En "Fuente": si hay URL, poner enlace; si no, texto "No especificada"

===========================================
PIEZA 2 — COPIA PARA REDES SOCIALES (texto plano)
===========================================
Formato EXACTO:
🚨 ¡OPORTUNIDAD LABORAL EN {LOCALIDAD EN MAYÚSCULAS}! 📍

{Empresa} busca un {Puesto} para sumarse a su equipo en {localidad}. {Descripción breve atractiva 1-2 líneas}. ¡Esta propuesta es para vos! Conocé cómo postularte ingresando al siguiente enlace 👇

{URL_BLOG}

#Hashtag1 #Hashtag2 #Hashtag3 #Hashtag4 #Hashtag5

Reglas redes:
- EMOCIÓN: emoji al inicio (🚨) y emoji de ubicación (📍)
- Localidad en MAYÚSCULAS en el titular
- Mencionar empresa + puesto + localidad en la primera frase
- Resumen atractivo 1-2 líneas (NO listar funciones/requisitos completos)
- CTA fijo: "Conocé cómo postularte ingresando al siguiente enlace 👇"
- URL del blog: escribir EXACTAMENTE $urlBlog (placeholder que se reemplazará)
- Hashtags: 5-7 etiquetas relevantes (empleo, localidad, rubro, etc.) SIN espacios, con #
- NUNCA incluir email, teléfono, cómo postularse, ni datos de contacto

===========================================
DATOS DE LA OFERTA (usar solo esto, no inventar):
- Empresa: {$empresa}
- Puesto: {$oferta['titulo_puesto']}
- Localidad: {$oferta['localidad']}
- Descripción: {$oferta['descripcion']}
- Tareas: {$oferta['tareas']}
- Requisitos: {$oferta['requisitos']}
- Info extra: {$oferta['info_extra']}
- Cómo postularse: {$oferta['como_postularse']}
- Fuente: {$fuente}

===========================================
RESPUESTA: EXCLUSIVAMENTE JSON VÁLIDO con claves:
{
  "titulo_seo": "Título para SEO (máx 60 chars, para <title>)",
  "resumen_seo": "Meta description (máx 160 chars)",
  "etiquetas": "tag1, tag2, tag3, tag4, tag5, tag6",
  "contenido_html": "HTML completo del artículo con las 8 secciones",
  "copia_redes": "Texto plano exacto para redes sociales"
}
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
