<?php
// articulo.php (Pública)
require_once __DIR__ . '/admin/config/db.php';
global $db;

// Respaldo defensivo en caso de que aún no se hayan agregado los helpers en db.php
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
if (!function_exists('fecha_espanol')) {
    function fecha_espanol(?string $fecha): string {
        if (empty($fecha)) return '';
        try { $dt = new DateTimeImmutable($fecha); } catch (Throwable $e) { return ''; }
        $meses = [1=>'enero',2=>'febrero',3=>'marzo',4=>'abril',5=>'mayo',6=>'junio',7=>'julio',8=>'agosto',9=>'septiembre',10=>'octubre',11=>'noviembre',12=>'diciembre'];
        return (int)$dt->format('d') . ' de ' . $meses[(int)$dt->format('n')] . ' de ' . $dt->format('Y');
    }
}

// 1. Validación estricta de ID positivo (OWASP)
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$noticia = $id ? $db->getNoticiaPublicaById($id, 'noticia') : false;

// 2. Si no existe o está apagada (activo = 0), devolver HTTP 404 conservando diseño institucional
if (!$noticia) {
    http_response_code(404);
    $page_title = 'Artículo no disponible';
    include __DIR__ . '/includes/head.php';
    include __DIR__ . '/includes/navbar.php';
    ?>
    <main class="py-5" style="background-color: #f8f9fa; min-height: 60vh; display: flex; align-items: center;">
        <div class="container text-center py-5">
            <div class="bg-white p-4 p-md-5 rounded-4 shadow-sm mx-auto border-top border-4" style="max-width: 580px; border-top-color: var(--rojo-institucional) !important;">
                <i class="bi bi-journal-x display-3 text-danger mb-3 d-block" aria-hidden="true"></i>
                <h1 class="h3 fw-bold text-dark mb-2">Artículo no disponible</h1>
                <p class="text-muted mb-4">La publicación que buscas no existe o no se encuentra habilitada públicamente en este momento.</p>
                <div class="d-flex flex-wrap justify-content-center gap-2">
                    <a href="noticias.php" class="btn btn-rojo px-4 py-2">Ver Noticias Recientes</a>
                    <a href="index.php" class="btn btn-outline-dark fw-semibold px-4 py-2">Ir al Inicio</a>
                </div>
            </div>
        </div>
    </main>
    <?php
    include __DIR__ . '/includes/footer.php';
    exit;
}

$page_title = e($noticia['titulo']);
$tiene_portada = es_ruta_imagen_local($noticia['imagen_url'] ?? '');
$estilo_hero = $tiene_portada
    ? "background-image: url('" . e($noticia['imagen_url']) . "');"
    : "background: linear-gradient(135deg, var(--verde-oscuro) 0%, #111111 100%);";

$galeria_cruda = !empty($noticia['imagenes_adicionales'])
    ? (json_decode($noticia['imagenes_adicionales'], true) ?: [])
    : [];
$galeria = array_values(array_filter($galeria_cruda, static fn($img) => is_string($img) && es_ruta_imagen_local($img)));

include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/navbar.php';
?>

<style>
    .articulo-header-hero {
        padding: 110px 0 115px;
        position: relative;
        background-color: var(--verde-oscuro);
        background-size: cover;
        background-position: center;
    }
    @media (min-width: 768px) {
        .articulo-header-hero {
            padding: 160px 0 140px;
        }
    }
    .articulo-cuerpo p {
        margin-bottom: 1.25rem;
    }
    .articulo-cuerpo img {
        max-width: 100%;
        height: auto;
        border-radius: 0.5rem;
    }
    .articulo-extracto p:last-child {
        margin-bottom: 0;
    }
</style>

