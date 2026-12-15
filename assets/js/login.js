$(document).ready(function() {
	let btn_login = $('#btn-login');
	let username  = $('#username');
	let password  = $('#password');

	btn_login.click(function(){

		if(username.val()=='' || password.val()==''){
			swal("Atención!", "Campos requeridos (*)", "warning");
			return false;
		}

		let formData = new FormData();
		formData.append('username',username.val());
		formData.append('password',password.val());
		let storedDeviceId = '';
		try { storedDeviceId = localStorage.getItem('device_id') || ''; } catch(e) {}
		formData.append('device_id', storedDeviceId);
		formData.append('option','login');
		$.ajax( {
		url        : `${base_url}/controllers/loginController.php`,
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
			setTimeout(function(){
				swal.close();

				// El servidor confirma el identificador del dispositivo: se guarda también en el navegador
				if(response.device_id){
					try { localStorage.setItem('device_id', response.device_id); } catch(e) {}
				}

				if(response.device === 'pending'){
					swal(
						"Dispositivo pendiente de autorización",
						"Tu solicitud ya está con el administrador. Avísale para que autorice este dispositivo y vuelve a iniciar sesión.",
						"warning"
					);
					return;
				}

				if(response.device === 'blocked'){
					swal(
						"Dispositivo bloqueado",
						"Contacta al administrador.",
						"error"
					);
					return;
				}
				if(response.success==='true'){
					if(response.mustChangePassword==1){
						window.location.href = `${base_url}/change_password.php`;
					}else if(response.idRole==3){
						window.location.href = `${base_url}/packages.php`;
					}else{
						window.location.href = `${base_url}/dashboard.php`;
					}
				}else{
					swal("Error!", "Usuario/Contraseña incorrecto", "warning");
				return false;
				}
			}, 1000);
		}).fail(function(e) {
			console.log("Algo salió  mal",e);
		})
	});

});