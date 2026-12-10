		<?php
		// Catálogo de ubicaciones para el selector "Ubicación destino" de la lectura PRE-QR
		$preQrUbicaciones = function_exists('getSelectCatLocationAll') ? getSelectCatLocationAll() : [];
		$preQrUbicacionSesion = (isset($_SESSION['uLocation']) && ctype_digit((string)$_SESSION['uLocation'])) ? (int)$_SESSION['uLocation'] : 0;
		?>
		<script type="application/json" id="pre-qr-ubicaciones"><?php echo json_encode([
			'sesion'     => $preQrUbicacionSesion,
			'ubicaciones' => array_map(function ($u) { return ['id' => (int)$u['id_location'], 'nombre' => $u['location_desc']]; }, $preQrUbicaciones ?: []),
		], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?></script>
		<div class="modal fade" id="modal-scan-qr" tabindex="-1" role="dialog" aria-labelledby="modal-scan-qr-title" aria-hidden="true">
			<div class="modal-dialog" role="document">
				<div class="modal-content">
					<div class="modal-header">
						<h3 class="modal-title"><span id="modal-scan-qr-title"> </span></h3>
						<button id="close-qr-x" type="button" class="close" data-dismiss="modal" aria-label="Close" title="Close">
							<span aria-hidden="true">&times;</span>
						</button>
					</div>
					<div class="modal-body">
						<div class="row">
							<div class="col-md-12" style="text-align: center;">
								<div id="qr-reader" style="width: 100%;"></div>
							</div>
						</div>
						<!-- Resultado de la lectura PRE-QR (solo se muestra en ese modo) -->
						<div id="pre-qr-panel" class="row" style="display:none; margin-top:10px;">
							<div class="col-md-12">
								<div id="pre-qr-result" class="alert alert-secondary text-center" style="font-size:18px; margin-bottom:8px;">Escanea una guía</div>
								<div class="d-flex justify-content-between" style="font-size:14px; margin-bottom:6px;">
									<span>Registrados: <b id="pre-qr-count-new">0</b></span>
									<span>Ya existían: <b id="pre-qr-count-exists">0</b></span>
									<span>Inválidos: <b id="pre-qr-count-invalid">0</b></span>
								</div>
								<ul id="pre-qr-list" class="list-group" style="max-height:180px; overflow-y:auto; font-size:13px;"></ul>
							</div>
						</div>
					</div>
					<div class="modal-footer">
						<button id="close-qr-b" type="button" class="btn btn-danger" title="Close" data-dismiss="modal">Detener</button>
					</div>
				</div>
			</div>
		</div>