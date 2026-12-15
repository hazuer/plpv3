$(document).ready(function() {
	let baseController = 'controllers/packageController.php';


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

});
