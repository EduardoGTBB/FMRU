<?php
/**
 * FEDERACIÓN MEXICANA DE RUGBY - SERPIENTES VARONIL
 * Arquitectura Segura - OWASP Compliance
 * BASADO EN MANUAL DE IDENTIDAD FMRU 2026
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

$settings = $db->getAllSettings();

// 1. Equipos Participantes (Dinámicos desde BD)
$equipos_xvs = json_decode($settings['sptv_equipos'] ?? '[]', true) ?: [];

// 2. Staff Técnico (Dinámico desde BD)
$staff = json_decode($settings['sptv_staff'] ?? '[]', true) ?: [];

// 3. Últimas Participaciones (Dinámico desde BD)
$participaciones = json_decode($settings['sptv_participaciones'] ?? '[]', true) ?: [];

if (!function_exists('renderizarBadgeParticipacion')) {
    function renderizarBadgeParticipacion(string $texto): string {
        $limpio = e($texto);
        if (preg_match('/campe[oó]n|oro|\b1(er|°|o)\b/iu', $texto)) {
            return '<span class="badge-logro badge-logro-oro"><i class="bi bi-trophy-fill text-warning" aria-hidden="true"></i>' . $limpio . '</span>';
        }
        if (preg_match('/subcampe[oó]n|plata|\b2(do|°|o)\b/iu', $texto)) {
            return '<span class="badge-logro badge-logro-plata"><i class="bi bi-award-fill text-secondary" aria-hidden="true"></i>' . $limpio . '</span>';
        }
        if (preg_match('/bronce|\b3(er|°|o)\b/iu', $texto)) {
            return '<span class="badge-logro badge-logro-bronce"><i class="bi bi-award-fill" aria-hidden="true"></i>' . $limpio . '</span>';
        }
        if (preg_match('/victoria|triunfo|gan[oó]/iu', $texto)) {
            return '<span class="badge-logro badge-logro-victoria"><i class="bi bi-check-circle-fill" aria-hidden="true"></i>' . $limpio . '</span>';
        }
        return '<span class="badge-logro badge-logro-general"><i class="bi bi-shield-check text-muted" aria-hidden="true"></i>' . $limpio . '</span>';
    }
}

$page_title = "Serpientes Varonil";

include 'includes/head.php';
include 'includes/navbar.php';
?>

    <!-- BANNER HERO DINÁMICO -->
    <header class="position-relative" style="background-color: var(--verde-oscuro); background-image: url('<?= e($settings['sptv_hero_img'] ?? 'assets/img/banner/01_competencia_xv_varonil.jpg') ?>'); background-size: cover; background-position: center; min-height: 60vh; display: flex; align-items: center;">
        <div class="position-absolute top-0 start-0 w-100 h-100" style="background: rgba(0,0,0,0.3);"></div>
        <div class="container position-relative z-2">
            <div class="row justify-content-center">
                <div class="col-lg-8 text-center">
                    <div class="glass-panel text-white shadow-lg">
                        <span class="badge bg-success mb-3 px-3 py-2 fw-bold text-uppercase" style="letter-spacing: 2px;">
                            <?= e($settings['sptv_hero_badge'] ?? 'Serpientes') ?>
                        </span>
                        <h1 class="display-3 fw-bold text-uppercase mb-3 text-shadow">
                            <?= e($settings['sptv_hero_titulo'] ?? 'Liga de Rugby Varonil') ?>
                        </h1>
                        <p class="lead mb-0 fw-semibold opacity-75">
                            <?= e($settings['sptv_hero_sub'] ?? 'El máximo representativo nacional de Rugby 15s en México.') ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- CONTENIDO PRINCIPAL -->
    <main class="container my-5">

        <!-- SECCIÓN: INTRODUCCIÓN (HTML ENRIQUECIDO) -->
        <section class="row mb-5 text-center">
            <div class="col-lg-8 mx-auto">
                <div class="fs-5 text-muted" style="line-height: 1.8;">
                    <?= $settings['sptv_intro'] ?? '<p>Conoce el recorrido internacional de nuestra Selección Nacional Varonil representando a México.</p>' ?>
                </div>
            </div>
        </section>

        <!-- SECCIÓN: EQUIPOS PARTICIPANTES (DINÁMICO) -->
        <?php if (!empty($equipos_xvs)): ?>
        <section class="mb-5 pb-4 border-bottom">
            <div class="row mb-4">
                <div class="col-12">
                    <h2 class="page-title">Nuestras Serpientes</h2>
                </div>
            </div>

            <div class="row g-4">
                <?php foreach ($equipos_xvs as $equipo): ?>
                <div class="col-xl-3 col-lg-4 col-md-6 col-sm-6">
                    <div class="team-card">
                        <div class="team-logo-placeholder">
                            <?= e($equipo['logo'] ?? mb_strtoupper(mb_substr($equipo['nombre'], 0, 1, 'UTF-8'), 'UTF-8')) ?>
                        </div>
                        <h4 class="team-name"><?= e($equipo['nombre']) ?></h4>
                        <div class="team-state"><i class="bi bi-geo-alt-fill text-danger me-1"></i><?= e($equipo['estado']) ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- SECCIÓN: STAFF TÉCNICO (DINÁMICO) -->
        <?php if (!empty($staff)): ?>
        <section class="mb-5 pb-5 border-bottom">
            <div class="row mb-4">
                <div class="col-12">
                    <h2 class="section-title border-0 pb-0 mb-2">Staff Técnico</h2>
                </div>
            </div>

            <div class="row g-3">
                <?php foreach ($staff as $miembro): ?>
                <div class="col-lg-4 col-md-6">
                    <div class="staff-card shadow-sm bg-white">
                        <div class="staff-icon">
                            <i class="bi <?= e($miembro['icono'] ?? 'bi-person-badge-fill') ?>"></i>
                        </div>
                        <div>
                            <div class="staff-role"><?= e($miembro['rol']) ?></div>
                            <h4 class="staff-name"><?= e($miembro['nombre']) ?></h4>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- SECCIÓN: ÚLTIMAS PARTICIPACIONES (DINÁMICO) -->
        <?php if (!empty($participaciones)): ?>
        <section class="mb-5">
            <div class="row mb-4">
                <div class="col-12">
                    <h2 class="page-title">Últimas Participaciones</h2>
                    <p class="text-muted">Compromisos oficiales, torneos internacionales y resultados recientes de Las Serpientes Varonil.</p>
                </div>
            </div>

            <div class="row">
                <div class="col-12">
                    <div class="historical-table-container border">
                        <div class="table-responsive">
                            <table class="table table-hover table-borderless table-historic mb-0 align-middle">
                                <thead style="background-color: var(--gris-fondo);">
                                    <tr>
                                        <th scope="col" class="text-center text-uppercase small" style="color: var(--verde-principal); min-width: 130px;">Año / Fecha</th>
                                        <th scope="col" class="text-uppercase small" style="color: var(--verde-principal); min-width: 240px;">Torneo / Competencia</th>
                                        <th scope="col" class="text-uppercase small" style="color: var(--verde-principal); min-width: 180px;">Sede / País</th>
                                        <th scope="col" class="text-end pe-4 text-uppercase small" style="color: var(--verde-principal); min-width: 190px;">Resultado / Posición</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($participaciones as $item): ?>
                                    <tr>
                                        <td class="text-center text-nowrap">
                                            <span class="badge-part-fecha"><?= e($item['fecha'] ?? '-') ?></span>
                                        </td>
                                        <td class="fw-bold text-dark text-nowrap"><?= e($item['torneo'] ?? '-') ?></td>
                                        <td class="text-muted fw-semibold text-nowrap">
                                            <i class="bi bi-geo-alt-fill text-danger me-1" aria-hidden="true"></i><?= e($item['sede'] ?? '-') ?>
                                        </td>
                                        <td class="text-end pe-4 text-nowrap">
                                            <?= renderizarBadgeParticipacion((string)($item['resultado'] ?? '-')) ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="text-end mt-2 d-md-none">
                        <small class="text-muted"><i class="bi bi-arrows-expand-vertical me-1" style="transform: rotate(90deg); display: inline-block;"></i> Desliza la tabla para ver más</small>
                    </div>
                </div>
            </div>
        </section>
        <?php endif; ?>

    </main>

    <!-- FOOTER MODULAR -->
    <?php include 'includes/footer.php'; ?>
</body>
</html>