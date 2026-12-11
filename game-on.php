<?php
/**
 * FEDERACIÓN MEXICANA DE RUGBY - GAME ON
 * Arquitectura Segura - OWASP Compliance & Bootstrap 5.3
 */
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        ini_set('session.cookie_secure', '1');
    }
    session_start();
}

require_once __DIR__ . '/admin/config/db.php';
require_once __DIR__ . '/includes/seccion_historico_campeones.php';
global $db;

if (!function_exists('obtener_url_externa_segura')) {
    function obtener_url_externa_segura(?string $url): string {
        $url = trim((string)$url);
        if ($url === '') return '';
        $esquema = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        return (filter_var($url, FILTER_VALIDATE_URL) !== false && in_array($esquema, ['https', 'http'], true)) ? $url : '';
    }
}

if (!function_exists('resolver_enlace_cta_publico')) {
    function resolver_enlace_cta_publico(?string $url): array {
        $url = trim((string)$url);
        if ($url === '' || $url === '#') {
            return ['url' => '', 'externo' => false];
        }
        if (stripos($url, 'mailto:') === 0) {
            $correo = substr($url, 7);
            return filter_var($correo, FILTER_VALIDATE_EMAIL) !== false
                ? ['url' => 'mailto:' . $correo, 'externo' => false]
                : ['url' => '', 'externo' => false];
        }
        $esquema = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if (in_array($esquema, ['https', 'http'], true) && filter_var($url, FILTER_VALIDATE_URL) !== false) {
            return ['url' => $url, 'externo' => true];
        }
        if (
            $esquema === '' &&
            !str_starts_with($url, '//') &&
            !str_contains($url, '..') &&
            !str_contains($url, ':') &&
            !str_contains($url, '\\') &&
            preg_match('/^(?:[a-zA-Z0-9_\-\/\.\?=&]+)?(?:#[a-zA-Z0-9_\-]+)?$/', $url) === 1
        ) {
            return ['url' => $url, 'externo' => false];
        }
        return ['url' => '', 'externo' => false];
    }
}

$settings     = $db->getAllSettings();
$variantes    = json_decode($settings['go_tarjetas'] ?? '[]', true) ?: [];
$historico_go = json_decode($settings['go_historico'] ?? '[]', true) ?: [];

$default_cta_go = [
    'titulo'     => '¡No dejes que el juego se detenga!',
    'texto'      => 'Descarga el manual completo de adaptaciones de Game On o busca un club cerca de ti para empezar a jugar hoy mismo.',
    'btn1_texto' => 'Descargar Manual',
    'btn1_url'   => 'documentos.php',
    'btn1_icono' => 'bi-download',
    'btn2_texto' => 'Buscar Club',
    'btn2_url'   => 'index.php#directorio-section',
    'btn2_icono' => 'none'
];
$cta = array_merge($default_cta_go, json_decode($settings['go_cta'] ?? '', true) ?: []);

$cta_titulo = trim((string)($cta['titulo'] ?? ''));
$cta_texto  = trim((string)($cta['texto'] ?? ''));
$btn1_link  = resolver_enlace_cta_publico($cta['btn1_url'] ?? '');
$btn2_link  = resolver_enlace_cta_publico($cta['btn2_url'] ?? '');
$btn1_txt   = trim((string)($cta['btn1_texto'] ?? '')) ?: 'Descargar Manual';
$btn2_txt   = trim((string)($cta['btn2_texto'] ?? '')) ?: 'Buscar Club';
$btn1_ico   = preg_replace('/[^a-zA-Z0-9\-]/', '', (string)($cta['btn1_icono'] ?? 'none')) ?? 'none';
$btn2_ico   = preg_replace('/[^a-zA-Z0-9\-]/', '', (string)($cta['btn2_icono'] ?? 'none')) ?? 'none';
$hay_botones_cta = ($btn1_link['url'] !== '' || $btn2_link['url'] !== '');

$col_class     = (count($variantes) === 1) ? 'col-lg-8' : ((count($variantes) === 2 || count($variantes) === 4) ? 'col-lg-6' : 'col-lg-4');
$border_colors = ['var(--verde-claro)', 'var(--rojo-institucional)', 'var(--azul-oscuro)', 'var(--verde-principal)'];
$icon_colors   = ['var(--rojo-institucional)', 'var(--verde-principal)', 'var(--verde-claro)', 'var(--azul-oscuro)'];

$page_title = 'Game On';

