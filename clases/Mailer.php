<?php
// ============================================
// Autopub - Clase Mailer (SMTP directo)
// Envío de correos HTML con adjuntos, sin depender de composer
// Diseñado para hosting compartido (Hostinger)
// ============================================

declare(strict_types=1);

// Bloquear el acceso directo por web a este archivo (solo se incluye desde otras páginas).
if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../config.php';

class Mailer
{
    private string $host;
    private int $port;
    private string $user;
    private string $pass;
    private string $secure;
    private int $timeout;

    public function __construct()
    {
        $this->host    = SMTP_HOST;
        $this->port    = SMTP_PORT;
        $this->user    = SMTP_USER;
        $this->pass    = SMTP_PASS;
        $this->secure  = SMTP_SECURE; // 'ssl', 'tls' o ''
        $this->timeout = 30;
    }

    /**
     * Envía un correo HTML con opcional adjunto.
     *
     * @param string $to      Destinatario
     * @param string $subject Asunto
     * @param string $html    Cuerpo HTML
     * @param array  $adjuntos Archivos adjuntos: [['ruta'=>'...', 'nombre'=>'...', 'mime'=>'...'], ...]
     * @return array{success: bool, error: string|null, response: string|null}
     */
    public function enviar(string $to, string $subject, string $html, array $adjuntos = []): array
    {
        if ($this->host === '' || $this->user === '' || $this->pass === '') {
            return ['success' => false, 'error' => 'SMTP no configurado (Administración → SMTP)', 'response' => null];
        }
        if ($to === '') {
            return ['success' => false, 'error' => 'Destinatario (BLOGGER_EMAIL_SECRETO) vacío (Administración → SMTP)', 'response' => null];
        }

        $boundary = '=_autopub_' . md5(uniqid((string)mt_rand(), true));
        $asuntoCodificado = $this->codificarAsunto($subject);
        $from = $this->user;

        $headers  = "Date: " . date('r') . "\r\n";
        $headers .= "Message-ID: <" . md5(uniqid((string)mt_rand(), true)) . "@" . $this->dominioDe($from) . ">\r\n";
        $headers .= "From: <{$from}>\r\n";
        $headers .= "To: <{$to}>\r\n";
        $headers .= "Reply-To: <{$from}>\r\n";
        $headers .= "Subject: {$asuntoCodificado}\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "X-Mailer: Autopub/1.0\r\n";
        $headers .= "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n";

        // Cuerpo HTML en base64 para que UTF-8 viaje intacto (tildes, ñ, emojis)
        $cuerpo  = "--{$boundary}\r\n";
        $cuerpo .= "Content-Type: text/html; charset=UTF-8\r\n";
        $cuerpo .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $cuerpo .= chunk_split(base64_encode($html), 76, "\r\n");
        $cuerpo .= "\r\n";

        // Adjuntos
        foreach ($adjuntos as $adj) {
            if (!file_exists($adj['ruta'])) {
                continue;
            }
            $contenido = file_get_contents($adj['ruta']);
            if ($contenido === false) {
                continue;
            }
            $contenidoBase64 = chunk_split(base64_encode($contenido), 76, "\r\n");
            $mime = $adj['mime'] ?? (function_exists('mime_content_type') ? mime_content_type($adj['ruta']) : 'application/octet-stream');
            $nombre = $adj['nombre'] ?? basename($adj['ruta']);

            $cuerpo .= "--{$boundary}\r\n";
            $cuerpo .= "Content-Type: {$mime}; name=\"{$nombre}\"\r\n";
            $cuerpo .= "Content-Transfer-Encoding: base64\r\n";
            $cuerpo .= "Content-Disposition: attachment; filename=\"{$nombre}\"\r\n\r\n";
            $cuerpo .= $contenidoBase64 . "\r\n";
        }

        $cuerpo .= "--{$boundary}--\r\n";

        // Enviar por SMTP
        return $this->enviarSmtp($to, $headers, $cuerpo);
    }

    private function codificarAsunto(string $subject): string
    {
        if (preg_match('/^[\x20-\x7E]*$/', $subject)) {
            return $subject;
        }
        if (function_exists('mb_encode_mimeheader')) {
            return mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n");
        }
        return '=?UTF-8?B?' . base64_encode($subject) . '?=';
    }

    private function dominioDe(string $email): string
    {
        $pos = strrpos($email, '@');
        $dominio = $pos === false ? 'localhost' : substr($email, $pos + 1);
        return $dominio !== '' ? $dominio : 'localhost';
    }

