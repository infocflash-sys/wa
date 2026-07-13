<?php
/**
 * ---------------------------------------------------------------------------
 * INSTALADOR - Configuración inicial del sistema
 * ---------------------------------------------------------------------------
 * 
 * Ejecutar UNA SOLA VEZ desde el navegador para:
 * 1. Crear la base de datos y tablas
 * 2. Configurar conexión a BD
 * 3. Crear usuario administrador inicial
 * 4. Configurar API Key de OpenWA
 *
 * @package ComunicacionWA
 * @version 1.0.0
 */

// ===== MODO INSTALACIÓN =====
define('WA_ACCESS', true);
define('WA_INSTALLING', true);
error_reporting(E_ALL);
ini_set('display_errors', '1');

// ===== FUNCIONES AUXILIARES =====
function mostrar($mensaje, $tipo = 'info') {
    $iconos = ['success' => '✅', 'error' => '❌', 'info' => 'ℹ️', 'warning' => '⚠️'];
    echo '<div class="msg msg-' . $tipo . '">' . ($iconos[$tipo] ?? '') . ' ' . htmlspecialchars($mensaje) . '</div>';
    ob_flush(); flush();
}

function testDB($host, $port, $user, $pass, $dbname) {
    try {
        $pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 5
        ]);
        // Crear BD si no existe
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbname}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `{$dbname}`");
        return $pdo;
    } catch (PDOException $e) {
        return null;
    }
}

