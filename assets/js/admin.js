$(document).ready(function() {
	let baseController = 'controllers/packageController.php';

	//const checkboxes = document.querySelectorAll(".chk-package");
	let idLocationSelected = $('#option-location');

	$(document).on("change", ".chk-package", function () {
		const tracking = $(this).data("tracking");
		const isVerified = $(this).is(":checked") ? 1 : 0;
		console.log("Tracking seleccionado:", tracking, "Estado:", isVerified);
		let formData = new FormData();
		formData.append("tracking", tracking);
		formData.append("is_verified", isVerified);
		formData.append("option", "verifiedPackage");
		$.ajax({
			url: `${base_url}/${baseController}`,
			type: "POST",
			data: formData,
			cache: false,
			contentType: false,
			processData: false,
		}).done(function(response) {
			console.log("Actualizado:", response);
		}).fail(function(e) {
			console.log("Opps algo salió mal", e);
		});
	});

	$(document).on("click", ".btn-uncheck-all", function () {
		$(this)
			.closest(".card")
			.find(".chk-package:checked")
			.prop("checked", false)
			.trigger("change");
	});

	$("#onOffBot").on("click", function (e) {
		e.preventDefault(); // evita que navegue

		let enable = $(this).data("enable");
		let txtBot="";
		enable = (enable == 1) ? 0 : 1;

		if (enable == 1) {
			txtBot= "Bot activo";
		} else {
			txtBot= "Bot inactivo";
		}
		let formData = new FormData();
		formData.append('enable', enable);
		formData.append('id_location', idLocationSelected.val());
		formData.append('option', 'onOffBot');

		$.ajax({
			url: `${base_url}/${baseController}`,
			type: 'POST',
			data: formData,
			cache: false,
			contentType: false,
			processData: false,
		}).done(function(response) {
			swal(`${txtBot}`, "", "success");
			$('.swal-button-container').hide();
			setTimeout(function(){
				swal.close();
				window.location.reload();
			}, 1500);
		}).fail(function(e) {
			console.log("Opps algo salió mal", e);
		});
	});

});