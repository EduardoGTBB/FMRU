<?php
// includes/seccion_historico_campeones.php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Acceso denegado');
}

if (!function_exists('renderizarHistoricoCampeones')) {
    /**
     * Renderiza la tabla de Histórico de Campeones en competencias.
     * Cambia el valor por defecto de $mostrar_mvp a true si en el futuro se vuelve a mostrar MVP.
     */
    function renderizarHistoricoCampeones(
        array $registros,
        string $titulo = 'Histórico de Campeones',
        string $subtitulo = 'Registro de los clubes que han conquistado el título nacional a lo largo de los años.',
        string $etiqueta_mvp = 'Jugador Destacado (MVP)',
        bool $mostrar_mvp = false
    ): void {
        if (empty($registros)) {
            return;
        }
        ?>
        <!-- SECCIÓN: HISTÓRICO DE CAMPEONES (DINÁMICO) -->
        <section class="mb-5">
            <div class="row mb-4">
                <div class="col-12">
                    <h2 class="page-title"><?= e($titulo) ?></h2>
                    <?php if ($subtitulo !== ''): ?>
                        <p class="text-muted mb-0"><?= e($subtitulo) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="row">
                <div class="col-12">
                    <div class="historical-table-container border">
                        <div class="table-responsive">
                            <table class="table table-hover table-borderless table-historic mb-0 align-middle">
                                <thead style="background-color: var(--gris-fondo);">
                                    <tr>
                                        <th scope="col" style="width: 60px;" class="text-center">
                                            <i class="bi bi-trophy-fill text-warning fs-5" aria-hidden="true"></i>
                                        </th>
                                        <th scope="col" style="min-width: 140px;">Temporada</th>
                                        <th scope="col" style="min-width: 210px;">Campeón (1er Lugar)</th>
                                        <th scope="col" style="min-width: 210px;">Subcampeón (2do Lugar)</th>
                                        <?php if ($mostrar_mvp): ?>
                                            <th scope="col" style="min-width: 190px;"><?= e($etiqueta_mvp) ?></th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($registros as $index => $historia): ?>
                                    <tr>
                                        <td class="text-center fw-bold text-muted"><?= (int)$index + 1 ?></td>
                                        <td class="fw-semibold text-dark text-nowrap"><?= e($historia['temporada'] ?? '-') ?></td>
                                        <td class="text-nowrap">
                                            <span class="champ-name">
                                                <i class="bi bi-star-fill text-warning me-1 small" aria-hidden="true"></i><?= e($historia['campeon'] ?? '-') ?>
                                            </span>
                                        </td>
                                        <td class="text-nowrap"><?= e($historia['subcampeon'] ?? '-') ?></td>
                                        <?php if ($mostrar_mvp): ?>
                                            <td class="fst-italic text-secondary text-nowrap"><?= e(($historia['mvp'] ?? '') !== '' ? $historia['mvp'] : '-') ?></td>
                                        <?php endif; ?>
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
        <?php
    }
}