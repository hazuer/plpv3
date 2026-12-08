(function ($) {
    "use strict";
    
    // Dropdown on mouse hover
    $(document).ready(function () {
        let baseController = 'controllers/packageController.php';
        function toggleNavbarMethod() {
            if ($(window).width() > 992) {
                $('.navbar .dropdown').on('mouseover', function () {
                    $('.dropdown-toggle', this).trigger('click');
                }).on('mouseout', function () {
                    $('.dropdown-toggle', this).trigger('click').blur();
                });
            } else {
                $('.navbar .dropdown').off('mouseover').off('mouseout');
            }
        }
        toggleNavbarMethod();
        $(window).resize(toggleNavbarMethod);

        $("#btn-search").click(function(e){
            let tracking = $('#tracking').val();

            if(tracking==''){
                swal("Atención!", "Debes ingresar el número de guía", "error");
                return;
            }

            // Eliminar espacios y normalizar a mayúsculas
            let t = tracking.trim().toUpperCase();

            // Formatos aceptados por paquetería
            const formatos = [
                /^JMX\d{12}$/,                      // J&T: JMX + 12 dígitos
                /^IM\d{14}$/,                       // IMILE: IM + 14 dígitos
                /^\d{13,14}$/,                      // IMILE: 13 o 14 dígitos
                /^CNMEX\d{10}$/,                    // CNMEX: CNMEX + 10 dígitos
                /^[A-Z]{2}\d{9}[A-Z]{2}(\d{9})?$/,  // CNMEX: ZH123456789MX (y con 9 dígitos extra)
                /^YT\d{16}$/,                       // CNMEX: YT + 16 dígitos
                /^\d{19,20}$/,                      // CNMEX: 19 o 20 dígitos
                /^MMX[A-Z0-9]P\d{9}[A-Z0-9]$/,      // CNMEX: MMXQP123456789E
                /^EWSTKM\d{11}[A-Z]{2}$/            // CNMEX: EWSTKM + 11 dígitos + 2 letras
            ];
            if (!formatos.some(function (r) { return r.test(t); })) {
                swal("Atención!", "Número de guía no válido", "error");
                return;
            }
            tracking = t;

			let formData = new FormData();
			formData.append('tracking',tracking);
			formData.append('option','check-tracking');
			$.ajax({
				url: `${base_url}/${baseController}`,
				type       : 'POST',
				data       : formData,
				cache      : false,
				contentType: false,
				processData: false,
                beforeSend : function() {
                    showSwal();
                    $('.swal-button-container').hide();
                }
            })
            .done(function(response) {
                // El servidor indica el ícono según el estatus (success, info, warning)
                let icon = response.icon || (response.success==='true' ? 'success' : 'warning');
                swal(tracking, response.message, icon);
                $('.swal-button-container').hide();
                $('#tracking').val('')
            }).fail(function(e) {
                console.log("Error",e);
            });
        });
    });

    // Back to top button
    $(window).scroll(function () {
        if ($(this).scrollTop() > 100) {
            $('.back-to-top').fadeIn('slow');
        } else {
            $('.back-to-top').fadeOut('slow');
        }
    });

})(jQuery);
