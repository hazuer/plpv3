$(document).ready(function() {
	let baseController = 'controllers/waba.php';
    let idLocationSelected = $('#option-location');

    let table = $('#tbl-msj-whats').DataTable({
		"language": {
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
		"bPaginate": true,
		"lengthMenu": [[10, 50, 100, -1], [10, 50, 100, "All"]], // Definir las opciones de longitud del menú
        "pageLength": 500, // Establecer el número de registros por página predeterminado
        "bInfo" : true,
		scrollCollapse: true,
		scroller: true,
		scrollY: 450,
		scrollX: true,
		dom: 'Bfrtip',
		buttons: [
			'excel'
		],
		"columns" : [
			{title: `Teléfono`,               name:`sender_phone`,       data:`sender_phone`},      //0
			{title: `Destinatario`,        name:`contact_name`,    data:`contact_name`},   //1
			{title: `Último mensaje`,       name:`last_message`,      data:`last_message`},     //2
			{title: `Fecha mensaje`,   name:`last_date`,   data:`last_date`},  //3
            {title: `Opc.`,   name:`opc`,   data:`opc`},  //3
		],
        "columnDefs": [
			// { "width": "40%", "targets": [1,2] }
		],
        'order': [[3, 'asc']]
	});

    let currentPhone = null;
    let currentRowIndex = 0; // posición del chat abierto dentro de la lista
    let selectedImageFile = null;
    let chatInterval = null; // 👉 Variable global para controlar el intervalo

    // Sesión vencida: se detiene la recarga y al aceptar se recarga la página,
    // que recupera la sesión si el token sigue vigente o manda al login
    let sesionVencida = false;
    $(document).ajaxError(function (event, xhr, settings) {
        if (xhr.status !== 401 || !settings.url.includes(baseController) || sesionVencida) return;
        sesionVencida = true;
        if (chatInterval) clearInterval(chatInterval);
        // Después del aviso de error propio de cada acción, para que este sea el que se vea
        setTimeout(() => swal('Sesión vencida', 'Vuelve a entrar para continuar.', 'warning').then(() => window.location.reload()), 0);
    });

	//funcion para borrar campo de busqueda
	let clearButton = $(`<span id="clear-search" style="cursor: pointer;">&nbsp;<i class="fa fa-eraser fa-lg" aria-hidden="true"></i></span>`);
	clearButton.click(function() {
		$("#tbl-msj-whats_filter input[type='search']").val("");
		setTimeout(function() {
			$("#tbl-msj-whats_filter input[type='search']").trigger('mouseup').focus();
		}, 100);
	});
	$("#tbl-msj-whats_filter label").append(clearButton);

       /*function loadInfoTracking(tophone) {
        //console.log(tophone);
       }*/

    // 👉 Cambia el chat activo. Lo escrito o adjuntado sin enviar era para la otra persona: se descarta
    function activarChat(tophone) {
        if (tophone !== currentPhone) {
            $('#chat-input').val('');
            limpiarImagen();
            $('#attach-menu').hide();
        }
        currentPhone = tophone;
        cargarInfo(); // si el panel está abierto, muestra a la nueva persona
    }

    function limpiarImagen() {
        selectedImageFile = null;
        $('#attach-image-file').val('');
        $('#preview-image').attr('src', '');
        $('#preview-container').hide();
    }

    // 👉 Al cambiar de chat: quita los mensajes del anterior mientras llegan los nuevos
    function mostrarCargando(tophone) {
        if (chatPainted.phone === tophone) return; // mismo chat: ya están en pantalla
        chatPainted = { phone: null, bubbles: new Map() };
        setChatUnseen(0);
        $('#btn-chat-end').prop('hidden', true);
        $('#chat-container').html('<p class="chat-status" role="status"><i class="fa fa-spinner fa-spin" aria-hidden="true"></i> Cargando mensajes…</p>');
    }

    // 👉 Función que carga los mensajes
    function cargarMensajes(tophone, phoneWaba) {
        if (tophone !== currentPhone) return; // p. ej. termina un envío cuando ya se abrió otro chat
        mostrarCargando(tophone);
        //console.log('tophone',tophone);
        let id_location = idLocationSelected.val();
        // console.log(tophone, phoneWaba);
        $.ajax({
            url: `${base_url}/${baseController}`,
            type: 'POST',
            data: { 
                phone: tophone, 
                phoneWaba: phoneWaba,
                id_location:id_location,
                option: 'getAllMessagesToRead' 
            },
            dataType: 'json',
            /*beforeSend: function() {
                // showSwal('Cargando mensajes', 'Espere por favor...');
                // $('.swal-button-container').hide();
            },*/
            success: function(mensajes) {
                // La respuesta puede llegar cuando ya se abrió otro chat
                if (tophone !== currentPhone) return;

                let burbujas = [];
                if (mensajes.length > 0) {
                    mensajes.reverse().forEach(msg => {
                        //console.log(msg);
                        const myNumber = phoneWaba;
                        let tipo = (msg.sender_phone === myNumber) ? 'sent' : 'received';

                        let who_sent = (msg.message_type === 'outgoing') ? `(${msg.who_sent === 'bot' ? '🤖' : escapeHtml(msg.who_sent)}) `: "";
                        let fechaHora = new Date(msg.datelog.replace(' ', 'T')).toLocaleString([], {
                            weekday: 'short',
                            day: '2-digit',
                            month: 'short',
                            hour: '2-digit',
                            minute: '2-digit'
                        });

                        // 👇 Aquí transformamos el texto en HTML (imagen, audio, doc o texto plano)
                        let content = renderMessageContent(msg.message_text);

                        burbujas.push({
                            key: String(msg.message_id || msg.id_log),
                            received: tipo === 'received',
                            html: `<div class="chat-bubble ${tipo}">
                                    ${content}
                                    <span class="time">${who_sent}${fechaHora}</span>
                                </div>`
                        });
                    })
                }
                pintarMensajes(tophone, burbujas);
            },
            error: function(xhr, status, error) {
                console.error("Error al cargar mensajes:", error);
                // Solo si el chat estaba abriendo; si ya tenía mensajes, se conservan
                if (tophone === currentPhone && chatPainted.phone !== tophone) {
                    $('#chat-container').html('<p class="chat-status" role="status">No se pudieron cargar los mensajes. Se intentará de nuevo en unos segundos.</p>');
                }
            }
        });
    }

    // 👉 Dibuja el chat. En las recargas automáticas solo agrega lo nuevo, para no mover la lectura.
    let chatPainted = { phone: null, bubbles: new Map() };

    function pintarMensajes(tophone, burbujas) {
        const $chat = $('#chat-container');
        const abreChat = chatPainted.phone !== tophone;

        if (abreChat) {
            chatPainted = { phone: tophone, bubbles: new Map() };
            $chat.empty();
            chatStick = true;
            setChatUnseen(0);
        }
        if (burbujas.length === 0) {
            if (chatPainted.bubbles.size === 0) {
                $chat.html("<p style='text-align:center;color:#777;'>No hay mensajes.</p>");
            }
            return;
        }
        if (chatPainted.bubbles.size === 0) $chat.empty();

        let recibidos = 0;
        burbujas.forEach(b => {
            const previa = chatPainted.bubbles.get(b.key);
            if (previa && previa.html === b.html) return;

            const $nodo = $(b.html);
            if (previa) {
                previa.$nodo.replaceWith($nodo);
            } else {
                $chat.children('.chat-preview').remove(); // la vista previa local ya llegó como mensaje
                $chat.append($nodo);
                if (b.received) recibidos++;
            }
            chatPainted.bubbles.set(b.key, { html: b.html, $nodo: $nodo });
        });

        if (chatStick) chatToEnd();
        else if (recibidos > 0) setChatUnseen(chatUnseen + recibidos);
        updateChatEndButton();
    }

    // Lo que escribe el cliente se muestra como texto, nunca como HTML
    function escapeHtml(text) {
        return String(text ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    // Ruta de un archivo del chat lista para un atributo; null si no está en las carpetas de WhatsApp
    function chatFileUrl(filePath) {
        if (!/^(meta|uploads)\//.test(filePath) || filePath.split('/').includes('..')) return null;
        return escapeHtml(filePath.split('/').map(encodeURIComponent).join('/'));
    }

    function renderMessageContent(messageText) {
        messageText = String(messageText ?? '');
        const adjunto = messageText.match(/^\[(?:IMAGE|AUDIO|DOCUMENT) SAVED\]([\s\S]*)$/);
        if (adjunto && chatFileUrl(adjunto[1].trim()) === null) return escapeHtml(messageText);

        // Detectar si contiene el tag de guardado
        if (messageText.startsWith("[IMAGE SAVED]")) {
            let filePath = chatFileUrl(messageText.replace("[IMAGE SAVED]", "").trim());
            return `
                <a href="${base_url}/${filePath}" target="_blank">
                    <img src="${base_url}/${filePath}" 
                        class="chat-media" 
                        style="max-width:200px; border-radius:8px; cursor:pointer;" />
                </a>`;
        }

        if (messageText.startsWith("[AUDIO SAVED]")) {
            let filePath = chatFileUrl(messageText.replace("[AUDIO SAVED]", "").trim());
            return `<audio controls style="max-width:250px;">
                        <source src="${base_url}/${filePath}" type="audio/ogg">
                        Tu navegador no soporta audio.
                    </audio>`;
        }

        if (messageText.startsWith("[DOCUMENT SAVED]")) {
            let rutaDoc = messageText.replace("[DOCUMENT SAVED]", "").trim();
            let filePath = chatFileUrl(rutaDoc);
            let fileName = escapeHtml(rutaDoc.split("/").pop().replace(/^\d{6,}_/, "")); // sin el id que antepone el webhook
            return `<a href="${base_url}/${filePath}" download="${fileName}" class="chat-doc">
                        📄 ${fileName}
                    </a>`;
        }

        if (messageText.startsWith("[REACTION]")) {
            return `<span class="chat-reaction">${escapeHtml(messageText)}</span>`;
        }

        // Si no es multimedia, devolver como texto normal
        return escapeHtml(messageText);
    }


    $('#modal-chat-w').on('shown.bs.modal', function () {
        scrollTopChat();
    });

// ---------- Posición del chat: ir a lo más reciente y avisar de mensajes nuevos ----------
let chatStick  = true; // el usuario está viendo el final
let chatUnseen = 0;    // mensajes que llegaron mientras leía más arriba

function chatToEnd(smooth = false) {
    const chat = document.getElementById('chat-container');
    if (chat) chat.scrollTo({ top: chat.scrollHeight, behavior: smooth ? 'smooth' : 'auto' });
}

function scrollTopChat() {
    chatStick = true;
    chatToEnd();
}

function setChatUnseen(total) {
    chatUnseen = total;
    $('#chat-end-count').text(total > 99 ? '99+' : total).prop('hidden', total === 0);
    $('#btn-chat-end').attr('aria-label', total > 0
        ? `Ir a los mensajes más recientes, ${total} sin ver`
        : 'Ir a los mensajes más recientes');
}

function updateChatEndButton() {
    const chat = document.getElementById('chat-container');
    if (!chat || chat.clientHeight === 0) return; // modal cerrado
    chatStick = chat.scrollHeight - chat.scrollTop - chat.clientHeight < 60;
    if (chatStick && chatUnseen > 0) setChatUnseen(0);
    $('#btn-chat-end').prop('hidden', chatStick);
}

$('#chat-container').on('scroll', updateChatEndButton);

// Las imágenes cargan después del texto y empujan el contenido: si estaba al final, se queda al final
$('#chat-container').each(function () {
    this.addEventListener('load', () => {
        if (chatStick) chatToEnd();
        else updateChatEndButton();
    }, true);
});

// Al abrir o cerrar el panel el texto se reacomoda: si estaba al final, se queda al final
if (window.ResizeObserver) {
    $('#chat-container').each(function () {
        new ResizeObserver(() => {
            if (chatStick) chatToEnd();
            updateChatEndButton();
        }).observe(this);
    });
}

$('#btn-chat-end').on('click', function () {
    chatToEnd(!window.matchMedia('(prefers-reduced-motion: reduce)').matches);
});

// Abrir modal de chat
$(`#tbl-msj-whats tbody`).on('click', '#btn-read-w', function () {
    let row = table.row($(this).closest('tr'));
    let data = row.data();

    // Posición según el orden y la búsqueda que tiene la tabla en este momento
    currentRowIndex = table.rows({ search: 'applied', order: 'applied' }).indexes().toArray().indexOf(row.index());
    ocultarAvisoLista();
    marcarExtremos();
    activarChat(data.sender_phone); // ✅ AQUÍ
    // $("#tophone").val(currentPhone);
    let phoneWaba = $("#phone_waba").val();
    cargarMensajes(currentPhone, phoneWaba);
    // loadInfoTracking(currentPhone);
    $('#modal-chat-w-title').html(`${data.sender_phone} - ${data.contact_name}`);
    $('#modal-chat-w').modal({ backdrop: 'static', keyboard: false });

    if (chatInterval) clearInterval(chatInterval);
    chatInterval = setInterval(function () {
        cargarMensajes(currentPhone, phoneWaba); // ✅ SIEMPRE el actual
    }, 10000);
});

// Flechas del chat: avanzan por la lista y avisan al llegar a un extremo
let avisoListaTimer = null;

function ocultarAvisoLista() {
    clearTimeout(avisoListaTimer);
    $('#chat-aviso').prop('hidden', true).text('');
}

function avisarLista(texto) {
    clearTimeout(avisoListaTimer);
    $('#chat-aviso').prop('hidden', false).text(texto);
    avisoListaTimer = setTimeout(ocultarAvisoLista, 4000);
}

// Se atenúan sin bloquearse: al tocarlas explican por qué ya no avanzan
function marcarExtremos() {
    const total = table.rows({ search: 'applied', order: 'applied' }).count();
    const marcar = (boton, extremo) => $(boton).toggleClass('chat-extremo', extremo).attr('aria-disabled', String(extremo));
    marcar('#btn-prev-chat', currentRowIndex <= 0);
    marcar('#btn-next-chat', currentRowIndex >= total - 1);
}

function moverChat(paso) {
    const rows    = table.rows({ search: 'applied', order: 'applied' });
    const destino = currentRowIndex + paso;
    if (destino < 0) {
        avisarLista('Estás al inicio de la lista. No hay mensajes anteriores para leer.');
        return;
    }
    if (destino >= rows.count()) {
        avisarLista('Llegaste al final de la lista. No hay más mensajes para leer.');
        return;
    }
    ocultarAvisoLista();
    currentRowIndex = destino;
    marcarExtremos();
    const data = table.row(rows.indexes()[destino]).data();
    activarChat(data.sender_phone);
    cargarMensajes(currentPhone, $("#phone_waba").val());
    $('#modal-chat-w-title').html(`${currentPhone} - ${data.contact_name}`);
    scrollTopChat();
}

$('#btn-prev-chat').on('click', () => moverChat(-1));
$('#btn-next-chat').on('click', () => moverChat(1));

// Cerrar modal
$('#btn-close-chatw, #btn-close-chatw-1').click(function(){
    if (chatInterval) {
        clearInterval(chatInterval); // 👉 Detener recarga automática
        chatInterval = null;
    }
    //TODO:window.location.reload();
});

// Enviar mensaje
$('#btn-send').on('click', function() {
    sendWhats();
});

function sendWhats(){
    if(selectedImageFile){
        // El destinatario se fija al presionar Enviar, aunque se cambie de chat durante la subida
        const destino = currentPhone;
        const imagen  = selectedImageFile;
        let formData = new FormData();
        formData.append('image', imagen);
        formData.append('option', 'uploadImage');
        $.ajax({
            url: `${base_url}/${baseController}`,
            type: 'POST',
            data: formData,
            cache: false,
            contentType: false,
            processData: false,
            success: function(response){
                console.log('UPLOAD RESPONSE', response);
                $.ajax({
                    url: `${base_url}/${baseController}`,
                    type: 'POST',
                    data: {
                        option: 'uploadImageMeta',
                        phoneNumberId: $("#phone_number_id").val(),
                        tokenWaba: $("#tokenWaba").val(),
                        file: response.file
                    },
                    success: function(metaResponse){
                        console.log('META RESPONSE', metaResponse);
                        if(metaResponse.id){
                            $.ajax({
                                url: `${base_url}/${baseController}`,
                                type: 'POST',
                                data: {
                                    option: 'sendImageMeta',
                                    phoneNumberId: $("#phone_number_id").val(),
                                    tokenWaba: $("#tokenWaba").val(),
                                    toPhone: destino,
                                    mediaId: metaResponse.id
                                },
                                success: function(sendResponse){
                                    console.log(
                                        'SEND IMAGE RESPONSE',
                                        sendResponse
                                    );
                                    if(
                                        sendResponse.messages &&
                                        sendResponse.messages[0] &&
                                        sendResponse.messages[0].id
                                    ){
                                        let wamid = sendResponse.messages[0].id;
                                        $.ajax({
                                            url: `${base_url}/${baseController}`,
                                            type: 'POST',
                                            data: {
                                                option: 'saveImageMessage',
                                                id_location: idLocationSelected.val(),
                                                phoneWaba: $("#phone_waba").val(),
                                                messageId: wamid,
                                                imagePath: response.file,
                                                toPhone: destino,
                                                sendResponse: JSON.stringify(sendResponse)
                                            },
                                            success: function(saveResponse){
                                                console.log(
                                                    'SAVE IMAGE RESPONSE',
                                                    saveResponse
                                                );
                                            },
                                            error: function(err){
                                                console.error(err);
                                            }
                                        });
                                    }
                                },
                                error: function(err){
                                    console.error(err);
                                }
                            });
                        }
                    },
                    error: function(err){
                        console.error(err);
                    }
                });
                if(response.success && destino === currentPhone){
                    let html = `
                        <div class="chat-bubble sent chat-preview">
                            <a href="${base_url}/${response.file}" target="_blank">
                                <img src="${base_url}/${response.file}"
                                    class="chat-media"
                                    style="max-width:200px;border-radius:8px;">
                            </a>
                            <span class="time">Vista previa local</span>
                        </div>
                    `;
                    $('#chat-container').append(html);
                    // limpiar selección actual
                    if (selectedImageFile === imagen) limpiarImagen();
                    scrollTopChat();
                }
            },
            error: function(xhr){
                console.error(xhr);
            }
        });
        //return;
    }
    //return;
    let id_location = idLocationSelected.val();
    let tophone = currentPhone;
    let tokenWaba = $("#tokenWaba").val();
    let phoneWaba = $("#phone_waba").val();
    let phoneNumberId = $("#phone_number_id").val();
    let mensaje = $("#chat-input").val();

    if(mensaje.trim() !== '') {
        $.ajax({
            url: `${base_url}/${baseController}`,
            type: 'POST',
            data: { 
                id_location:id_location,
                tophone: tophone, 
                tokenWaba: tokenWaba,
                phoneWaba: phoneWaba,
                msj: mensaje,
                phoneNumberId: phoneNumberId,
                option: 'sendMessage' 
            },
            success: function(response) {
                // console.log(response);
                if (tophone !== currentPhone) return; // ya se abrió otro chat: no tocar lo que se escribe ahí
                $("#chat-input").val('');
                chatStick = true;
                cargarMensajes(tophone, phoneWaba);
            },
            error: function(xhr, status, error) {
                console.error("Error al enviar mensaje:", error);
            }
        });
    }
}

// Enviar con Enter
$('#chat-input').on('keydown', function(e) {
    if (e.key === 'Enter') {
        e.preventDefault(); 
        sendWhats();
    }
});

$("#mBListTelefonos").on("input", function () {
const texto = $(this).val().trim();
    showDetailNumbers(texto);
});

function showDetailNumbers(texto){
    // Si no hay salto de línea, no mostrar nada
    if (!texto.includes("\n")) {
        $("#infp").html("");
        return;
    }
    const numeros = texto.split("\n").filter(n => n.trim() !== "");
    const total = numeros.length;
    if (total < 2) {
        $("#infp").html("");
        return;
    }
    const primerNumero = numeros[0];
    const ultimoNumero  = numeros[total - 1];

    $("#infp").html(
        `Total:${total}, I:${primerNumero} : F:${ultimoNumero}`
    );
}

//---------------------------------------
    $('#new-template').click(function(){
		loadAdminTemplate();
	});
    async function loadAdminTemplate() {
		//$('#mTIdLocation').val(idLocationSelected.val());
		$('#modal-admin-template-title').html('Nueva Plantilla Meta');
		$('#modal-admin-template').modal({backdrop: 'static', keyboard: false}, 'show');
        $('#mAdtName').val('');
        $('#mAdtParcel').val('99');
        $('#mAdtPlantilla').val('');
		setTimeout(function(){
			$('#mAdtName').focus();
		}, 600);
	}

    $('#btn-guardar-plantilla').click(function(){
        let mAdtName = $('#mAdtName').val();
        let mAdtParcel = $('#mAdtParcel').val();
        let mAdtPlantilla = $('#mAdtPlantilla').val();
		if (mAdtName === '' || mAdtPlantilla === '') {
            swal("Atención!", "* Campos requeridos", "error");
			return;
        }
        //console.log('continue');
        let formData = new FormData();
		formData.append('mAdtName', mAdtName);
        formData.append('mAdtParcel', mAdtParcel);
		formData.append('mAdtPlantilla', mAdtPlantilla);
		formData.append('option', 'saveTempMeta');
		try {
			$.ajax({
				url        : `${base_url}/${baseController}`,
				type       : 'POST',
				data       : formData,
				cache      : false,
				contentType: false,
				processData: false,
				beforeSend : function() {
					showSwal('Guardando plantilla','Espere por favor...');
					$('.swal-button-container').hide();
				}
			})
			.done(function(response) {
				swal.close();
				$('#modal-admin-template').modal('hide');
				swal(`Éxito`,`${response.message}`, "success");
				$('.swal-button-container').hide();
				setTimeout(function(){
					swal.close();
				}, 3500);
			});
		} catch (error) {
			console.log("Opps algo salio mal",error);
		}
	});

$('#mTselectTemplate').prop('disabled', true);
$('#mBEstatus').prop('disabled', true);

// 1️⃣ Al seleccionar paquetería
$('#mbIdCatParcel').on('change', function () {
    let parcel = $(this).val();

    // Resetear dependientes
    $('#mTselectTemplate').val('99').prop('disabled', true);
    $('#mBEstatus').val('99').prop('disabled', true);
    $('#mBListTelefonos').val('');

    // Ocultar todas primero
    $('#mTselectTemplate option').hide();
    $('#mTselectTemplate option[value="99"]').show(); // "Selecciona"

    // 👉 Caso: Selecciona (0)
    if (parcel === '0') {
        return;
    }

    // 👉 Caso: TODAS
    if (parcel === '99') {
        $('#mTselectTemplate option').show();
        $('#mTselectTemplate').prop('disabled', false);
        return;
    }

    // 👉 Caso: Paquetería específica
    $('#mTselectTemplate option').each(function () {
        if ($(this).data('parcel') == parcel) {
            $(this).show();
        }
    });

    $('#mTselectTemplate').prop('disabled', false);
});

// 2️⃣ Al seleccionar plantilla
$('#mTselectTemplate').on('change', function () {
    let template = $(this).val();

    $('#mBEstatus').val('99').prop('disabled', true);
    $('#mBListTelefonos').val('');

    if (template !== '99') {
        $('#mBEstatus').prop('disabled', false);
    }
});

$('#mTMode').on('change', function () {
    let mode = $(this).val();
$('#mBListTelefonos').val('');
    if (mode === '2') { // Automático
        $('#mBListTelefonos')
            .prop('disabled', true)
            .val(''); // opcional: limpiar
    } else { // Manual
        $('#mBListTelefonos')
            .prop('disabled', false)
            .focus();
    }
});


$('#mBEstatus').on('change', function () {
    let mTMode           = $('#mTMode').val();
    let mbIdCatParcel    = $('#mbIdCatParcel').val();
    let mBEstatus        = $('#mBEstatus').val();
    
    if(mTMode === '2') { // Automático
        //console.log(mTMode,mbIdCatParcel,mBEstatus);
        let formData =  new FormData();
        formData.append('id_location', idLocationSelected.val());
        formData.append('mbIdCatParcel', mbIdCatParcel);
        formData.append('mBEstatus', mBEstatus);
        formData.append('option', 'loadPhonesAuto');
        try {
            $.ajax({
                url        : `${base_url}/${baseController}`,
                type       : 'POST',
                data       : formData,
                cache      : false,
                contentType: false,
                processData: false,
                beforeSend : function() {
                   showSwal('Filtrando números','Espere por favor...');
                    $('.swal-button-container').hide();
                }
            })
            .done(function(response) {
                swal.close();
                $('#mBListTelefonos').val('');
                if (response.success === true) {
                    // Extraer solo los teléfonos
                    let phones = response.data.map(item => item.phone);
                    // Unir con salto de línea
                    let texto = phones.join("\n");
                    // Asignar al textarea
                    $('#mBListTelefonos').val(texto);
                    showDetailNumbers(texto);
                } else {
                    swal(`Sin números para enviar`, "", "info");
                    showDetailNumbers('');
                }
            })
            .fail(function(e) {
                console.log("Error algo salió mal", e);
            });
        } catch (error) {
            console.error(error);
        }
    }
});

//---------------------------------------


//--------------
let originalTemplate = ""; // variable global

	$('#waba-template').click(function(){
		loadModalTemplate();
	});
	async function loadModalTemplate() {
		$('#mTIdLocation').val(idLocationSelected.val());
		$('#modal-template-title').html('Envío de mensajes meta');
		$('#modal-template').modal({backdrop: 'static', keyboard: false}, 'show');
        $('#titleParams').hide();
        $('#camposDinamicos').hide();
        $('#div-prev').hide();
        $('#mTselectTemplate').val('99');
        $('#mBEstatus').val('99');
        $('#mBListTelefonos').val('');
        $("#infp").html("");
		setTimeout(function(){
			$('#mTTemplate').focus();
		}, 600);
	}
	$('#mTselectTemplate').on('change', function() {
		let idTemplate = $('#mTselectTemplate').val();
        if(idTemplate!='99'){
            loadTemplate(idTemplate);
        }else{
            $('#titleParams').hide();
            $('#camposDinamicos').hide();
            $('#div-prev').hide();
        }
	});
    async function loadTemplate(idTemplate) {
        let txtTemplatePrev = await getTemplateMeta(idTemplate);
        originalTemplate = txtTemplatePrev; // <- guardar plantilla original
        $("#preview-template").text(txtTemplatePrev);
        const matches = txtTemplatePrev.match(/{{(\d+)}}/g) || [];
        const uniqueFields = [...new Set(matches)];
        $('#camposDinamicos').empty().addClass('row');
        uniqueFields.forEach(field => {
            const num = field.replace(/[{}]/g, "");

            const inputHtml = `
                <div class="col-md-2 mb-2">
                    <div class="form-group">
                        <input type="text" class="form-control dynamic-field" data-field="${num}" id="field${num}" placeholder="{{${num}}}">
                    </div>
                </div>`;
            $('#camposDinamicos').append(inputHtml);
        });
        $('#div-prev').show();
        $('#titleParams').show();
        $('#camposDinamicos').show();

        // activar listeners para actualizar preview
        activateListeners();
    }
    function activateListeners() {
        $('.dynamic-field').on('input', function() {
            updatePreview();
        });
    }
    function updatePreview() {
        let preview = originalTemplate;
        $('.dynamic-field').each(function() {
            let num = $(this).data('field');
            let val = $(this).val();
            // regex robusto (tolera espacios)
            let regex = new RegExp(`\\{\\{\\s*${num}\\s*\\}\\}`, "g");
            preview = preview.replace(regex, val !== "" ? val : `{{${num}}}`);
        });
        $("#preview-template").html(
            preview.replace(/\r?\n/g, "<br>")
        );
    }
   // ---------------------------
// DRAG & DROP ROBUSTO
// ---------------------------
// Inicio de arrastre: aceptamos cualquier elemento draggable que tenga el atributo "valor"
document.addEventListener("dragstart", function(e) {
    // buscar el badge arrastrado (por si el click fue en el icono <i> o texto)
    const badge = e.target.closest && e.target.closest('[draggable="true"][valor]');
    if (badge) {
        const val = badge.getAttribute('valor') || badge.dataset.valor || '';
        // setear el valor para el drop
        e.dataTransfer.setData("text/plain", val);
        // opcional: tipo
        e.dataTransfer.effectAllowed = "copy";
        // debug
        // console.log('dragstart ->', val);
    }
});

// Permitir soltar si lo que se detecta está dentro de un input .dynamic-field
document.addEventListener("dragover", function(e) {
    const input = e.target.closest && e.target.closest('.dynamic-field');
    if (input) {
        e.preventDefault(); // necesario para permitir drop
        e.dataTransfer.dropEffect = "copy";
        input.classList.add("dragover");
    }
});
// quitar estilo cuando se sale del área
document.addEventListener("dragleave", function(e) {
    const input = e.target.closest && e.target.closest('.dynamic-field');
    if (input) {
        input.classList.remove("dragover");
    }
});
// Soltar: buscamos el input más cercano (por si cae en el label o el contenedor)
document.addEventListener("drop", function(e) {
    const input = e.target.closest && e.target.closest('.dynamic-field');
    if (input) {
        e.preventDefault();
        input.classList.remove("dragover");
        const valor = e.dataTransfer.getData("text/plain");
        // debug
        // console.log('drop on ->', input.id, 'valor ->', valor);
        // insertar el valor
        input.value = valor;

        // disparar evento input para que tu listener lo detecte y actualice preview
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }
});

    async function getTemplateMeta(idTemplate) {
        let txtTemplate = 0;
        let formData = new FormData();
        formData.append('idTemplate', idTemplate);
        formData.append('option', 'getTemplateMeta');
        try {
            const response = await $.ajax({
                url: `${base_url}/${baseController}`,
                type: 'POST',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                beforeSend: function() {
                    showSwal('Cargando plantilla', 'Espere por favor...');
                    $('.swal-button-container').hide();
                }
            });
            swal.close();
            txtTemplate = response.dataJson;

        } catch (error) {
            console.error("Opps algo salió mal", error);
        }
        return txtTemplate;
    }

    $("#btn-send-template").on("click", function () {
        const numeros = $("#mBListTelefonos").val().trim().split("\n").filter(n => n !== "");
        const total = numeros.length;

        let sltTemplate = $('#mTselectTemplate').val();
        if (sltTemplate === '99') {
            swal("Atención!", "Selecciona la plantilla", "error");
            return;
        }

        let mBEstatus = $('#mBEstatus').val();
        if (mBEstatus === '99') {
            swal("Atención!", "Selecciona el estatus", "error");
            return;
        }

         // Validar campos dinámicos
        let camposDinamicos = {};
        let faltan = false;
        $(".dynamic-field").each(function () {
            const num = $(this).data("field");
            const val = $(this).val().trim();
            if (val === "") {
                $(this).addClass("is-invalid");
                faltan = true;
            } else {
                $(this).removeClass("is-invalid");
            }
            camposDinamicos[num] = val;
        });

        if (faltan) {
            swal("Atención!", "Completa todos los campos de la plantilla.", "error");
            return;
        }

        if (total === 0) {
            swal("Atención!", "Lista de teléfonos vacía", "error");
            return;
        }

        // SweetAlert con barra de progreso dentro
        swal({
            title: "Enviando mensajes...",
            content: {
                element: "div",
                attributes: {
                    innerHTML: `
                        <div style="width:100%;border:1px solid #ccc;border-radius:5px;">
                            <div id="progress-bar" style="width:0%;background:#28a745;height:20px;border-radius:5px;"></div>
                        </div>
                        <p id="progress-text" style="margin-top:10px;">0 de ${total}</p>
                        <div id="send-log" style="
                            max-height:50px;
                            overflow-y:auto;
                            font-size:13px;
                            text-align:left;"></div>
                    `
                }
            },
            buttons: false,
            closeOnClickOutside: false,
            closeOnEsc: false
        });

        let index = 0;
        let successCount = 0;
        let errorCount = 0;

        function addLog(icon, text) {
            const log = $("#send-log");
            log.prepend(`<div>${icon} - ${text}</div>`);
            log.scrollTop(0); // se queda arriba
        }

        function enviarSiguiente() {
            if (index >= total) {
                swal("¡Proceso completado!", 
                    `${total} mensajes procesados.\n✅ Éxitosos: ${successCount}\n❌ Errores: ${errorCount}`, 
                    "success");
                return;
            }
            const numero = numeros[index];
            let formData = new FormData();
            formData.append('id_location', idLocationSelected.val());
            formData.append('mBEstatus', $("#mBEstatus").val());
            formData.append('mbIdCatParcel', $("#mbIdCatParcel").val());
            formData.append('nameTemplate',$("#mTselectTemplate option:selected").text().trim());
            formData.append('location_lnk', $("#location_lnk").val());
            let camposDinamicos = {};

            $('.dynamic-field').each(function() {
                let num = $(this).data('field');
                camposDinamicos[num] = $(this).val();
            });
            formData.append("campos_plantilla", JSON.stringify(camposDinamicos));

            formData.append('number', numero);
            let texto = $("#preview-template")
             .html()
             .replace(/<br\s*\/?>/gi, "\n");
            formData.append('txtTemplate', texto);
            formData.append('tokenWaba', $("#tokenWaba").val());
            formData.append('phoneWaba', $("#phone_waba").val());
            formData.append('phoneNumberId', $("#phone_number_id").val());
            formData.append('option', 'sendTemplate');

            $.ajax({
                url: `${base_url}/${baseController}`,
                type: 'POST',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function (response) {
                    try {
                        if (response.success === "true" || response.success === true) {
                            successCount++;
                            addLog("✅", response.message);
                        } else {
                            errorCount++;
                            addLog("❌", response.message);
                        }
                    } catch (e) {
                        errorCount++; // si no se puede parsear el JSON, lo contamos como error
                        addLog("❌", response.message);
                    }

                    index++;
                    let porcentaje = Math.round((index / total) * 100);
                    $("#progress-bar").css("width", porcentaje + "%");
                    $("#progress-text").text(`${index} de ${total}`);
                    enviarSiguiente(); // Llamar al siguiente
                },
                error: function () {
                    errorCount++;
                    index++;
                    $("#progress-text").text(`${index} de ${total} (Error)`);
                    enviarSiguiente();
                }
            });
        }

        enviarSiguiente();
    });

    $('#btn-read').click(function(){
        markasread();
    });

    function markasread() {
		let tophone = currentPhone;
        $.ajax({
            url: baseController,
            method: "POST",
            data: {
                tophone: tophone,
                option:'markAsRead'
            },
            dataType: 'json',
            success: function(response) {
                swal("Éxito", "Mensajes leidos", "success");
                /*setTimeout(function(){
						swal.close();
						window.location.reload();
					}, 1500);*/
            },
            error: function(xhr) {
                swal("Error", "Error al actualizar lectura.", "error");
            }
        });
	}

    $('#btn-cln').click(function(){
        $('#chPhone').val('');
    });

    // ---------- Panel con las guías activas y el historial del número ----------
    const infoAngosto = window.matchMedia('(max-width: 767px)'); // en celular el panel cubre el chat
    let infoPhone = null; // número que se está mostrando en el panel

    const infoAbierto = () => $('#chat-layout').hasClass('info-open');

    function abrirInfo(abrir) {
        $('#chat-layout').toggleClass('info-open', abrir);
        $('#modal-chat-w .modal-dialog').toggleClass('chat-wide', abrir);
        $('#btn-info').attr('aria-expanded', String(abrir));
        if (abrir) {
            infoPhone = null; // al abrir siempre se consulta de nuevo
            cargarInfo();
        }
    }

    function recordarInfo(abierto) {
        try { localStorage.setItem('chat_info', abierto ? '1' : '0'); } catch (e) {}
    }

    $('#btn-info').on('click', function () {
        abrirInfo(!infoAbierto());
        if (!infoAngosto.matches) recordarInfo(infoAbierto());
        if (infoAbierto() && infoAngosto.matches) $('#btn-close-info').focus();
    });

    $('#btn-close-info').on('click', function () {
        abrirInfo(false);
        if (!infoAngosto.matches) recordarInfo(false);
        $('#btn-info').focus();
    });

    // En computadora se abre solo si la última vez se dejó abierto
    $('#modal-chat-w').on('show.bs.modal', function (event) {
        if (event.target !== this) return;
        let recordado = false;
        try { recordado = localStorage.getItem('chat_info') === '1'; } catch (e) {}
        abrirInfo(recordado && !infoAngosto.matches);
    });

    function cargarInfo() {
        const tophone = currentPhone;
        if (!infoAbierto() || !tophone || infoPhone === tophone) return;
        infoPhone = tophone;

        const $guias     = $('<section>').append('<p class="chat-info-note">Consultando guías…</p>');
        const $historial = $('<section>').append('<p class="chat-info-note">Consultando historial…</p>');
        $('#chat-info-body').empty().append($guias, $historial);
        $('.chat-info-inner').scrollTop(0);

        // Cada consulta escribe en su propia sección: si se cambió de chat, esas secciones ya no están en pantalla
        const consultar = (option, $seccion, pintar) => $.ajax({
            url: baseController,
            method: 'POST',
            data: { tophone: tophone, option: option },
            dataType: 'json'
        }).done(response => $seccion.empty().append(pintar(response)))
          .fail(() => {
              $seccion.empty().append($('<p class="chat-info-note">').text('No se pudo consultar. Cierra y abre el panel para intentar de nuevo.'));
          });

        consultar('infoGuias', $guias, r => renderGuias(r.success ? r.data : []));
        consultar('phoneStats', $historial, r => {
            if (!r.success) return $('<p class="chat-info-note">').text(r.message || 'No se pudo consultar el historial.');
            if (!r.data) return $('<p class="chat-info-note">').text('Este número no tiene paquetes registrados.');
            return [$('<h4>').text('Historial'), renderPhoneStats(r.data)];
        });
    }

    function fechaHora(f) {
        return new Date(f.replace(' ', 'T')).toLocaleString('es-MX', {
            day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false
        });
    }

    function renderGuias(guias) {
        const $titulo = $('<h4>').text(`Guías activas (${guias.length})`);
        if (guias.length === 0) {
            return [$titulo, $('<p class="chat-info-note">').text('No tiene guías pendientes.')];
        }
        const $lista = $('<ul class="chat-guides">');
        const confirmables = guias.filter(g => g.confirmable);
        guias.forEach(g => {
            $('<li>').append(
                g.confirmable && confirmables.length > 1
                    ? $('<input type="checkbox" class="chat-guide-check">').attr('aria-label', `Seleccionar ${g.tracking}`).data('guia', g) : null,
                $('<strong>').text(g.tracking),
                $('<span class="chat-guide-status">').text(g.status_desc),
                $('<span>').append('Folio ', $('<b>').css('color', g.marker || '').text(g.folio), document.createTextNode(` · ${g.parcel} · ${g.location_desc}`)),
                g.status_date ? $('<span class="chat-guide-by">').text(
                    `${Number(g.status_changed) ? 'Cambió' : 'Registró'}: ${g.status_user || 'Sin usuario'} · ${fechaHora(g.status_date)}`
                ) : null,
                g.preconfirm_date ? $('<span class="chat-guide-pre">').toggleClass('atendida', Number(g.preconfirm_status) !== 1).text(
                    `✔ El cliente preconfirmó · ${fechaHora(g.preconfirm_date)}${Number(g.preconfirm_status) !== 1 ? ' (ya atendida)' : ''}`
                ) : null,
                g.confirmable ? $('<button type="button" class="btn btn-success btn-sm chat-guide-confirm">').text('Confirmar')
                    .attr('aria-label', `Confirmar ${g.tracking}`).on('click', () => confirmarGuias([g])) : null
            ).appendTo($lista);
        });
        if (confirmables.length < 2) return [$titulo, $lista];

        // Confirmación grupal: solo si hay más de una guía por confirmar
        const $checks = $lista.find('.chat-guide-check');
        const $todas  = $('<input type="checkbox">');
        const $grupo  = $('<button type="button" class="btn btn-success btn-sm">');
        const actualizar = () => {
            const n = $checks.filter(':checked').length;
            $todas.prop({ checked: n === $checks.length, indeterminate: n > 0 && n < $checks.length });
            $grupo.text(`Confirmar seleccionadas (${n})`).prop('disabled', n === 0);
        };
        $checks.on('change', actualizar);
        $todas.on('change', function () { $checks.prop('checked', this.checked); actualizar(); });
        $grupo.on('click', () => confirmarGuias($checks.filter(':checked').map((i, e) => $(e).data('guia')).get()));
        actualizar();
        return [$titulo, $('<div class="chat-guides-group">').append($('<label>').append($todas, ' Todas'), $grupo), $lista];
    }

    // Igual que "Confirmar" en Paquetes; en el registro queda como Chat Individual o Grupal
    function confirmarGuias(guias) {
        const tophone = currentPhone;
        const folios  = guias.map(g => Number(g.folio)).sort((a, b) => a - b).join(', ');
        swal({
            title: guias.length === 1 ? 'Confirmar paquete 👍' : 'Confirmar paquetes 👍',
            text: `Total: ${guias.length}\nTeléfono: ${tophone.slice(-10)}\nDestinatario: ${guias[0].contact_name || ''}\nFolios: ${folios}\n\n¿Está seguro?`,
            icon: 'info',
            buttons: ['Cancelar', 'Confirmar']
        }).then(ok => {
            if (!ok) return;
            showSwal('Confirmando guías', 'Espere por favor...');
            $('.swal-button-container').hide();
            $.ajax({
                url: baseController,
                method: 'POST',
                data: { option: 'confirmPackagesChat', tophone: tophone, idsx: guias.map(g => g.id_package).join(',') },
                dataType: 'json'
            }).done(r => {
                swal(r.success ? 'Éxito' : 'Atención', r.message, r.success ? 'success' : 'warning');
            }).fail(xhr => {
                swal('Atención', (xhr.responseJSON || {}).message || 'No hubo respuesta del servidor. Revisa el estatus antes de intentar de nuevo.', 'warning');
            }).always(() => {
                if (currentPhone !== tophone) return;
                infoPhone = null; // se vuelve a consultar para ver el estatus actual
                cargarInfo();
            });
        });
    }

    function renderPhoneStats(d) {
        const num   = n => Number(n).toLocaleString('es-MX');
        const fecha = f => f ? new Date(f.replace(' ', 'T')).toLocaleDateString('es-MX', { day: 'numeric', month: 'short', year: 'numeric' }) : '—';
        const pct   = (n, total) => total > 0 ? `${Math.round(n * 100 / total)}%` : '—';
        const dias  = n => n === 0 ? 'hoy' : `${num(n)} ${n === 1 ? 'día' : 'días'}`;
        const espera = h => h < 1 ? 'Menos de 1 hora' : h < 48 ? `${num(Math.round(h))} ${Math.round(h) === 1 ? 'hora' : 'horas'}` : `${num(Math.round(h / 24))} días`;

        // Todo se arma con .text(): los nombres vienen de la base de datos
        const $box = $('<div class="phone-stats">');

        const $cards = $('<div class="ps-cards">').appendTo($box);
        [
            ['Total', d.total, 'desde ' + fecha(d.first_date), ''],
            ['Entregados', d.delivered, pct(d.delivered, d.total) + ' del total', 'ps-ok'],
            ['Devueltos', d.returned, pct(d.returned, d.total) + ' del total', 'ps-bad'],
            ['En proceso', d.active, d.active > 0 ? 'más antiguo: ' + dias(d.oldest_active_days) : 'sin pendientes', 'ps-active']
        ].forEach(([label, value, note, cls]) => {
            $('<div class="ps-card">').addClass(cls).append(
                $('<span class="ps-label">').text(label),
                $('<strong>').text(num(value)),
                $('<span class="ps-note">').text(note)
            ).appendTo($cards);
        });

        const $list = $('<dl class="ps-list">').appendTo($box);
        const fila = (label, value) => $list.append($('<dt>').text(label), $('<dd>').text(value));
        fila('Confirmados', `${num(d.confirmed)} (${pct(d.confirmed, d.total)})` + (d.last_confirmed ? ` | Última conf. ${fecha(d.last_confirmed)}` : ''));
        fila('Entrega promedio', d.avg_hours === null ? '—' : espera(d.avg_hours));
        fila('Último recibido', fecha(d.last_date));
        const conUsuario = u => u ? `${fecha(u.date)} · ${u.user || 'Sin usuario'}` : '—';
        fila('Última entrega', conUsuario(d.last_delivery));
        fila('Última devolución', conUsuario(d.last_return));
        fila('Paqueterías', d.parcels.map(p => `${p.name}: ${num(p.total)}`).join(' · '));
        fila('Sucursales', d.locations.map(l => `${l.name}: ${num(l.total)}`).join(' · '));
        fila(d.names_total > 1 ? `Nombres (${num(d.names_total)})` : 'Nombre',
            d.names.map(n => `${n.name} (${num(n.total)})`).join(', ') + (d.names_total > d.names.length ? '…' : ''));

        return $box[0];
    }

    $('#tbl-list-templates').on('click', '.btn-delete-template', function () {
        let id   = $(this).data('id');
        let name = $(this).data('name');

        deleteTemplateWaba(id, name);
    });

    function deleteTemplateWaba(id_template, name) {
        //console.log('id_template',id_template,name);
        swal({
                title: `Eliminar plantilla`,
                text: `Desea eliminar la plantilla ${name}?`,
                icon: "info",
                buttons: true,
                dangerMode: false,
            }).then((weContinue) => {
            if (weContinue) {
                    //console.log('continue delete');
                let formData =  new FormData();
                    formData.append('id_template', id_template);
                    formData.append('option', 'deleteTemplateWaba');
                    try {
                        $.ajax({
                            url        : `${base_url}/${baseController}`,
                            type       : 'POST',
                            data       : formData,
                            cache      : false,
                            contentType: false,
                            processData: false,
                            beforeSend : function() {
                                showSwal('Eliminando','Espere por favor...');
                                $('.swal-button-container').hide();
                            }
                        })
                        .done(function(response) {
                            swal.close();
                            if(response.success==true){
                                swal(`Plantilla eliminada`, "", "success");
                                $('.swal-button-container').hide();
                                setTimeout(function(){
                                    swal.close();
                                    window.location.reload();
                                }, 1500);
                            }
                        }).fail(function(e) {
                            console.log("Opps algo salio mal",e);
                        });
                    } catch (error) {
                        console.error(error);
                    }
                } else {
                    return false;
                }
        });
    }

    $('#btn-attach').on('click', function () {
        $('#attach-menu').toggle();
    });

    $('#attach-image').on('click', function () {
        $('#attach-menu').hide();
        $('#attach-image-file').click();
    });

    $('#attach-image-file').on('change', function () {
        let file = this.files[0];
        if (!file) {
            return;
        }
        selectedImageFile = file;
        const reader = new FileReader();
        reader.onload = function(e) {
            if (selectedImageFile !== file) return; // se quitó o se cambió de chat
            $('#preview-image').attr('src', e.target.result);
            $('#preview-container').show();
        };
        reader.readAsDataURL(file);
    });

    $('#remove-preview').on('click', limpiarImagen);
});
