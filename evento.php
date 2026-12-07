<?php
/**
 * evento.php (Front Controller público de Landing Pages)
 * Protección OWASP contra LFI, XSS, URLs inseguras en iframes y acceso a borradores inactivos
 */
require_once __DIR__ . '/admin/config/db.php';
global $db;

if (!function_exists('formatear_texto_publico')) {
    function formatear_texto_publico(?string $texto): string {
        $texto = trim((string)$texto);
        if ($texto === '') return '';
        if (preg_match('/<(p|br|strong|b|em|i|u|s|ul|ol|li|h[1-6]|blockquote|span|div|a|sub|sup)\b/i', $texto) !== 1) {
            return nl2br(htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false), false);
        }
        $limpio = strip_tags($texto, '<p><br><b><strong><i><em><u><s><ul><ol><li><a><h2><h3><h4><h5><h6><blockquote><span><div><sub><sup>');
        $limpio = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $limpio) ?? '';
        $limpio = preg_replace('/\b(href|src)\s*=\s*(["\']?)\s*(?:javascript|vbscript|data)\s*:[^"\'\s>]*/i', '$1=$2#', $limpio) ?? '';
        $limpio = preg_replace('/style\s*=\s*(["\'])[^"\']*(?:expression\s*\(|javascript\s*:|behavior\s*:)[^"\']*\1/i', '', $limpio) ?? '';
        return preg_replace('/<a\b(?![^>]*\brel=)([^>]*)>/i', '<a rel="noopener noreferrer"$1>', $limpio) ?? $limpio;
    }
}

if (!function_exists('es_ruta_imagen_local')) {
    function es_ruta_imagen_local(?string $ruta): bool {
        $ruta = trim((string)$ruta);
        return $ruta !== '' && preg_match('#^assets/img/[a-zA-Z0-9_\-/\.]+$#', $ruta) === 1 && !str_contains($ruta, '..');
    }
}

// 1. OWASP: Validación por lista blanca estricta del formato de slug (solo minúsculas, números y guiones)
$slug_raw = strtolower(trim((string)($_GET['slug'] ?? '')));
$es_slug_valido = ($slug_raw !== '' && strlen($slug_raw) <= 100 && preg_match('/^[a-z0-9-]+$/', $slug_raw) === 1);

$pagina = false;
if ($es_slug_valido) {
    try {
        $pagina = $db->getLandingBySlug($slug_raw);
    } catch (Throwable $e) {
        error_log('Error en evento.php: ' . $e->getMessage());
    }
}

// 2. Respuesta 404 integrada al diseño institucional si no existe o tiene activo = 0
if (!$pagina) {
    http_response_code(404);
    $page_title = 'Evento no disponible';
    include __DIR__ . '/includes/head.php';
    include __DIR__ . '/includes/navbar.php';
    ?>
    <main class="py-5" style="background-color: #f8f9fa; min-height: 60vh; display: flex; align-items: center;">
        <div class="container text-center py-5">
            <div class="bg-white p-4 p-md-5 rounded-4 shadow-sm mx-auto border-top border-4" style="max-width: 580px; border-top-color: var(--verde-principal) !important;">
                <i class="bi bi-calendar-x display-3 text-secondary mb-3 d-block" aria-hidden="true"></i>
                <h1 class="h3 fw-bold text-dark mb-2">Página o evento no disponible</h1>
                <p class="text-muted mb-4">El enlace solicitado no existe o se encuentra actualmente en modo borrador.</p>
                <a href="index.php" class="btn btn-rojo px-4 py-2">
                    <i class="bi bi-house me-2" aria-hidden="true"></i>Volver al Inicio
                </a>
            </div>
        </div>
    </main>
    <?php
    include __DIR__ . '/includes/footer.php';
    exit;
}

// 3. Desempaquetar y blindar la configuración JSON para evitar avisos PHP 8+ e inyecciones en plantillas
$config_default = [
    'imagen_hero'          => '',
    'historia'             => '',
    'imagenes_adicionales' => [],
    'precios'              => [],
    'link_iframe'          => '',
    'modulos'              => []
];

$json_decodificado = !empty($pagina['configuracion_json'])
    ? json_decode($pagina['configuracion_json'], true)
    : [];
$config = array_merge($config_default, is_array($json_decodificado) ? $json_decodificado : []);
$config['modulos'] = is_array($config['modulos']) ? $config['modulos'] : [];

require_once __DIR__ . '/includes/landing_modulos.php';

// Validar imagen Hero y galería adicional contra rutas corruptas o externas
if (!es_ruta_imagen_local($config['imagen_hero'])) {
    $config['imagen_hero'] = '';
}
$config['imagenes_adicionales'] = is_array($config['imagenes_adicionales'])
    ? array_values(array_filter($config['imagenes_adicionales'], static fn($img) => is_string($img) && es_ruta_imagen_local($img)))
    : [];

// OWASP: Asegurar que link_iframe solo permita URLs HTTP/HTTPS válidas (bloquea javascript: y data:)
$iframe_raw = trim((string)$config['link_iframe']);
$esquema_iframe = strtolower((string)parse_url($iframe_raw, PHP_URL_SCHEME));
if ($iframe_raw === '' || !filter_var($iframe_raw, FILTER_VALIDATE_URL) || !in_array($esquema_iframe, ['https', 'http'], true)) {
    $config['link_iframe'] = '';
}

// Variable auxiliar con HTML de TinyMCE o texto plano ya sanitizado lista para las plantillas
$historia_segura = formatear_texto_publico((string)$config['historia']);

// 4. Escapar título de pestaña sin duplicar entidades previas
$page_title = htmlspecialchars((string)$pagina['titulo'], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false);

include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/navbar.php';

// 5. OWASP A01/A03: Enrutamiento mediante mapa estático absoluto (cero concatenación de cadenas en include)
$mapa_plantillas = [
    'torneo'      => __DIR__ . '/plantillas/torneo.php',
    'informativa' => __DIR__ . '/plantillas/informativa.php'
];

$clave_plantilla = (string)($pagina['plantilla'] ?? '');

if (isset($mapa_plantillas[$clave_plantilla]) && is_file($mapa_plantillas[$clave_plantilla])) {
    include $mapa_plantillas[$clave_plantilla];
} else {
    echo '<div class="container my-5 py-5 text-center"><h2 class="h4 text-muted">Plantilla en mantenimiento.</h2></div>';
}

include __DIR__ . '/includes/footer.php';