    private function enviarSmtp(string $to, string $headers, string $cuerpo): array
    {
        // Determinar prefijo de conexión
        $proto = ($this->secure === 'ssl') ? 'ssl://' : 'tcp://';

        $conexion = @fsockopen($proto . $this->host, $this->port, $errno, $errstr, $this->timeout);
        if (!$conexion) {
            return ['success' => false, 'error' => "No se pudo conectar al SMTP ({$proto}{$this->host}:{$this->port}): {$errstr} ({$errno})", 'response' => null];
        }

        stream_set_timeout($conexion, $this->timeout);

        try {
            // Saludo del servidor
            $respuesta = $this->esperar($conexion, [220], 'saludo');

            // EHLO
            $this->comando($conexion, "EHLO localhost\r\n", [250], 'EHLO');

            // STARTTLS si se pide
            if ($this->secure === 'tls') {
                $this->comando($conexion, "STARTTLS\r\n", [220], 'STARTTLS');
                $ok = @stream_socket_enable_crypto($conexion, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if ($ok !== true) {
                    throw new RuntimeException('No se pudo iniciar TLS con el servidor SMTP');
                }
                $this->comando($conexion, "EHLO localhost\r\n", [250], 'EHLO tras TLS');
            }

            // Autenticación LOGIN
            $this->comando($conexion, "AUTH LOGIN\r\n", [334], 'AUTH LOGIN');
            $this->comando($conexion, base64_encode($this->user) . "\r\n", [334], 'usuario SMTP');
            $this->comando($conexion, base64_encode($this->pass) . "\r\n", [235], 'clave SMTP');

            // Sobre
            $this->comando($conexion, "MAIL FROM: <{$this->user}>\r\n", [250], 'MAIL FROM');
            $this->comando($conexion, "RCPT TO: <{$to}>\r\n", [250, 251], 'RCPT TO');
            $this->comando($conexion, "DATA\r\n", [354], 'DATA');

            // Mensaje completo: normalizar saltos de línea + dot-stuffing
            $mensaje = $headers . "\r\n" . $cuerpo;
            $mensaje = preg_replace("/\r\n|\r|\n/", "\r\n", $mensaje) ?? $mensaje;
            $mensaje = preg_replace('/^\./m', '..', $mensaje) ?? $mensaje;
            if (!str_ends_with($mensaje, "\r\n")) {
                $mensaje .= "\r\n";
            }

            if (@fwrite($conexion, $mensaje . ".\r\n") === false) {
                throw new RuntimeException('No se pudo escribir el mensaje en la conexión SMTP');
            }
            $respuesta = $this->esperar($conexion, [250], 'envío del mensaje');

            // QUIT (no crítico)
            @fwrite($conexion, "QUIT\r\n");
            $this->leerRespuesta($conexion);
            fclose($conexion);

            return ['success' => true, 'error' => null, 'response' => $respuesta];
        } catch (Throwable $e) {
            @fclose($conexion);
            return ['success' => false, 'error' => $e->getMessage(), 'response' => null];
        }
    }

    private function comando($conexion, string $comando, array $codigosEsperados, string $etapa): string
    {
        if (@fwrite($conexion, $comando) === false) {
            throw new RuntimeException("SMTP {$etapa}: no se pudo enviar el comando");
        }
        return $this->esperar($conexion, $codigosEsperados, $etapa);
    }

    private function esperar($conexion, array $codigosEsperados, string $etapa): string
    {
        [$codigo, $respuesta] = $this->leerRespuesta($conexion);
        if (!in_array($codigo, $codigosEsperados, true)) {
            throw new RuntimeException("SMTP {$etapa} falló ({$codigo}): " . trim($respuesta));
        }
        return $respuesta;
    }

    /**
     * Lee una respuesta SMTP (posiblemente multilínea).
     * @return array{0: int, 1: string} [código, texto]
     */
    private function leerRespuesta($conexion): array
    {
        $respuesta = '';
        $codigo = 0;
        while (!feof($conexion)) {
            $linea = fgets($conexion, 1024);
            if ($linea === false) {
                break;
            }
            $respuesta .= $linea;
            if (strlen($linea) >= 3 && ctype_digit(substr($linea, 0, 3))) {
                $codigo = (int) substr($linea, 0, 3);
            }
            if (strlen($linea) < 4 || $linea[3] !== '-') {
                break;
            }
        }
        return [$codigo, $respuesta];
    }
}
