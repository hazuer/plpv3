$(document).ready(function () {

    let preQrScanner = null;
    let preQrProcessing = false;

    $('#btn-scan-pre-qr').click(function (e) {

        e.preventDefault();

        preQrProcessing = false;

        preQrScanner = new Html5QrcodeScanner(
            "qr-reader",
            {
                fps: 15,
                qrbox: function (viewfinderWidth, viewfinderHeight) {

                    const minEdge = Math.min(
                        viewfinderWidth,
                        viewfinderHeight
                    );

                    const side = Math.floor(minEdge * 0.7);

                    return {
                        width: side,
                        height: side
                    };
                }
            }
        );

        preQrScanner.render(preQrOnScanSuccess);

        $('#modal-scan-qr-title').html('Lectura PRE-QR');

        $('#modal-scan-qr').modal({
            backdrop: 'static',
            keyboard: false
        }, 'show');
    });


    function preQrOnScanSuccess(decodedText, decodedResult) {

        // Evitar que el mismo QR genere varios envíos
        if (preQrProcessing) {
            return;
        }

        preQrProcessing = true;

        console.log('PRE-QR leído:', decodedText);

        enviarPreQr(decodedText);
    }


    function enviarPreQr(qrCode) {

        let formData = new FormData();

        formData.append('qr_code', qrCode);
        formData.append('option', 'sendPreQr');

        $.ajax({
            url: `${base_url}/controllers/packageController.php`,
            type: 'POST',
            data: formData,
            cache: false,
            contentType: false,
            processData: false,

            beforeSend: function () {

                console.log('Enviando PRE-QR:', qrCode);

            }

        })
        .done(function (response) {

            console.log('Respuesta PRE-QR:', response);

            // Listo para recibir el siguiente QR
            preQrProcessing = false;

        })
        .fail(function (xhr, status, error) {

            console.error(
                'Error enviando PRE-QR:',
                error
            );

            // También permitir el siguiente QR
            preQrProcessing = false;

        });
    }


    $('#close-qr-b, #close-qr-x').click(function () {

        if (preQrScanner) {

            preQrScanner.clear().catch(function (error) {

                console.warn(
                    'Error al detener PRE-QR:',
                    error
                );

            });

            preQrScanner = null;
        }

        preQrProcessing = false;
    });

});