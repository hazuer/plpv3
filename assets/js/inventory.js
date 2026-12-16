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
			.find(".pkg-item:not(.d-none) .chk-package:checked") // solo los folios visibles
			.prop("checked", false)
			.trigger("change");
	});

	// Etiquetas JT / CN / IM: muestran u ocultan los folios de esa paquetería en su tarjeta
	$(document).on("click keydown", ".badge-parcel", function (e) {
		if (e.type === "keydown" && e.key !== "Enter" && e.key !== " ") return;
		e.preventDefault();
		const hide = !$(this).hasClass("parcel-off");
		$(this).toggleClass("parcel-off", hide).attr("aria-pressed", String(!hide));
		$(this)
			.closest(".card")
			.find(`.pkg-item[data-parcel="${$(this).data("parcel")}"]`)
			.toggleClass("d-none", hide);
	});

});
