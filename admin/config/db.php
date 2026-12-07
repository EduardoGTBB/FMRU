<?php
// admin/config/db.php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Acceso denegado');
}

$host    = getenv('FMRU_DB_HOST') ?: 'localhost';
$dbname  = getenv('FMRU_DB_NAME') ?: 'fmru';
$db_user = getenv('FMRU_DB_USER') ?: 'root';
$db_pass = getenv('FMRU_DB_PASS') ?: 'root'; 

$opciones_pdo = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Manejo estricto de errores
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // Ahorra 50% de RAM al no duplicar índices numéricos
    PDO::ATTR_EMULATE_PREPARES   => false,                  // OWASP: Sentencias preparadas nativas en MySQL
];

try {
    $pdo = new PDO("mysql:host={$host};dbname={$dbname};charset=utf8mb4", $db_user, $db_pass, $opciones_pdo);
} catch (PDOException $e) {
    // OWASP A05: Registrar detalle técnico en log privado sin exponer credenciales en pantalla
    error_log('Error PDO FMRU: ' . $e->getMessage());
    http_response_code(503);
    exit('Servicio temporalmente no disponible.');
}

// Función global ligera para escape de salidas contra XSS (usada en público y admin)
if (!function_exists('e')) {
    function e($string): string {
        return htmlspecialchars((string)$string, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}

// Inyección de la capa de consultas
require_once __DIR__ . '/consultas.php';
$db = new GestorConsultas($pdo);

// Carga contextual: solo incluye seguridad administrativa si el script en ejecución vive dentro de /admin
$script_ejecutado = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
$directorio_admin = realpath(dirname(__DIR__)) ?: '';

if ($directorio_admin !== '' && str_starts_with($script_ejecutado, $directorio_admin . DIRECTORY_SEPARATOR)) {
    require_once __DIR__ . '/seguridad.php';
}

// Formateador híbrido seguro para vistas públicas (soporta texto plano histórico + HTML de TinyMCE sin XSS)
if (!function_exists('formatear_texto_publico')) {
    function formatear_texto_publico(?string $texto): string {
        $texto = trim((string)$texto);
        if ($texto === '') {
            return '';
        }

        $tiene_html = preg_match('/<(p|br|strong|b|em|i|u|s|ul|ol|li|h[1-6]|blockquote|span|div|a|sub|sup)\b/i', $texto) === 1;

        if (!$tiene_html) {
            // Texto plano legado: escapa sin duplicar entidades existentes (ó) y conserva saltos de línea
            $seguro = htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false);
            return nl2br($seguro, false);
        }

        // Contenido enriquecido TinyMCE: defensa en profundidad OWASP antes de imprimir en público
        $etiquetas_permitidas = '<p><br><b><strong><i><em><u><s><ul><ol><li><a><h2><h3><h4><h5><h6><blockquote><span><div><sub><sup>';
        $limpio = strip_tags($texto, $etiquetas_permitidas);
        $limpio = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $limpio) ?? '';
        $limpio = preg_replace('/\b(href|src)\s*=\s*(["\']?)\s*(?:javascript|vbscript|data)\s*:[^"\'\s>]*/i', '$1=$2#', $limpio) ?? '';
        $limpio = preg_replace('/style\s*=\s*(["\'])[^"\']*(?:expression\s*\(|javascript\s*:|behavior\s*:)[^"\']*\1/i', '', $limpio) ?? '';
        // Asegurar rel="noopener noreferrer" en enlaces externos creados desde el editor
        $limpio = preg_replace('/<a\b(?![^>]*\brel=)([^>]*)>/i', '<a rel="noopener noreferrer"$1>', $limpio) ?? $limpio;

        return $limpio;
    }
}

if (!function_exists('es_ruta_imagen_local')) {
    function es_ruta_imagen_local(?string $ruta): bool {
        $ruta = trim((string)$ruta);
        return $ruta !== '' && preg_match('#^assets/img/[a-zA-Z0-9_\-/\.]+$#', $ruta) === 1 && !str_contains($ruta, '..');
    }
}

if (!function_exists('fecha_espanol')) {
    function fecha_espanol(?string $fecha): string {
        if (empty($fecha)) {
            return '';
        }
        try {
            $dt = new DateTimeImmutable($fecha);
        } catch (Throwable $e) {
            return '';
        }
        $meses = [
            1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril',
            5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto',
            9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'
        ];
        return (int)$dt->format('d') . ' de ' . $meses[(int)$dt->format('n')] . ' de ' . $dt->format('Y');
    }
}