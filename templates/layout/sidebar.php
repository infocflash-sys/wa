<?php
/**
 * Sidebar de navegación
 */
$moduloActual = $_GET['mod'] ?? 'dashboard';
?>

<nav class="sidebar" id="sidebar">
    <div class="sidebar-menu">
        <a href="<?= BASE_URL ?>?mod=dashboard" class="sidebar-item <?= $moduloActual === 'dashboard' ? 'active' : '' ?>" data-mod="dashboard">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/>
                <rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>
            </svg>
            <span>Dashboard</span>
        </a>
        <a href="<?= BASE_URL ?>?mod=devices" class="sidebar-item <?= $moduloActual === 'devices' ? 'active' : '' ?>" data-mod="devices">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M22 12h-4l-3 9L9 3l-3 9H2"/>
            </svg>
            <span>Dispositivos</span>
        </a>
        <a href="<?= BASE_URL ?>?mod=messages" class="sidebar-item <?= $moduloActual === 'messages' ? 'active' : '' ?>" data-mod="messages">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/>
            </svg>
            <span>Mensajes</span>
        </a>
        <a href="<?= BASE_URL ?>?mod=erp" class="sidebar-item <?= $moduloActual === 'erp' ? 'active' : '' ?>" data-mod="erp">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/>
                <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>
            </svg>
            <span>ERP</span>
        </a>
        <a href="<?= BASE_URL ?>?mod=antidetection" class="sidebar-item <?= $moduloActual === 'antidetection' ? 'active' : '' ?>" data-mod="antidetection">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
            </svg>
            <span>Anti-Detección</span>
        </a>
    </div>
    <div class="sidebar-footer">
        <span class="sidebar-version">v<?= APP_VERSION ?></span>
    </div>
</nav>