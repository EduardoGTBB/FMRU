<?php
// admin/logout.php
require_once __DIR__ . '/config/seguridad.php';
iniciar_sesion_segura();

// 1. Vaciar todas las variables de sesión en memoria
$_SESSION = [];

// 2. Expirar la cookie de sesión en el navegador (OWASP Session Management)
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        [
            'expires'  => time() - 42000,
            'path'     => $params['path'],
            'domain'   => $params['domain'],
            'secure'   => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?: 'Lax'
        ]
    );
}

// 3. Destruir sesión en servidor y limpiar caché de almacenamiento del sitio
session_destroy();
if (!headers_sent()) {
    header('Clear-Site-Data: "cache", "storage"');
}

header('Location: index.php');
exit;