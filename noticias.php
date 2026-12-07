<?php
/**
 * noticias.php (Página pública del Blog)
 * Implementa paginación segura, limpieza de extractos TinyMCE y tarjetas accesibles - OWASP
 */
require_once __DIR__ . '/admin/config/db.php';
global $db;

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
        return (int)$dt->format('d') . ' de ' . $meses[(int)$dt->format('n')] . ', ' . $dt->format('Y');
    }
}

/**
 * Convierte HTML enriquecido de TinyMCE a texto plano limpio antes de recortar para tarjetas.
 */
function resumen_tarjeta_limpio(?string $html, int $ancho = 115): string {
    $sin_etiquetas = strip_tags((string)$html);
    $decodificado  = html_entity_decode($sin_etiquetas, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $compacto      = preg_replace('/\s+/u', ' ', trim($decodificado)) ?? '';
    if ($compacto === '') {
        return '';
    }
    return mb_strimwidth($compacto, 0, $ancho, '...', 'UTF-8');
}

$noticias_por_pagina = 6;
$pagina_solicitada = filter_input(INPUT_GET, 'p', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$pagina_actual = $pagina_solicitada ?: 1;

$error_carga = false;
$noticias = [];
$total_paginas = 1;

try {
    $total_noticias = $db->contarNoticiasActivas();
    $total_paginas  = max(1, (int)ceil($total_noticias / $noticias_por_pagina));

    // Evitar falsos vacíos si el usuario ingresa manualmente ?p=999 en la URL
    if ($pagina_actual > $total_paginas) {
        $pagina_actual = $total_paginas;
    }

    $offset = ($pagina_actual - 1) * $noticias_por_pagina;

    if ($total_noticias > 0) {
        if (method_exists($db, 'getNoticiasPaginadas')) {
            $noticias = $db->getNoticiasPaginadas($noticias_por_pagina, $offset);
        } else {
            $stmt = $pdo->prepare(
                "SELECT id, categoria, titulo, extracto, fecha_publicacion, imagen_url
                 FROM fmru_noticias
                 WHERE activo = 1 AND tipo != 'comunicado'
                 ORDER BY fecha_publicacion DESC, id DESC
                 LIMIT :limit OFFSET :offset"
            );
            $stmt->bindValue(':limit', $noticias_por_pagina, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $noticias = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (Throwable $e) {
    error_log('Error en noticias.php: ' . $e->getMessage());
    $error_carga = true;
}

$page_title = 'Noticias';
include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/navbar.php';
?>

<style>
    .blog-card-item {
        transition: transform 0.25s ease, box-shadow 0.25s ease;
    }
    .blog-card-item:hover {
        transform: translateY(-6px);
        box-shadow: 0 12px 28px rgba(0, 0, 0, 0.1) !important;
    }
    .blog-card-item:hover .blog-card-img {
        transform: scale(1.05);
    }
    .blog-card-img {
        transition: transform 0.35s ease;
    }
</style>

<main style="background-color: #f8f9fa; min-height: 65vh;">
    <!-- Cabecera de la Sección -->
    <header class="py-5 bg-dark text-white text-center" style="background-image: linear-gradient(rgba(17,100,54,0.85), rgba(17,100,54,0.85)), url('assets/img/banner/Mesa-de-trabajo-25.png'); background-size: cover; background-position: center;">
        <div class="container py-4">
            <h1 class="display-4 fw-bold text-uppercase" style="letter-spacing: 2px;">Noticias FMRU</h1>
            <p class="lead mb-0">La actualidad del Rugby Mexicano en un solo lugar.</p>
        </div>
    </header>

    <div class="container py-5">
        <?php if ($error_carga): ?>
            <div class="alert alert-warning text-center shadow-sm p-4" role="alert">
                <i class="bi bi-exclamation-triangle-fill fs-3 d-block mb-2" aria-hidden="true"></i>
                <h2 class="h5 fw-bold mb-1">Servicio temporalmente ocupado</h2>
                <p class="mb-0 text-muted">No fue posible cargar las publicaciones en este momento. Intenta recargar en unos segundos.</p>
            </div>
        <?php elseif (empty($noticias)): ?>
            <div class="text-center py-5">
                <i class="bi bi-newspaper display-1 text-muted mb-3 d-block" aria-hidden="true"></i>
                <h2 class="h4 text-muted">No hay noticias publicadas por el momento.</h2>
            </div>
        <?php else: ?>

            <!-- Grid Responsivo Bootstrap 5.3 -->
            <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4 mb-5">
                <?php foreach ($noticias as $noticia): ?>
                    <?php
                    $tiene_img = es_ruta_imagen_local($noticia['imagen_url'] ?? '');
                    $resumen   = resumen_tarjeta_limpio($noticia['extracto'] ?? '');
                    ?>
                    <div class="col">
                        <article class="card h-100 border-0 shadow-sm small-article blog-card-item position-relative overflow-hidden">
                            <div class="overflow-hidden bg-light" style="height: 205px;">
                                <?php if ($tiene_img): ?>
                                    <img src="<?= e($noticia['imagen_url']) ?>"
                                         class="card-img-top w-100 h-100 object-fit-cover blog-card-img"
                                         alt="<?= e($noticia['titulo']) ?>"
                                         loading="lazy">
                                <?php else: ?>
                                    <div class="w-100 h-100 d-flex align-items-center justify-content-center text-white" style="background-color: var(--verde-principal);">
                                        <i class="bi bi-newspaper display-4 opacity-50" aria-hidden="true"></i>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="card-body d-flex flex-column p-4">
                                <span class="text-categoria d-block mb-2"><?= e($noticia['categoria']) ?></span>
                                <h2 class="h5 card-title fw-bold" style="color: var(--rojo-institucional); line-height: 1.35;">
                                    <a href="articulo.php?id=<?= (int)$noticia['id'] ?>" class="text-decoration-none text-reset stretched-link">
                                        <?= e($noticia['titulo']) ?>
                                    </a>
                                </h2>

                                <?php if ($resumen !== ''): ?>
                                    <p class="card-text text-muted small mt-2 mb-4"><?= e($resumen) ?></p>
                                <?php endif; ?>

                                <span class="text-fecha mt-auto border-top pt-3 d-block">
                                    <i class="bi bi-calendar3 me-1" aria-hidden="true"></i><?= e(fecha_espanol($noticia['fecha_publicacion'])) ?>
                                </span>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Controles de Paginación Responsiva Bootstrap 5.3 -->
            <?php if ($total_paginas > 1): ?>
                <?php
                $rango = 2;
                $inicio_pag = max(1, $pagina_actual - $rango);
                $fin_pag    = min($total_paginas, $pagina_actual + $rango);
                ?>
                <nav aria-label="Navegación de páginas de noticias">
                    <ul class="pagination custom-pagination justify-content-center flex-wrap gap-1 mb-0">
                        <li class="page-item <?= ($pagina_actual <= 1) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?p=<?= $pagina_actual - 1 ?>" <?= ($pagina_actual <= 1) ? 'tabindex="-1" aria-disabled="true"' : '' ?>>
                                <i class="bi bi-chevron-left" aria-hidden="true"></i> Anterior
                            </a>
                        </li>

                        <?php if ($inicio_pag > 1): ?>
                            <li class="page-item"><a class="page-link" href="?p=1">1</a></li>
                            <?php if ($inicio_pag > 2): ?>
                                <li class="page-item disabled"><span class="page-link">…</span></li>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php for ($i = $inicio_pag; $i <= $fin_pag; $i++): ?>
                            <li class="page-item <?= ($pagina_actual === $i) ? 'active' : '' ?>">
                                <a class="page-link" href="?p=<?= $i ?>" <?= ($pagina_actual === $i) ? 'aria-current="page"' : '' ?>><?= $i ?></a>
                            </li>
                        <?php endfor; ?>

                        <?php if ($fin_pag < $total_paginas): ?>
                            <?php if ($fin_pag < $total_paginas - 1): ?>
                                <li class="page-item disabled"><span class="page-link">…</span></li>
                            <?php endif; ?>
                            <li class="page-item"><a class="page-link" href="?p=<?= $total_paginas ?>"><?= $total_paginas ?></a></li>
                        <?php endif; ?>

                        <li class="page-item <?= ($pagina_actual >= $total_paginas) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?p=<?= $pagina_actual + 1 ?>" <?= ($pagina_actual >= $total_paginas) ? 'tabindex="-1" aria-disabled="true"' : '' ?>>
                                Siguiente <i class="bi bi-chevron-right" aria-hidden="true"></i>
                            </a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>

        <?php endif; ?>
    </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>