// ===== PROCESAR FORMULARIO =====
$paso = $_POST['paso'] ?? 1;
$error = '';
$exito = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($paso == 1) {
        // Paso 1: Configurar BD
        $host = $_POST['db_host'] ?? 'localhost';
        $port = $_POST['db_port'] ?? '3306';
        $user = $_POST['db_user'] ?? '';
        $pass = $_POST['db_pass'] ?? '';
        $dbname = $_POST['db_name'] ?? 'comunicacion_wa';

        $pdo = testDB($host, $port, $user, $pass, $dbname);
        if ($pdo) {
            // Ejecutar schema.sql
            $schema = file_get_contents(__DIR__ . '/config/schema.sql');
            if ($schema) {
                try {
                    // Reemplazar USE y CREATE DATABASE
                    $schema = preg_replace('/CREATE DATABASE.*?;/i', '', $schema);
                    $schema = preg_replace('/USE.*?;/i', '', $schema);
                    $statements = array_filter(array_map('trim', explode(';', $schema)));
                    
                    foreach ($statements as $stmt) {
                        if (!empty($stmt)) {
                            $pdo->exec($stmt);
                        }
                    }
                    
                    // Guardar configuración
                    $configContent = '<?php' . "\n" .
                        "define('DB_HOST', '" . addslashes($host) . "');\n" .
                        "define('DB_PORT', '" . addslashes($port) . "');\n" .
                        "define('DB_NAME', '" . addslashes($dbname) . "');\n" .
                        "define('DB_USER', '" . addslashes($user) . "');\n" .
                        "define('DB_PASS', '" . addslashes($pass) . "');\n" .
                        "define('DB_CHARSET', 'utf8mb4');\n" .
                        "define('DB_PREFIX', 'wa_');\n" .
                        "define('DB_OPTIONS', [\n" .
                        "    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,\n" .
                        "    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,\n" .
                        "    PDO::ATTR_EMULATE_PREPARES   => false,\n" .
                        "    PDO::MYSQL_ATTR_INIT_COMMAND => \"SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci\",\n" .
                        "]);\n";

                    file_put_contents(__DIR__ . '/config/database.php', $configContent);
                    $paso = 2;
                } catch (Exception $e) {
                    $error = 'Error ejecutando schema: ' . $e->getMessage();
                }
            }
        } else {
            $error = 'No se pudo conectar a la base de datos. Verifica los datos.';
        }
    } elseif ($paso == 2) {
        // Paso 2: Crear usuario admin
        $nombre = $_POST['admin_nombre'] ?? 'Administrador';
        $email = $_POST['admin_email'] ?? '';
        $password = $_POST['admin_password'] ?? '';
        $openwa_key = $_POST['openwa_key'] ?? '';

        if (empty($email) || empty($password)) {
            $error = 'Email y contraseña son obligatorios.';
        } elseif (strlen($password) < 6) {
            $error = 'La contraseña debe tener al menos 6 caracteres.';
        } else {
            try {
                require_once __DIR__ . '/config/database.php';
                require_once __DIR__ . '/lib/Database.php';
                
                $db = Database::obtenerInstancia();
                
                // Verificar si ya existe el usuario
                $stmt = $db->consulta("SELECT id FROM " . Database::tabla('usuarios') . " WHERE email = ?", [$email]);
                if (!$stmt->fetch()) {
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $db->consulta(
                        "INSERT INTO " . Database::tabla('usuarios') . " (nombre, email, password_hash, rol, activo, created_at) VALUES (?, ?, ?, 'admin', 1, NOW())",
                        [$nombre, $email, $hash]
                    );
                }

                // Guardar API Key de OpenWA
                if (!empty($openwa_key)) {
                    $stmt = $db->consulta("SELECT id FROM " . Database::tabla('configuracion') . " WHERE clave = 'openwa_api_key'");
                    if ($stmt->fetch()) {
                        $db->consulta("UPDATE " . Database::tabla('configuracion') . " SET valor = ? WHERE clave = 'openwa_api_key'", [$openwa_key]);
                    } else {
                        $db->consulta("INSERT INTO " . Database::tabla('configuracion') . " (clave, valor, tipo, descripcion, created_at) VALUES ('openwa_api_key', ?, 'string', 'API Key de OpenWA', NOW())", [$openwa_key]);
                    }
                }

                $exito = 'Instalación completada exitosamente.';
                $paso = 3;
            } catch (Exception $e) {
                $error = 'Error: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Instalación - Comunicación WA Grupo Flash</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh; display: flex; align-items: center; justify-content: center;
            padding: 20px;
        }
        .install-card {
            background: #fff; border-radius: 20px; box-shadow: 0 20px 60px rgba(0,0,0,0.15);
            padding: 40px; width: 100%; max-width: 520px;
        }
        h1 { font-size: 24px; text-align: center; margin-bottom: 8px; color: #1a1a2e; }
        .subtitle { text-align: center; color: #6b7280; font-size: 14px; margin-bottom: 28px; }
        .step { font-size: 13px; color: #6b7280; text-align: center; margin-bottom: 20px; }
        .step strong { color: #1a73e8; }
        .form-group { margin-bottom: 16px; }
        label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 4px; color: #374151; }
        input, select {
            width: 100%; padding: 10px 14px; border: 1px solid #e5e7eb; border-radius: 8px;
            font-size: 14px; transition: all 0.2s; outline: none;
        }
        input:focus { border-color: #1a73e8; box-shadow: 0 0 0 3px #e8f0fe; }
        .btn {
            width: 100%; padding: 12px; background: #1a73e8; color: #fff; border: none;
            border-radius: 8px; font-size: 16px; font-weight: 600; cursor: pointer;
            transition: all 0.2s; margin-top: 8px;
        }
        .btn:hover { background: #1557b0; transform: translateY(-1px); }
        .msg { padding: 12px 16px; border-radius: 8px; font-size: 14px; margin-bottom: 16px; }
        .msg-success { background: #d1fae5; color: #065f46; border: 1px solid #6ee7b7; }
        .msg-error { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        .msg-info { background: #dbeafe; color: #1e40af; border: 1px solid #93c5fd; }
        .msg-warning { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
        .success-actions { text-align: center; margin-top: 20px; }
        .success-actions a { display: inline-block; padding: 12px 24px; background: #10b981; color: #fff; text-decoration: none; border-radius: 8px; font-weight: 600; }
        .success-actions a:hover { background: #059669; }
        .hint { font-size: 12px; color: #9ca3af; margin-top: 4px; }
        @media (max-width: 480px) { .install-card { padding: 24px; } }
    </style>
</head>
<body>
    <div class="install-card">
        <h1>💬 <?= basename(__DIR__) ?></h1>
        <p class="subtitle">Asistente de instalación</p>

        <?php if ($error): ?>
            <div class="msg msg-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <?php if ($exito): ?>
            <div class="msg msg-success"><?= htmlspecialchars($exito) ?></div>
        <?php endif; ?>

        <?php if ($paso == 3): ?>
            <div class="msg msg-success">✅ Instalación completada</div>
            <div class="success-actions">
                <a href="login.php">Ir al inicio de sesión</a>
            </div>
            <p style="text-align:center;margin-top:16px;font-size:13px;color:#6b7280;">
                ⚠️ Por seguridad, elimina o protege este archivo (install.php) después de la instalación.
            </p>
        <?php elseif ($paso == 2): ?>
            <p class="step">Paso <strong>2</strong> de 2</p>
            <form method="post">
                <input type="hidden" name="paso" value="2">
                
                <h3 style="margin-bottom:16px;font-size:16px;">👤 Usuario Administrador</h3>
                <div class="form-group">
                    <label>Nombre completo</label>
                    <input type="text" name="admin_nombre" value="Administrador" required>
                </div>
                <div class="form-group">
                    <label>Email *</label>
                    <input type="email" name="admin_email" placeholder="admin@ejemplo.com" required>
                </div>
                <div class="form-group">
                    <label>Contraseña *</label>
                    <input type="password" name="admin_password" minlength="6" required>
                </div>

                <h3 style="margin:20px 0 16px;font-size:16px;">🔑 OpenWA API</h3>
                <div class="form-group">
                    <label>API Key de OpenWA</label>
                    <input type="text" name="openwa_key" placeholder="Ingresa tu API Key (opcional)">
                    <p class="hint">Se puede configurar después desde el panel.</p>
                </div>

                <button type="submit" class="btn">Completar Instalación</button>
            </form>
        <?php else: ?>
            <p class="step">Paso <strong>1</strong> de 2</p>
            <form method="post">
                <input type="hidden" name="paso" value="1">
                
                <h3 style="margin-bottom:16px;font-size:16px;">🗄️ Base de Datos</h3>
                <div class="form-group">
                    <label>Host</label>
                    <input type="text" name="db_host" value="localhost" required>
                </div>
                <div class="form-group">
                    <label>Puerto</label>
                    <input type="number" name="db_port" value="3306" required>
                </div>
                <div class="form-group">
                    <label>Base de datos</label>
                    <input type="text" name="db_name" value="comunicacion_wa" required>
                </div>
                <div class="form-group">
                    <label>Usuario</label>
                    <input type="text" name="db_user" required>
                </div>
                <div class="form-group">
                    <label>Contraseña</label>
                    <input type="password" name="db_pass">
                </div>

                <button type="submit" class="btn">Configurar Base de Datos</button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>