<?php
// plantillas/informativa.php
// OWASP: Bloqueo estricto contra ejecución directa con código HTTP 403
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__ || !isset($pagina,$config)) {
    http_response_code(403);
    exit('Acceso denegado');
}

// Respaldos defensivos por si se invoca sin los helpers previos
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
        $limpio = strip_tags($texto, '<p><br><b><strong><i><em><u><s><ul><ol><li><a><h2><h3><h4><h5><h6><blockquote><span><div><sub><sup>');$limpio = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $limpio) ?? '';$limpio = preg_replace('/\b(href|src)\s*=\s*(["\']?)\s*(?:javascript|vbscript|data)\s*:[^"\'\s>]*/i', '$1=$2#', $limpio) ?? '';$limpio = preg_replace('/style\s*=\s*(["\'])[^"\']*(?:expression\s*\(|javascript\s*:|behavior\s*:)[^"\']*\1/i', '', $limpio) ?? '';
        return preg_replace('/<a\b(?![^>]*\brel=)([^>]*)>/i', '<a rel="noopener noreferrer"$1>', $limpio) ?? $limpio;
    }
}

$hero_default = 'assets/img/banner/Mesa-de-trabajo-25.png';$hero = (!empty($config['imagen_hero']) && es_ruta_imagen_local($config['imagen_hero']))
    ? $config['imagen_hero']
    : $hero_default;

$contenido_raw  = trim((string)($config['historia'] ?? ''));$contenido_html = $historia_segura ?? formatear_texto_publico($contenido_raw);

$galeria_raw = (isset($config['imagenes_adicionales']) && is_array($config['imagenes_adicionales']))
    ? $config['imagenes_adicionales']
    : [];
$galeria = array_values(array_filter($galeria_raw, static fn($img) => is_string($img) && es_ruta_imagen_local($img)));
?>

<style>
    .landing-informativa-hero {
        min-height: 50vh;
        padding: 90px 0 110px;
        background-position: center center;
        background-size: cover;
        background-repeat: no-repeat;
    }
    .landing-informativa-cuerpo p {
        margin-bottom: 1.25rem;
    }
    .landing-informativa-cuerpo p:last-child {
        margin-bottom: 0;
    }
    .landing-informativa-cuerpo img {
        max-width: 100%;
        height: auto;
        border-radius: 0.5rem;
    }
</style>

<main class="bg-light pb-5">

    <!-- Hero / Portada Institucional -->
    <section class="landing-hero landing-informativa-hero shadow-sm" style="background-image: url('<?= e($hero) ?>');">
        <div class="articulo-overlay" style="background: rgba(17, 17, 17, 0.62);"></div>
        <div class="container position-relative text-white d-flex flex-column justify-content-center h-100 z-2 px-3">
            <h1 class="display-4 fw-bold text-uppercase mb-0 text-shadow text-center"><?= e($pagina['titulo']) ?></h1>
        </div>
    </section>

    <!-- Contenido Principal (Sin .my-4 para permitir el traslape negativo sobre el Hero) -->
    <?php if ($contenido_html !== ''): ?>
    <section class="container pb-4 mb-4 position-relative z-3" style="margin-top: -65px;">
        <div class="row justify-content-center">
            <div class="col-lg-10">
                <article class="bg-white p-4 p-md-5 rounded-4 shadow border-top border-4" style="border-top-color: var(--verde-principal) !important;">
                    <div class="fs-5 landing-informativa-cuerpo" style="line-height: 1.85; color: #4a4a4a;">
                        <?= $contenido_html ?>
                    </div>
                </article>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <?php
    // Renderizar módulos dinámicos (primero los ubicados debajo del texto y luego los del final)
    if (function_exists('renderizar_modulos_landing') && !empty($config['modulos'])) {
        renderizar_modulos_landing($config['modulos'], 'despues_texto');
        renderizar_modulos_landing($config['modulos'], 'final_pagina');
    }
    ?>

    <!-- Galería de Imágenes Inferior (Mosaico Accesible) -->
    <?php if (!empty($galeria)): ?>
    <section class="container py-4">
        <h2 class="h4 fw-bold mb-4 text-uppercase text-center" style="color: var(--verde-principal); letter-spacing: 1px;">Galería</h2>
        <div class="row g-3 justify-content-center">
            <?php foreach ($galeria as $idx =>$img): ?>
            <div class="col-6 col-md-4 col-lg-3">
                <button type="button"
                        class="btn p-0 border-0 w-100 overflow-hidden rounded shadow-sm h-100 d-block bg-white"
                        data-bs-toggle="modal"
                        data-bs-target="#imageLightboxModal"
                        data-img-url="<?= e($img) ?>"
                        aria-label="Ampliar imagen <?= $idx + 1 ?> de la galería">
                    <img src="<?= e($img) ?>"
                         class="img-fluid w-100 transition-scale object-fit-cover"
                         alt="Galería <?= e($pagina['titulo']) ?> - Foto <?=$idx + 1 ?>"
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