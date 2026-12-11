/**
 * FMRU Admin - Sistema Centralizado de Resiliencia y Prevención de Pérdida de Datos (v2)
 * Cumplimiento OWASP: Validación de tamaño/lectura de imágenes, sin credenciales en localStorage y prevención DOM-XSS.
 */
(function () {
    'use strict';

    const MAX_FILE_SIZE = 2 * 1024 * 1024;       // 2 MB exactos por imagen
    const MAX_TOTAL_SIZE = 7.5 * 1024 * 1024;    // 7.5 MB máximo por envío simultáneo (protección post_max_size PHP)
    const MAX_IMG_PX = 4500;                     // Resolución máxima segura (prevención Pixel Flood OWASP)
    const DRAFT_TTL_MS = 24 * 60 * 60 * 1000;    // Expiración de borradores: 24 horas
    const DRAFT_PREFIX = 'fmru_draft_v2:';
    const LEGACY_PREFIX = 'fmru_draft_v1:';      // Purga automática de borradores antiguos atascados

    const DYNAMIC_ADDERS = {
        'xvsv_club_nombre[]': 'agregarClubXvsV',
        'xvsf_club_nombre[]': 'agregarClubXvsF',
        'tarjeta_titulo[]': 'agregarTarjeta',
        'go_tarjeta_titulo[]': 'agregarTarjetaGameOn',
        'r7s_tarjeta_titulo[]': 'agregarTarjetaR7s',
        'sptf_staff_rol[]': 'agregarStaffSptF',
        'sptv_staff_rol[]': 'agregarStaffSptV',
        'precio_nombre[]': 'agregarPrecio',
        'xvsv_hist_temporada[]': 'agregarHistoricoXvsV',
        'xvsf_hist_temporada[]': 'agregarHistoricoXvsF',
        'sptf_part_torneo[]': 'agregarParticipacionSptF',
        'sptv_part_torneo[]': 'agregarParticipacionSptV',
        'hist_hito_titulo[]': 'agregarHitoHistoria',
        'hist_pres_nombre[]': 'agregarPresidenteHistoria',
        'dir_miembro_persona[]': 'agregarMiembroDirectiva',
        'dir_asamblea_nombre[]': 'agregarAsambleaDirectiva',
        'go_hist_temporada[]': 'agregarHistoricoGameOn',
        'r7s_hist_temporada[]': 'agregarHistoricoR7s',
    };

    const formulariosMonitoreados = [];
    let hayCambiosSinGuardar = false;

    document.addEventListener('DOMContentLoaded', function () {
        inyectarContenedoresUI();
        monitorearConexionRed();
        limpiarBorradoresExpirados();
        configurarLimpiezaLogout();

        const formularios = Array.from(document.querySelectorAll('form[method="POST"], form[method="post"]'))
            .filter(form => !form.querySelector('input[name="eliminar_id"]') && form.dataset.noResilience !== 'true');

        formularios.forEach((form, index) => {
            formulariosMonitoreados.push({ form, index });
            prepararMensajesInicialesArchivos(form);
            inicializarValidacionArchivos(form);
            inicializarAutoguardado(form, index);
            inicializarEnvioAsincrono(form, index);
        });

        vincularImportadoresExcel();

        window.addEventListener('beforeunload', function (e) {
            if (hayCambiosSinGuardar) {
                e.preventDefault();
                e.returnValue = '';
            }
        });
    });

    function recalcularCambiosPendientesGlobal() {
        hayCambiosSinGuardar = formulariosMonitoreados.some(item => Boolean(item.form._fmruTienePendientes));
    }

    // =========================================================
    // UI: TOASTS FLOTANTES E INDICADOR DE RED (BOOTSTRAP 5.3)
    // =========================================================
    function inyectarContenedoresUI() {
        if (!document.getElementById('fmruToastContainer')) {
            const container = document.createElement('div');
            container.id = 'fmruToastContainer';
            container.className = 'toast-container position-fixed top-0 end-0 p-3';
            container.style.zIndex = '1095';
            document.body.appendChild(container);
        }

        if (!document.getElementById('fmruOfflineBanner')) {
            const banner = document.createElement('div');
            banner.id = 'fmruOfflineBanner';
            banner.className = 'alert alert-warning shadow-lg border-warning d-none position-fixed bottom-0 end-0 m-3 py-2 px-3 d-flex align-items-center';
            banner.style.zIndex = '1095';
            banner.innerHTML = '<i class="bi bi-wifi-off fs-5 me-2 text-danger"></i><div class="small fw-bold">Sin internet: Tus cambios se están respaldando en este equipo.</div>';
            document.body.appendChild(banner);
        }
    }

    function mostrarToast(mensaje, tipo = 'success', accionHtml = '') {
        const container = document.getElementById('fmruToastContainer');
        if (!container) return;

        const colores = {
            success: { bg: 'text-bg-success', icon: 'bi-check-circle-fill' },
            danger:  { bg: 'text-bg-danger',  icon: 'bi-exclamation-octagon-fill' },
            warning: { bg: 'text-bg-warning', icon: 'bi-wifi-off' },
            info:    { bg: 'text-bg-dark',    icon: 'bi-info-circle-fill' }
        };
        const conf = colores[tipo] || colores.info;

        const toastEl = document.createElement('div');
        toastEl.className = `toast align-items-center ${conf.bg} border-0 shadow-lg mb-2`;
        toastEl.setAttribute('role', 'alert');
        toastEl.setAttribute('aria-live', 'assertive');
        toastEl.setAttribute('aria-atomic', 'true');

        const wrapper = document.createElement('div');
        wrapper.className = 'd-flex p-2';

        const body = document.createElement('div');
        body.className = 'toast-body d-flex align-items-start gap-2 w-100';

        const icon = document.createElement('i');
        icon.className = `bi ${conf.icon} fs-5 flex-shrink-0`;

        const textWrap = document.createElement('div');
        textWrap.className = 'flex-grow-1';

        const msgNode = document.createElement('div');
        msgNode.className = 'fw-semibold';
        msgNode.textContent = mensaje;
        textWrap.appendChild(msgNode);

        if (accionHtml) {
            const actionContainer = document.createElement('div');
            actionContainer.className = 'mt-2';
            actionContainer.innerHTML = accionHtml;
            textWrap.appendChild(actionContainer);
        }

        const btnClose = document.createElement('button');
        btnClose.type = 'button';
        btnClose.className = `btn-close ${tipo === 'warning' ? '' : 'btn-close-white'} me-2 m-auto`;
        btnClose.setAttribute('data-bs-dismiss', 'toast');
        btnClose.setAttribute('aria-label', 'Cerrar');

        body.appendChild(icon);
        body.appendChild(textWrap);
        wrapper.appendChild(body);
        wrapper.appendChild(btnClose);
        toastEl.appendChild(wrapper);
        container.appendChild(toastEl);

        const autohide = (tipo === 'success' || tipo === 'info');
        if (window.bootstrap && bootstrap.Toast) {
            const bsToast = new bootstrap.Toast(toastEl, { autohide: autohide, delay: 4500 });
            bsToast.show();
            toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
        }
    }

    function monitorearConexionRed() {
        const offlineBanner = document.getElementById('fmruOfflineBanner');
        const actualizarEstado = () => {
            if (!navigator.onLine) {
                offlineBanner.classList.remove('d-none');
            } else if (!offlineBanner.classList.contains('d-none')) {
                offlineBanner.classList.add('d-none');
                mostrarToast('Conexión a internet restablecida. Ya puedes guardar tus cambios.', 'success');
            }
        };
        window.addEventListener('offline', actualizarEstado);
        window.addEventListener('online', actualizarEstado);
        if (!navigator.onLine) offlineBanner.classList.remove('d-none');
    }

    // =========================================================
    // CAPA 1: AVISO INICIAL ANTES DE SUBIR Y VALIDACIÓN <= 2MB
    // =========================================================
    function esInputExcel(input) {
        const acceptRaw = (input.getAttribute('accept') || '').toLowerCase();
        return acceptRaw.includes('.xlsx') || acceptRaw.includes('.csv');
    }

    function prepararMensajesInicialesArchivos(form) {
        form.querySelectorAll('input[type="file"]').forEach(input => {
            if (esInputExcel(input)) return;

            const contenedor = input.parentElement;
            if (!contenedor) return;

            const textosExistentes = Array.from(contenedor.querySelectorAll('.form-text'))
                .filter(el => !el.classList.contains('fmru-file-status'));

            if (textosExistentes.length > 0) {
                textosExistentes.forEach(el => {
                    el.dataset.fmruPrevHint = '1';
                    if (!/\b2\s*mb\b/i.test(el.textContent || '')) {
                        const extra = document.createElement('span');
                        extra.className = 'fw-semibold text-dark ms-1';
                        extra.textContent = '(Tamaño máximo: 2 MB).';
                        el.appendChild(extra);
                    }
                });
            } else {
                const acceptRaw = (input.getAttribute('accept') || '').toLowerCase();
                const permiteSvg = acceptRaw.includes('svg');
                const formatosTxt = permiteSvg ? 'JPG, PNG, WEBP o SVG' : 'JPG, PNG o WEBP';

                const hint = document.createElement('div');
                hint.className = 'form-text small mt-2 lh-sm fmru-size-hint';
                hint.dataset.fmruPrevHint = '1';

                const icon = document.createElement('i');
                icon.className = 'bi bi-info-circle me-1 text-secondary';
                icon.setAttribute('aria-hidden', 'true');

                const texto = document.createElement('span');
                texto.innerHTML = input.multiple
                    ? `Tamaño máximo: <strong class="text-dark">2 MB por imagen</strong> — máx. 7.5 MB en total (${formatosTxt}).`
                    : `Tamaño máximo permitido: <strong class="text-dark">2 MB</strong> (${formatosTxt}).`;

                hint.append(icon, texto);
                input.insertAdjacentElement('afterend', hint);
            }
        });
    }

    async function verificarIntegridadImagenCliente(file, fileExt) {
        if (fileExt === '.svg') {
            try {
                const textoSvg = await file.text();
                if (!textoSvg || !/<svg\b/i.test(textoSvg)) {
                    return { ok: false, motivo: `No se pudo leer el archivo SVG «${file.name}» o está dañado.` };
                }
                if (/<script\b|on[a-z]+\s*=|javascript\s*:|<foreignObject\b/i.test(textoSvg)) {
                    return { ok: false, motivo: `El archivo SVG «${file.name}» contiene elementos activos no permitidos.` };
                }
                return { ok: true };
            } catch (e) {
                return { ok: false, motivo: `No se pudo leer el archivo «${file.name}».` };
            }
        }

        return new Promise(resolve => {
            const urlTemporal = URL.createObjectURL(file);
            const img = new Image();

            img.onload = function () {
                const ancho = img.naturalWidth || img.width;
                const alto = img.naturalHeight || img.height;
                URL.revokeObjectURL(urlTemporal);

                if (ancho > MAX_IMG_PX || alto > MAX_IMG_PX) {
                    resolve({
                        ok: false,
                        motivo: `Las dimensiones de «${file.name}» (${ancho}×${alto} px) exceden el límite seguro de ${MAX_IMG_PX}×${MAX_IMG_PX} px.`
                    });
                } else {
                    resolve({ ok: true });
                }
            };

            img.onerror = function () {
                URL.revokeObjectURL(urlTemporal);
                resolve({
                    ok: false,
                    motivo: `No se pudo leer la imagen «${file.name}» (archivo dañado o formato irreconocible). Usa JPG, PNG o WEBP menor a 2 MB.`
                });
            };

            img.src = urlTemporal;
        });
    }

    function inicializarValidacionArchivos(form) {
        form.addEventListener('change', async function (e) {
            const input = e.target;
            if (!input || input.tagName !== 'INPUT' || input.type !== 'file' || esInputExcel(input)) return;

            const secuenciaActual = Number(input.dataset.valSeq || 0) + 1;
            input.dataset.valSeq = String(secuenciaActual);

            if (!input.files || input.files.length === 0) {
                restaurarEstadoInicialArchivo(input);
                return;
            }

            const acceptRaw = (input.getAttribute('accept') || 'image/jpeg,image/png,image/webp').toLowerCase();
            const acceptAttr = acceptRaw.split(',').map(s => s.trim()).filter(Boolean);
            const formatosLegibles = acceptRaw.includes('svg') ? 'JPG, PNG, WEBP o SVG' : 'JPG, PNG o WEBP';

            let pesoInputBytes = 0;

            for (const file of input.files) {
                pesoInputBytes += file.size;
                const fileMime = (file.type || '').toLowerCase();
                const partesNombre = file.name.split('.');
                const fileExt = partesNombre.length > 1 ? '.' + partesNombre.pop().toLowerCase() : '';

                if (file.size === 0) {
                    const msg = `No se pudo leer «${file.name}» porque está vacío (0 KB). Selecciona una imagen válida (máx. 2.00 MB).`;
                    marcarErrorInput(input, msg);
                    mostrarToast(msg, 'danger');
                    input.value = '';
                    return;
                }

                const formatoValido = acceptAttr.some(rule => {
                    if (rule.endsWith('/*')) return fileMime.startsWith(rule.replace('/*', '/'));
                    if (rule.startsWith('.')) return fileExt === rule;
                    return fileMime === rule;
                });

                if (!formatoValido) {
                    const msg = `Formato no permitido en «${file.name}». Sube únicamente ${formatosLegibles} (máx. 2.00 MB).`;
                    marcarErrorInput(input, msg);
                    mostrarToast(msg, 'danger');
                    input.value = '';
                    return;
                }

                if (file.size > MAX_FILE_SIZE) {
                    const pesoMb = (file.size / (1024 * 1024)).toFixed(2);
                    const msg = `La imagen «${file.name}» pesa ${pesoMb} MB y supera el límite máximo permitido de 2.00 MB. Elige una imagen más ligera; tus textos siguen intactos.`;
                    marcarErrorInput(input, msg);
                    mostrarToast(msg, 'danger');
                    input.value = '';
                    return;
                }

                const lectura = await verificarIntegridadImagenCliente(file, fileExt);
                if (Number(input.dataset.valSeq) !== secuenciaActual) return;

                if (!lectura.ok) {
                    marcarErrorInput(input, lectura.motivo);
                    mostrarToast(lectura.motivo, 'danger');
                    input.value = '';
                    return;
                }
            }

            let pesoGlobalForm = 0;
            form.querySelectorAll('input[type="file"]').forEach(fInput => {
                if (fInput.files) {
                    Array.from(fInput.files).forEach(f => { pesoGlobalForm += f.size; });
                }
            });

            if (pesoGlobalForm > MAX_TOTAL_SIZE) {
                const totalMb = (pesoGlobalForm / (1024 * 1024)).toFixed(2);
                const msg = `La suma de imágenes seleccionadas (${totalMb} MB) supera el límite por envío (7.50 MB). Guarda en dos partes para proteger el servidor.`;
                marcarErrorInput(input, msg);
                mostrarToast(msg, 'danger');
                input.value = '';
                return;
            }

            const etiquetaPeso = pesoInputBytes >= 1024 * 1024
                ? (pesoInputBytes / (1024 * 1024)).toFixed(2) + ' MB'
                : Math.max(1, Math.round(pesoInputBytes / 1024)) + ' KB';
            const resumen = input.files.length > 1
                ? `${input.files.length} imágenes listas (${etiquetaPeso} en total — dentro del límite de 2 MB c/u)`
                : `Imagen lista: ${etiquetaPeso} (dentro del límite máximo de 2 MB)`;

            marcarExitoInput(input, resumen);
            removerBannerBorrador(form);
            form._fmruTienePendientes = true;
            recalcularCambiosPendientesGlobal();
        });
    }

    function ocultarTextoAnterior(input) {
        if (!input.parentElement) return;
        input.parentElement.querySelectorAll('[data-fmru-prev-hint="1"], .form-text:not(.fmru-file-status)').forEach(el => {
            el.classList.add('d-none');
        });
    }

    function mostrarTextoAnterior(input) {
        if (!input.parentElement) return;
        input.parentElement.querySelectorAll('[data-fmru-prev-hint="1"], .form-text:not(.fmru-file-status)').forEach(el => {
            el.classList.remove('d-none');
        });
    }

    function obtenerContenedorEstado(input) {
        let feedback = input.parentElement.querySelector('.fmru-file-status');
        if (!feedback) {
            feedback = document.createElement('div');
            input.insertAdjacentElement('afterend', feedback);
        }
        return feedback;
    }

    function marcarErrorInput(input, mensaje) {
        ocultarTextoAnterior(input);
        input.classList.remove('is-valid');
        input.classList.add('is-invalid');

        const feedback = obtenerContenedorEstado(input);
        feedback.className = 'invalid-feedback fmru-file-status fw-semibold d-flex align-items-start gap-1 text-start mt-2';
        feedback.setAttribute('role', 'alert');
        feedback.replaceChildren();

        const icon = document.createElement('i');
        icon.className = 'bi bi-exclamation-triangle-fill flex-shrink-0 mt-1';
        icon.setAttribute('aria-hidden', 'true');

        const textSpan = document.createElement('span');
        textSpan.textContent = mensaje;
        feedback.append(icon, textSpan);
    }

    function marcarExitoInput(input, mensaje) {
        ocultarTextoAnterior(input);
        input.classList.remove('is-invalid');
        input.classList.add('is-valid');

        const feedback = obtenerContenedorEstado(input);
        feedback.className = 'valid-feedback fmru-file-status fw-semibold d-flex align-items-start gap-1 text-start mt-2';
        feedback.removeAttribute('role');
        feedback.replaceChildren();

        const icon = document.createElement('i');
        icon.className = 'bi bi-check-circle-fill flex-shrink-0 mt-1';
        icon.setAttribute('aria-hidden', 'true');

        const textSpan = document.createElement('span');
        textSpan.textContent = mensaje;
        feedback.append(icon, textSpan);
    }

    function restaurarEstadoInicialArchivo(input) {
        input.classList.remove('is-invalid', 'is-valid');
        if (input.parentElement) {
            const feedback = input.parentElement.querySelector('.fmru-file-status');
            if (feedback) feedback.remove();
        }
        mostrarTextoAnterior(input);
    }

    // =========================================================
    // CAPA 3: AUTOGUARDADO INTELIGENTE SIN FALSOS POSITIVOS
    // =========================================================
    function obtenerClaveBorrador(form, index) {
        const identificadorSeccion =
            form.querySelector('input[name="seccion_competencia"]')?.value ||
            form.querySelector('input[name="seccion_serpientes"]')?.value ||
            form.querySelector('input[name="tab_origen"]')?.value ||
            `form_${index}`;

        // Ignorar ?tab= u otros parámetros de interfaz para no duplicar borradores del mismo formulario
        const params = new URLSearchParams(window.location.search);
        const idRegistro = params.get('id');
        const sufijoId = (idRegistro && /^\d+$/.test(idRegistro)) ? `?id=${idRegistro}` : '';

        return `${DRAFT_PREFIX}${window.location.pathname}${sufijoId}:${identificadorSeccion}`;
    }

    function serializarFormulario(form) {
        if (window.tinymce) {
            window.tinymce.editors.forEach(ed => {
                if (form.contains(ed.targetElm) && ed.initialized) {
                    ed.save();
                }
            });
        }

        const datos = {};
        const elementos = form.querySelectorAll('input, textarea, select');

        elementos.forEach(el => {
            if (!el.name || el.disabled) return;
            if (el.type === 'password' || el.type === 'file' || el.type === 'submit' || el.type === 'button') return;
            if (/csrf|password|clave/i.test(el.name) || el.dataset.noDraft === 'true') return;

            const esArray = el.name.endsWith('[]');
            if (el.type === 'checkbox') {
                if (esArray) {
                    if (!datos[el.name]) datos[el.name] = [];
                    datos[el.name].push(el.checked);
                } else {
                    datos[el.name] = el.checked;
                }
            } else if (el.type === 'radio') {
                if (el.checked) datos[el.name] = el.value;
            } else {
                if (esArray) {
                    if (!datos[el.name]) datos[el.name] = [];
                    datos[el.name].push(el.value);
                } else {
                    datos[el.name] = el.value;
                }
            }
        });

        return datos;
    }

    function actualizarLineaBase(form) {
        form._fmruBaselineJson = JSON.stringify(serializarFormulario(form));
    }

    function esIgualALineaBase(form, datosObj) {
        if (!form._fmruBaselineJson) return false;
        return JSON.stringify(datosObj) === form._fmruBaselineJson;
    }

    function removerBannerBorrador(form) {
        form.querySelectorAll('.fmru-draft-banner').forEach(b => b.remove());
    }

    function limpiarEstadoBorradorForm(form, index, reiniciarEditores = true) {
        const storageKey = obtenerClaveBorrador(form, index);
        localStorage.removeItem(storageKey);
        removerBannerBorrador(form);
        form._fmruEditadoPorUsuario = false;
        form._fmruTienePendientes = false;

        if (reiniciarEditores && window.tinymce) {
            window.tinymce.editors.forEach(ed => {
                if (form.contains(ed.targetElm) && typeof ed.setDirty === 'function') {
                    ed.setDirty(false);
                }
            });
        }

        actualizarLineaBase(form);
        recalcularCambiosPendientesGlobal();
    }

    function restaurarFormulario(form, datos) {
        form._fmruRestaurando = true;

        try {
            Object.keys(DYNAMIC_ADDERS).forEach(fieldName => {
                if (!Array.isArray(datos[fieldName])) return;
                const fnName = DYNAMIC_ADDERS[fieldName];
                const actuales = form.querySelectorAll(`[name="${CSS.escape(fieldName)}"]`);
                const diferencia = datos[fieldName].length - actuales.length;

                if (diferencia > 0 && typeof window[fnName] === 'function') {
                    for (let i = 0; i < diferencia; i++) {
                        window[fnName]();
                    }
                } else if (diferencia < 0) {
                    for (let i = actuales.length - 1; i >= datos[fieldName].length; i--) {
                        const fila = actuales[i].closest('tr, [class*="-item"]');
                        if (fila) fila.remove();
                    }
                }
            });

            const contadoresArray = {};
            const elementos = form.querySelectorAll('input, textarea, select');

            elementos.forEach(el => {
                if (!el.name || el.type === 'password' || el.type === 'file' || /csrf|password|clave/i.test(el.name)) return;
                if (!(el.name in datos)) return;

                const esArray = el.name.endsWith('[]');
                let valor;

                if (esArray) {
                    const idx = contadoresArray[el.name] || 0;
                    contadoresArray[el.name] = idx + 1;
                    if (!Array.isArray(datos[el.name]) || idx >= datos[el.name].length) return;
                    valor = datos[el.name][idx];
                } else {
                    valor = datos[el.name];
                }

                if (el.type === 'checkbox') {
                    el.checked = Boolean(valor);
                } else if (el.type === 'radio') {
                    el.checked = (el.value === valor);
                } else {
                    el.value = valor;
                    if (el.tagName === 'TEXTAREA' && window.tinymce) {
                        const editor = el.id ? window.tinymce.get(el.id) : window.tinymce.editors.find(ed => ed.targetElm === el);
                        if (editor) editor.setContent(String(valor));
                    }
                }
                el.dispatchEvent(new Event('change', { bubbles: true }));
            });
        } finally {
            form._fmruRestaurando = false;
        }
    }

    function inicializarAutoguardado(form, index) {
        const storageKey = obtenerClaveBorrador(form, index);
        let debounceTimer = null;

        // Capturar estado exacto proveniente de MySQL
        actualizarLineaBase(form);

        // Evaluar borrador existente solo si realmente difiere de la base de datos actual
        try {
            const raw = localStorage.getItem(storageKey);
            if (raw) {
                const parsed = JSON.parse(raw);
                const vigente = parsed && parsed.timestamp && (Date.now() - parsed.timestamp) < DRAFT_TTL_MS && parsed.data;
                if (vigente && !esIgualALineaBase(form, parsed.data)) {
                    mostrarAvisoRestauracion(form, storageKey, parsed);
                } else {
                    localStorage.removeItem(storageKey);
                }
            }
        } catch (e) {
            localStorage.removeItem(storageKey);
        }

        const registrarEdicionUsuario = () => {
            if (form._fmruRestaurando) return;
            form._fmruEditadoPorUsuario = true;

            // Si el usuario decide escribir o modificar directamente, ocultar el aviso viejo de restaurar
            removerBannerBorrador(form);

            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                try {
                    const datosActuales = serializarFormulario(form);
                    if (esIgualALineaBase(form, datosActuales)) {
                        localStorage.removeItem(storageKey);
                        form._fmruTienePendientes = false;
                    } else {
                        localStorage.setItem(storageKey, JSON.stringify({
                            timestamp: Date.now(),
                            data: datosActuales
                        }));
                        form._fmruTienePendientes = true;
                    }
                    recalcularCambiosPendientesGlobal();
                } catch (err) {}
            }, 500);
        };

        form.addEventListener('input', function (e) {
            if (e.isTrusted === false || (e.target && e.target.type === 'file')) return;
            registrarEdicionUsuario();
        });

        form.addEventListener('change', function (e) {
            if (e.isTrusted === false || (e.target && e.target.type === 'file')) return;
            registrarEdicionUsuario();
        });

        // Detectar clics en botones dinámicos (+ Añadir / Papelera Eliminar) incluso tras removerse el nodo del DOM
        form.addEventListener('click', function (e) {
            const btn = e.target.closest('button');
            if (!btn) return;
            const onclickAttr = btn.getAttribute('onclick') || '';
            if (onclickAttr.includes('remove') || onclickAttr.includes('agregar')) {
                setTimeout(registrarEdicionUsuario, 120);
            }
        }, true);

        const vincularEditorTiny = (editor) => {
            editor.on('init', () => {
                if (!form.contains(editor.targetElm)) return;
                // Actualizar línea base tras el formateo inicial de TinyMCE si el usuario no ha tocado nada
                if (!form._fmruEditadoPorUsuario) {
                    editor.save();
                    actualizarLineaBase(form);
                    try {
                        const raw = localStorage.getItem(storageKey);
                        if (raw) {
                            const parsed = JSON.parse(raw);
                            if (parsed && parsed.data && esIgualALineaBase(form, parsed.data)) {
                                localStorage.removeItem(storageKey);
                                removerBannerBorrador(form);
                            }
                        }
                    } catch (e) {}
                }
            });

            editor.on('input Change Undo Redo', () => {
                if (!form.contains(editor.targetElm) || form._fmruRestaurando) return;
                // Crítico: ignorar eventos automáticos de carga si el usuario no ha modificado el editor
                if (typeof editor.isDirty === 'function' && !editor.isDirty()) return;
                registrarEdicionUsuario();
            });
        };

        if (window.tinymce) {
            window.tinymce.editors.forEach(vincularEditorTiny);
            window.tinymce.on('AddEditor', (e) => vincularEditorTiny(e.editor));
        } else {
            window.addEventListener('load', () => {
                if (window.tinymce) {
                    window.tinymce.editors.forEach(vincularEditorTiny);
                    window.tinymce.on('AddEditor', (e) => vincularEditorTiny(e.editor));
                }
            });
        }
    }

    function mostrarAvisoRestauracion(form, storageKey, borrador) {
        removerBannerBorrador(form);

        const fecha = new Date(borrador.timestamp).toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
        const banner = document.createElement('div');
        banner.className = 'alert alert-warning border-warning shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 fmru-draft-banner';
        banner.innerHTML = `
            <div class="d-flex align-items-center">
                <i class="bi bi-clock-history fs-5 me-2 text-dark"></i>
                <span class="small text-dark">Se encontró un <strong>borrador sin guardar</strong> en este equipo (de las <strong>${fecha}</strong>).</span>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-dark fw-bold btn-restaurar-borrador">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Restaurar cambios
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary btn-descartar-borrador">Descartar</button>
            </div>
        `;

        form.prepend(banner);

        banner.querySelector('.btn-restaurar-borrador').addEventListener('click', function () {
            restaurarFormulario(form, borrador.data);
            form._fmruEditadoPorUsuario = true;
            form._fmruTienePendientes = true;
            recalcularCambiosPendientesGlobal();
            banner.remove();
            mostrarToast('Borrador restaurado en pantalla. Revisa los datos y presiona Guardar.', 'info');
        });

        banner.querySelector('.btn-descartar-borrador').addEventListener('click', function () {
            localStorage.removeItem(storageKey);
            banner.remove();
        });
    }

    /**
     * Sincroniza borradores automáticamente cuando se importa un archivo Excel en Competencias o Serpientes.
     */
    function vincularImportadoresExcel() {
        ['alertaExcelContainer', 'alertaExcelSerpientes'].forEach(containerId => {
            const alertWrap = document.getElementById(containerId);
            if (!alertWrap || !window.MutationObserver) return;

            new MutationObserver(() => {
                if (!alertWrap.querySelector('.alert-success')) return;

                const guardadoDirecto =
                    (document.getElementById('switchGuardarDirecto')?.checked ?? true) &&
                    (document.getElementById('switchGuardarDirectoSpt')?.checked ?? true);

                formulariosMonitoreados.forEach(({ form, index }) => {
                    const pane = form.closest('.tab-pane');
                    if (pane && !pane.classList.contains('active')) return;

                    if (guardadoDirecto) {
                        limpiarEstadoBorradorForm(form, index, false);
                    } else {
                        removerBannerBorrador(form);
                        const storageKey = obtenerClaveBorrador(form, index);
                        localStorage.setItem(storageKey, JSON.stringify({
                            timestamp: Date.now(),
                            data: serializarFormulario(form)
                        }));
                        form._fmruTienePendientes = true;
                        recalcularCambiosPendientesGlobal();
                    }
                });
            }).observe(alertWrap, { childList: true });
        });
    }

    function limpiarBorradoresExpirados() {
        try {
            Object.keys(localStorage).forEach(key => {
                // Eliminar todos los borradores antiguos v1 para limpiar falsos avisos previos
                if (key.startsWith(LEGACY_PREFIX)) {
                    localStorage.removeItem(key);
                    return;
                }
                if (key.startsWith(DRAFT_PREFIX)) {
                    const item = JSON.parse(localStorage.getItem(key) || '{}');
                    if (!item.timestamp || (Date.now() - item.timestamp) > DRAFT_TTL_MS) {
                        localStorage.removeItem(key);
                    }
                }
            });
        } catch (e) {}
    }

    function configurarLimpiezaLogout() {
        document.querySelectorAll('a[href*="logout.php"]').forEach(link => {
            link.addEventListener('click', () => {
                hayCambiosSinGuardar = false;
                Object.keys(localStorage).forEach(key => {
                    if (key.startsWith(DRAFT_PREFIX) || key.startsWith(LEGACY_PREFIX)) {
                        localStorage.removeItem(key);
                    }
                });
            });
        });
    }

    // =========================================================
    // CAPA 2: ENVÍO ASÍNCRONO (FETCH) SIN RECARGA DE PÁGINA
    // =========================================================
    async function refrescarTokenCsrf(form) {
        const csrfInput = form.querySelector('input[name="csrf_token"]');
        if (!csrfInput) return;
        try {
            const resp = await fetch(window.location.href, { credentials: 'same-origin' });
            const html = await resp.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const nuevoToken = doc.querySelector('input[name="csrf_token"]')?.value;
            if (nuevoToken) csrfInput.value = nuevoToken;
        } catch (e) {}
    }

    function limpiarInputsArchivoPostGuardado(form) {
        form.querySelectorAll('input[type="file"]').forEach(f => {
            f.value = '';
            restaurarEstadoInicialArchivo(f);
        });
    }

    function inicializarEnvioAsincrono(form, index) {
        const storageKey = obtenerClaveBorrador(form, index);

        form.addEventListener('submit', async function (e) {
            e.preventDefault();

            if (window.tinymce) window.tinymce.triggerSave();

            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }

            if (!navigator.onLine) {
                mostrarToast(
                    'No hay conexión a internet en este momento. Tus cambios quedaron respaldados en pantalla; intenta guardar en cuanto regrese la red.',
                    'warning'
                );
                return;
            }

            const btnSubmit = form.querySelector('button[type="submit"]');
            const htmlOriginalBtn = btnSubmit ? btnSubmit.innerHTML : '';

            if (btnSubmit) {
                btnSubmit.disabled = true;
                btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Guardando sin recargar...';
            }

            try {
                await refrescarTokenCsrf(form);

                const formData = new FormData(form);
                const urlDestino = form.getAttribute('action') || window.location.href;

                const response = await fetch(urlDestino, {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: formData,
                    credentials: 'same-origin'
                });

                if (response.status === 401 || (response.redirected && /\/index\.php(\?|$)/i.test(response.url))) {
                    mostrarToast(
                        'Tu sesión expiró por inactividad. Tus cambios siguen en pantalla; inicia sesión en una nueva pestaña y vuelve a presionar Guardar.',
                        'danger',
                        '<a href="index.php" target="_blank" rel="noopener" class="btn btn-sm btn-light fw-bold">Abrir Login en nueva pestaña <i class="bi bi-box-arrow-up-right ms-1"></i></a>'
                    );
                    return;
                }

                const contentType = response.headers.get('content-type') || '';

                if (contentType.includes('application/json')) {
                    const data = await response.json();
                    if (!response.ok || data.status === 'danger' || data.ok === false) {
                        mostrarToast(data.message || 'Revisa los datos ingresados. Tus cambios siguen en pantalla.', 'danger');
                    } else {
                        limpiarInputsArchivoPostGuardado(form);
                        limpiarEstadoBorradorForm(form, index, true);
                        if (data.hero) {
                            const wrapHero = form.querySelector('#previewHeroLanding');
                            const imgHero = wrapHero?.querySelector('img');
                            if (wrapHero && imgHero) {
                                imgHero.src = '../' + data.hero + '?t=' + Date.now();
                                wrapHero.classList.remove('d-none');
                            }
                        }
                        mostrarToast(data.message || 'Cambios guardados correctamente.', 'success');
                        if (data.redirect) {
                            setTimeout(() => { window.location.href = data.redirect; }, 900);
                        }
                    }
                    return;
                }

                const htmlText = await response.text();
                const doc = new DOMParser().parseFromString(htmlText, 'text/html');
                const alertaServidor = doc.querySelector('.alert');
                const textoAlerta = alertaServidor ? alertaServidor.textContent.trim() : '';
                const esError = !response.ok || (alertaServidor && (alertaServidor.classList.contains('alert-danger') || alertaServidor.classList.contains('alert-warning')));

                if (esError) {
                    mostrarToast(
                        textoAlerta || 'El servidor rechazó el guardado (verifica el peso de las imágenes o los campos). Tus textos siguen intactos.',
                        'danger'
                    );
                    return;
                }

                const urlFinal = new URL(response.url, window.location.origin);
                if (response.redirected && urlFinal.pathname !== window.location.pathname) {
                    limpiarEstadoBorradorForm(form, index, true);
                    mostrarToast(textoAlerta || 'Registro guardado exitosamente. Redirigiendo...', 'success');
                    setTimeout(() => { window.location.href = response.url; }, 1000);
                    return;
                }

                limpiarInputsArchivoPostGuardado(form);

                const paramsUrl = new URLSearchParams(window.location.search);
                const esFormularioAltaIndividual = !paramsUrl.has('id') && /(banner_form|sponsor_form|noticia_form|landing_form|documento_form)\.php$/i.test(window.location.pathname);

                if (esFormularioAltaIndividual) {
                    const nuevoForm = doc.querySelector('form[method="POST"], form[method="post"]');
                    if (nuevoForm) {
                        form._fmruRestaurando = true;
                        form.reset();
                        if (window.tinymce) window.tinymce.editors.forEach(ed => ed.setContent(''));
                        const nuevoOrden = nuevoForm.querySelector('input[name="orden"]')?.value;
                        const actualOrden = form.querySelector('input[name="orden"]');
                        if (nuevoOrden && actualOrden) actualOrden.value = nuevoOrden;
                        form._fmruRestaurando = false;
                    }
                } else {
                    sincronizarMiniaturas(form, doc, index);
                }

                // Actualizar línea base con los nuevos valores ya confirmados en MySQL
                limpiarEstadoBorradorForm(form, index, true);
                mostrarToast(textoAlerta || 'Cambios guardados correctamente.', 'success');

            } catch (error) {
                try {
                    localStorage.setItem(storageKey, JSON.stringify({
                        timestamp: Date.now(),
                        data: serializarFormulario(form)
                    }));
                    form._fmruTienePendientes = true;
                    recalcularCambiosPendientesGlobal();
                } catch (e) {}

                mostrarToast(
                    'Se interrumpió la conexión durante el envío. Tus cambios siguen en pantalla y se guardó una copia local; vuelve a intentar en unos segundos.',
                    'warning'
                );
            } finally {
                if (btnSubmit) {
                    btnSubmit.disabled = false;
                    btnSubmit.innerHTML = htmlOriginalBtn;
                }
            }
        });
    }

    function sincronizarMiniaturas(formActual, docNuevo, formIndex) {
        const formsNuevos = Array.from(docNuevo.querySelectorAll('form[method="POST"], form[method="post"]'))
            .filter(f => !f.querySelector('input[name="eliminar_id"]'));
        const formEquivalente = formsNuevos[formIndex];
        if (!formEquivalente) return;

        const imgsActuales = formActual.querySelectorAll('img.img-thumbnail, img.current-image-banner, img.current-image-sponsor, img.current-image-noticia');
        const imgsNuevas = formEquivalente.querySelectorAll('img.img-thumbnail, img.current-image-banner, img.current-image-sponsor, img.current-image-noticia');

        if (imgsActuales.length === imgsNuevas.length) {
            imgsActuales.forEach((img, idx) => {
                const nuevoSrc = imgsNuevas[idx].getAttribute('src');
                if (nuevoSrc) img.setAttribute('src', nuevoSrc);
            });
        }
    }
})();