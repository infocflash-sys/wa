<?php
/**
 * ---------------------------------------------------------------------------
 * VISTA: DASHBOARD - Panel principal de estadísticas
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
        <h1 class="page-title">Dashboard</h1>
        <p class="page-subtitle">Resumen del sistema de comunicaciones</p>
    </div>
    <button class="btn btn-primary" onclick="cargarDashboard()">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M23 4v6h-6M1 20v-6h6"/><path d="M3.51 9a9 9 0 0114.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0020.49 15"/>
        </svg>
        Actualizar
    </button>
</div>

<!-- Conexión OpenWA -->
<div class="connection-bar" id="connectionBar">
    <span class="connection-dot" id="connectionDot"></span>
    <span id="connectionText">Verificando conexión...</span>
</div>

<!-- Stats Cards -->
<div class="stats-grid">
    <div class="stat-card stat-card--devices">
        <div class="stat-icon">📱</div>
        <div class="stat-value" id="statDispositivos">0</div>
        <div class="stat-label">Dispositivos Conectados</div>
        <div class="stat-trend" id="statDispositivosTotal">Total: 0</div>
    </div>
    <div class="stat-card stat-card--messages-today">
        <div class="stat-icon">📤</div>
        <div class="stat-value" id="statMensajesHoy">0</div>
        <div class="stat-label">Mensajes Hoy</div>
    </div>
    <div class="stat-card stat-card--messages-total">
        <div class="stat-icon">📊</div>
        <div class="stat-value" id="statMensajesTotales">0</div>
        <div class="stat-label">Mensajes Totales</div>
    </div>
    <div class="stat-card stat-card--messages-week">
        <div class="stat-icon">📈</div>
        <div class="stat-value" id="statMensajes7d">0</div>
        <div class="stat-label">Últimos 7 Días</div>
    </div>
</div>

<div class="grid-2col">
    <!-- Gráfico de mensajes -->
    <div class="card">
        <div class="card-header">
            <h3>Mensajes por Día (30 días)</h3>
        </div>
        <div class="card-body">
            <canvas id="chartMensajes" height="250"></canvas>
        </div>
    </div>

    <!-- Resumen de estados -->
    <div class="card">
        <div class="card-header">
            <h3>Estado de Mensajes</h3>
        </div>
        <div class="card-body" id="estadosMensajes">
            <div class="loading-text">Cargando...</div>
        </div>
    </div>
</div>

<!-- Últimos mensajes -->
<div class="card" style="margin-top: 20px;">
    <div class="card-header">
        <h3>Últimos Mensajes</h3>
    </div>
    <div class="card-body">
        <div class="table-container">
            <table class="table">
                <thead>
                    <tr>
                        <th>Dispositivo</th>
                        <th>Teléfono</th>
                        <th>Pieza</th>
                        <th>Estado</th>
                        <th>Fecha</th>
                    </tr>
                </thead>
                <tbody id="ultimosMensajes">
                    <tr><td colspan="5" class="text-center">Cargando...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
/**
 * Dashboard - Carga y actualización de estadísticas
 */
async function cargarDashboard() {
    try {
        const res = await fetch('api/stats.php?action=dashboard');
        const json = await res.json();
        if (!json.success) return;

        const d = json.data;
        document.getElementById('statDispositivos').textContent = d.dispositivos_conectados || 0;
        document.getElementById('statDispositivosTotal').textContent = 'Total: ' + (d.total_dispositivos || 0);
        document.getElementById('statMensajesHoy').textContent = d.mensajes_hoy || 0;
        document.getElementById('statMensajesTotales').textContent = d.mensajes_totales || 0;
        document.getElementById('statMensajes7d').textContent = d.mensajes_7dias || 0;

        // Conexión
        const bar = document.getElementById('connectionBar');
        const dot = document.getElementById('connectionDot');
        const txt = document.getElementById('connectionText');
        if (d.dispositivos_conectados > 0) {
            bar.className = 'connection-bar connected';
            dot.className = 'connection-dot connected';
            txt.textContent = d.dispositivos_conectados + ' dispositivo(s) conectado(s)';
        } else {
            bar.className = 'connection-bar disconnected';
            dot.className = 'connection-dot disconnected';
            txt.textContent = 'Sin dispositivos conectados';
        }

        // Estados
        let html = '';
        (d.estados_mensajes || []).forEach(function(e) {
            const iconos = {enviado:'📤', entregado:'✅', leido:'👁️', fallido:'❌', pendiente:'⏳'};
            html += '<div class="stat-row"><span>' + (iconos[e.estado]||'📄') + ' ' + e.estado + '</span><strong>' + e.total + '</strong></div>';
        });
        document.getElementById('estadosMensajes').innerHTML = html || '<p>Sin datos</p>';

        // Últimos mensajes
        html = '';
        (d.ultimos_mensajes || []).forEach(function(m) {
            const badge = {enviado:'badge-info', entregado:'badge-success', leido:'badge-success', fallido:'badge-danger', pendiente:'badge-warning'};
            html += '<tr><td>' + (m.dispositivo_nombre||'-') + '</td><td>' + m.telefono_destino + '</td><td>' + (m.referencia_pieza||'-') + '</td>'
                  + '<td><span class="badge ' + (badge[m.estado]||'badge-info') + '">' + m.estado + '</span></td>'
                  + '<td>' + m.created_at + '</td></tr>';
        });
        document.getElementById('ultimosMensajes').innerHTML = html || '<tr><td colspan="5">Sin mensajes</td></tr>';
    } catch(e) { console.error('Error dashboard:', e); }
}

