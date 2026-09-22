$(document).ready(function() {

    let baseController = 'controllers/waba.php';
    let idLocationSelected = $('#option-location');

    let table = $('#tbl-p-confirm').DataTable({
        language: {
            processing: "Procesando...",
            search: "Buscar:",
            lengthMenu: "Mostrar _MENU_ registros",
            info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
            infoEmpty: "Mostrando 0 a 0 de 0 registros",
            infoFiltered: "(filtrado de _MAX_ registros totales)",
            loadingRecords: "Cargando...",
            zeroRecords: "No se encontraron resultados",
            emptyTable: "No hay datos disponibles en la tabla",

            paginate: {
                first: "Primero",
                previous: "Anterior",
                next: "Siguiente",
                last: "Último"
            },

            aria: {
                sortAscending: ": Activar para ordenar la columna de forma ascendente",
                sortDescending: ": Activar para ordenar la columna de forma descendente"
            }
        },

        bPaginate: true,

        lengthMenu: [
            [10, 50, 100, -1],
            [10, 50, 100, "Todos"]
        ],

        pageLength: 500,

        bInfo: true,

        scrollCollapse: true,
        scroller: true,
        scrollY: 450,
        scrollX: true,

        dom: 'Bfrtip',

        buttons: [
            'excel'
        ],

        order: [
            [7, 'desc']
        ]
    });


    /*
     * ==========================================
     * CHECKBOX - SELECCIONAR TODOS
     * ==========================================
     */

    $('#checkAll').on('change', function() {

        let checked = this.checked;

        table
            .rows({ search: 'applied' })
            .nodes()
            .to$()
            .find('.check-package')
            .prop('checked', checked);
    });


    /*
     * ==========================================
     * OBTENER PAQUETES SELECCIONADOS
     * ==========================================
     */

    function getSelectedPackages() {

        let selectedPackages = [];

        table
            .rows()
            .nodes()
            .to$()
            .find('.check-package:checked')
            .each(function() {

                selectedPackages.push($(this).val());

            });

        return selectedPackages;
    }


    /*
     * ==========================================
     * ACTUALIZAR CHECKBOX PRINCIPAL
     * ==========================================
     */

    $('#tbl-p-confirm tbody').on('change', '.check-package', function() {

        let total = table
            .rows({ search: 'applied' })
            .nodes()
            .to$()
            .find('.check-package')
            .length;

        let checked = table
            .rows({ search: 'applied' })
            .nodes()
            .to$()
            .find('.check-package:checked')
            .length;

        $('#checkAll').prop(
            'checked',
            total > 0 && total === checked
        );

    });


    /*
     * ==========================================
     * EJEMPLO: OBTENER SELECCIONADOS
     * ==========================================
     *
     * Cuando necesites los paquetes:
     *
     * let selectedPackages = getSelectedPackages();
     * console.log(selectedPackages);
     *
     */


    /*
     * ==========================================
     * LIMPIAR CAMPO DE BÚSQUEDA
     * ==========================================
     */

    let clearButton = $(
        `<span id="clear-search" style="cursor: pointer;">
            &nbsp;
            <i class="fa fa-eraser fa-lg" aria-hidden="true"></i>
        </span>`
    );

    clearButton.click(function() {

        $("#tbl-p-confirm_filter input[type='search']")
            .val("");

        setTimeout(function() {

            $("#tbl-p-confirm_filter input[type='search']")
                .trigger('mouseup')
                .focus();

        }, 100);

    });

    $("#tbl-p-confirm_filter label").append(clearButton);


    /*
     * ==========================================
     * DETALLES
     * ==========================================
     */

    $('#tbl-p-confirm tbody').on(
        'click',
        '#btn-details',
        function() {

            let row = table
                .row($(this).closest('tr'))
                .data();

            loadSmsDetail(row.id_package);
        }
    );


    /*
     * ==========================================
     * FILTRAR POR TELÉFONO
     * DOBLE CLICK
     * ==========================================
     */

    $('#tbl-p-confirm').on(
        'dblclick',
        'td:nth-child(6)',
        function() {

            let phoneNumber = $(this)
                .text()
                .trim();

            let searchInput = $(
                "#tbl-p-confirm_filter input[type='search']"
            );

            searchInput
                .val(phoneNumber)
                .trigger('input')
                .trigger('keyup');

        }
    );

	$('#btn-liberar-seleccionados').on('click', function() {

		let selectedPackages = getSelectedPackages();
		if (selectedPackages.length === 0) {
			showSwal('Sin selección', 'Selecciona al menos un paquete.');
			return;
		}
		let formData = new FormData();

		formData.append('option', 'releaseAuthorizedPackages');

		selectedPackages.forEach(function(idPackage) {
			formData.append('packages[]', idPackage);
		});

		$.ajax({
    url: `${base_url}/controllers/waba.php`,
    type: 'POST',
    data: formData,
    cache: false,
    contentType: false,
    processData: false,
    dataType: 'json',

    beforeSend: function() {
        showSwal(
            'Liberando paquetes',
            'Espere por favor...'
        );

        $('.swal-button-container').hide();
    }

}).done(function(data) {

    console.log("Respuesta:", data);

    if (data.success) {

        showSwal(
            'Paquetes liberados',
            data.message
        );

        setTimeout(function() {
            location.reload();
        }, 1500);

    } else {

        showSwal(
            'Error',
            data.message || 'No fue posible liberar los paquetes.'
        );
    }

}).fail(function(xhr, status, error) {

    console.error("AJAX error:", error);
    console.error("Status:", status);
    console.error("Response:", xhr.responseText);

    showSwal(
        'Error',
        'Ocurrió un error al comunicarse con el servidor.'
    );

});

	});
	
});