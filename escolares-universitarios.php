<?php
/**
 * FEDERACIÓN MEXICANA DE RUGBY - ESCOLARES / UNIVERSITARIOS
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
global $db;

if (!function_exists('obtener_url_externa_segura')) {
    function obtener_url_externa_segura(?string $url): string {
        $url = trim((string)$url);
        if ($url === '') return '';
        $esquema = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        return (filter_var($url, FILTER_VALIDATE_URL) !== false && in_array($esquema, ['https', 'http'], true)) ? $url : '';
    }
}

$settings   = $db->getAllSettings();
$page_title = 'Escolares y Universitarios';

$tarjetas_json = $settings['esc_tarjetas'] ?? '[]';
$tarjetas      = json_decode($tarjetas_json, true) ?: [];

$col_class     = (count($tarjetas) === 1) ? 'col-lg-8' : ((count($tarjetas) === 2 || count($tarjetas) === 4) ? 'col-lg-6' : 'col-lg-4');
$border_colors = ['var(--verde-principal)', 'var(--rojo-institucional)', 'var(--azul-oscuro)', '#ffc107', '#17a2b8'];

include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/navbar.php';
?>

    <!-- BANNER HERO DINÁMICO -->
    <header class="position-relative" style="background-color: var(--verde-oscuro); background-image: url('<?= e($settings['esc_hero_img'] ?? 'assets/img/banner/06_competencias_escolares_universitarias.jpg') ?>'); background-size: cover; background-position: center; min-height: 60vh; display: flex; align-items: center;">
        <div class="position-absolute top-0 start-0 w-100 h-100" style="background: rgba(0,0,0,0.3);"></div>
        <div class="container position-relative z-2">
            <div class="row justify-content-center">
                <div class="col-lg-8 text-center">
                    <div class="glass-panel text-white shadow-lg">
                        <?php $badge_esc = trim((string)($settings['esc_hero_badge'] ?? 'Competencias')); ?>
                        <?php if ($badge_esc !== ''): ?>
                            <span class="badge bg-success mb-3 px-3 py-2 fw-bold text-uppercase" style="letter-spacing: 2px;">
                                <?= e($badge_esc) ?>
                            </span>
                        <?php endif; ?>
                        <h1 class="display-3 fw-bold text-uppercase mb-3 text-shadow">
                            <?= e($settings['esc_hero_titulo'] ?? 'DESARROLLO ACADÉMICO') ?>
                        </h1>
                        <p class="lead mb-0 fw-semibold opacity-75">
                            <?= e($settings['esc_hero_sub'] ?? 'Forjando valores desde las escuelas hasta la universidad.') ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main class="container my-5 pb-5">

        <!-- TEXTO INTRODUCTORIO (HTML ENRIQUECIDO SANITIZADO) -->
        <section class="row justify-content-center mb-5">
            <div class="col-lg-10 fs-5 text-dark" style="line-height: 1.8;">
                <?php
                $intro_esc = $settings['esc_intro'] ?? '<p class="text-center">En la federación creemos que los espacios escolares son idóneos para practicar el rugby.</p>';
                echo function_exists('formatear_texto_publico') ? formatear_texto_publico($intro_esc) : $intro_esc;
                ?>
            </div>
        </section>

        <!-- TARJETAS DE COMPETENCIAS (CON ENLACE EXTERNO OPCIONAL) -->
        <section class="row g-4 justify-content-center mb-5 pb-5 border-bottom border-secondary border-opacity-25">
            <?php foreach ($tarjetas as $i => $t): ?>
                <?php
                $url_segura = obtener_url_externa_segura($t['enlace'] ?? '');
                $texto_cta  = trim((string)($t['texto_enlace'] ?? '')) ?: 'Ver más';
                $cuerpo_txt = (string)($t['texto'] ?? '');
                ?>
                <div class="<?= $col_class ?> col-md-6">
                    <article class="escolar-card <?= $url_segura !== '' ? 'card-has-link' : '' ?>"
                             style="border-top: 5px solid <?= $border_colors[$i % count($border_colors)] ?> !important;">
                        <h4 class="fw-bold mb-4 text-dark"><?= e($t['titulo'] ?? '') ?></h4>
                        <div class="card-text text-muted card-rich-text" style="line-height: 1.6;">
                            <?= function_exists('formatear_texto_publico') ? formatear_texto_publico($cuerpo_txt) : $cuerpo_txt ?>
                        </div>

                        <?php if ($url_segura !== ''): ?>
                            <div class="card-cta-footer">
                                <a href="<?= e($url_segura) ?>"
                                   target="_blank"
                                   rel="noopener noreferrer"
                                   class="card-cta-link stretched-link"
                                   aria-label="<?= e($texto_cta . ' sobre ' . ($t['titulo'] ?? 'competencia')) ?> (abre en pestaña nueva)">
                                    <span><?= e($texto_cta) ?></span>
                                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                                </a>
                            </div>
                        <?php endif; ?>
                    </article>
                </div>
            <?php endforeach; ?>
        </section>

        <!-- CALL TO ACTION FINAL -->
        <section class="text-center pt-3">
            <h3 class="fw-bold mb-4" style="color: var(--azul-oscuro);">¿Te interesa participar en alguno?</h3>
            <a href="mailto:desarrollo@mexrugby.com" class="btn btn-rojo rounded-pill px-5 py-3 fw-bold shadow">
                <i class="bi bi-envelope-fill me-2" aria-hidden="true"></i> Escríbenos a desarrollo@mexrugby.com
            </a>
        </section>

    </main>

    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>