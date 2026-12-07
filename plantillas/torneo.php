<?php
// plantillas/torneo.php
// OWASP: Bloqueo estricto contra ejecución directa con código HTTP 403
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__ || !isset($pagina, $config)) {
    http_response_code(403);
    exit('Acceso denegado');
}

if (!function_exists('es_ruta_imagen_local')) {
    function es_ruta_imagen_local(?string $ruta): bool {
        $ruta = trim((string)$ruta);
        return $ruta !== '' && preg_match('#^assets/img/[a-zA-Z0-9_\-/\.]+$#', $ruta) === 1 && !str_contains($ruta, '..');
    }
}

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

$hero_default = 'assets/img/banner/Mesa-de-trabajo-25.png';
$hero = (!empty($config['imagen_hero']) && es_ruta_imagen_local($config['imagen_hero']))
    ? $config['imagen_hero']
    : $hero_default;

$historia_raw  = trim((string)($config['historia'] ?? ''));
$historia_html = $historia_segura ?? formatear_texto_publico($historia_raw);

$precios = (isset($config['precios']) && is_array($config['precios'])) ? $config['precios'] : [];

$galeria_raw = (isset($config['imagenes_adicionales']) && is_array($config['imagenes_adicionales']))
    ? $config['imagenes_adicionales']
    : [];
$galeria = array_values(array_filter($galeria_raw, static fn($img) => is_string($img) && es_ruta_imagen_local($img)));

// OWASP: Validación de protocolo y aislamiento de origen para el iframe de registro
$link_iframe = trim((string)($config['link_iframe'] ?? ''));
$esquema_url = strtolower((string)parse_url($link_iframe, PHP_URL_SCHEME));
$host_iframe = strtolower((string)parse_url($link_iframe, PHP_URL_HOST));
$host_local  = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));

if ($link_iframe !== '' && (!filter_var($link_iframe, FILTER_VALIDATE_URL) || !in_array($esquema_url, ['https', 'http'], true))) {
    $link_iframe = '';
}

// OWASP HTML5 Sandbox: Solo conceder allow-same-origin si el dominio es externo al portal FMRU
$es_origen_externo = ($host_iframe !== '' && $host_iframe !== $host_local);
$atributos_sandbox = $es_origen_externo
    ? 'allow-scripts allow-same-origin allow-forms allow-popups allow-popups-to-escape-sandbox'
    : 'allow-scripts allow-forms';
?>

<style>
    .torneo-hero-poster {
        min-height: 58vh;
        background-position: center center;
        background-size: cover;
        background-repeat: no-repeat;
    }
    @media (min-width: 992px) {
        .torneo-hero-poster {
            min-height: 85vh;
        }
    }
    /* Evita desborde horizontal en teléfonos por transform: scale(1.05) de .fase-activa */
    @media (max-width: 767.98px) {
        .price-card-torneo.fase-activa {
            transform: none !important;
        }
    }
    .torneo-historia-texto p {
        margin-bottom: 1.25rem;
    }
    .torneo-historia-texto ul,
    .torneo-historia-texto ol {
        display: inline-block;
        text-align: left;
        margin-bottom: 1.25rem;
    }
    .torneo-iframe-wrapper {
        width: 100%;
        min-height: 600px;
        height: 70vh;
        max-height: 760px;
    }
</style>

