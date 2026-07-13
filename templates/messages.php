<?php
/**
 * ---------------------------------------------------------------------------
 * VISTA: MENSAJES - Gestión y envío de mensajes
 * ---------------------------------------------------------------------------
 * 
 * @package ComunicacionWA
 * @version 1.0.0
 */

if (!isset($wa_router)) { header('HTTP/1.0 403 Forbidden'); exit('Acceso denegado'); }
include dirname(__DIR__) . '/templates/layout/header.php';
?>

<div class="page-header">
    <div class="page-header-left">
        <h1 class="page-title">Mensajes</h1>
        <p class="page-subtitle">Envío y seguimiento de mensajes WhatsApp</p>
    </div>
    <button class="btn btn-primary" onclick="abrirModalEnvio()">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/>
        </svg>
        Nuevo Envío
    </button>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-container">
            <table class="table">
                <thead>
                    <tr>
                        <th>Dispositivo</th>
                        <th>Destino</th>
                        <th>Pieza</th>
                        <th>Estado</th>
                        <th>Tipo</th>
                        <th>Fecha</th>
                    </tr>
                </thead>
                <tbody id="listaMensajes">
                    <tr><td colspan="6" class="text-center">Cargando...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal envío -->
<div class="modal-overlay" id="modalEnvio" style="display:none">
    <div class="modal">
        <div class="modal-header">
            <h3 class="modal-title">Enviar Mensaje</h3>
            <button class="modal-close" onclick="cerrarModalEnvio()">&times;</button>
        </div>
        <div class="modal-body">
            <div class="form-group">
                <label>Dispositivo</label>
                <select class="form-input" id="envioDispositivo"></select>
            </div>
            <div class="form-group">
                <label>Teléfono destino</label>
                <input class="form-input" id="envioTelefono" placeholder="5491123456789">
            </div>
            <div class="form-group">
                <label>Número de pieza (opcional)</label>
                <input class="form-input" id="envioPieza" placeholder="ABC-123">
            </div>
            <div class="form-group">
                <label>Mensaje</label>
                <textarea class="form-input" id="envioMensaje" rows="4" placeholder="Escribe tu mensaje..."></textarea>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-outline" onclick="cerrarModalEnvio()">Cancelar</button>
            <button class="btn btn-primary" onclick="enviarMensaje()">Enviar</button>
        </div>
    </div>
</div>

<script>
async function cargarMensajes() {
    try {
        const res = await fetch('api/messages.php?action=list');
        const json = await res.json();
        const data = json.data || [];
        const estados = {enviado:'badge-info', entregado:'badge-success', leido:'badge-success', fallido:'badge-danger', pendiente:'badge-warning'};
        let html = '';
        data.forEach(function(m) {
            html += '<tr><td>' + (m.dispositivo_nombre||'-') + '</td><td>' + m.telefono_destino + '</td>'
                  + '<td>' + (m.referencia_pieza||'-') + '</td>'
                  + '<td><span class="badge ' + (estados[m.estado]||'badge-info') + '">' + m.estado + '</span></td>'
                  + '<td>' + m.tipo + '</td><td>' + (m.created_at||'') + '</td></tr>';
        });
        document.getElementById('listaMensajes').innerHTML = html || '<tr><td colspan="6">Sin mensajes</td></tr>';
    } catch(e) { console.error('Error mensajes:', e); }
}

async function abrirModalEnvio() {
    const res = await fetch('api/devices.php?action=list');
    const json = await res.json();
    const dispositivos = json.data || [];
    let opts = '<option value="">Seleccionar...</option>';
    dispositivos.forEach(function(d) {
        if (d.estado === 'conectado') opts += '<option value="' + d.id + '">' + d.nombre + ' (' + d.numero_telefono + ')</option>';
    });
    document.getElementById('envioDispositivo').innerHTML = opts;
    document.getElementById('modalEnvio').style.display = 'flex';
}

function cerrarModalEnvio() { document.getElementById('modalEnvio').style.display = 'none'; }

async function enviarMensaje() {
    const data = {
        id_dispositivo: document.getElementById('envioDispositivo').value,
        telefono: document.getElementById('envioTelefono').value.replace(/\D/g,''),
        pieza: document.getElementById('envioPieza').value.trim(),
        mensaje: document.getElementById('envioMensaje').value.trim()
    };
    if (!data.id_dispositivo || !data.telefono || !data.mensaje) { alert('Completa los campos obligatorios'); return; }
    
    const csrfRes = await fetch('api/auth.php?action=csrf');
    const csrfJson = await csrfRes.json();
    const fd = new FormData();
    fd.append('csrf_token', csrfJson.data?.token || '');
    Object.keys(data).forEach(function(k) { fd.append(k, data[k]); });
    
    const res = await fetch('api/messages.php?action=send', { method:'POST', body:fd });
    const json = await res.json();
    if (json.success) { cerrarModalEnvio(); cargarMensajes(); alert('Mensaje enviado'); }
    else { alert(json.error || 'Error'); }
}

document.addEventListener('DOMContentLoaded', function() {
    cargarMensajes();
    setInterval(cargarMensajes, 15000);
});
</script>

<?php include dirname(__DIR__) . '/templates/layout/footer.php'; ?>