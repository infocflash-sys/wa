<?php
/**
 * ---------------------------------------------------------------------------
 * VISTA: DISPOSITIVOS - Gestión de dispositivos WhatsApp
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
        <h1 class="page-title">Dispositivos</h1>
        <p class="page-subtitle">Administra tus números de WhatsApp conectados</p>
    </div>
    <button class="btn btn-primary" onclick="abrirModalNuevoDispositivo()">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M12 5v14M5 12h14"/>
        </svg>
        Nuevo Dispositivo
    </button>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-container">
            <table class="table" id="tablaDispositivos">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Número</th>
                        <th>Estado</th>
                        <th>Vinculado</th>
                        <th>Hoy</th>
                        <th>Total</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody id="listaDispositivos">
                    <tr><td colspan="7" class="text-center">Cargando dispositivos...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal genérico -->
<div class="modal-overlay" id="modalOverlay" style="display:none" onclick="cerrarModal(event)">
    <div class="modal" onclick="event.stopPropagation()">
        <div class="modal-header">
            <h3 class="modal-title" id="modalTitle">Título</h3>
            <button class="modal-close" onclick="cerrarModal()">&times;</button>
        </div>
        <div class="modal-body" id="modalBody"></div>
        <div class="modal-footer" id="modalFooter"></div>
    </div>
</div>

<script>
// Estado global
let dispositivos = [];
let intervaloRefresco = null;

// ---- MODAL ----
function abrirModal(titulo, bodyHTML, footerHTML) {
    document.getElementById('modalTitle').textContent = titulo;
    document.getElementById('modalBody').innerHTML = bodyHTML;
    document.getElementById('modalFooter').innerHTML = footerHTML || '';
    document.getElementById('modalOverlay').style.display = 'flex';
}

function cerrarModal(e) {
    if (e && e.target !== document.getElementById('modalOverlay') && e.target.closest('.modal-close') === null) return;
    document.getElementById('modalOverlay').style.display = 'none';
}

// ---- CRUD ----
async function cargarDispositivos() {
    try {
        const res = await fetch('api/devices.php?action=list');
        const json = await res.json();
        if (!json.success) return;

        dispositivos = json.data || [];
        let html = '';
        dispositivos.forEach(function(d) {
            const estadoClass = {conectado:'badge-success', desconectado:'badge-danger', escaneando:'badge-warning', pendiente:'badge-info', error:'badge-danger'};
            const ec = estadoClass[d.estado] || 'badge-info';
            const fechaV = d.fecha_vinculacion ? d.fecha_vinculacion.slice(0, 16).replace('T',' ') : '-';
            
            html += '<tr>'
                  + '<td><strong>' + d.nombre + '</strong></td>'
                  + '<td>' + d.numero_telefono + '</td>'
                  + '<td><span class="badge ' + ec + '">' + d.estado + '</span></td>'
                  + '<td>' + fechaV + '</td>'
                  + '<td>' + (d.mensajes_hoy||0) + '</td>'
                  + '<td>' + (d.mensajes_totales||0) + '</td>'
                  + '<td class="actions">'
                  + '<button class="btn btn-sm btn-outline" onclick="verQR(' + d.id + ')" title="Ver QR">📱</button> '
                  + '<button class="btn btn-sm btn-outline" onclick="verificarEstado(' + d.id + ')" title="Verificar">🔄</button> '
                  + '<button class="btn btn-sm btn-outline" onclick="editarDispositivo(' + d.id + ')" title="Editar">✏️</button> '
                  + '<button class="btn btn-sm btn-outline-danger" onclick="eliminarDispositivo(' + d.id + ')" title="Eliminar">🗑️</button>'
                  + '</td></tr>';
        });
        document.getElementById('listaDispositivos').innerHTML = html || '<tr><td colspan="7" class="text-center">Sin dispositivos</td></tr>';
    } catch(e) { console.error('Error cargar dispositivos:', e); }
}

function abrirModalNuevoDispositivo() {
    abrirModal('Nuevo Dispositivo',
        '<div class="form-group"><label>Nombre</label><input class="form-input" id="newNombre" placeholder="Ej: Principal"></div>' +
        '<div class="form-group"><label>Número de Teléfono</label><input class="form-input" id="newTelefono" placeholder="5491123456789"></div>' +
        '<p class="text-muted">Incluye código de país sin + (Ej: 549 para Argentina)</p>',
        '<button class="btn btn-primary" onclick="crearDispositivo()">Guardar</button>'
    );
}

async function crearDispositivo() {
    const nombre = document.getElementById('newNombre').value.trim();
    const telefono = document.getElementById('newTelefono').value.replace(/\D/g, '');
    if (!nombre || !telefono) { alert('Completa todos los campos'); return; }

    const csrf = await getCsrf();
    const fd = new FormData();
    fd.append('csrf_token', csrf);
    fd.append('nombre', nombre);
    fd.append('numero_telefono', telefono);

    const res = await fetch('api/devices.php?action=create', { method:'POST', body:fd });
    const json = await res.json();
    if (json.success) { cerrarModal(); cargarDispositivos(); mostrarToast('Dispositivo creado', 'success'); }
    else { alert(json.error || 'Error'); }
}

function editarDispositivo(id) {
    const d = dispositivos.find(function(x) { return x.id == id; });
    if (!d) return;
    abrirModal('Editar Dispositivo',
        '<input type="hidden" id="editId" value="' + d.id + '">' +
        '<div class="form-group"><label>Nombre</label><input class="form-input" id="editNombre" value="' + d.nombre + '"></div>' +
        '<div class="form-group"><label>Número</label><input class="form-input" id="editTelefono" value="' + d.numero_telefono + '"></div>',
        '<button class="btn btn-primary" onclick="actualizarDispositivo()">Guardar</button>'
    );
}

async function actualizarDispositivo() {
    const id = document.getElementById('editId').value;
    const nombre = document.getElementById('editNombre').value.trim();
    const telefono = document.getElementById('editTelefono').value.replace(/\D/g, '');
    const csrf = await getCsrf();
    const fd = new FormData();
    fd.append('csrf_token', csrf);
    fd.append('id', id);
    fd.append('nombre', nombre);
    fd.append('numero_telefono', telefono);

    const res = await fetch('api/devices.php?action=update', { method:'POST', body:fd });
    const json = await res.json();
    if (json.success) { cerrarModal(); cargarDispositivos(); mostrarToast('Dispositivo actualizado', 'success'); }
    else { alert(json.error); }
}

function eliminarDispositivo(id) {
    const d = dispositivos.find(function(x) { return x.id == id; });
    if (!d || !confirm('¿Eliminar "' + d.nombre + '" (' + d.numero_telefono + ')?')) return;
    (async function() {
        const csrf = await getCsrf();
        const fd = new FormData();
        fd.append('csrf_token', csrf);
        fd.append('id', id);
        const res = await fetch('api/devices.php?action=delete', { method:'POST', body:fd });
        const json = await res.json();
        if (json.success) { cargarDispositivos(); mostrarToast('Dispositivo eliminado', 'success'); }
        else { alert(json.error); }
    })();
}

// ---- QR ----
async function verQR(id) {
    const d = dispositivos.find(function(x) { return x.id == id; });
    abrirModal('Vincular WhatsApp', 
        '<div id="qrContainer"><p class="text-center">Generando QR...</p></div>' +
        '<div class="qr-instructions">' +
        '<p><strong>Instrucciones:</strong></p>' +
        '<ol><li>Abre WhatsApp en tu teléfono</li><li>Ve a Menú > Dispositivos vinculados</li><li>Toca "Vincular un dispositivo"</li><li>Escanea el código QR</li></ol>' +
        '</div>',
        '<button class="btn btn-outline" onclick="verificarQR(' + id + ')">Verificar Estado</button> '
    );

    try {
        const res = await fetch('api/qr.php?action=generate&id_dispositivo=' + id);
        const json = await res.json();
        if (json.success && json.data.qr_base64) {
            document.getElementById('qrContainer').innerHTML = 
                '<div class="qr-wrapper"><img src="data:image/png;base64,' + json.data.qr_base64 + '" alt="QR WhatsApp"></div>' +
                '<p class="text-muted text-center">Escanea con WhatsApp para vincular</p>';
        } else {
            document.getElementById('qrContainer').innerHTML = '<p class="text-center text-danger">Error generando QR</p>';
        }
    } catch(e) {
        document.getElementById('qrContainer').innerHTML = '<p class="text-center text-danger">Error de conexión</p>';
    }
}

async function verificarQR(id) {
    try {
        const res = await fetch('api/qr.php?action=status&id_dispositivo=' + id);
        const json = await res.json();
        if (json.success && json.data.vinculado) {
            mostrarToast('¡Dispositivo vinculado exitosamente!', 'success');
            cerrarModal();
            cargarDispositivos();
        } else {
            mostrarToast('Aún no se ha escaneado el QR', 'info');
        }
    } catch(e) { mostrarToast('Error al verificar', 'error'); }
}

// ---- ESTADO ----
async function verificarEstado(id) {
    try {
        const res = await fetch('api/devices.php?action=check-status&id=' + id);
        const json = await res.json();
        if (json.success) {
            mostrarToast('Estado: ' + json.data.estado + ' | OpenWA: ' + json.data.openwa, 'info');
            cargarDispositivos();
        }
    } catch(e) { mostrarToast('Error', 'error'); }
}

// ---- CSRF ----
async function getCsrf() {
    try {
        const res = await fetch('api/auth.php?action=csrf');
        const json = await res.json();
        return json.data ? json.data.token : '';
    } catch(e) { return ''; }
}

// ---- TOAST ----
function mostrarToast(mensaje, tipo) {
    const container = document.getElementById('toastContainer');
    const toast = document.createElement('div');
    toast.className = 'toast toast-' + (tipo||'info');
    toast.textContent = mensaje;
    container.appendChild(toast);
    setTimeout(function() { toast.remove(); }, 3000);
}

// ---- INICIO ----
document.addEventListener('DOMContentLoaded', function() {
    cargarDispositivos();
    intervaloRefresco = setInterval(cargarDispositivos, 10000);
});
</script>

<?php include dirname(__DIR__) . '/templates/layout/footer.php'; ?>