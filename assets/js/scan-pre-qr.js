/**
 * Lectura PRE-QR (botón amarillo del topbar)
 * 1. Se elige el tipo de paquetería y la ubicación destino (catálogo cat_location).
 * 2. Se abre la cámara y se leen guías una tras otra sin cerrarla.
 * 3. Cada guía se guarda una sola vez (tabla package_pre_qr); si ya existía solo se avisa.
 */
$(document).ready(function () {

    const PRE_QR_PAQUETERIAS = {
        1: { nombre: 'J&T',   formatos: [/^JMX\d{12}$/] },
        2: { nombre: 'IMILE', formatos: [/^IM\d{14}$/, /^\d{13,14}$/] },
        3: { nombre: 'CNMEX', formatos: [
            /^CNMEX\d{10}$/,
            /^[A-Z]{2}\d{9}[A-Z]{2}(\d{9})?$/,
            /^YT\d{16}$/,
            /^\d{19,20}$/,
            /^MMX[A-Z0-9]P\d{9}[A-Z0-9]$/,
            /^EWSTKM\d{11}[A-Z]{2}$/
        ] }
    };
    const PRE_QR_ESPERA_MISMO = 3000; // ms para ignorar el mismo código mientras sigue frente a la cámara

    let preQrScanner    = null;
    let preQrActivo     = false;
    let preQrProcessing = false;
    let preQrParcel     = null;
    let preQrDestino    = null; // { id, nombre }
    let preQrUltimo     = { codigo: '', hora: 0 };
    let preQrContadores = { new: 0, exists: 0, invalid: 0 };
    let preQrAudio      = null;

    $('#btn-scan-pre-qr').click(async function (e) {
        e.preventDefault();
        const eleccion = await seleccionarPaqueteria();
        if (!eleccion) return;
        iniciarLectura(eleccion.parcel, eleccion.destino);
    });

    const PRE_QR_CLAVE_DESTINO = 'pre_qr_ubicacion_destino';

    // Catálogo que imprime modal/scan-code.php
    function leerUbicaciones() {
        try {
            return JSON.parse($('#pre-qr-ubicaciones').text() || '{}');
        } catch (e) {
            return {};
        }
    }

    // Paso 1: tipo de paquetería (igual que el flujo OCR) y ubicación destino
    function seleccionarPaqueteria() {
        const catalogo    = leerUbicaciones();
        const ubicaciones = catalogo.ubicaciones || [];
        let previa = 0;
        try { previa = parseInt(localStorage.getItem(PRE_QR_CLAVE_DESTINO), 10) || 0; } catch (e) {}
        // Se propone la última usada; si no hay, la ubicación de la sesión
        const sugerida = ubicaciones.some((u) => u.id === previa) ? previa : (catalogo.sesion || 0);
        const opciones = ubicaciones.map((u) =>
            `<option value="${u.id}" ${u.id === sugerida ? 'selected' : ''}>${escapeHtml(u.nombre)}</option>`
        ).join('');

        return new Promise((resolve) => {
            swal({
                title: 'Lectura PRE-QR',
                content: {
                    element: 'div',
                    attributes: {
                        innerHTML: `
                            <div style="text-align:left">
                                <label>Tipo paquetería</label>
                                <select id="sw_pre_qr_parcel" class="form-control">
                                    <option value="">Seleccione tipo</option>
                                    <option value="1">J&amp;T</option>
                                    <option value="2">IMILE</option>
                                    <option value="3">CNMEX</option>
                                </select>
                                <label style="margin-top:10px">Ubicación destino</label>
                                <select id="sw_pre_qr_destino" class="form-control">
                                    <option value="">Seleccione ubicación</option>
                                    ${opciones}
                                </select>
                            </div>`
                    }
                },
                buttons: { cancel: true, confirm: { text: 'Continuar', closeModal: false } }
            }).then((confirmado) => {
                if (!confirmado) { resolve(null); return; }
                const parcel = $('#sw_pre_qr_parcel').val();
                if (!PRE_QR_PAQUETERIAS[parcel]) {
                    swal('Error', 'Debe seleccionar el tipo de paquetería', 'error');
                    resolve(null);
                    return;
                }
                const idDestino = parseInt($('#sw_pre_qr_destino').val(), 10) || 0;
                const destino   = ubicaciones.find((u) => u.id === idDestino);
                if (!destino) {
                    swal('Error', 'Debe seleccionar la ubicación destino', 'error');
                    resolve(null);
                    return;
                }
                try { localStorage.setItem(PRE_QR_CLAVE_DESTINO, String(destino.id)); } catch (e) {}
                swal.close();
                resolve({ parcel: parseInt(parcel, 10), destino: destino });
            });
        });
    }

    // Paso 2: cámara abierta con lectura consecutiva
    function iniciarLectura(parcel, destino) {
        preQrParcel     = parcel;
        preQrDestino    = destino;
        preQrActivo     = true;
        preQrProcessing = false;
        preQrUltimo     = { codigo: '', hora: 0 };
        preQrContadores = { new: 0, exists: 0, invalid: 0 };
        actualizarContadores();
        $('#pre-qr-list').empty();
        mostrarResultado('secondary', 'Escanea una guía ' + PRE_QR_PAQUETERIAS[parcel].nombre + ' para ' + escapeHtml(destino.nombre));
        $('#pre-qr-panel').show();

        preQrScanner = new Html5QrcodeScanner('qr-reader', {
            fps: 15,
            qrbox: function (w, h) {
                const side = Math.floor(Math.min(w, h) * 0.7);
                return { width: side, height: side };
            }
        });
        preQrScanner.render(preQrOnScanSuccess);

        $('#modal-scan-qr-title').text('Lectura PRE-QR · ' + PRE_QR_PAQUETERIAS[parcel].nombre + ' → ' + destino.nombre);
        $('#modal-scan-qr').modal({ backdrop: 'static', keyboard: false }, 'show');
    }

    function preQrOnScanSuccess(decodedText) {
        if (!preQrActivo || preQrProcessing) return;

        const codigo = String(decodedText || '').replace(/\s+/g, '').toUpperCase();
        const ahora  = Date.now();
        // La cámara lee el mismo código muchas veces por segundo: se ignora mientras siga enfrente
        if (codigo === preQrUltimo.codigo && ahora - preQrUltimo.hora < PRE_QR_ESPERA_MISMO) {
            preQrUltimo.hora = ahora;
            return;
        }
        preQrUltimo = { codigo, hora: ahora };

        const valido = PRE_QR_PAQUETERIAS[preQrParcel].formatos.some((re) => re.test(codigo));
        if (!valido) {
            registrarResultado('invalid', codigo, 'No es guía ' + PRE_QR_PAQUETERIAS[preQrParcel].nombre);
            return;
        }
        enviarPreQr(codigo);
    }

    function enviarPreQr(codigo) {
        preQrProcessing = true;
        mostrarResultado('info', '<i class="fa fa-spinner fa-spin"></i> ' + escapeHtml(codigo));

        const formData = new FormData();
        formData.append('option', 'sendPreQr');
        formData.append('qr_code', codigo);
        formData.append('id_cat_parcel', preQrParcel);
        formData.append('id_location_dest', preQrDestino ? preQrDestino.id : '');

        $.ajax({
            url: `${base_url}/controllers/packageController.php`,
            type: 'POST',
            data: formData,
            cache: false,
            contentType: false,
            processData: false,
            dataType: 'json'
        })
        .done(function (response) {
            if (!preQrActivo) return;
            if (response && (response.status === 'new' || response.status === 'exists' || response.status === 'invalid')) {
                registrarResultado(response.status, codigo, response.message);
            } else {
                // Error de sesión o de parámetros: no se cuenta, se permite volver a leer el mismo código
                preQrUltimo = { codigo: '', hora: 0 };
                mostrarResultado('danger', '❌ ' + escapeHtml((response && response.message) || 'No se pudo guardar'));
                sonar('error');
            }
        })
        .fail(function () {
            if (!preQrActivo) return;
            preQrUltimo = { codigo: '', hora: 0 };
            mostrarResultado('danger', '❌ Error de conexión, vuelve a escanear ' + escapeHtml(codigo));
            sonar('error');
        })
        .always(function () {
            preQrProcessing = false;
        });
    }

    function registrarResultado(status, codigo, mensaje) {
        const estilos = {
            new:     { clase: 'success', icono: '✅', texto: 'Registrado' },
            exists:  { clase: 'warning', icono: '⚠️', texto: 'Ya registrado' },
            invalid: { clase: 'danger',  icono: '❌', texto: 'Formato inválido' }
        };
        const e = estilos[status];
        preQrContadores[status]++;
        actualizarContadores();

        mostrarResultado(e.clase, `${e.icono} <b>${escapeHtml(codigo)}</b><br><small>${escapeHtml(mensaje || e.texto)}</small>`);
        sonar(status === 'new' ? 'ok' : 'error');

        const hora = new Date().toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        $('#pre-qr-list').prepend(
            `<li class="list-group-item list-group-item-${e.clase} d-flex justify-content-between" style="padding:4px 10px;">
                <span>${e.icono} ${escapeHtml(codigo)}</span><span>${hora}</span>
            </li>`
        );
        $('#pre-qr-list li').slice(30).remove();
    }

    function mostrarResultado(clase, html) {
        $('#pre-qr-result').attr('class', 'alert alert-' + clase + ' text-center').html(html);
    }

    function actualizarContadores() {
        $('#pre-qr-count-new').text(preQrContadores.new);
        $('#pre-qr-count-exists').text(preQrContadores.exists);
        $('#pre-qr-count-invalid').text(preQrContadores.invalid);
    }

    // Tono corto: agudo = guardado, grave = repetido/inválido/error
    function sonar(tipo) {
        try {
            preQrAudio = preQrAudio || new (window.AudioContext || window.webkitAudioContext)();
            const osc  = preQrAudio.createOscillator();
            const gain = preQrAudio.createGain();
            osc.frequency.value = tipo === 'ok' ? 1200 : 300;
            gain.gain.value = 0.15;
            osc.connect(gain);
            gain.connect(preQrAudio.destination);
            osc.start();
            osc.stop(preQrAudio.currentTime + (tipo === 'ok' ? 0.12 : 0.35));
        } catch (e) { /* sin audio */ }
    }

    function escapeHtml(txt) {
        return $('<div>').text(txt == null ? '' : String(txt)).html();
    }

    function detenerPreQr() {
        if (preQrScanner) {
            preQrScanner.clear().catch(function (error) {
                console.warn('Error al detener PRE-QR:', error);
            });
            preQrScanner = null;
        }
        preQrActivo     = false;
        preQrProcessing = false;
        $('#pre-qr-panel').hide();
    }

    $('#close-qr-b, #close-qr-x').click(function () {
        if (preQrActivo) detenerPreQr();
    });
    // Por si el modal se cierra por otro medio
    $('#modal-scan-qr').on('hidden.bs.modal', function () {
        if (preQrActivo) detenerPreQr();
    });

});