<main style="background-color: #f8f9fa;">
    <!-- Cabecera Inmersiva (Hero) -->
    <header class="articulo-header-hero" style="<?= $estilo_hero ?>">
        <div class="articulo-overlay" style="position: absolute; inset: 0; background: linear-gradient(to bottom, rgba(17,17,17,0.45) 0%, rgba(17,17,17,0.88) 100%);"></div>

        <div class="container position-relative z-2">
            <div class="row justify-content-center text-center">
                <div class="col-lg-9">
                    <span class="badge bg-success mb-3 px-3 py-2 text-uppercase" style="letter-spacing: 1.5px; font-size: 0.85rem;">
                        <?= e($noticia['categoria']) ?>
                    </span>
                    <h1 class="display-5 fw-bold mb-4 text-white lh-sm"><?= e($noticia['titulo']) ?></h1>

                    <div class="d-flex flex-wrap justify-content-center align-items-center gap-3 gap-md-4 text-white fw-semibold">
                        <span>
                            <i class="bi bi-calendar-event me-2 text-danger" aria-hidden="true"></i><?= e(fecha_espanol($noticia['fecha_publicacion'])) ?>
                        </span>
                        <?php if (!empty($noticia['tiempo_lectura'])): ?>
                            <span>
                                <i class="bi bi-clock me-2 text-danger" aria-hidden="true"></i>Lectura: <?= e($noticia['tiempo_lectura']) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- Cuerpo Principal de la Noticia -->
    <div class="container mb-5 pb-5 position-relative z-3" style="margin-top: -75px;">
        <div class="row justify-content-center">
            <div class="col-lg-10">
                <article class="articulo-contenido bg-white p-4 p-md-5 rounded-4 shadow border-top border-4" style="border-top-color: var(--rojo-institucional) !important;">

                    <!-- Extracto / Entradilla -->
                    <?php if (!empty(trim((string)($noticia['extracto'] ?? '')))): ?>
                        <div class="lead fw-bold text-dark mb-5 border-start border-4 border-danger ps-3 ps-md-4 articulo-extracto" style="font-size: 1.2rem;">
                            <?= formatear_texto_publico($noticia['extracto']) ?>
                        </div>
                    <?php endif; ?>

                    <!-- Cuerpo Completo Dinámico -->
                    <div class="fs-5 text-secondary articulo-cuerpo" style="line-height: 1.8;">
                        <?php if (!empty(trim((string)($noticia['contenido'] ?? '')))): ?>
                            <?= formatear_texto_publico($noticia['contenido']) ?>
                        <?php else: ?>
                            <p>El cuerpo completo de esta noticia aún no ha sido redactado.</p>
                        <?php endif; ?>
                    </div>

                    <!-- Galería Dinámica de Imágenes -->
                    <?php if (!empty($galeria)): ?>
                    <div class="mt-5 pt-4 border-top">
                        <h4 class="fw-bold mb-4" style="color: var(--verde-principal);">Galería de Imágenes</h4>
                        <div class="row g-3">
                            <?php foreach ($galeria as $idx => $img): ?>
                            <div class="col-sm-6 col-lg-4">
                                <button type="button"
                                        class="btn p-0 border-0 w-100 overflow-hidden rounded shadow-sm h-100 d-block bg-light"
                                        data-bs-toggle="modal"
                                        data-bs-target="#imageLightboxModal"
                                        data-img-url="<?= e($img) ?>"
                                        aria-label="Ampliar imagen <?= $idx + 1 ?> de la galería">
                                    <img src="<?= e($img) ?>"
                                         class="img-fluid w-100 transition-scale object-fit-cover"
                                         alt="Fotografía <?= $idx + 1 ?> - <?= e($noticia['titulo']) ?>"
                                         loading="lazy"
                                         style="height: 220px; cursor: zoom-in;">
                                </button>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Controles -->
                    <div class="text-center mt-5 pt-4 border-top d-print-none">
                        <a href="noticias.php" class="btn btn-outline-dark fw-bold px-4 py-2 shadow-sm">
                            <i class="bi bi-arrow-left me-2" aria-hidden="true"></i>Volver a Noticias
                        </a>
                    </div>
                </article>
            </div>
        </div>
    </div>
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
                <img id="lightboxImage" src="" class="img-fluid rounded shadow-lg" alt="Imagen ampliada" style="max-height: 90vh;">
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
            // OWASP: Asegurar que solo se carguen rutas locales de assets/img/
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

<?php include __DIR__ . '/includes/footer.php'; ?>