<?php
// comunicado.php (Pública)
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
$noticia = $id ? $db->getNoticiaPublicaById($id, 'comunicado') : false;

// 2. Si no existe o está oculta (activo = 0), devolver HTTP 404 con navegación institucional
if (!$noticia) {
    http_response_code(404);
    $page_title = 'Nota de prensa no disponible';
    include __DIR__ . '/includes/head.php';
    include __DIR__ . '/includes/navbar.php';
    ?>
    <main class="py-5" style="background-color: #f4f6f9; min-height: 60vh; display: flex; align-items: center;">
        <div class="container text-center py-5">
            <div class="bg-white p-4 p-md-5 rounded-3 shadow-sm mx-auto" style="max-width: 580px; border-top: 6px solid var(--rojo-institucional);">
                <i class="bi bi-file-earmark-excel display-3 text-danger mb-3 d-block" aria-hidden="true"></i>
                <h1 class="h3 fw-bold text-dark mb-2">Nota de prensa no disponible</h1>
                <p class="text-muted mb-4">El comunicado solicitado no existe o fue retirado de circulación pública.</p>
                <a href="index.php" class="btn btn-dark fw-bold px-4 py-2">
                    <i class="bi bi-house me-2" aria-hidden="true"></i>Volver al Inicio
                </a>
            </div>
        </div>
    </main>
    <?php
    include __DIR__ . '/includes/footer.php';
    exit;
}

$page_title = 'Nota de Prensa: ' . e($noticia['titulo']);
$extracto_raw  = trim((string)($noticia['extracto'] ?? ''));
$contenido_raw = trim((string)($noticia['contenido'] ?? ''));

$galeria_cruda = !empty($noticia['imagenes_adicionales'])
    ? (json_decode($noticia['imagenes_adicionales'], true) ?: [])
    : [];
$galeria = array_values(array_filter($galeria_cruda, static fn($img) => is_string($img) && es_ruta_imagen_local($img)));

include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/navbar.php';
?>

<main class="prensa-container py-4 py-md-5 mb-5" style="background-color: #f4f6f9;">
    <div class="container my-3 my-md-4 pb-4">
        <article class="prensa-box bg-white rounded-3 shadow-sm mx-auto p-4 p-md-5" style="border-top: 6px solid var(--rojo-institucional); max-width: 900px;">
            <!-- Membrete Oficial -->
            <div class="text-center mb-4 mb-md-5">
                <img src="assets/img/logo/rugby-mexico-logo.png" alt="Logo FMRU" style="height: 75px;">
                <h6 class="mt-3 fw-bold text-danger text-uppercase" style="letter-spacing: 2.5px;">Nota de Prensa Oficial</h6>
            </div>

            <!-- Título y Metadatos -->
            <h1 class="h2 fw-bold text-dark mb-4 text-center lh-base px-md-4"><?= e($noticia['titulo']) ?></h1>

            <div class="prensa-meta d-flex flex-column flex-md-row justify-content-between align-items-md-center text-muted pb-3 mb-4" style="border-bottom: 2px solid #e9ecef; font-family: monospace; font-size: 0.95rem;">
                <span class="mb-2 mb-md-0"><strong>REF:</strong> NP-FMRU-<?= str_pad((string)(int)$noticia['id'], 4, '0', STR_PAD_LEFT) ?></span>
                <span><strong>FECHA:</strong> <?= e(fecha_espanol($noticia['fecha_publicacion'])) ?></span>
            </div>

            <!-- Cuerpo Oficial -->
            <div class="articulo-contenido" style="text-align: justify; font-size: 1.08rem; line-height: 1.8; color: #333333;">
                <p class="fw-bold text-dark">A toda la comunidad del Rugby Mexicano, medios de comunicación y público en general:</p>

                <p>Por este medio, la Federación Mexicana de Rugby, A.C. hace de su conocimiento lo siguiente:</p>

                <?php if ($extracto_raw !== ''): ?>
                    <div class="my-3"><?= formatear_texto_publico($extracto_raw) ?></div>
                <?php endif; ?>

                <?php if ($contenido_raw !== '' && $contenido_raw !== $extracto_raw): ?>
                    <div class="my-3"><?= formatear_texto_publico($contenido_raw) ?></div>
                <?php endif; ?>

                <p class="mt-5 pt-3 text-start">
                    Atentamente,<br>
                    <strong class="text-dark">Área de Comunicación Institucional</strong><br>
                    Federación Mexicana de Rugby, A.C.
                </p>
            </div>

            <!-- Anexos visuales opcionales si el comunicado incluye imágenes -->
            <?php if (!empty($galeria)): ?>
            <div class="mt-4 pt-4 border-top">
                <h6 class="fw-bold text-uppercase text-muted mb-3">Anexos Gráficos</h6>
                <div class="row g-3">
                    <?php foreach ($galeria as $idx => $img): ?>
                    <div class="col-sm-6">
                        <img src="<?= e($img) ?>" class="img-fluid rounded border shadow-sm w-100" alt="Anexo <?= $idx + 1 ?> - <?= e($noticia['titulo']) ?>" loading="lazy">
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Herramientas -->
            <div class="d-flex flex-wrap justify-content-center gap-2 mt-5 pt-4 border-top d-print-none">
                <button type="button" id="btnImprimirNota" class="btn btn-outline-dark fw-bold px-4 shadow-sm">
                    <i class="bi bi-printer me-2" aria-hidden="true"></i>Imprimir Nota
                </button>
                <a href="index.php" class="btn btn-dark fw-bold px-4 shadow-sm">
                    <i class="bi bi-house me-2" aria-hidden="true"></i>Volver al Inicio
                </a>
            </div>
        </article>
    </div>
</main>

<style>
@media print {
    body { background-color: #ffffff !important; }
    .prensa-container { padding: 0 !important; background-color: #ffffff !important; margin: 0 !important; }
    .prensa-box { box-shadow: none !important; border: none !important; padding: 0 !important; max-width: 100% !important; }
    header, nav, footer, .d-print-none { display: none !important; }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const btnPrint = document.getElementById('btnImprimirNota');
    if (btnPrint) {
        btnPrint.addEventListener('click', function () {
            window.print();
        });
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>