const baseController = "controllers/m1Controller.php";
$(document).ready(function () {
    // Aquí solo eventos si los necesitas
    $("#btnFiltrarStatus").click(function (e) {
        e.preventDefault();

        let status = $("#filtroStatus").val(); // arreglo
        let telefono = $("#fphone").val().trim();

        let form = $("<form>", {
            method: "POST",
            action: window.location.href
        });

        if (status) {
            status.forEach(function (s) {
                form.append(
                    $("<input>", {
                        type: "hidden",
                        name: "status[]",
                        value: s
                    })
                );
            });
        }

        form.append(
            $("<input>", {
                type: "hidden",
                name: "fphone",
                value: telefono
            })
        );

        $("body").append(form);
        form.submit();
    });
});

function cargarRepartidores() {
    const repartidor = $("#repartidorSelect");
    repartidor.html('<option value="">Cargando...</option>');
    $.ajax({
        url: baseController,
        type: "POST",
        dataType: "json",
        data: {
            option: "getRepartidores"
        },
        success: function(data){
            repartidor.html('<option value="">Seleccionar</option>');
            data.forEach(function(item){
                repartidor.append(`
                    <option value="${item.id}">
                        ${item.full_name}
                    </option>
                `);
            });
        },
        error:function(){
            repartidor.html('<option value="">Error al cargar</option>');
        }
    });
}