// Gráfico de mensajes por día
async function cargarGrafico() {
    try {
        const res = await fetch('api/stats.php?action=mensajes-por-dia&dias=30');
        const json = await res.json();
        if (!json.success || !json.data.length) return;

        const canvas = document.getElementById('chartMensajes');
        const ctx = canvas.getContext('2d');
        const dpr = window.devicePixelRatio || 1;
        const rect = canvas.getBoundingClientRect();
        canvas.width = rect.width * dpr;
        canvas.height = rect.height * dpr;
        ctx.scale(dpr, dpr);
        const W = rect.width, H = rect.height;

        const data = json.data;
        const fechas = data.map(function(d) { return d.fecha ? d.fecha.slice(5,10) : ''; }).slice(-30);
        const enviados = data.map(function(d) { return parseInt(d.enviados||0); }).slice(-30);
        const entregados = data.map(function(d) { return parseInt(d.entregados||0); }).slice(-30);
        const fallidos = data.map(function(d) { return parseInt(d.fallidos||0); }).slice(-30);
        const max = Math.max(1, ...enviados.map(function(v,i){return v+entregados[i]+fallidos[i];}));

        const pad = {top:20, bottom:40, left:45, right:15};
        const chartW = W - pad.left - pad.right;
        const chartH = H - pad.top - pad.bottom;
        const barW = Math.min(20, chartW / fechas.length * 0.6);

        ctx.clearRect(0, 0, W, H);
        const isDark = document.documentElement.getAttribute('data-tema') === 'oscuro';
        const textColor = isDark ? '#94a3b8' : '#6b7280';

        // Grid líneas
        ctx.strokeStyle = isDark ? '#334155' : '#e5e7eb';
        ctx.lineWidth = 1;
        for (let i = 0; i <= 4; i++) {
            const y = pad.top + (chartH / 4) * i;
            ctx.beginPath(); ctx.moveTo(pad.left, y); ctx.lineTo(W - pad.right, y); ctx.stroke();
            ctx.fillStyle = textColor;
            ctx.font = '10px sans-serif';
            ctx.textAlign = 'right';
            ctx.fillText(Math.round(max * (4-i)/4), pad.left - 8, y + 4);
        }

        // Barras
        const colores = {enviados:'#1a73e8', entregados:'#10b981', fallidos:'#ef4444'};
        fechas.forEach(function(f, i) {
            const x = pad.left + (chartW / fechas.length) * i + (chartW / fechas.length - barW) / 2;
            let yBase = pad.top + chartH;

            [enviados, entregados, fallidos].forEach(function(arr, j) {
                const h = (arr[i] / max) * chartH;
                if (h > 0) {
                    const coloresArr = ['#1a73e8','#10b981','#ef4444'];
                    ctx.fillStyle = coloresArr[j];
                    ctx.fillRect(x, yBase - h, barW, h);
                    yBase -= h;
                }
            });

            // Fechas
            if (i % 5 === 0 || i === fechas.length - 1) {
                ctx.fillStyle = textColor;
                ctx.font = '9px sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(f, x + barW/2, pad.top + chartH + 18);
            }
        });

        // Leyenda
        const leyendas = [
            {label:'Enviados', color:'#1a73e8'},
            {label:'Entregados', color:'#10b981'},
            {label:'Fallidos', color:'#ef4444'}
        ];
        const lx = pad.left + 10, ly = pad.top + 12;
        leyendas.forEach(function(l, i) {
            ctx.fillStyle = l.color;
            ctx.fillRect(lx + i*120, ly, 12, 12);
            ctx.fillStyle = textColor;
            ctx.font = '11px sans-serif';
            ctx.textAlign = 'left';
            ctx.fillText(l.label, lx + i*120 + 18, ly + 11);
        });

    } catch(e) { console.error('Error gráfico:', e); }
}

// Inicializar
document.addEventListener('DOMContentLoaded', function() {
    cargarDashboard();
    cargarGrafico();
    setInterval(cargarDashboard, 30000);
    window.addEventListener('resize', cargarGrafico);
});
</script>

<?php include dirname(__DIR__) . '/templates/layout/footer.php'; ?>