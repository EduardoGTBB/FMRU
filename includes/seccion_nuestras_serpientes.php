<?php
// includes/seccion_nuestras_serpientes.php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Acceso denegado');
}

if (!function_exists('renderizarSeccionNuestrasSerpientes')) {
    function renderizarSeccionNuestrasSerpientes(array $lista_xv, array $lista_7s, string $subtitulo_rama): void {
        $tablas = [
            [
                'id'        => 'xv',
                'titulo'    => 'Nuestras Serpientes XV',
                'badge'     => 'Modalidad XVs',
                'badge_cls' => 'bg-success',
                'card_cls'  => 'serpientes-modality-xv',
                'datos'     => $lista_xv
            ],
            [
                'id'        => '7s',
                'titulo'    => 'Nuestras Serpientes 7s',
                'badge'     => 'Modalidad 7s',
                'badge_cls' => 'bg-danger',
                'card_cls'  => 'serpientes-modality-7s',
                'datos'     => $lista_7s
            ]
        ];
        ?>
        <!-- SECCIÓN: NUESTRAS SERPIENTES (XV Y 7S) -->
        <section class="mb-5 pb-4 border-bottom">
            <div class="row mb-4">
                <div class="col-12">
                    <h2 class="page-title mb-2">Nuestras Serpientes</h2>
                    <p class="text-muted mb-0"><?= e($subtitulo_rama) ?></p>
                </div>
            </div>

            <div class="d-flex flex-column gap-5">
                <?php foreach ($tablas as $tbl): ?>
                    <?php
                    $registros = $tbl['datos'];
                    $total_reg = count($registros);
                    $uid_tabla = 'tblSerpientes_' . $tbl['id'];
                    ?>
                    <div class="serpientes-modality-card <?= e($tbl['card_cls']) ?>" data-serpientes-widget="<?= e($uid_tabla) ?>">
                        <div class="serpientes-modality-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="badge <?= e($tbl['badge_cls']) ?> text-uppercase px-3 py-2" style="letter-spacing: 1px;">
                                    <?= e($tbl['badge']) ?>
                                </span>
                                <h3 class="h4 fw-bold text-dark mb-0 text-uppercase"><?= e($tbl['titulo']) ?></h3>
                                <span class="badge rounded-pill bg-light text-secondary border ms-md-1">
                                    <?= $total_reg ?> <?= $total_reg === 1 ? 'registro' : 'registros' ?>
                                </span>
                            </div>

                            <?php if ($total_reg > 0): ?>
                            <div style="min-width: 260px; max-width: 340px;" class="w-100">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted" aria-hidden="true"></i></span>
                                    <input type="search"
                                           class="form-control bg-light border-start-0 ps-0 js-serpientes-search"
                                           placeholder="Buscar número, nombre, ciudad o club..."
                                           aria-label="Buscar en <?= e($tbl['titulo']) ?>">
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>

                        <?php if (empty($registros)): ?>
                            <div class="p-5 text-center text-muted">
                                <i class="bi bi-people fs-2 d-block mb-2 opacity-50" aria-hidden="true"></i>
                                El padrón histórico de <strong><?= e($tbl['titulo']) ?></strong> se encuentra en actualización.
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover table-borderless table-historic mb-0 align-middle">
                                    <thead style="background-color: var(--gris-fondo);">
                                        <tr>
                                            <th scope="col" class="text-center text-uppercase small" style="color: var(--verde-principal); width: 110px;">Número</th>
                                            <th scope="col" class="text-uppercase small" style="color: var(--verde-principal); min-width: 220px;">Nombre Completo</th>
                                            <th scope="col" class="text-uppercase small" style="color: var(--verde-principal); min-width: 170px;">Ciudad</th>
                                            <th scope="col" class="text-uppercase small pe-4" style="color: var(--verde-principal); min-width: 180px;">Club</th>
                                        </tr>
                                    </thead>
                                    <tbody class="js-serpientes-tbody">
                                        <?php foreach ($registros as $idx => $persona): ?>
                                            <?php
                                            $num = trim((string)($persona['numero'] ?? '-'));
                                            $nom = trim((string)($persona['nombre'] ?? '-'));
                                            $ciu = trim((string)($persona['ciudad'] ?? '-'));
                                            $clu = trim((string)($persona['club'] ?? '-'));
                                            $busqueda_limpia = mb_strtolower("{$num} {$nom} {$ciu} {$clu}", 'UTF-8');
                                            ?>
                                            <tr class="js-serpiente-row <?= $idx >= 10 ? 'd-none' : '' ?>" data-search="<?= e($busqueda_limpia) ?>">
                                                <td class="text-center text-nowrap">
                                                    <span class="serpiente-num-badge"><?= e($num !== '' ? $num : '-') ?></span>
                                                </td>
                                                <td class="fw-bold text-dark text-nowrap"><?= e($nom !== '' ? $nom : '-') ?></td>
                                                <td class="text-muted fw-semibold text-nowrap">
                                                    <?php if ($ciu !== '' && $ciu !== '-'): ?>
                                                        <i class="bi bi-geo-alt-fill text-danger me-1" aria-hidden="true"></i><?= e($ciu) ?>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="pe-4 text-nowrap">
                                                    <?php if ($clu !== '' && $clu !== '-'): ?>
                                                        <span class="serpiente-club-pill"><?= e($clu) ?></span>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <div class="p-4 text-center text-muted small d-none js-serpientes-empty">
                                No se encontraron coincidencias con tu búsqueda.
                            </div>

                            <?php if ($total_reg > 10): ?>
                            <div class="p-3 bg-light border-top text-center js-serpientes-more-wrap">
                                <button type="button" class="btn btn-sm btn-outline-dark rounded-pill px-4 fw-bold js-serpientes-btn-more">
                                    Mostrar más Serpientes <i class="bi bi-chevron-down ms-1" aria-hidden="true"></i>
                                </button>
                            </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="text-end mt-2 d-md-none">
                <small class="text-muted"><i class="bi bi-arrows-expand-vertical me-1" style="transform: rotate(90deg); display: inline-block;"></i> Desliza las tablas para ver todas las columnas</small>
            </div>
        </section>

        <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('[data-serpientes-widget]').forEach(function (widget) {
                const searchInput = widget.querySelector('.js-serpientes-search');
                const rows = Array.from(widget.querySelectorAll('.js-serpiente-row'));
                const emptyMsg = widget.querySelector('.js-serpientes-empty');
                const moreWrap = widget.querySelector('.js-serpientes-more-wrap');
                const btnMore = widget.querySelector('.js-serpientes-btn-more');

                if (rows.length === 0) return;

                const paso = 10;
                let limiteVisible = 10;
                let mostrandoTodo = false;

                function actualizarTabla() {
                    const termino = (searchInput ? searchInput.value : '').toLowerCase().trim();
                    let coincidencias = 0;
                    let mostradas = 0;

                    rows.forEach(function (row) {
                        const haystack = row.getAttribute('data-search') || '';
                        const coincide = (termino === '' || haystack.includes(termino));

                        if (coincide) {
                            coincidencias++;
                            if (termino !== '' || mostrandoTodo || mostradas < limiteVisible) {
                                row.classList.remove('d-none');
                                mostradas++;
                            } else {
                                row.classList.add('d-none');
                            }
                        } else {
                            row.classList.add('d-none');
                        }
                    });

                    if (emptyMsg) {
                        emptyMsg.classList.toggle('d-none', coincidencias > 0);
                    }

                    if (moreWrap && btnMore) {
                        if (termino !== '' || rows.length <= paso) {
                            moreWrap.classList.add('d-none');
                        } else {
                            moreWrap.classList.remove('d-none');
                            if (limiteVisible >= coincidencias || mostrandoTodo) {
                                mostrandoTodo = true;
                                btnMore.innerHTML = 'Mostrar menos <i class="bi bi-chevron-up ms-1" aria-hidden="true"></i>';
                            } else {
                                mostrandoTodo = false;
                                btnMore.innerHTML = 'Mostrar más Serpientes <i class="bi bi-chevron-down ms-1" aria-hidden="true"></i>';
                            }
                        }
                    }
                }

                if (searchInput) {
                    searchInput.addEventListener('input', actualizarTabla);
                }

                if (btnMore) {
                    btnMore.addEventListener('click', function () {
                        if (mostrandoTodo) {
                            limiteVisible = paso;
                            mostrandoTodo = false;
                            actualizarTabla();
                            widget.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        } else {
                            limiteVisible += 15;
                            actualizarTabla();
                        }
                    });
                }
            });
        });
        </script>
        <?php
    }
}