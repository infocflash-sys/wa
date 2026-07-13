<?php
/**
 * ---------------------------------------------------------------------------
 * WEBHOOK: Receptor de notificaciones de OpenWA
 * ---------------------------------------------------------------------------
 * 
 * Endpoint para recibir webhooks de OpenWA cuando hay cambios de estado
 * en mensajes, nuevos QR, o mensajes entrantes.
 * Este archivo NO requiere autenticación (lo llama OpenWA).
 *
 * @package ComunicacionWA
 * @version 1.0.0
 */

define('WA_ACCESS', true);
require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once LIB_PATH . 'Database.php';
require_once LIB_PATH . 'Logger.php';

// Siempre responder 200 para evitar reintentos de OpenWA
try {
    $logger = Logger::obtenerInstancia();
    $db = Database::obtenerInstancia();

    // Leer datos del webhook (JSON)
    $input = file_get_contents('php://input');
    $datos = json_decode($input, true);

    if (!$datos || !isset($datos['event'])) {
        http_response_code(200);
        echo json_encode(['status' => 'ok', 'message' => 'No event data']);
        exit;
    }

    $evento = $datos['event'];
    $logger->info('Webhook', "event:{$evento}", 'Webhook recibido', $datos);

    switch ($evento) {

        // ---- CAMBIO DE ESTADO DE SESIÓN (QR escaneado, conectado, etc.) ----
        case 'session.status':
        case 'connection.status':
            $sessionId = $datos['session_id'] ?? $datos['session']['id'] ?? '';
            $status = $datos['status'] ?? $datos['session']['status'] ?? '';

            if (!empty($sessionId)) {
                $nuevoEstado = match ($status) {
                    'connected' => 'conectado',
                    'disconnected', 'logout' => 'desconectado',
                    'scanning' => 'escaneando',
                    default => 'desconectado'
                };

                $db->consulta(
                    "UPDATE " . Database::tabla('dispositivos') . " 
                     SET estado = ?, ultima_conexion = IF(? = 'conectado', NOW(), ultima_conexion),
                         fecha_vinculacion = IF(? = 'conectado' AND fecha_vinculacion IS NULL, NOW(), fecha_vinculacion)
                     WHERE openwa_session_id = ?",
                    [$nuevoEstado, $nuevoEstado, $nuevoEstado, $sessionId]
                );
            }
            break;

        // ---- ESTADO DE MENSAJE (entregado, leído, fallido) ----
        case 'message.status':
        case 'status':
            $messageId = $datos['message_id'] ?? $datos['id'] ?? '';
            $status = $datos['status'] ?? $datos['message']['status'] ?? '';

            if (!empty($messageId)) {
                $nuevoEstado = match ($status) {
                    'sent' => 'enviado',
                    'delivered' => 'entregado',
                    'read' => 'leido',
                    'failed' => 'fallido',
                    default => 'enviado'
                };

                $db->consulta(
                    "UPDATE " . Database::tabla('mensajes') . " 
                     SET estado = ?, updated_at = NOW() 
                     WHERE openwa_message_id = ?",
                    [$nuevoEstado, $messageId]
                );
            }
            break;

        // ---- QR ACTUALIZADO ----
        case 'qr':
            $sessionId = $datos['session_id'] ?? '';
            $qrCode = $datos['qr'] ?? $datos['qrcode'] ?? '';

            if (!empty($sessionId) && !empty($qrCode)) {
                $db->consulta(
                    "UPDATE " . Database::tabla('dispositivos') . " 
                     SET qr_code = ?, estado = 'escaneando'
                     WHERE openwa_session_id = ?",
                    [$qrCode, $sessionId]
                );
            }
            break;

        default:
            $logger->debug('Webhook', 'unknown-event', "Evento no manejado: {$evento}", $datos);
            break;
    }

    http_response_code(200);
    echo json_encode(['status' => 'ok']);

} catch (\Exception $e) {
    error_log('[Webhook] Error: ' . $e->getMessage());
    http_response_code(200); // Siempre 200 para evitar reintentos
    echo json_encode(['status' => 'ok', 'error' => $e->getMessage()]);
}