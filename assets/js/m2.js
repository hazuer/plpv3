const baseController = "controllers/m1Controller.php";
$(document).ready(function () {
    // Aquí solo eventos si los necesitas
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
        document.getElementById("mapa-entregas"), {
            center: ubicacionCDI,
            zoom: 13,
            mapTypeId: google.maps.MapTypeId.HYBRID,
            styles: [
                {
                    featureType: "poi",
                    stylers: [{ visibility: "off" }]
                },
                {
                    featureType: "transit",
                    stylers: [{ visibility: "off" }]
                },
                {
                    featureType: "administrative",
                    elementType: "labels",
                    stylers: [{ visibility: "off" }]
                }
            ]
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


}