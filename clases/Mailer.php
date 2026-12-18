<?php
// ============================================
// Autopub - Clase Mailer (SMTP directo)
// Envío de correos HTML con adjuntos, sin depender de composer
// Diseñado para hosting compartido (Hostinger)
// ============================================

declare(strict_types=1);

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
            return ['success' => false, 'error' => 'SMTP no configurado en .env', 'response' => null];
        }

        $boundary = md5(uniqid(time()));
        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "From: {$this->user}\r\n";
        $headers .= "Reply-To: {$this->user}\r\n";
        $headers .= "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n";
        $headers .= "X-Mailer: Autopub/1.0\r\n";

        // Cuerpo del mensaje
        $cuerpo = "--{$boundary}\r\n";
        $cuerpo .= "Content-Type: text/html; charset=UTF-8\r\n";
        $cuerpo .= "Content-Transfer-Encoding: 7bit\r\n\r\n";
        $cuerpo .= $html . "\r\n\r\n";

        // Adjuntos
        foreach ($adjuntos as $adj) {
            if (!file_exists($adj['ruta'])) {
                continue;
            }
            $contenido = file_get_contents($adj['ruta']);
            $contenidoBase64 = chunk_split(base64_encode($contenido));
            $mime = $adj['mime'] ?? mime_content_type($adj['ruta']);
            $nombre = $adj['nombre'] ?? basename($adj['ruta']);

            $cuerpo .= "--{$boundary}\r\n";
            $cuerpo .= "Content-Type: {$mime}; name=\"{$nombre}\"\r\n";
            $cuerpo .= "Content-Transfer-Encoding: base64\r\n";
            $cuerpo .= "Content-Disposition: attachment; filename=\"{$nombre}\"\r\n\r\n";
            $cuerpo .= $contenidoBase64 . "\r\n\r\n";
        }

        $cuerpo .= "--{$boundary}--\r\n";

        // Enviar por SMTP
        return $this->enviarSmtp($to, $subject, $cuerpo, $headers);
    }

    private function enviarSmtp(string $to, string $subject, string $cuerpo, string $headers): array
    {
        // Determinar prefijo de conexión
        $proto = ($this->secure === 'ssl') ? 'ssl://' : 'tcp://';
        $puerto = $this->port;

        $conexion = @fsockopen($proto . $this->host, $puerto, $errno, $errstr, $this->timeout);
        if (!$conexion) {
            return ['success' => false, 'error' => "No se pudo conectar al SMTP: {$errstr} ({$errno})", 'response' => null];
        }

        stream_set_timeout($conexion, $this->timeout);

        try {
            $this->leerRespuesta($conexion, $respuesta);
            $this->enviarComando($conexion, "EHLO localhost\r\n", $respuesta);

            // STARTTLS si se pide
            if ($this->secure === 'tls') {
                $this->enviarComando($conexion, "STARTTLS\r\n", $respuesta);
                stream_crypto_enable($conexion, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                $this->enviarComando($conexion, "EHLO localhost\r\n", $respuesta);
            }

            // Autenticación LOGIN
            $this->enviarComando($conexion, "AUTH LOGIN\r\n", $respuesta);
            $this->enviarComando($conexion, base64_encode($this->user) . "\r\n", $respuesta);
            $this->enviarComando($conexion, base64_encode($this->pass) . "\r\n", $respuesta);

            // From
            $this->enviarComando($conexion, "MAIL FROM: <{$this->user}>\r\n", $respuesta);
            // To
            $this->enviarComando($conexion, "RCPT TO: <{$to}>\r\n", $respuesta);
            // Data
            $this->enviarComando($conexion, "DATA\r\n", $respuesta);

            // Construir mensaje completo con headers
            $mensaje = $headers . "\r\n";
            $mensaje .= "Subject: {$subject}\r\n";
            $mensaje .= "To: <{$to}>\r\n";
            $mensaje .= "\r\n";
            $mensaje .= $cuerpo;
            $mensaje .= "\r\n.\r\n";

            fwrite($conexion, $mensaje);
            $this->leerRespuesta($conexion, $respuesta);

            $this->enviarComando($conexion, "QUIT\r\n", $respuesta);
            fclose($conexion);

            return ['success' => true, 'error' => null, 'response' => $respuesta];
        } catch (Throwable $e) {
            @fclose($conexion);
            return ['success' => false, 'error' => $e->getMessage(), 'response' => null];
        }
    }

    private function enviarComando($conexion, string $comando, string &$respuesta): void
    {
        fwrite($conexion, $comando);
        $this->leerRespuesta($conexion, $respuesta);
    }

    private function leerRespuesta($conexion, string &$respuesta): void
    {
        $respuesta = '';
        $linea = '';
        while (!feof($conexion)) {
            $linea = fgets($conexion, 512);
            $respuesta .= $linea;
            if (substr($linea, 3, 1) === ' ') {
                break;
            }
        }
    }
}