include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/navbar.php';
?>

    <!-- BANNER HERO DINÁMICO -->
    <header class="position-relative" style="background-color: var(--verde-oscuro); background-image: url('<?= e($settings['go_hero_img'] ?? 'assets/img/banner/GAME-ON-X´s-217.jpg') ?>'); background-size: cover; background-position: center; min-height: 60vh; display: flex; align-items: center;">
        <div class="position-absolute top-0 start-0 w-100 h-100" style="background: rgba(0,0,0,0.3);"></div>
        <div class="container position-relative z-2">
            <div class="row justify-content-center">
                <div class="col-lg-8 text-center">
                    <div class="glass-panel text-white shadow-lg">
                        <span class="badge bg-success mb-3 px-3 py-2 fw-bold text-uppercase" style="letter-spacing: 2px;">
                            <?= e($settings['go_hero_badge'] ?? 'COMPETENCIAS') ?>
                        </span>
                        <h1 class="display-3 fw-bold text-uppercase mb-3 text-shadow">
                            <?= e($settings['go_hero_titulo'] ?? 'Game On México') ?>
                        </h1>
                        <p class="lead mb-0 fw-semibold opacity-75">
                            <?= e($settings['go_hero_sub'] ?? 'Rugby flexible y accesible para todos, en cualquier lugar.') ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main class="container my-5">

        <!-- INTRODUCCIÓN -->
        <section class="row mb-5 text-center">
            <div class="col-lg-10 mx-auto">
                <h2 class="section-title border-0 pb-0 mb-3">
                    <?= e($settings['go_intro_titulo'] ?? '¿Qué es Game On?') ?>
                </h2>
                <div class="fs-5 text-muted" style="line-height: 1.8;">
                    <?php
                    $intro_go = $settings['go_intro'] ?? '<p><strong>Game On</strong> es una iniciativa global adoptada por la FMRU para garantizar que el rugby siga siendo divertido, seguro y accesible.</p>';
                    echo function_exists('formatear_texto_publico') ? formatear_texto_publico($intro_go) : $intro_go;
                    ?>
                </div>
            </div>
        </section>

        <!-- VARIANTES -->
        <section class="row g-4 justify-content-center mb-5">
            <?php foreach ($variantes as $i => $v): ?>
                <?php
                $url_segura = obtener_url_externa_segura($v['enlace'] ?? '');
                $texto_cta  = trim((string)($v['texto_enlace'] ?? '')) ?: 'Ver más';
                $cuerpo_txt = (string)($v['texto'] ?? '');
                ?>
                <div class="<?= $col_class ?> col-md-6">
                    <article class="variant-card <?= $url_segura !== '' ? 'card-has-link' : '' ?>"
                             style="border-top-color: <?= $border_colors[$i % count($border_colors)] ?>;">
                        <div class="variant-icon" style="color: <?= $icon_colors[$i % count($icon_colors)] ?>;">
                            <i class="bi <?= e($v['icono'] ?? 'bi-trophy-fill') ?>" aria-hidden="true"></i>
                        </div>
                        <h3 class="fw-bold text-dark mb-3"><?= e($v['titulo'] ?? '') ?></h3>
                        <div class="text-muted small card-rich-text" style="line-height: 1.6;">
                            <?= function_exists('formatear_texto_publico') ? formatear_texto_publico($cuerpo_txt) : $cuerpo_txt ?>
                        </div>

                        <?php if ($url_segura !== ''): ?>
                            <div class="card-cta-footer">
                                <a href="<?= e($url_segura) ?>"
                                   target="_blank"
                                   rel="noopener noreferrer"
                                   class="card-cta-link stretched-link"
                                   aria-label="<?= e($texto_cta . ' sobre ' . ($v['titulo'] ?? 'variante')) ?> (abre en pestaña nueva)">
                                    <span><?= e($texto_cta) ?></span>
                                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                                </a>
                            </div>
                        <?php endif; ?>
                    </article>
                </div>
            <?php endforeach; ?>
        </section>

        <?php
            renderizarHistoricoCampeones(
                $historico_go,
                'Histórico de Campeones',
                'Registro de los clubes destacados y campeones en torneos oficiales Game On.'
            );
        ?>

        <!-- CALL TO ACTION DINÁMICO -->
        <?php if ($cta_titulo !== '' || $cta_texto !== '' || $hay_botones_cta): ?>
        <section class="bg-light rounded-4 p-5 text-center shadow-sm border">
            <?php if ($cta_titulo !== ''): ?>
                <h3 class="fw-bold mb-3 text-dark"><?= e($cta_titulo) ?></h3>
            <?php endif; ?>

            <?php if ($cta_texto !== ''): ?>
                <p class="text-muted <?= $hay_botones_cta ? 'mb-4' : 'mb-0' ?>"><?= nl2br(e($cta_texto)) ?></p>
            <?php endif; ?>

            <?php if ($hay_botones_cta): ?>
                <div class="d-flex justify-content-center gap-3 flex-wrap">
                    <?php if ($btn1_link['url'] !== ''): ?>
                        <a href="<?= e($btn1_link['url']) ?>"
                           class="btn btn-rojo rounded-pill px-4"
                           <?= $btn1_link['externo'] ? 'target="_blank" rel="noopener noreferrer"' : '' ?>>
                            <?php if ($btn1_ico !== '' && $btn1_ico !== 'none'): ?>
                                <i class="bi <?= e($btn1_ico) ?> me-2" aria-hidden="true"></i>
                            <?php endif; ?>
                            <?= e($btn1_txt) ?>
                        </a>
                    <?php endif; ?>

                    <?php if ($btn2_link['url'] !== ''): ?>
                        <a href="<?= e($btn2_link['url']) ?>"
                           class="btn btn-outline-dark rounded-pill px-4 fw-bold"
                           <?= $btn2_link['externo'] ? 'target="_blank" rel="noopener noreferrer"' : '' ?>>
                            <?php if ($btn2_ico !== '' && $btn2_ico !== 'none'): ?>
                                <i class="bi <?= e($btn2_ico) ?> me-2" aria-hidden="true"></i>
                            <?php endif; ?>
                            <?= e($btn2_txt) ?>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php endif; ?>

    </main>

    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>