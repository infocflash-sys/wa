<!DOCTYPE html>
<html lang="es" data-tema="<?= $_COOKIE['wa_tema'] ?? 'claro' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#1a73e8">
    <title><?= APP_NAME ?> v<?= APP_VERSION ?></title>
    
    <!-- CSS -->
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/dark.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/responsive.css">
    
    <!-- Favicon (SVG inline) -->
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>💬</text></svg>">
</head>
<body>
    <div id="app">
        <!-- Barra superior -->
        <header class="topbar">
            <div class="topbar-left">
                <button class="btn-icon sidebar-toggle" id="sidebarToggle" aria-label="Menú">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M3 12h18M3 6h18M3 18h18"/>
                    </svg>
                </button>
                <a href="<?= BASE_URL ?>" class="topbar-brand">
                    <span class="brand-icon">💬</span>
                    <div class="brand-text">
                        <span class="brand-title"><?= APP_NAME ?></span>
                        <span class="brand-subtitle">Gestión de Comunicaciones</span>
                    </div>
                </a>
            </div>
            <div class="topbar-right">
                <button class="btn-icon" id="themeToggle" title="Cambiar tema" aria-label="Cambiar tema">
                    <svg class="icon-sun" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/>
                    </svg>
                    <svg class="icon-moon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79z"/>
                    </svg>
                </button>
                <div class="user-menu" id="userMenu">
                    <button class="btn-user" id="userMenuBtn">
                        <span class="user-avatar" id="userAvatar">U</span>
                        <span class="user-name" id="userName">Usuario</span>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M6 9l6 6 6-6"/>
                        </svg>
                    </button>
                    <div class="user-dropdown" id="userDropdown">
                        <div class="dropdown-header">
                            <span class="dropdown-user-name" id="dropdownUserName">Usuario</span>
                            <span class="dropdown-user-email" id="dropdownUserEmail">usuario@email.com</span>
                        </div>
                        <div class="dropdown-divider"></div>
                        <a href="#" class="dropdown-item" onclick="event.preventDefault(); cerrarSesion();">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/>
                            </svg>
                            Cerrar sesión
                        </a>
                    </div>
                </div>
            </div>
        </header>

        <!-- Contenedor principal -->
        <div class="app-body">
            <?php include dirname(__DIR__) . '/layout/sidebar.php'; ?>
            <main class="main-content" id="mainContent">