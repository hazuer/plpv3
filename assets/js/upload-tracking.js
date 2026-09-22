$(document).ready(function () {

    let html5QrcodeScanner = null;
    let scanning = false;
    let keepScanning = false;
    let lastCode = null;

    // Abrir lector
    $('#btn-load-package').click(function () {
        // Evita abrir otra instancia
        if (keepScanning) {
            return;
        }
        scanning = false;
        keepScanning = true;
        lastCode = null;
        html5QrcodeScanner = new Html5QrcodeScanner("qr-reader", {
            fps: 15,
            qrbox: function (viewfinderWidth, viewfinderHeight) {
                const minEdge = Math.min(viewfinderWidth, viewfinderHeight);
                const side = Math.floor(minEdge * 0.7);

                return {
                    width: side,
                    height: side
                };
            }
        });
        html5QrcodeScanner.render(onScanSuccessPackage);
        $('#modal-scan-qr-title').html('Enrutar Guía');
        $('#modal-scan-qr').modal({
            backdrop: 'static',
            keyboard: false
        }, 'show');
    });

    function onScanSuccessPackage(decodedText) {
        // Ya se está procesando otro código
        if (scanning) {
            return;
        }
        // Es exactamente el mismo código
        if (decodedText === lastCode) {
            return;
        }
        lastCode = decodedText;
        scanning = true;
        let formData = new FormData();
        formData.append('tracking', decodedText);
        formData.append('id_location', $('#option-location').val());
        formData.append('option', 'loadPackage');
        $.ajax({
            url: `${base_url}/controllers/m1Controller.php`,
            type: 'POST',
            data: formData,
            cache: false,
            contentType: false,
            processData: false,
            dataType: 'json',
            beforeSend: function () {
                showSwal('Cargando Guía', 'Espere por favor...');
                $('.swal-button-container').hide();
            }
        }).done(function (response) {
            swal.close();
            if (response.success) {
                speakText("Guía cargada");
                swal({
                    title: "Correcto",
                    text: response.message,
                    icon: "success",
                    buttons: false,
                    timer: 1000
                });
            } else {
                speakText("Guía no disponible");
                swal({
                    title: "Error",
                    text: response.message,
                    icon: "error",
                    buttons: false,
                    timer: 1500
                });
            }
            // Permitir el siguiente escaneo
            scanning = false;

        }).fail(function () {
            swal.close();
            swal({
                title: "Error",
                text: "Ocurrió un error al enviar la guía.",
                icon: "error",
                buttons: false,
                timer: 1500
            });
            scanning = false;
        });

    }

    // Detener lector
    $('#close-qr-b,#close-qr-x').click(function () {
        keepScanning = false;
        scanning = false;
        lastCode = null;
        $('#modal-scan-qr').modal('hide');
        if (html5QrcodeScanner) {
            html5QrcodeScanner.clear()
                .then(() => {
                    html5QrcodeScanner = null;
                })
                .catch(error => {
                    console.warn('Error al detener el escáner:', error);
                });
        }
    });
});