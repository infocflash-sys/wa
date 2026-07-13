<?php
/**
 * ---------------------------------------------------------------------------
 * CLASE OPENWA - Cliente para la API de OpenWA
 * ---------------------------------------------------------------------------
 * 
 * Permite gestionar sesiones de WhatsApp Web, generar QR para vincular
 * dispositivos, verificar estado de conexión, enviar mensajes y obtener
 * historial. Utiliza cURL para las peticiones HTTP.
 *
 * @package ComunicacionWA
 * @version 1.0.0
 */

class OpenWA
{
    /**
     * @var string URL base de la API de OpenWA
     */
    private string $baseUrl;

    /**
     * @var string API Key para autenticación
     */
    private string $apiKey;

    /**
     * @var int Timeout en segundos para las peticiones
     */
    private int $timeout;

    /**
     * @var Logger|null Instancia de Logger
     */
    private ?Logger $logger;

    /**
     * Constructor
     *
     * @param string|null $apiKey API Key (opcional, usa constante si no se provee)
     * @param string|null $baseUrl URL base (opcional)
     * @param int $timeout Timeout en segundos
     */
    public function __construct(
        ?string $apiKey = null,
        ?string $baseUrl = null,
        int $timeout = 30
    ) {
        $this->apiKey = $apiKey ?? OPENWA_API_KEY;
        $this->baseUrl = rtrim($baseUrl ?? OPENWA_API_URL, '/');
        $this->timeout = $timeout;
        
        try {
            $this->logger = Logger::obtenerInstancia();
        } catch (\Exception $e) {
            $this->logger = null;
        }
    }

    /**
     * Realiza una petición HTTP a la API de OpenWA
     *
     * @param string $endpoint Endpoint (ej: /sessions, /send)
     * @param string $metodo GET, POST, DELETE
     * @param array|null $datos Datos a enviar (para POST)
     * @return array Respuesta decodificada
     * @throws RuntimeException
     */
    private function request(string $endpoint, string $metodo = 'GET', ?array $datos = null): array
    {
        $url = $this->baseUrl . '/' . ltrim($endpoint, '/');

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-API-Key: ' . $this->apiKey,
                'Accept: application/json'
            ],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT      => 'ComunicacionWA/1.0'
        ]);

        if ($metodo === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($datos !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($datos, JSON_UNESCAPED_UNICODE));
            }
        } elseif ($metodo === 'DELETE') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        }

        $respuesta = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        // Logging
        if ($this->logger) {
            $this->logger->debug('OpenWA', "request:{$metodo}", $endpoint, [
                'http_code' => $httpCode,
                'error'     => $error ?: null
            ]);
        }

        if ($error) {
            throw new \RuntimeException("Error cURL en OpenWA: {$error}");
        }

        $decoded = json_decode($respuesta, true);

        if ($httpCode >= 400) {
            $msg = $decoded['message'] ?? $decoded['error'] ?? "HTTP {$httpCode}";
            throw new \RuntimeException("Error OpenWA API ({$httpCode}): {$msg}");
        }

        return $decoded ?: [];
    }

    /**
     * Genera un código QR para vincular un nuevo dispositivo
     *
     * @param string $sessionId Identificador único para la sesión
     * @param string $nombre Nombre descriptivo del dispositivo
     * @return array Con 'qr' (base64/image) y 'expira'
     */
    public function generarQR(string $sessionId, string $nombre = ''): array
    {
        $datos = [
            'session_id' => $sessionId,
            'webhook_url' => BASE_URL . 'api/webhook.php',
            'webhook_events' => ['message', 'status', 'qr']
        ];

        if (!empty($nombre)) {
            $datos['device_name'] = $nombre;
        }

        $respuesta = $this->request('/sessions', 'POST', $datos);

        return [
            'qr'      => $respuesta['qr'] ?? $respuesta['qrcode'] ?? '',
            'expira'  => $respuesta['expires_at'] ?? null,
            'session' => $respuesta
        ];
    }

    /**
     * Verifica el estado de una sesión/dispositivo
     *
     * @param string $sessionId ID de sesión
     * @return array Estado del dispositivo
     */
    public function verificarEstado(string $sessionId): array
    {
        return $this->request("/sessions/{$sessionId}");
    }

    /**
     * Envía un mensaje de texto a través de un dispositivo
     *
     * @param string $sessionId ID de sesión del dispositivo
     * @param string $telefono Número destino (con código de país, ej: 5491123456789)
     * @param string $mensaje Texto del mensaje
     * @param array $opciones Opciones adicionales (delay, etc.)
     * @return array Respuesta de la API
     */
    public function enviarMensaje(string $sessionId, string $telefono, string $mensaje, array $opciones = []): array
    {
        $datos = [
            'session_id' => $sessionId,
            'to'         => $telefono,
            'text'       => $mensaje
        ];

        // Opciones adicionales
        if (isset($opciones['delay'])) {
            $datos['delay'] = (int)$opciones['delay'];
        }

        if (isset($opciones['link_preview']) && $opciones['link_preview'] === false) {
            $datos['link_preview'] = false;
        }

        $respuesta = $this->request('/messages', 'POST', $datos);

        return [
            'success'   => true,
            'message_id' => $respuesta['message_id'] ?? $respuesta['id'] ?? null,
            'respuesta' => $respuesta
        ];
    }

    /**
     * Envía un mensaje con botones/menú interactivo
     *
     * @param string $sessionId ID de sesión
     * @param string $telefono Número destino
     * @param string $mensaje Texto del mensaje
     * @param array $botones Botones interactivos [['id'=>'opt1', 'texto'=>'Opción 1'], ...]
     * @return array
     */
    public function enviarMensajeConBotones(string $sessionId, string $telefono, string $mensaje, array $botones): array
    {
        $datos = [
            'session_id' => $sessionId,
            'to'         => $telefono,
            'text'       => $mensaje,
            'buttons'    => []
        ];

        foreach ($botones as $i => $btn) {
            $datos['buttons'][] = [
                'buttonId' => $btn['id'] ?? "opt_{$i}",
                'buttonText' => ['displayText' => $btn['texto'] ?? $btn],
                'type' => 1
            ];
        }

        $respuesta = $this->request('/messages/buttons', 'POST', $datos);

        return [
            'success'   => true,
            'message_id' => $respuesta['message_id'] ?? null,
            'respuesta' => $respuesta
        ];
    }

    /**
     * Obtiene el historial de mensajes de una sesión
     *
     * @param string $sessionId ID de sesión
     * @param int $limite Cantidad máxima de mensajes
     * @return array
     */
    public function obtenerHistorial(string $sessionId, int $limite = 50): array
    {
        return $this->request("/sessions/{$sessionId}/messages?limit={$limite}");
    }

    /**
     * Cierra/desconecta una sesión
     *
     * @param string $sessionId ID de sesión
     * @return array
     */
    public function cerrarSesion(string $sessionId): array
    {
        return $this->request("/sessions/{$sessionId}", 'DELETE');
    }

    /**
     * Obtiene el estado de entrega de un mensaje específico
     *
     * @param string $messageId ID del mensaje en OpenWA
     * @return array
     */
    public function verificarEstadoMensaje(string $messageId): array
    {
        return $this->request("/messages/{$messageId}");
    }

    /**
     * Verifica que la API Key sea válida
     *
     * @return bool
     */
    public function verificarConexion(): bool
    {
        try {
            $this->request('/ping');
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
}