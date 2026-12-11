<?php
/**
 * FEDERACIÓN MEXICANA DE RUGBY - QUIÉNES SOMOS
 * Arquitectura Segura - OWASP Compliance & Bootstrap 5.3
 * BASADO EN MANUAL DE IDENTIDAD FMRU 2026
 */
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        ini_set('session.cookie_secure', '1');
    }
    session_start();
}

require_once __DIR__ . '/admin/config/db.php';
global $db;

try {
    $settings = $db->getAllSettings();
} catch (Throwable $e) {
    error_log('Error cargando Quiénes Somos: ' . $e->getMessage());
    $settings = [
        'quienes_somos_intro'     => 'Somos el organismo rector del rugby en México...',
        'mision_titulo'           => 'Misión',
        'mision_texto'            => 'Liderar el ecosistema del rugby mexicano...',
        'vision_titulo'           => 'Visión',
        'vision_texto'            => 'Posicionar al rugby mexicano como referente...',
        'quienes_somos_btn_texto' => 'Conoce la FMRU',
        'quienes_somos_btn_url'   => 'historia-presidencia.php'
    ];
}

// Validación OWASP del botón (defensa en profundidad antes de imprimir href)
$btn_texto = trim((string)($settings['quienes_somos_btn_texto'] ?? 'Conoce la FMRU'));
if ($btn_texto === '') {
    $btn_texto = 'Conoce la FMRU';
}

$btn_url_raw = array_key_exists('quienes_somos_btn_url', $settings)
    ? trim((string)$settings['quienes_somos_btn_url'])
    : 'historia-presidencia.php';

$btn_url_final = '';
$btn_es_externo = false;

if ($btn_url_raw !== '' && $btn_url_raw !== '#') {
    $esquema = strtolower((string)parse_url($btn_url_raw, PHP_URL_SCHEME));
    if (in_array($esquema, ['https', 'http'], true) && filter_var($btn_url_raw, FILTER_VALIDATE_URL) !== false) {
        $btn_url_final  = $btn_url_raw;
        $btn_es_externo = true;
    } elseif (
        $esquema === '' &&
        !str_starts_with($btn_url_raw, '//') &&
        !str_contains($btn_url_raw, '..') &&
        !str_contains($btn_url_raw, ':') &&
        preg_match('/^[a-zA-Z0-9_\-\/\.\?=&]+(#[a-zA-Z0-9_\-]+)?$/', $btn_url_raw) === 1
    ) {
        $btn_url_final = $btn_url_raw;
    }
}

$intro_raw  = (string)($settings['quienes_somos_intro'] ?? '');
$mision_raw = (string)($settings['mision_texto'] ?? '');
$vision_raw = (string)($settings['vision_texto'] ?? '');

$page_title = 'Quiénes Somos';

include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/navbar.php';
?>

    <!-- CONTENIDO PRINCIPAL INSTITUCIONAL -->
    <main class="hero-background-quienes">
        <div class="container institucional-header">
            <div class="row gx-5">
                <!-- Columna Izquierda: Introducción FMRU -->
                <div class="col-lg-6 mb-5 mb-lg-0 pe-lg-5">
                    <span class="badge-institucional">Quiénes Somos</span>
                    <h1 class="titulo-principal">FEDERACIÓN MEXICANA DE RUGBY</h1>

                    <div class="texto-cuerpo mb-4">
                        <?= function_exists('formatear_texto_publico') ? formatear_texto_publico($intro_raw) : nl2br(e($intro_raw)) ?>
                    </div>

                    <?php if ($btn_url_final !== ''): ?>
                        <a href="<?= e($btn_url_final) ?>"
                           class="btn-conoce-mas mt-3"
                           <?= $btn_es_externo ? 'target="_blank" rel="noopener noreferrer"' : '' ?>>
                            <span><?= e($btn_texto) ?></span>
                            <i class="bi <?= $btn_es_externo ? 'bi-box-arrow-up-right' : 'bi-arrow-right' ?>" aria-hidden="true"></i>
                        </a>
                    <?php endif; ?>
                </div>

                <!-- Columna Derecha: Misión, Visión y Valores -->
                <div class="col-lg-6">
                    <!-- MISIÓN -->
                    <div class="mb-5">
                        <h2 class="titulo-seccion"><?= e($settings['mision_titulo'] ?? 'Misión') ?></h2>
                        <div class="texto-cuerpo">
                            <?= function_exists('formatear_texto_publico') ? formatear_texto_publico($mision_raw) : nl2br(e($mision_raw)) ?>
                        </div>
                    </div>

                    <!-- VISIÓN -->
                    <div class="mb-5">
                        <h2 class="titulo-seccion"><?= e($settings['vision_titulo'] ?? 'Visión') ?></h2>
                        <div class="texto-cuerpo">
                            <?= function_exists('formatear_texto_publico') ? formatear_texto_publico($vision_raw) : nl2br(e($vision_raw)) ?>
                        </div>
                    </div>

                    <!-- VALORES DRIPS -->
                    <div class="valores-container">
                        <h2 class="titulo-seccion">Valores del Rugby</h2>

                        <!-- Gráfica DRIPS construida con CSS -->
                        <div class="drips-wrapper">
                            <div class="drip-item drip-d"><span>D</span></div>
                            <div class="drip-item drip-r"><span>R</span></div>
                            <div class="drip-item drip-i"><span>I</span></div>
                            <div class="drip-item drip-p"><span>P</span></div>
                            <div class="drip-item drip-s"><span>S</span></div>
                        </div>

                        <!-- Etiquetas de los valores desplegados -->
                        <div class="valores-lista">
                            <div class="valor-tag">Disciplina</div>
                            <div class="valor-tag">Respeto</div>
                            <div class="valor-tag">Integridad</div>
                            <div class="valor-tag">Pasión</div>
                            <div class="valor-tag">Solidaridad</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>