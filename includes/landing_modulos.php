<?php

// OWASP: Bloquear acceso HTTP directo al fragmento
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Acceso denegado');
}

if (!function_exists('validar_url_publica_modulo')) {
    /**
     * Permite URLs externas http/https o rutas internas relativas seguras (sin saltos de directorio).
     */
    function validar_url_publica_modulo(?string $url): array {
        $url = trim((string)$url);
        if ($url === '') {
            return ['url' => '', 'externo' => false];
        }

        $esquema = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if (in_array($esquema, ['https', 'http'], true) && filter_var($url, FILTER_VALIDATE_URL) !== false) {
            return ['url' => $url, 'externo' => true];
        }

        // Permitir rutas relativas locales seguras (ej. documentos.php o index.php#directorio-section)
        if (
            $esquema === '' &&
            !str_starts_with($url, '//') &&
            !str_contains($url, '..') &&
            preg_match('/^[a-zA-Z0-9_\-\/\.\?=&]+(#[a-zA-Z0-9_\-]+)?$/', $url) === 1
        ) {
            return ['url' => $url, 'externo' => false];
        }

        return ['url' => '', 'externo' => false];
    }
}

if (!function_exists('renderizar_modulos_landing')) {
    /**
     * Renderiza los módulos dinámicos filtrados por ubicación ('despues_texto' | 'final_pagina').
     */
    function renderizar_modulos_landing(array $modulos, string $ubicacion_objetivo = 'final_pagina'): void {
        if (empty($modulos)) {
            return;
        }

        $border_colors = ['var(--verde-principal)', 'var(--rojo-institucional)', 'var(--azul-oscuro)', 'var(--verde-claro)'];
        $icon_colors   = ['var(--rojo-institucional)', 'var(--verde-principal)', 'var(--azul-oscuro)', 'var(--verde-claro)'];

        foreach ($modulos as $mIdx => $mod) {
            if (!is_array($mod)) {
                continue;
            }

            $ubicacion = (string)($mod['ubicacion'] ?? 'final_pagina');
            if ($ubicacion !== $ubicacion_objetivo) {
                continue;
            }

            $tipo      = (string)($mod['tipo'] ?? '');
            $titulo    = trim((string)($mod['titulo'] ?? ''));
            $subtitulo = trim((string)($mod['subtitulo'] ?? ''));

            // =========================================================
            // MÓDULO TIPO 1: BLOQUE DE TEXTO ENRIQUECIDO
            // =========================================================
            if ($tipo === 'texto') {
                $estilo    = (($mod['estilo'] ?? 'tarjeta') === 'limpio') ? 'limpio' : 'tarjeta';
                $contenido = formatear_texto_publico((string)($mod['contenido'] ?? ''));
                $cta       = validar_url_publica_modulo($mod['boton_url'] ?? '');
                $btn_texto = trim((string)($mod['boton_texto'] ?? '')) ?: 'Ver más';

                if ($titulo === '' && $contenido === '' && $cta['url'] === '') {
                    continue;
                }
                ?>
                <section class="container py-4 my-2">
                    <div class="row justify-content-center">
                        <div class="col-lg-10">
                            <?php if ($estilo === 'tarjeta'): ?>
                                <div class="bg-white p-4 p-md-5 rounded-4 shadow-sm border-top border-4" style="border-top-color: var(--verde-principal) !important;">
                                    <?php if ($titulo !== ''): ?>
                                        <h2 class="h3 fw-bold text-uppercase mb-3" style="color: var(--verde-principal);"><?= e($titulo) ?></h2>
                                    <?php endif; ?>
                                    <?php if ($subtitulo !== ''): ?>
                                        <p class="lead text-muted mb-4"><?= e($subtitulo) ?></p>
                                    <?php endif; ?>
                                    <?php if ($contenido !== ''): ?>
                                        <div class="fs-5 landing-modulo-rich" style="line-height: 1.85; color: #4a4a4a;">
                                            <?= $contenido ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($cta['url'] !== ''): ?>
                                        <div class="mt-4 pt-2">
                                            <a href="<?= e($cta['url']) ?>"
                                               <?= $cta['externo'] ? 'target="_blank" rel="noopener noreferrer"' : '' ?>
                                               class="btn btn-rojo rounded-pill px-4 py-2 fw-bold shadow-sm">
                                                <span><?= e($btn_texto) ?></span>
                                                <i class="bi <?= $cta['externo'] ? 'bi-box-arrow-up-right' : 'bi-arrow-right' ?> ms-2" aria-hidden="true"></i>
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center px-2 px-md-4 py-3">
                                    <?php if ($titulo !== ''): ?>
                                        <h2 class="section-title mb-3"><?= e($titulo) ?></h2>
                                    <?php endif; ?>
                                    <?php if ($subtitulo !== ''): ?>
                                        <p class="lead text-muted mb-4 mx-auto" style="max-width: 820px;"><?= e($subtitulo) ?></p>
                                    <?php endif; ?>
                                    <?php if ($contenido !== ''): ?>
                                        <div class="fs-5 landing-modulo-rich mx-auto" style="max-width: 880px; line-height: 1.85; color: #4a4a4a;">
                                            <?= $contenido ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($cta['url'] !== ''): ?>
                                        <div class="mt-4">
                                            <a href="<?= e($cta['url']) ?>"
                                               <?= $cta['externo'] ? 'target="_blank" rel="noopener noreferrer"' : '' ?>
                                               class="btn btn-rojo rounded-pill px-4 py-2 fw-bold shadow-sm">
                                                <span><?= e($btn_texto) ?></span>
                                                <i class="bi <?= $cta['externo'] ? 'bi-box-arrow-up-right' : 'bi-arrow-right' ?> ms-2" aria-hidden="true"></i>
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>
                <?php
            }

            // =========================================================
            // MÓDULO TIPO 2: LISTADO ESTRUCTURADO / ACORDEÓN
            // =========================================================
            elseif ($tipo === 'listado') {
                $items = (isset($mod['items']) && is_array($mod['items'])) ? $mod['items'] : [];
                if (empty($items)) {
                    continue;
                }

                $estilo   = in_array($mod['estilo'] ?? '', ['checklist', 'numerada', 'acordeon'], true) ? $mod['estilo'] : 'checklist';
                $columnas = ((int)($mod['columnas'] ?? 1) === 2) ? 2 : 1;
                $accId    = 'landingAcc_' . $ubicacion_objetivo . '_' . (int)$mIdx;
                ?>
                <section class="container py-4 my-2">
                    <div class="row justify-content-center">
                        <div class="col-lg-10">
                            <?php if ($titulo !== '' || $subtitulo !== ''): ?>
                                <div class="text-center mb-4">
                                    <?php if ($titulo !== ''): ?>
                                        <h2 class="h3 fw-bold text-uppercase mb-2" style="color: var(--verde-principal); letter-spacing: 1px;"><?= e($titulo) ?></h2>
                                    <?php endif; ?>
                                    <?php if ($subtitulo !== ''): ?>
                                        <p class="text-muted mb-0 mx-auto" style="max-width: 780px;"><?= e($subtitulo) ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($estilo === 'acordeon'): ?>
                                <div class="accordion landing-accordion bg-white rounded-4 shadow-sm overflow-hidden border" id="<?= e($accId) ?>">
                                    <?php foreach ($items as $iIdx => $it): ?>
                                        <?php
                                        if (!is_array($it)) continue;
                                        $enc = trim((string)($it['encabezado'] ?? ''));
                                        $det = trim((string)($it['detalle'] ?? ''));
                                        if ($enc === '' && $det === '') continue;
                                        $collapseId = $accId . '_item_' . (int)$iIdx;
                                        $headingId  = $accId . '_head_' . (int)$iIdx;
                                        ?>
                                        <div class="accordion-item border-0 border-bottom">
                                            <h3 class="accordion-header" id="<?= e($headingId) ?>">
                                                <button class="accordion-button <?= $iIdx === 0 ? '' : 'collapsed' ?> fw-bold text-dark py-3 px-4"
                                                        type="button"
                                                        data-bs-toggle="collapse"
                                                        data-bs-target="#<?= e($collapseId) ?>"
                                                        aria-expanded="<?= $iIdx === 0 ? 'true' : 'false' ?>"
                                                        aria-controls="<?= e($collapseId) ?>">
                                                    <i class="bi bi-check2-circle text-success me-2 fs-5" aria-hidden="true"></i>
                                                    <span><?= e($enc !== '' ? $enc : 'Detalle ' . ($iIdx + 1)) ?></span>
                                                </button>
                                            </h3>
                                            <div id="<?= e($collapseId) ?>"
                                                 class="accordion-collapse collapse <?= $iIdx === 0 ? 'show' : '' ?>"
                                                 aria-labelledby="<?= e($headingId) ?>"
                                                 data-bs-parent="#<?= e($accId) ?>">
                                                <div class="accordion-body text-muted px-4 pt-2 pb-4" style="line-height: 1.7;">
                                                    <?= nl2br(e($det !== '' ? $det : $enc)) ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="bg-white p-4 p-md-5 rounded-4 shadow-sm border">
                                    <div class="row g-3 <?= $columnas === 2 ? 'row-cols-1 row-cols-md-2' : 'row-cols-1' ?>">
                                        <?php foreach ($items as $iIdx => $it): ?>
                                            <?php
                                            if (!is_array($it)) continue;
                                            $enc = trim((string)($it['encabezado'] ?? ''));
                                            $det = trim((string)($it['detalle'] ?? ''));
                                            if ($enc === '' && $det === '') continue;
                                            ?>
                                            <div class="col">
                                                <div class="landing-list-item d-flex align-items-start gap-3 p-3 rounded-3 h-100">
                                                    <?php if ($estilo === 'numerada'): ?>
                                                        <span class="landing-step-badge flex-shrink-0"><?= (int)$iIdx + 1 ?></span>
                                                    <?php else: ?>
                                                        <i class="bi bi-check-circle-fill text-success fs-4 flex-shrink-0 mt-1" aria-hidden="true"></i>
                                                    <?php endif; ?>
                                                    <div>
                                                        <?php if ($enc !== ''): ?>
                                                            <div class="fw-bold text-dark fs-6"><?= e($enc) ?></div>
                                                        <?php endif; ?>
                                                        <?php if ($det !== ''): ?>
                                                            <div class="text-muted small mt-1" style="line-height: 1.6;"><?= nl2br(e($det)) ?></div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>
                <?php
            }

            // =========================================================
            // MÓDULO TIPO 3: CUADRÍCULA DE TARJETAS (CARDS)
            // =========================================================
            elseif ($tipo === 'cards') {
                $cards = (isset($mod['cards']) && is_array($mod['cards'])) ? $mod['cards'] : [];
                if (empty($cards)) {
                    continue;
                }

                $totalCards = count($cards);
                $col_class  = ($totalCards === 1)
                    ? 'col-lg-8'
                    : (($totalCards === 2 || $totalCards === 4) ? 'col-lg-6' : 'col-lg-4');
                ?>
                <section class="container py-4 my-2">
                    <?php if ($titulo !== '' || $subtitulo !== ''): ?>
                        <div class="text-center mb-4">
                            <?php if ($titulo !== ''): ?>
                                <h2 class="h3 fw-bold text-uppercase mb-2" style="color: var(--verde-principal); letter-spacing: 1px;"><?= e($titulo) ?></h2>
                            <?php endif; ?>
                            <?php if ($subtitulo !== ''): ?>
                                <p class="text-muted mb-0 mx-auto" style="max-width: 780px;"><?= e($subtitulo) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="row g-4 justify-content-center">
                        <?php foreach ($cards as $cIdx => $card): ?>
                            <?php
                            if (!is_array($card)) continue;
                            $c_titulo = trim((string)($card['titulo'] ?? ''));
                            $c_icono  = preg_replace('/[^a-zA-Z0-9\-]/', '', trim((string)($card['icono'] ?? ''))) ?? '';
                            $c_texto  = formatear_texto_publico((string)($card['texto'] ?? ''));
                            $c_link   = validar_url_publica_modulo($card['enlace'] ?? '');
                            $c_btn    = trim((string)($card['texto_enlace'] ?? '')) ?: 'Ver más';

                            if ($c_titulo === '' && $c_texto === '') continue;
                            ?>
                            <div class="<?= $col_class ?> col-md-6">
                                <article class="variant-card <?= $c_link['url'] !== '' ? 'card-has-link' : '' ?>"
                                         style="border-top-color: <?= $border_colors[$cIdx % count($border_colors)] ?>;">
                                    <?php if ($c_icono !== '' && $c_icono !== 'none'): ?>
                                        <div class="variant-icon" style="color: <?= $icon_colors[$cIdx % count($icon_colors)] ?>;">
                                            <i class="bi <?= e($c_icono) ?>" aria-hidden="true"></i>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($c_titulo !== ''): ?>
                                        <h3 class="h4 fw-bold text-dark mb-3"><?= e($c_titulo) ?></h3>
                                    <?php endif; ?>

                                    <?php if ($c_texto !== ''): ?>
                                        <div class="text-muted small card-rich-text" style="line-height: 1.65;">
                                            <?= $c_texto ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($c_link['url'] !== ''): ?>
                                        <div class="card-cta-footer">
                                            <a href="<?= e($c_link['url']) ?>"
                                               <?= $c_link['externo'] ? 'target="_blank" rel="noopener noreferrer"' : '' ?>
                                               class="card-cta-link stretched-link"
                                               aria-label="<?= e($c_btn . ($c_titulo !== '' ? ' sobre ' . $c_titulo : '')) ?>">
                                                <span><?= e($c_btn) ?></span>
                                                <i class="bi <?= $c_link['externo'] ? 'bi-box-arrow-up-right' : 'bi-arrow-right' ?>" aria-hidden="true"></i>
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </article>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php
            }
        }
    }
}