async function iniciarMapaRuta() {
    // Obtener CP disponibles
    const cpsDisponibles = [
        ...new Set(
            paquetesRaw
                .map(pkg => String(pkg.cp_extraido || "").trim())
                .filter(cp => cp !== "")
        )
    ].sort();

    // Llenar select
    const filtroCP = document.getElementById("filtroCP");
        cpsDisponibles.forEach(cp => {
        filtroCP.innerHTML += `<option value="${cp}">${cp}</option>`;
    });

    // =========================
    // MAPA
    // =========================
    const geocoder   = new google.maps.Geocoder();
    const infoWindow = new google.maps.InfoWindow();
    const bounds     = new google.maps.LatLngBounds();

    const rstGeocode = await geocoder.geocode({address: direccionSucursal});
    const ubicacionCDI = rstGeocode.results[0].geometry.location;

    console.log({
        lat: ubicacionCDI.lat(),
        lng: ubicacionCDI.lng()
    });
    const mapa = new google.maps.Map(
        document.getElementById("mapa-entregas"),{
            center: ubicacionCDI,
            zoom: 13,
            zoomControl: true,
            zoomControlOptions: {
                position:
                google.maps.ControlPosition.RIGHT_CENTER,
            },
            mapTypeControl: true,
            streetViewControl: false,
            fullscreenControl: true,
            scrollwheel: true,
            gestureHandling: "greedy"
        }
    );
    const markerCDI = new google.maps.Marker({
        position: ubicacionCDI,
        map: mapa,
        title: "CEDIS\n" + direccionSucursal,
        icon: {
            url: "https://maps.google.com/mapfiles/kml/shapes/homegardenbusiness.png",
            scaledSize: new google.maps.Size(30, 30)
        }
    });

    // Recorrer paquetes y agrupar por teléfono
    const paquetesPorTelefono = {};
    for (let i = 0; i < paquetesRaw.length; i++) {
        const pkg = paquetesRaw[i];
        const telefono = (pkg.phone || "").trim();
        if (!telefono) continue;
        if (!paquetesPorTelefono[telefono]) {
            paquetesPorTelefono[telefono] = {
                telefono: telefono,
                receiver: pkg.receiver,
                address: pkg.address,
                cp: String(pkg.cp_extraido || "").trim(),
                paquetes: []
            };
        }
        paquetesPorTelefono[telefono].paquetes.push({
            id_package: pkg.id_package,
            tracking: pkg.tracking,
            status: pkg.status_desc,
            parcel: pkg.parcel,
            folio: pkg.folio
        });
    }

    let paquetesSinUbicacion = 0;
    let detalleSinUbicacion  = [];
    const paquetesSeleccionados = new Set();
    const clientesMapa = {};

    const totalClientes = Object.keys(paquetesPorTelefono).length;
    let contador = 0;
    // Mapear clientes (un marcador por teléfono)
    for (const telefono in paquetesPorTelefono) {
        contador++;
        const cliente = paquetesPorTelefono[telefono];
        document.getElementById("loaderText").innerHTML =
            `Mapeando ${contador} de ${totalClientes}`;
        console.log("Teléfono:", cliente.telefono);
        console.log("Cliente:", cliente.receiver);
        console.log("Dirección:", cliente.address);
        cliente.paquetes.forEach(p => {
            console.log(`${p.folio} - ${p.tracking} - ${p.status} - ${p.parcel}`);
        });

        // Validar dirección
        if (!cliente.address || cliente.address.trim() === "") {
            paquetesSinUbicacion++;
            cliente.paquetes.forEach(p => {
                detalleSinUbicacion.push({
                    folio: p.folio,
                    tracking: p.tracking,
                    receiver: cliente.receiver,
                    phone: cliente.telefono,
                    parcel: p.parcel
                });
            });
            continue;
        }

        // Validar CP
        if (!cliente.cp) {
            paquetesSinUbicacion++;
            cliente.paquetes.forEach(p => {
                detalleSinUbicacion.push({
                    folio: p.folio,
                    tracking: p.tracking,
                    receiver: cliente.receiver,
                    phone: cliente.telefono,
                    parcel: p.parcel
                });
            });
            continue;
        }
        console.log('---------------------------------------');

        // ==========================
        //GEOCODING
        // ==========================
        const direccion = cliente.address;
        try {
            const response = await geocoder.geocode({address: direccion});
            if (!response.results || !response.results[0]) {
                paquetesSinUbicacion++;
                cliente.paquetes.forEach(p => {
                    detalleSinUbicacion.push({
                        folio: p.folio,
                        tracking: p.tracking,
                        receiver: cliente.receiver,
                        phone: cliente.telefono,
                        parcel: p.parcel
                    });
                });
                continue;
            }
            const result = response.results[0];
            const ubicacion = result.geometry.location;
            console.log(ubicacion);
            // Azul = 1 paquete
            // Naranja = más de 1 paquete
            const iconoOriginal = cliente.paquetes.length > 1
                ? "http://maps.google.com/mapfiles/ms/icons/orange-dot.png"
                : "http://maps.google.com/mapfiles/ms/icons/blue-dot.png";

            const iconoSeleccionado =
                "http://maps.google.com/mapfiles/ms/icons/green-dot.png";

            const marker = new google.maps.Marker({
                position: ubicacion,
                    title:`${cliente.receiver}\n` +
                    `${cliente.address}\n` +
                    `Paquetes: ${cliente.paquetes.length}`,
                map: mapa,
                label: {
                    text: String(cliente.paquetes.length),
                    color: "#000000",
                    fontWeight: "bold",
                    fontSize: "12px"
                },
                icon: iconoOriginal
            });
            marker.seleccionado = false;

            clientesMapa[cliente.telefono] = {
                marker,
                cliente,
                iconoOriginal,
                iconoSeleccionado
            };

            let html = `
                <b>${cliente.receiver}</b><br>
                📞 ${cliente.telefono}<br>
                📍 ${cliente.address}<br>
                📦 ${cliente.paquetes.length} paquetes
                <hr>
                    <table style="width:100%; border-collapse:collapse; font-size:12px; margin-top:10px;">
                    <thead>
                        <tr style="background:#f2f2f2;">
                        <th style="border:1px solid #ccc;padding:5px;">#</th>
                            <th style="border:1px solid #ccc;padding:5px;">Folio</th>
                            <th style="border:1px solid #ccc;padding:5px;">Guía</th>
                            <th style="border:1px solid #ccc;padding:5px;">Paquetería</th>
                            <th style="border:1px solid #ccc;padding:5px;">Estado</th>
                            <th style="border:1px solid #ccc;padding:5px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>`;
                    let c=1;
                    cliente.paquetes.forEach(p => {
                        html += `<tr>
                            <td style="border:1px solid #ccc;padding:5px;">${c}</td>
                            <td style="border:1px solid #ccc;padding:5px;">${p.folio}</td>
                            <td style="border:1px solid #ccc;padding:5px;">${p.tracking}</td>
                            <td style="border:1px solid #ccc;padding:5px;">${p.parcel}</td>
                            <td style="border:1px solid #ccc;padding:5px;">${p.status}</td>
                            <td style="border:1px solid #ccc;padding:5px;">
                                <button onclick="infoPaquete('${p.tracking}')" class="btn btn-secondary btn-sm">
                                    <i class="fa fa-info"></i>
                                </button>
                            </td>
                        </tr>`;
                        c++;
                    });
                html += `</tbody>
                </table>
                <hr>`;
                html += `
                <div style="display:flex;justify-content:center;gap:8px;flex-wrap:wrap;">

                    <button
                        onclick="toggleSeleccionCliente('${cliente.telefono}')"
                        class="btn btn-success btn-sm">
                        <i class="fa fa-check"></i>
                    </button>

                    <button
                        onclick='confirmarDireccion(
                            ${JSON.stringify(cliente.paquetes.map(p => p.id_package))},
                            ${JSON.stringify(cliente.address)},
                            ${JSON.stringify(cliente.receiver)},
                            ${JSON.stringify(cliente.telefono)}
                        )'
                        class="btn btn-info btn-sm">
                        <i class="fa fa-map-marker"></i>
                    </button>

                    <button
                        onclick="mostrarWhats('${cliente.telefono}','${cliente.receiver}')"
                        class="btn btn-success btn-sm">
                        <i class="fa fa-whatsapp"></i>
                    </button>
                </div>
                `;

            marker.addListener("click", () => {
                infoWindow.setContent(html);
                infoWindow.open(mapa, marker);
            });

            marker.addListener("dblclick", () => {
                toggleSeleccionCliente(cliente.telefono);
            });

            bounds.extend(ubicacion);
        } catch (error) {
            console.error(error);
            paquetesSinUbicacion++;
            cliente.paquetes.forEach(p => {
                detalleSinUbicacion.push({
                    folio: p.folio,
                    tracking: p.tracking,
                    receiver: cliente.receiver,
                    phone: cliente.telefono,
                    parcel: p.parcel
                });
            });
        }
    }

    // AJUSTAR MAPA
    if (!bounds.isEmpty()) {
        mapa.fitBounds(bounds);
    }

    // Actualizar contador
    document.getElementById("alertSinUbicacion").innerHTML =`⚠ Sin localización exacta: ${detalleSinUbicacion.length}`;

    // REMOVER LOADER
    document.getElementById("mapLoader").remove();
    
    cargarRepartidores();

    function actualizarContadorSeleccionados(paquetesSeleccionados) {
        const contador = document.getElementById("contadorSeleccionados");
        contador.innerHTML = `📦 ${paquetesSeleccionados.size} paquetes seleccionados`;
        contador.className = paquetesSeleccionados.size > 0
            ? "alert alert-success text-center"
            : "alert alert-info text-center";
        //document.getElementById("contadorNotificaciones").innerHTML = `📲 WhatsApp: ${totalWhats} notif. para enviar`;
        document.getElementById("btnAsignar").disabled = paquetesSeleccionados.size === 0;
    }

    //Seleccionar / Deseleccionar
    window.toggleSeleccionCliente = function (telefono) {
        const item = clientesMapa[telefono];
        if (!item) return;
        const marker = item.marker;
        marker.seleccionado = !marker.seleccionado;
        if (marker.seleccionado) {
            marker.setIcon(item.iconoSeleccionado);
            item.cliente.paquetes.forEach(p => {
                paquetesSeleccionados.add(p.id_package);
            });
        } else {
            marker.setIcon(item.iconoOriginal);
            item.cliente.paquetes.forEach(p => {
                paquetesSeleccionados.delete(p.id_package);
            });
        }
        actualizarContadorSeleccionados(paquetesSeleccionados);
        console.log([...paquetesSeleccionados]);
    };

    // =========================
    // INFO PAQUETE
    // =========================
    window.infoPaquete = function(tracking){
        alert("Información del paquete:\n" + tracking);
    };

    // =========================
    // ASIGNAR
    // =========================
    document.getElementById("btnAsignar").addEventListener("click", () => {
        const select = document.getElementById("repartidorSelect");
        const idRepartidor = select.value;
        const nombreRepartidor = select.options[select.selectedIndex].text;

        if (!idRepartidor) {
            swal("Atención", "Selecciona un repartidor", "warning");
            return;
        }

        if (paquetesSeleccionados.size === 0) {
            swal("Atención", "No hay paquetes seleccionados.", "warning");
            return;
        }

        let lista = "";
        Object.values(clientesMapa).forEach(item => {
            item.cliente.paquetes.forEach(p => {
                if (paquetesSeleccionados.has(p.id_package)) {
                    lista += `
                        <tr>
                            <td>${p.folio}</td>
                            <td>${p.tracking}</td>
                            <td>${item.cliente.receiver}</td>
                            <td>${p.parcel}</td>
                            <td>${item.cliente.telefono}</td>
                        </tr>
                    `;
                }
            });

        });

        swal({
            title: "Confirmar asignación",
            content: {
                element: "div",
                attributes: {
                    innerHTML: `
                        <div style="text-align:left">
                            <p><b>Repartidor:</b> ${nombreRepartidor}</p>
                            <p><b>Total de paquetes:</b> ${paquetesSeleccionados.size}</p>
                            <hr>
                            <div style="max-height:250px;overflow:auto;">
                                <table style="width:100%;font-size:13px;border-collapse:collapse;">
                                    <thead>
                                        <tr>
                                            <th>Folio</th>
                                            <th>Guía</th>
                                            <th>Destinatario</th>
                                            <th>Paquetería</th>
                                            <th>Teléfono</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        ${lista}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    `
                }
            },
            buttons: {
                cancel: {
                    text: "Cancelar",
                    visible: true
                },
                confirm: {
                    text: "Asignar",
                    value: true
                }
            }
        }).then((ok) => {
            if (!ok) return;
            const paquetes = [...paquetesSeleccionados];
            console.log({idRepartidor,nombreRepartidor,paquetes});
            $.ajax({
                url: baseController,
                type: "POST",
                dataType: "json",
                data: {
                    option: "asignarPaquetes",
                    id_repartidor: idRepartidor,
                    nombre_repartidor: nombreRepartidor,
                    paquetes: paquetes
                },
                beforeSend: function () {
                    showSwal("Asignando paquetes","Espere por favor...");
                    $(".swal-button-container").hide();
                },
                success: function(resp){
                    swal.close();
                    if(resp.success){
                        swal("Paquetes asignados","","success");
                        setTimeout(function(){
                            swal.close();
                            window.location.reload();

                        },2500);
                    }else{
                        swal("Error",resp.message,"error");
                    }
                }
            });
        });
    });

    // Desmarcar todo
    document.getElementById("btnDesmarcar").addEventListener("click", () => {
        Object.keys(clientesMapa).forEach(telefono => {
            if (clientesMapa[telefono].marker.seleccionado) {
                toggleSeleccionCliente(telefono);
            }
        });
    });

    const alerta = document.getElementById("alertSinUbicacion");
    alerta.style.cursor = "pointer";
    alerta.style.textDecoration = "underline";
    alerta.style.fontWeight = "bold";
    alerta.addEventListener("click", mostrarSinUbicacion);
        function mostrarSinUbicacion() {

    if (detalleSinUbicacion.length === 0) {
        swal("Correcto", "Todos los paquetes tienen ubicación.", "success");
            return;
        }

        let html = `
        <div style="max-height:400px;overflow:auto;">
            <table style="width:100%;font-size:13px;border-collapse:collapse;">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Guía</th>
                        <th>Destinatario</th>
                        <th>Paquetería</th>
                        <th>Teléfono</th>
                    </tr>
                </thead>
                <tbody>
        `;

        detalleSinUbicacion.forEach(p => {
            html += `
                <tr>
                    <td>${p.folio}</td>
                    <td>${p.tracking}</td>
                    <td>${p.receiver}</td>
                    <td>${p.parcel}</td>
                    <td>${p.phone}</td>
                </tr>
            `;

        });

        html += `
                    </tbody>
                </table>
            </div>
        `;

        swal({
            title: `Paquetes sin localización (${detalleSinUbicacion.length})`,
            content: {
                element: "div",
                attributes: {
                    innerHTML: html
                }
            },
            button: "Cerrar"
        });
    }

    // =========================
    // SELECCIONAR TODO POR CP
    // =========================
    document.getElementById("btnSeleccionarCP").addEventListener("click", () => {
        const cp = document.getElementById("filtroCP").value;
        if (cp === "all" || cp === "") {
            swal("Atención", "Selecciona un código postal.", "warning");
            return;
        }
        Object.values(clientesMapa).forEach(item => {
            if (item.cliente.cp === cp && !item.marker.seleccionado) {
                toggleSeleccionCliente(item.cliente.telefono);
            }
        });
    });

    // =========================
    // FILTRO POR CP
    // =========================
    document.getElementById("filtroCP").addEventListener("change", function () {
        const cp = this.value;
        // Mostrar / ocultar marcadores
        Object.values(clientesMapa).forEach(item => {
            if (cp === "all" || cp === "" || item.cliente.cp === cp) {
                item.marker.setMap(mapa);
            } else {
                item.marker.setMap(null);
            }
        });

        // El CEDI siempre permanece visible
        markerCDI.setMap(mapa);
        // Cargar colonias
        const colonia = document.getElementById("filtroColonia");
        colonia.innerHTML = '<option value="">Cargando...</option>';
        $.ajax({
            url: baseController,
            type: "POST",
            dataType: "json",
            data: {
                option: "getColonia",
                cp: cp
            },
            success: function(data){
                colonia.innerHTML =
                    '<option value="">Selecciona una colonia</option>';
                data.forEach(item => {
                    colonia.innerHTML += `
                        <option value="${item.id_postal_code}">
                            ${item.neighborhood}
                        </option>
                    `;
                });
            }
        });
    });

    $("<style>")
    .prop("type", "text/css")
    .html(`
        .pac-container{
            z-index:2147483647 !important;
        }
    `)
    .appendTo("head");
    window.confirmarDireccion = function (idsPaquetes, direccion, nombre, telefono) {
        console.log(google.maps);
        console.log(google.maps.places);
        console.log(idsPaquetes);
        console.log(direccion);
        console.log(nombre);
        console.log(telefono);
        const modal = swal({
            title: "Confirmar dirección",
            content: {
                element: "div",
                attributes: {
                    innerHTML: `
                        <div style="text-align:left;">
                            <p><b>Destinatario:</b> ${nombre}</p>
                            <p><b>📞 Teléfono:</b> ${telefono}</p>

                            <p><b>Dirección actual:</b></p>
                            <div style="
                                background:#f8f9fa;
                                border:1px solid #ddd;
                                padding:8px;
                                margin-bottom:10px;
                                border-radius:4px;">
                                ${direccion}
                            </div>

                            <hr>

                            <p><b>Nueva dirección:</b></p>

                            <input
                                type="text"
                                id="txtDireccion"
                                class="form-control"
                                value="${direccion}"
                                autocomplete="off">
                        </div>
                    `
                }
            },
            closeOnClickOutside: false,
            closeOnEsc: false,
            buttons: {
                cancel: "Cancelar",
                confirm: "Guardar"
            }
        });
        setTimeout(function () {
            document.getElementById("txtDireccion").focus();
        }, 600);
        setTimeout(function () {
            const input = document.getElementById("txtDireccion");
            if (!input) {
                console.log("No se encontró txtDireccion");
                return;
            }
            const autocomplete = new google.maps.places.Autocomplete(input, {
                componentRestrictions: {
                    country: "mx"
                },
                fields: [
                    "formatted_address",
                    "geometry",
                    "address_components"
                ]
            });

            autocomplete.addListener("place_changed", function () {
                const place = autocomplete.getPlace();
                console.log(place);
                if (place.formatted_address) {
                    input.value = place.formatted_address;
                }
            });
        }, 200);

        modal.then((ok) => {
            if (!ok) return;
            const nuevaDireccion = document.getElementById("txtDireccion").value.trim();
            if (nuevaDireccion === "") {
                swal("Atención", "La dirección no puede estar vacía.", "warning");
                return;
            }
            console.log("IDs:", idsPaquetes);
            console.log("Dirección anterior:", direccion);
            console.log("Dirección nueva:", nuevaDireccion);

            $.ajax({
                url: baseController,
                type: "POST",
                dataType: "json",
                data: {
                    option: "confirmarDireccion",
                    paquetes: idsPaquetes,
                    newAddress: nuevaDireccion
                },
                beforeSend: function () {
                    showSwal("Guardando dirección", "Espere por favor...");
                    $(".swal-button-container").hide();
                },
                success: function (resp) {
                    swal.close();
                    if (resp.success) {
                        swal("Correcto", "La dirección fue actualizada.", "success");
                        setTimeout(function(){
                            window.location.reload();
                        },2500);
                    } else {
                        swal("Error", resp.message, "error");
                    }
                }
            });
        });
        
    };


}