<main class="torneo-bg-arena pb-5 overflow-x-hidden">

    <!-- 1. Hero / Portada del Torneo -->
    <section class="landing-hero torneo-hero-poster shadow" style="background-image: url('<?= e($hero) ?>');">
        <div class="articulo-overlay" style="background: rgba(17, 17, 17, 0.42);"></div>

        <div class="container position-relative text-white d-flex flex-column justify-content-center h-100 z-2 pt-5 px-3">
            <h1 class="display-3 fw-bold text-uppercase mb-3 text-shadow text-center"><?= e($pagina['titulo']) ?></h1>
        </div>
    </section>

    <!-- 2. Historia / Descripción Central -->
    <?php if ($historia_html !== ''): ?>
    <section class="container py-5 my-3">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="text-center mb-4">
                    <h2 class="h5 fw-bold text-uppercase" style="color: var(--verde-principal); letter-spacing: 2px;">
                        <i class="bi bi-gem me-2 text-warning" aria-hidden="true"></i>Sobre el Torneo<i class="bi bi-gem ms-2 text-warning" aria-hidden="true"></i>
                    </h2>
                </div>
                <div class="torneo-historia-texto">
                    <?= $historia_html ?>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <?php
    if (function_exists('renderizar_modulos_landing') && !empty($config['modulos'])) {
        renderizar_modulos_landing($config['modulos'], 'despues_texto');
    }
    ?>

    <!-- 3. Tarjetas de Fases Dinámicas -->
    <?php if (!empty($precios)): ?>
    <section class="container py-5">
        <div class="text-center mb-5">
            <h2 class="h3 fw-bold text-uppercase" style="color: var(--verde-principal); letter-spacing: 2px;">
                Fases de Inscripción
            </h2>
        </div>

        <div class="row g-4 justify-content-center row-cols-1 row-cols-md-2 row-cols-lg-<?= count($precios) > 3 ? '4' : '3' ?>">
            <?php foreach ($precios as $precio): ?>
                <?php
                if (!is_array($precio)) continue;
                $activa    = (($precio['estado'] ?? '') === 'activa');
                $monto_num = (float)($precio['monto'] ?? 0);
                $decimales = (floor($monto_num) != $monto_num) ? 2 : 0;
                ?>
                <div class="col">
                    <div class="price-card-torneo text-center pb-4 shadow-sm <?= $activa ? 'fase-activa' : '' ?>">
                        <div class="price-badge-torneo shadow-sm">
                            <?= e($precio['nombre'] ?? 'Fase') ?>
                        </div>

                        <div class="price-amount-torneo">
                            $<?= number_format($monto_num, $decimales) ?> <span class="fs-5 text-muted fw-bold">MXN</span>
                        </div>

                        <ul class="list-unstyled text-start px-4 mt-auto mb-2 text-muted fw-semibold">
                            <li class="mb-3 border-bottom pb-2"><i class="bi bi-check-circle-fill text-success me-2" aria-hidden="true"></i>Inscripción al torneo</li>
                            <li class="mb-3 border-bottom pb-2"><i class="bi bi-check-circle-fill text-success me-2" aria-hidden="true"></i>Asistencia médica en campo</li>
                            <li><i class="bi bi-check-circle-fill text-success me-2" aria-hidden="true"></i>Tercer Tiempo</li>
                        </ul>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- 4. Iframe de Registro (Adaptable a Móviles + Respaldo Externo) -->
    <?php if ($link_iframe !== ''): ?>
    <section class="container py-5">
        <div class="row justify-content-center">
            <div class="col-lg-10 text-center">
                <h2 class="h4 fw-bold mb-3 text-uppercase" style="color: var(--verde-principal); letter-spacing: 2px;">
                    <i class="bi bi-cursor-fill me-2 text-warning" aria-hidden="true"></i>¡Regístrate!
                </h2>

                <div class="mb-3">
                    <a href="<?= e($link_iframe) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-dark rounded-pill px-3 fw-semibold">
                        <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Abrir formulario en pestaña nueva
                    </a>
                </div>

                <div class="bg-white p-2 p-md-3 rounded-4 shadow-lg border">
                    <iframe src="<?= e($link_iframe) ?>"
                            class="torneo-iframe-wrapper border-0 rounded-3"
                            title="Formulario de Registro - <?= e($pagina['titulo']) ?>"
                            sandbox="<?= $atributos_sandbox ?>"
                            referrerpolicy="strict-origin-when-cross-origin"
                            loading="lazy">
                    </iframe>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <?php
    if (function_exists('renderizar_modulos_landing') && !empty($config['modulos'])) {
        renderizar_modulos_landing($config['modulos'], 'final_pagina');
    }
    ?>

    <!-- 5. Galería de Imágenes Inferior (Mosaico Accesible) -->
    <?php if (!empty($galeria)): ?>
    <section class="container py-5 mt-4 border-top border-dark border-opacity-10">
        <h2 class="h4 fw-bold mb-4 text-uppercase text-center" style="color: var(--verde-principal); letter-spacing: 1px;">Galería del Evento</h2>
        <div class="row g-3 justify-content-center">
            <?php foreach ($galeria as $idx => $img): ?>
            <div class="col-6 col-md-4 col-lg-3">
                <button type="button"
                        class="btn p-0 border-0 w-100 overflow-hidden rounded shadow-sm h-100 d-block bg-white"
                        data-bs-toggle="modal"
                        data-bs-target="#imageLightboxModal"
                        data-img-url="<?= e($img) ?>"
                        aria-label="Ampliar imagen <?= $idx + 1 ?> del torneo">
                    <img src="<?= e($img) ?>"
                         class="img-fluid w-100 transition-scale object-fit-cover"
                         alt="Galería <?= e($pagina['titulo']) ?> - Foto <?= $idx + 1 ?>"
                         loading="lazy"
                         style="height: 240px; cursor: zoom-in;">
                </button>
            </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

</main>

<!-- Modal Lightbox Bootstrap 5.3 -->
<div class="modal fade" id="imageLightboxModal" tabindex="-1" aria-label="Vista ampliada de imagen" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content bg-transparent border-0">
            <div class="modal-header border-0 pb-0 justify-content-end position-absolute top-0 end-0 z-3 p-3">
                <button type="button"
                        class="btn btn-dark rounded-circle shadow d-flex align-items-center justify-content-center"
                        data-bs-dismiss="modal"
                        aria-label="Cerrar imagen"
                        style="width: 45px; height: 45px; border: 2px solid #ffffff;">
                    <i class="bi bi-x-lg fs-5 text-white" aria-hidden="true"></i>
                </button>
            </div>
            <div class="modal-body text-center p-0">
                <img id="lightboxImage" src="" class="img-fluid rounded shadow-lg" alt="Imagen maximizada" style="max-height: 90vh;">
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const lightboxModal = document.getElementById('imageLightboxModal');
    const lightboxImg = document.getElementById('lightboxImage');

    if (lightboxModal && lightboxImg) {
        lightboxModal.addEventListener('show.bs.modal', function (event) {
            const trigger = event.relatedTarget;
            if (!trigger) return;
            const imageUrl = trigger.getAttribute('data-img-url') || '';
            // OWASP: Cargar únicamente rutas locales válidas dentro de assets/img/
            if (/^assets\/img\/[a-zA-Z0-9_\-\/\.]+$/.test(imageUrl) && !imageUrl.includes('..')) {
                lightboxImg.src = imageUrl;
            }
        });

        lightboxModal.addEventListener('hidden.bs.modal', function () {
            lightboxImg.removeAttribute('src');
        });
    }
});
</script>