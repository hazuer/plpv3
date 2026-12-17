<?php
defined('_VALID_MOS') or die('Restricted access');

/**
 * Bot de WhatsApp, versión nueva. Lo llama webhook-whatsapp.php cuando la ubicación tiene
 * cat_location.bot_version = 2 (Admin > Bot). Con bot_version = 1 se usa el bot clásico.
 *
 * botDecidir() solo decide qué contestar: no consulta la base ni envía nada, así se puede probar
 * con mensajes reales. botProcesar() guarda el mensaje, reúne los datos, envía y anota el estado.
 * Requiere includes/auth.php y una conexión utf8mb4 (includes/DBW.php).
 */

const BOT_USER             = 21;         // usuario con el que se registran los mensajes del bot
const BOT_PAUSA_OPERADOR   = 12 * 3600;  // si contestó una persona, el bot calla este tiempo
const BOT_REPETIDO         = 10 * 60;    // no repite la misma respuesta dentro de este tiempo
const BOT_REPETIDO_GRACIAS = 6 * 3600;
const BOT_AVISO_PERSONA    = 12 * 3600;  // "lo revisará una persona" se dice una vez en este tiempo
const BOT_MAX_HORA         = 12;         // tope de mensajes por cliente y hora (p. ej. otro bot contestando)
const BOT_BTN_AUTORIZAR    = ['id' => 'autorizar_paquete', 'title' => '✅ Sí, autorizo'];

/* ========================= Texto y fechas ========================= */

function botNormalizar($texto) {
	$t = mb_strtolower((string)$texto, 'UTF-8');
	$t = (string)preg_replace('/[\x{0300}-\x{036f}]/u', '', $t);
	$t = strtr($t, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n','à'=>'a','è'=>'e','ì'=>'i','ò'=>'o','ù'=>'u']);
	$t = preg_replace('/[^a-z0-9]+/', ' ', $t);
	$t = preg_replace('/([a-z])\1{2,}/', '$1', $t); // siiii, porfaaa
	$t = preg_replace('/\b(manan|mana|manna|mnana|manaan|manaba|maniana)\b/', 'manana', $t);
	$t = preg_replace('/\bx\b/', 'por', $t);
	return trim($t);
}

function botDias() {
	return [1 => 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];
}

/** Días de diferencia con hoy que menciona el texto (0 = hoy), o null si no menciona ninguno. */
function botDiaPedido($n, $ahora) {
	if (preg_match('/\bpasado manana\b/', $n)) {
		return 2;
	}
	$n = preg_replace('/\b(en|por|de|a) la manana\b/', ' ', $n); // por la mañana = temprano
	if (preg_match('/\bmanana\b/', $n)) {
		return 1;
	}
	$hoy  = (bool)preg_match('/\bhoy\b/', $n);
	$dias = [1 => 'lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo'];
	if (preg_match('/\b('.implode('|', $dias).')\b/', $n, $m)) {
		$diff = (array_search($m[1], $dias, true) - (int)date('N', $ahora) + 7) % 7;
		if ($diff > 0 || !$hoy) { // "hoy sábado" es hoy; "¿el sábado o tiene que ser hoy?" es el sábado
			return $diff === 0 ? 7 : $diff;
		}
	}
	return $hoy ? 0 : null;
}

function botTieneHorario($loc) {
	$json = json_decode((string)($loc['schedule'] ?? ''), true);
	return is_array($json) && count($json) > 0;
}

/** Horario de un día: ['open' => '09:00', 'close' => '17:00'] o null si está cerrado. */
function botHorario($loc, $ts) {
	$json = json_decode((string)($loc['schedule'] ?? ''), true);
	$dia  = botDias()[(int)date('N', $ts)];
	$h    = $json[strtr($dia, ['é' => 'e', 'á' => 'a'])] ?? ($json[$dia] ?? null);
	return (!empty($h['open']) && !empty($h['close'])) ? $h : null;
}

/** Siguiente día con servicio a partir de $desde días: [días, horario] o null. */
function botSiguienteAbierto($loc, $ahora, $desde) {
	for ($i = $desde; $i < $desde + 7; $i++) {
		$h = botHorario($loc, strtotime("+$i days", $ahora));
		if ($h) {
			return [$i, $h];
		}
	}
	return null;
}

function botNombreDia($offset, $ahora) {
	$dia = botDias()[(int)date('N', strtotime("+$offset days", $ahora))];
	if ($offset === 0) {
		return 'hoy '.$dia;
	}
	return $offset === 1 ? 'mañana '.$dia : 'el '.$dia;
}

/** "Mañana jueves abrimos de 09:00 a 18:00 hrs." Si ese día no hay servicio, dice el siguiente. */
function botTextoHorario($loc, $ahora, $offset) {
	if (!botTieneHorario($loc)) {
		return '';
	}
	$h      = botHorario($loc, strtotime("+$offset days", $ahora));
	$nombre = botNombreDia($offset, $ahora);
	$nombre = mb_strtoupper(mb_substr($nombre, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($nombre, 1, null, 'UTF-8');
	if ($h && !($offset === 0 && date('H:i', $ahora) >= $h['close'])) {
		return "🕔 *$nombre abrimos de {$h['open']} a {$h['close']} hrs.*";
	}
	$sig = botSiguienteAbierto($loc, $ahora, $offset + 1);
	$fin = $sig ? ' Abrimos '.botNombreDia($sig[0], $ahora)." de {$sig[1]['open']} a {$sig[1]['close']} hrs." : '';
	return ($h ? '🕔 *Hoy ya cerramos.*' : "🕔 *$nombre no abrimos.*").$fin;
}

function botAbierto($loc, $ahora) {
	$h = botHorario($loc, $ahora);
	return $h && date('H:i', $ahora) >= $h['open'] && date('H:i', $ahora) < $h['close'];
}

/* ========================= Comprensión ========================= */

/** Qué pide el mensaje: [clave => true]. El texto debe venir de botNormalizar(). */
function botIntenciones($n) {
	$familia = '(mama|papa|herman[oa]s?|espos[oa]|hij[oa]s?|ti[oa]|suegr[oa]|cunad[oa]|prim[oa]|sobrin[oa]|pareja|novi[oa]|abuel[oa]|amig[oa]|vecin[oa]|nuera|yerno|nino|nina|familiar|marido|mujer|conocid[oa]|companer[oa]|chofer|emplead[oa])';
	$id      = '(ine|identificacion|credencial)';
	// "no lo devuelvan" pide guardar el paquete, no devolverlo
	$n = preg_replace('/\b(no|evitar|eviten?|sin)\b( que)?( se)?( me)?( l[oae]s?)?( vayan?( a)?| van a)?( se)? (devuelv\w*|devolver\w*|devolucion|regres(en|an|ar|arlo|e|aran))\b/', ' resguardar ', $n);

	$reglas = [
		'autorespuesta' => '/gracias por (comunicar|contactar|escribir|tu (mensaje|preferencia)|ponerte|ponerse)|(podemos|puedo) ayudar(te|le|les)?$|no (estamos|estoy) disponibles?|te responder|le responderemos|lo antes posible/',
		'persona'       => '/hablar con|\b(un|una|algun) (asesor|humano|operador)|alguien (que )?(me )?(atiend|ayud|contest|respond)|\basesor|me (pueden |puede |podrian |podria )?(llaman|llamar|llame|llamen|marcan|marcar|marque|marquen)\b|(numero|telefono) (para|de) (llamar|contacto)|no (me )?(contestan|responden|respondieron|contestaron)|como (los|las|me) (contacto|comunico)|comunicarme con/',
		'queja'         => '/\bqueja|profeco|demandar|pesimo|mal servicio|me robaron|un robo|fraude|estafa|denunci|\breportar|reclam|(?<!sin )\bfalta(n|ron)? .{0,20}(paquete|pieza|producto)|no me l[oa]s? (entregaron|quisieron)|incomplet|(llego|venia?) (roto|danado|abierto)|llego .{0,15}(que ?brad|danad|rot[oa]\b)/',
		'equivocado'    => '/equivocad|no soy (?!de\b|el que\b|quien\b|la que\b)[a-z]+|no es mi[oa]?\b|no (he |e |ha )?(pedi|pedido|compre|comprado|ordene|encargue) (nada|ningun)|no (la |lo )?conozco|\b(es|era|son) de otra persona|otro destino/',
		'rechazo'       => '/devuelv[ae]n?l[oa]s?|\bregres[ea]n?l[oa]s?\b|\bya no l[oa]s? (quiero|necesito)|\bno l[oa]s? quiero|rechaz|\bcancelar|cancelen|\bno (confirm|autoriz)/',
		'pago'          => '/cuanto (cuesta|es\b|seria|sera|debo|pago|pagaria|cobran|sale|hay que pagar|tengo que pagar|se paga)|\bcosto|\bprecio|\bpagar|\bpago\b|cobran|transferencia|efectivo|con tarjeta/',
		'doc_especial'  => '/licencia|pasaporte|\bcopia|acta de nacimiento|(no tengo|sin|no cuento con|perdi|no tiene)( mi| su| la| el)? '.$id.'|no (lleva|llevo|traigo|trae) .{0,10}'.$id.'|menor de edad/',
		'otro_nombre'   => '/\b(a|al|con el) nombre de\b/',
		'que_es'        => '/\bde que (es|son|tienda)|que (pedido|paquete|producto|articulo) (es|me llego|llego|seria)|que (contiene|trae)|quien (lo )?(manda|envia|mando)|foto (del|de mi|de los) (paquete|pedido|producto)/',
		'entregado_app' => '/(aparece|aparecen|sale|salen|dice|marca|figura|aplicacion|app|tengo|esta|estan) .{0,40}\bentregad|\bya (fue|fueron|esta|estan|me|aparece|sale)( \w+)? entregad|entregad[oa]s? (pero|y no|y yo)/',
		'ya_recogi'     => '/\bya (me )?(l[oae]s? |el |mi |mis )?(paquetes? |pedidos? )?(recogi|recogimos|recogio|recogieron|entregaron|dieron)\b|\bya (pase|fui) por|\bya l[oa]s? teng[oa]\b/',
		'envios'        => '/(hacen|realizan|manejan) envios|(quiero|puedo|quisiera|para|como|necesito|gustaria) (enviar|mandar|hacer) (un|una) (envio|paquete|caja|sobre)|cotiza|(costo|precio) (de|del|por) (un |el )?envio|cuanto .{0,20}\benvi(o|ar|arlo)\b|(enviar|mandar) un paquete/',
		'devolucion'    => '/devolucion|reembolso|(quiero|puedo|como|para|fui a|necesito) (l[oa] |hacer )?(devolver|regresar)\b/',
		'otra_persona'  => '/(otra|alguna) persona|\balguien\b|\balgun familiar|\bun familiar|(puede|podria|puedo|pueden|podran|va|van|ira|iria|pasa|pasan|pasara|pasaria|mando|mandar|mandare|enviar|recoja|recoger|recogerlo|recogera|recoge) .{0,30}\b(mi|un|una) '.$familia.'\b|\bmi '.$familia.' .{0,25}(puede|podria|va|ira|pasa|pasara|recoge|recoja|recogera|recogerlo)\b/',
		'requisitos'    => '/\b(que|con que) (es lo que )?(necesito|nesesito|ocupo|debo|tengo que|hay que|requisitos|documentos?|identificacion|papeles)( (de )?(llev\w*|present\w*|tra\w*|mostr\w*|para|recog\w*)|$)|\bque llevo\b|(necesito|nesesito|ocupo|tengo que|debo|hay que) (llevar|presentar|mostrar|traer)|requisito|(llevar|llevo|con) .{0,12}\b'.$id.'$/',
		'dias'          => '/cuant[oa]s? (dias|tiempo)|hasta (que dia|cuando|cuanto|que fecha)|que dias? (tengo|puedo|es el ultimo)|(fecha|dia) limite|ultimo dia/',
		'domicilio'     => '/domicilio|\ba (mi|la) casa\b|me l[oae]s? (traen|traerian|llevan|llevarian|pueden (traer|llevar)|entregan|mandan)\b|repartidor|(pasan|pasaran|vienen|vendran) a (dejar|entregar)/',
		'ubicacion'     => '/ubicacion|\bubicad|\bdireccion|donde (es|esta|estan|quedan?|se encuentran?|se ubican?|l[oa]s? (recojo|recoger|puedo)|puedo|paso|recojo|voy|seria)\b|\ba donde|como llego|en que (lugar|parte|calle|sucursal)|\bmapa\b/',
		'horario'       => '/\bhorarios?\b|\bque h?oras?\b|\b(?<!no )alcanzo\b|\b(abren|abriran|habren|abre|abiertos?|cierran?|cierras|cierro|sierran?|abrieron|abriran?|cerraron|cerrado|cierre|trabajan|laboran|atienden)\b|me da tiempo|estan hasta/',
		'no_puede'      => '/\bno (me |lo |los |la |le |te |se |voy a |va a |vamos a |creo |creo que |pude )*(puedo|podre|podria|podremos|poder|pude|alcanzo|alcanzare|alcanzar|alcanzaria|alcance|pasare|pase|ire|ir|llego|llegare|llegar|fui|dara tiempo|da tiempo|dio tiempo|es posible|sera posible|fue posible|estoy|estare|estamos|ando|pasar)\b|imposible|se me (hace|hizo) (dificil|tarde|imposible|complicado)|(hacer|es|muy) (muy )?(dificil|complicado)|no me de tiempo|\bno (he|eh|e|habia) podido|se me (complic|dificult)|fuera de (la ciudad|morelos|mi casa|casa|la casa|el estado)|\bde viaje\b|\botro dia\b|\bando (en|fuera)\b/',
		'resguardar'    => '/resguard|guard(a|as|e|es|en|an|ar|ado|arlo|arlos|arme|armelo|armelos|enme|enmelo|enmelos|amelo|amelos|emelo)\b|aguant|\besper(en|arme|enme|an|arian|ar)\b|\bretener|(paso|voy|ire|pasare|recojo|pasaria) .{0,15}(despues|luego)\b|(despues|luego) (paso|voy|lo recojo|ire)\b|recib(an|en|ir|irlo|anlo|enlo) .{0,15}por mi\b|(puede|pueden|podria|podrian|ayudar a|ayudan a|favor de) recib\w*|rec(ib|og)(an|en|ir|er)\w* .{0,12}a su nombre|\bacept(ar|arlo|arlos|armelo|en|enlo)\b|\ben (dos|2|3|tres|unos|4|cuatro|5|cinco) dias/',
		'mando_id'      => '/(envi[oe]|mando|mande|mandar|mandarle|enviar|adjunto|aqui esta|aqui va|este es|esta es) .{0,20}\b'.$id.'\b|^(mi )?'.$id.'$/',
		'confirma'      => '/\bconf\w*m(a|e|o|ar|en|an|ado|ada|acion|alo|alos|arlo|arlos|arme|armelo|aron)\b|\bconfirm|\bautori[sz]|\bfirm(ar|en|arlo|arlos|alo|o)\b/',
		'en_camino'     => '/(paso|voy|vamos|pasar|pasare|pasamos|pasaria|ire|ir|iria|llego|llegare|recojo|recogerlo|recogere|caigo|puedo|podria) .{0,30}\b(rato|ratito|hoy|tarde|tardecita|noche|ahorita|horita|momento|momentito|minutos?|min|mints|unos mi\w*|enseguida|seguida|camino|alla)\b|\b(rato|ratito|ahorita|horita|hoy|tarde|alrato) .{0,25}(paso|voy|vamos|pasa|pasare|pasamos|recojo|llego|puedo|ire)\b|en camino|\bvoy para (alla|ya)|\ben un(os|as)? (rato|ratito|momento|momentito|minutos?|horas?)\b|^(al rato|alrato|en un rato|hoy|hoy mismo|mas tarde|en la tarde|ahorita)$|^((hola|si|ok|ya|yo|claro|gracias|buen\w* (dias?|tardes?|noches?)) )*(paso|voy|pasare|ire|pasamos|vamos)( a reco[gj]\w*)?( por (el|ellos|el paquete|mi paquete|mi pedido))?$|(paso|voy|llego|pasare|ire) .{0,15}(a las|despues de|antes de|saliendo)/',
		'estatus'       => '/(llego|llega|llegado|llegaron|llegara|tienen|tiene|tendran|tendra|esta|estan|hay|aun|todavia|sigue|siguen|disponible|encuentra|encuentran) .{0,40}\b(pa[qk]uetes?|pedidos?|envios?|guias?|compras?|mio|ahi|alli|recoger\w*|pasar|ir|disponible|nombre)\b|\bya (me |les )?(llego|llegaron|esta|estan)\b|rastre|\bguia\b|\bjmx ?\d|\bim\d{6}|(puedo|podria|podre|quiero|quisiera|podemos) .{0,12}(pasar|ir|reco[gj]er\w*)\b|\bpa[qk]uete|\bpedidos?\b|\ba nombre de|\bno me han? llegado/',
	];
	$r = [];
	foreach ($reglas as $k => $re) {
		if (preg_match($re, $n)) {
			$r[$k] = true;
		}
	}
	return $r;
}

/**
 * Mensajes que solo son cortesía: 'afirma' (sí, claro, por favor), 'niega', 'gracias',
 * 'acuse' (ok, enterado), 'saludo', o '' si además dicen otra cosa.
 */
function botCortesia($n) {
	$grupos = [
		'niega'   => '/\b(no|nada mas|nada|(seria |eso )?es todo|seria todo)\b/',
		'afirma'  => '/\b(si|sip|sii|claro|por ?fa(s|vor|vorcito|bor)?|por ?fis?|plis|esta bien|esta perfecto|adelante|le encargo|va)\b/',
		'gracias' => '/\b((muchas?|muchisimas|mil|infinitas|un millon de) )?(gracias?|grasias|graciias|agrade[sc]\w*|infinitamente|bendiciones)\b/',
		'acuse'   => '/\b(ok|oki|okis|okey|okay|oka|vale|sale|enterad[oa]s?|entendido|de acuerdo|perfecto|excelente|bien|muy|super|listo|anotado|todo|de nada|igualmente|a (usted|ustedes|ti)|disculp\w*|perdon|mil disculpas|una disculpa|las? molestias?|amables?|que|por|su|el|la|tu|atencion|aviso|avisar|avisarme|informar|informacion|apoyo|servicio|mensaje|jaja\w*|jeje\w*|se|lo|le|les|y|entonces|ah|a)\b/',
		'saludo'  => '/\b(hola|ola|holi|buen[oa]?s?|dias?|tardes?|noches?|que tal|hey|saludos|lindo|bonito|amig[oa]s?|joven|senorita|senor|senora|oiga|oye)\b/',
	];
	$t = ' '.$n.' ';
	$v = [];
	foreach ($grupos as $k => $re) {
		$t = preg_replace($re, ' ', $t, -1, $c);
		if ($c > 0) {
			$v[$k] = true;
		}
	}
	if (trim($t) !== '' || !$v) {
		return '';
	}
	if (preg_match('/^(una )?(disculp[ae]|perdon)$/', $n)) {
		return 'saludo';
	}
	if (!isset($v['niega']) && !isset($v['afirma']) && !isset($v['gracias']) && isset($v['saludo']) && preg_match('/disculp|perdon/', $n)) {
		return 'saludo'; // "Buenas tardes, disculpe" es el inicio de una pregunta
	}
	foreach (array_keys($grupos) as $k) {
		if (isset($v[$k])) {
			return $k;
		}
	}
	return '';
}

/* ========================= Decisión ========================= */

function botR($clave, $texto = '', $botones = [], $pendiente = '') {
	return ['clave' => $clave, 'texto' => $texto, 'botones' => $botones, 'pendiente' => $pendiente];
}

/** Pasa el chat a una persona: lo avisa una sola vez y lo deja marcado como pendiente. */
function botAPersona($ctx, $motivo, $inicio = '') {
	$avisado = (int)strtotime((string)($ctx['estado']['handoff_at'] ?? ''));
	if ($ctx['ahora'] - $avisado < BOT_AVISO_PERSONA) {
		return botR('persona', '', [], $motivo);
	}
	$cuando = 'En cuanto sea posible le contestamos por aquí.';
	if (botTieneHorario($ctx['loc']) && !botAbierto($ctx['loc'], $ctx['ahora'])) {
		$hoy   = botHorario($ctx['loc'], $ctx['ahora']);
		$antes = $hoy && date('H:i', $ctx['ahora']) < $hoy['open'];
		$sig   = botSiguienteAbierto($ctx['loc'], $ctx['ahora'], $antes ? 0 : 1);
		if ($sig) {
			$cuando = 'En este momento estamos cerrados; le contestamos '.botNombreDia($sig[0], $ctx['ahora'])." a partir de las {$sig[1]['open']} hrs.";
		}
	}
	return botR('persona', ($inicio !== '' ? $inicio."\n\n" : '').'👤 Su mensaje lo revisará una persona de nuestro equipo. '.$cuando, [], $motivo);
}

/** Separa las guías activas del cliente: en esta ubicación (por situación) y en otras. */
function botGuias($ctx) {
	$g = ['jt' => [], 'imile' => [], 'otra' => [], 'autorizadas' => [], 'confirmadas' => [], 'nuevas' => [], 'reparto' => [], 'lejos' => [], 'aqui' => []];
	foreach ($ctx['guias'] as $p) {
		$est    = (int)$p['id_status'];
		$parcel = (int)$p['id_cat_parcel'];
		if (in_array($est, [3, 4, 8], true)) {
			continue; // entregado, devuelto o devolución en proceso
		}
		if ((int)$p['id_location'] !== (int)$ctx['loc']['id_location']) {
			$g['lejos'][] = $p;
			continue;
		}
		$g['aqui'][] = $p;
		if ($est === 5) {
			$g['confirmadas'][] = $p;
		} elseif (in_array($est, [9, 10, 11], true)) {
			$g['reparto'][] = $p;
		} else {
			if ($est === 1) {
				$g['nuevas'][] = $p;
			}
			$g[$parcel === 1 ? (!empty($p['autorizada']) ? 'autorizadas' : 'jt') : ($parcel === 2 ? 'imile' : 'otra')][] = $p;
		}
	}
	return $g;
}

function botLista($guias) {
	return implode("\n", array_map(function ($p) { return '- '.$p['parcel'].' *'.$p['tracking'].'*'; }, $guias));
}

function botSinPaquetes($ctx, $g) {
	if ($g['lejos']) {
		$l = $g['lejos'][0];
		return botR('lejos', 'Su paquete está en otra de nuestras sucursales: *'.$l['location_desc']."*\n".botLista($g['lejos'])
			.(!empty($l['address']) ? "\n\n📍 ".$l['address'] : '').(!empty($l['address_share']) ? "\n".$l['address_share'] : ''));
	}
	return botAPersona($ctx, 'No encontró su paquete', 'No encontramos paquetes pendientes a este número. Si está a otro nombre o número, escríbanos la guía o el nombre completo.');
}

/** El cliente no puede hoy o quiere que se resguarde: autorización (J&T) o identificación (iMile). */
function botResguardar($ctx, $g, $offset) {
	if (!$g['aqui']) {
		return botSinPaquetes($ctx, $g);
	}
	if ($g['reparto'] || $g['otra']) {
		return botAPersona($ctx, 'Pide pasar otro día');
	}
	$dia     = max(1, (int)$offset);
	$partes  = [];
	$botones = [];
	if ($g['jt']) {
		$partes[]  = "Sí, podemos resguardar su paquete de *J&T* para que pase otro día. Para evitar que se devuelva al remitente, necesitamos su autorización para recibirlo en su nombre.\n\n👉 Para dejarlo registrado, toque *Sí, autorizo*.";
		$botones[] = BOT_BTN_AUTORIZAR;
	}
	if ($g['imile']) {
		$partes[] = ($g['jt'] ? 'Para resguardar su paquete de *iMile*' : 'Sí, podemos resguardar su paquete de *iMile* para que pase otro día. Para confirmarlo').', envíenos por aquí una foto de su *identificación*.';
	}
	if (!$partes) {
		$partes[] = $g['autorizadas']
			? 'Sí, sin problema. Ya tenemos registrada su autorización ✅ y su paquete queda resguardado.'
			: 'Sí, sin problema. Su paquete ya está confirmado ✅ y sigue resguardado con nosotros.';
	}
	$partes[] = botTextoHorario($ctx['loc'], $ctx['ahora'], $dia);
	return botR('resguardar'.$dia, implode("\n\n", array_filter($partes)), $botones, $dia > 3 ? 'Pide pasar '.botNombreDia($dia, $ctx['ahora']) : '');
}

/** Dónde está y qué sigue con los paquetes del cliente. */
function botEstatus($ctx, $g) {
	if (!$g['aqui']) {
		return botSinPaquetes($ctx, $g);
	}
	if (count($g['reparto']) === count($g['aqui'])) {
		return botAPersona($ctx, 'Pregunta por paquete en reparto', "Su paquete está asignado a reparto:\n".botLista($g['reparto']));
	}
	$lista = function ($p) { return (int)$p['id_status'] !== 1; }; // "Nuevo" todavía no se le avisa al cliente
	$listas   = array_values(array_filter(array_merge($g['jt'], $g['imile'], $g['otra'], $g['autorizadas']), $lista));
	$partes   = [];
	$botones  = [];
	if ($listas) {
		$partes[] = "📦 Sí, ya puede pasar por:\n".botLista($listas);
	}
	if ($g['confirmadas']) {
		$partes[] = "✅ Confirmado y resguardado con nosotros, puede pasar por:\n".botLista($g['confirmadas']);
	}
	if ($g['nuevas']) {
		$partes[] = "🕐 Ya está registrado en nuestra sucursal; le avisaremos por aquí cuando pueda recogerlo:\n".botLista($g['nuevas']);
	}
	if ($listas || $g['confirmadas']) {
		$partes[] = trim(botTextoHorario($ctx['loc'], $ctx['ahora'], 0)."\n📍 Recuerde traer una identificación oficial.");
	}
	if (array_filter($g['jt'], $lista)) {
		$partes[]  = 'Si no puede pasar hoy por su paquete de J&T, toque *Sí, autorizo* para que lo recibamos en su nombre y no se devuelva.';
		$botones[] = BOT_BTN_AUTORIZAR;
	}
	return botR('estatus', implode("\n\n", $partes), $botones);
}

/** "Sí" o "Confirmo" por escrito: se pide tocar el botón; un "sí" suelto no se toma como autorización. */
function botConfirmar($ctx, $g) {
	if (!$g['aqui']) {
		return botSinPaquetes($ctx, $g);
	}
	if ($g['reparto'] || $g['otra']) {
		return botAPersona($ctx, 'Pide confirmar su paquete');
	}
	$partes  = [];
	$botones = [];
	if ($g['jt']) {
		$partes[]  = 'Para que recibamos en su nombre su paquete de *J&T* y no se devuelva, toque *Sí, autorizo*. Si pasará hoy por él, no necesita hacer nada más.';
		$botones[] = BOT_BTN_AUTORIZAR;
	}
	if ($g['imile']) {
		$partes[] = 'Para confirmar su paquete de *iMile*, envíenos por aquí una foto de su *identificación*.';
	}
	if (!$partes) {
		$partes[] = $g['autorizadas'] ? 'Ya tenemos registrada su autorización ✅' : 'Su paquete ya está confirmado ✅ y sigue resguardado con nosotros.';
	}
	return botR('confirmar', implode("\n\n", $partes), $botones);
}

/** [tiene J&T, tiene iMile] entre los paquetes que están en la ubicación. */
function botPaqueterias($g) {
	$ids = array_map('intval', array_column($g['aqui'], 'id_cat_parcel'));
	return [in_array(1, $ids, true), in_array(2, $ids, true)];
}

/** Plazos: los mismos que ya daba el bot clásico. */
function botPlazos($g) {
	list($jt, $imile) = botPaqueterias($g);
	$todos = !$jt && !$imile;
	$t     = [];
	if ($jt || $todos) {
		$t[] = '⏱️ *J&T:* una vez confirmado, tiene hasta *3 días* para recogerlo.';
	}
	if ($imile || $todos) {
		$t[] = '⏱️ *iMile:* una vez enviada su identificación, tiene *2 días* para recogerlo.';
	}
	return implode("\n", $t);
}

/** Qué decía el último aviso enviado al cliente en 24 h: 'confirmacion', 'recordatorio', 'aviso' o ''. */
function botContexto($ctx) {
	foreach ($ctx['salientes'] as $s) { // del más reciente al más antiguo
		if (mb_stripos($s['texto'], 'se le confirmar', 0, 'UTF-8') !== false) {
			return 'confirmacion';
		}
		if (strpos($s['texto'], '📦 *Recordatorio') !== false || strpos($s['texto'], 'toque *Sí, autorizo*') !== false) {
			return 'recordatorio';
		}
		if (preg_match('/ya puedes pasar por tu pedido|ya está listo para recoger|sigue listo para recoger/iu', $s['texto'])) {
			return 'aviso';
		}
	}
	return '';
}

function botMenu() {
	return botR('menu', '¡Hola! 👋 ¿En qué le podemos ayudar?', [
		['id' => 'btn_paquete',  'title' => '📦 ¿Llegó mi paquete?'],
		['id' => 'btn_horario',  'title' => '🕔 Horario'],
		['id' => 'btn_otro_dia', 'title' => '📅 Pasar otro día'],
	]);
}

function botTextoUbicacion($loc) {
	if (empty($loc['address'])) {
		return '';
	}
	return "📍 Nos encuentra en:\n*".$loc['address'].'*'.(!empty($loc['address_share']) ? "\n".$loc['address_share'] : '');
}

/** ¿Contestó una persona hace poco? Entonces el bot no interviene. */
function botAtiendePersona($ctx) {
	foreach ($ctx['salientes'] as $s) {
		if ($s['source'] === 'waba_response_to_user' && $ctx['ahora'] - strtotime($s['datelog']) < BOT_PAUSA_OPERADOR) {
			return true;
		}
	}
	return false;
}

/** Respuesta a un botón, también a los del bot clásico que el cliente tenga en su chat. */
function botDecidirBoton($ctx, $id) {
	$g      = botGuias($ctx);
	$textos = [
		'btn_delivery_q'  => 'entregan a domicilio',
		'btn_envios'      => 'hacen envios',
		'btn_no_puedo_ir' => 'puede ir otra persona',
		'btn_devolucion'  => 'devolucion',
	];
	if (isset($textos[$id])) {
		return botDecidirTexto($ctx, $textos[$id]);
	}
	switch ($id) {
		case 'btn_horario':
			$t = botTextoHorario($ctx['loc'], $ctx['ahora'], 0);
			return $t === '' ? botAPersona($ctx, 'Pregunta horario') : botR('horario0', $t."\nPuede pasar por su paquete en cualquier momento dentro de ese horario.");
		case 'btn_ubicacion':
			$t = botTextoUbicacion($ctx['loc']);
			return $t === '' ? botAPersona($ctx, 'Pregunta ubicación') : botR('ubicacion', $t);
		case 'btn_paquete':
			return botEstatus($ctx, $g);
		case 'btn_otro_dia':
			return botResguardar($ctx, $g, null);
		case 'btn_confirmar':
		case 'btn_confirmar_si':
			return botConfirmar($ctx, $g);
		case 'btn_confirmar_no':
		case 'btn_no':
			return botR('gracias', 'Estamos para servirle 😊');
	}
	return botAPersona($ctx, 'Tocó un botón no reconocido');
}

/** Respuesta a un mensaje escrito. */
function botDecidirTexto($ctx, $texto) {
	$loc   = $ctx['loc'];
	$ahora = $ctx['ahora'];
	$n     = botNormalizar($texto);
	$g     = botGuias($ctx);

	if ($n === '') { // solo emojis o signos
		return strpos((string)$texto, '?') !== false ? botAPersona($ctx, 'Espera respuesta') : botR('silencio');
	}
	$i = botIntenciones($n);
	if (isset($i['autorespuesta'])) {
		return botR('silencio'); // contestador automático del cliente
	}
	if (mb_strlen((string)$texto, 'UTF-8') > 350) {
		return botR('largo', '', [], 'Mensaje largo'); // cadenas o avisos reenviados
	}

	$cortesia = botCortesia($n);
	if ($cortesia === 'saludo') {
		return botMenu();
	}
	if ($cortesia === 'afirma' && in_array(botContexto($ctx), ['recordatorio', 'aviso'], true) && ($g['jt'] || $g['imile'])) {
		return botConfirmar($ctx, $g);
	}
	if ($cortesia === 'afirma' || $cortesia === 'gracias') {
		return botR('gracias', 'Estamos para servirle 😊');
	}
	if ($cortesia !== '') {
		return botR(strpos($n, 'gracias') !== false ? 'gracias' : 'silencio', strpos($n, 'gracias') !== false ? 'Estamos para servirle 😊' : '');
	}

	// Lo que siempre debe ver una persona
	$motivos = [
		'queja'        => 'Queja o faltante',
		'persona'      => 'Pide hablar con una persona',
		'equivocado'   => 'Número equivocado o paquete ajeno',
		'rechazo'      => 'No quiere el paquete',
		'doc_especial' => 'Duda de identificación',
		'que_es'       => 'Pregunta qué es el paquete',
	];
	foreach ($motivos as $k => $motivo) {
		if (isset($i[$k])) {
			return botAPersona($ctx, $motivo);
		}
	}
	if (isset($i['envios'])) {
		return botR('envios', "Sí, realizamos envíos a cualquier parte de la República Mexicana y también a los Estados Unidos.\nPara brindarle el costo exacto, por favor compártanos el *Código Postal* y el destino.", [], 'Cotizar envío');
	}
	if (isset($i['pago'])) {
		return botAPersona($ctx, 'Pregunta por pago o costo');
	}

	if (isset($i['otro_nombre']) && !isset($i['otra_persona']) && !isset($i['confirma'])) {
		return botAPersona($ctx, 'Busca paquete a otro nombre');
	}

	$offset = botDiaPedido($n, $ahora);
	if (isset($i['entregado_app'])) {
		if ($g['confirmadas']) {
			return botR('entregado_app', "No se preocupe: en la aplicación aparece como entregado porque lo confirmamos para evitar su devolución. Su paquete sigue resguardado con nosotros ✅\n"
				.botLista($g['confirmadas'])."\n\n".botTextoHorario($loc, $ahora, (int)$offset));
		}
		return botAPersona($ctx, 'Le aparece como entregado');
	}
	if (isset($i['ya_recogi'])) {
		return botR('gracias', 'Gracias por avisarnos 😊');
	}
	if (isset($i['devolucion'])) {
		return botR('devolucion', "Las devoluciones se gestionan directamente en la plataforma donde realizó su compra.\nDesde ahí podrá iniciar el proceso correspondiente.");
	}
	if (isset($i['mando_id']) && !isset($i['otra_persona'])) {
		if ($ahora - (int)strtotime((string)($ctx['estado']['media_at'] ?? '')) < 86400) {
			return botR('silencio', '', [], 'Envió identificación');
		}
		return $g['jt'] && !$g['imile'] // J&T no necesita identificación, basta su autorización
			? ($offset >= 1 || isset($i['no_puede']) ? botResguardar($ctx, $g, $offset) : botConfirmar($ctx, $g))
			: botR('mando_id', 'Por favor envíenos por aquí la foto de su *identificación* 📄');
	}

	// Datos que se pueden juntar en una sola respuesta
	$partes = [];
	if (isset($i['otra_persona'])) {
		$partes['otra_persona'] = '👥 Sí, puede pasar otra persona por su paquete. Solo debe presentar *su propia identificación* (la de quien recoge).';
	} elseif (isset($i['requisitos'])) {
		$partes['requisitos'] = '📄 Solo necesita presentar una *identificación oficial* al recoger su paquete.';
	}
	if (isset($i['domicilio'])) {
		$partes['domicilio'] = 'Desde hace más de dos años operamos únicamente con el método *Ocurre*: no entregamos a domicilio, su paquete se recoge en nuestra sucursal.';
	}
	if (isset($i['ubicacion']) || isset($i['domicilio'])) {
		$partes['ubicacion'] = botTextoUbicacion($loc);
	}
	if (isset($i['dias'])) {
		$partes['dias'] = botPlazos($g);
	}
	$partes = array_filter($partes);

	// "¿Mañana abren?" pregunta el horario; "¿puedo pasar mañana?" pide resguardar el paquete
	$hOffset  = (int)$offset;
	$recoger  = preg_match('/\b(pas(o|ar|are|aria|amos)|voy|ir|iria|ire|vamos|reco[gj]\w*|puedo|podria|podre)\b/', $n);
	$abren    = isset($i['horario']) && !$recoger;
	$otroDia  = $offset !== null && $offset >= 1 && !$abren;
	$perdio   = preg_match('/\bno (lo |los |me |la )?(pude|pase|alcance|fui)\b/', $n) && preg_match('/\b(ayer|aun|todavia)\b/', $n) && !$otroDia;
	$noPuede  = isset($i['no_puede']) && !$perdio;
	$accion   = null;

	if (isset($i['dias'])) {
		$accion = $g['jt'] || $g['imile'] ? botConfirmar($ctx, $g) : null;
	} elseif ($otroDia || isset($i['resguardar']) || ($noPuede && !$partes)) {
		$accion = botResguardar($ctx, $g, $offset);
	} elseif (isset($i['horario'])) {
		$t = botTextoHorario($loc, $ahora, $hOffset);
		if ($t === '' && !$partes) {
			return botAPersona($ctx, 'Pregunta horario');
		}
		$partes['horario'.$hOffset] = $t;
	} elseif (isset($i['confirma'])) {
		$accion = botConfirmar($ctx, $g);
	} elseif (!$partes && isset($i['en_camino']) && !$perdio) {
		$h       = botHorario($loc, $ahora);
		$puedeIr = count($g['aqui']) > count($g['reparto']) + count($g['nuevas']);
		if ($puedeIr && $h && date('H:i', $ahora) < $h['close'] && strpos((string)$texto, '?') === false) {
			return botR('en_camino', '¡Le esperamos! 😊 Hoy estamos hasta las *'.$h['close'].' hrs.* Recuerde traer una identificación oficial.');
		}
		$accion = botEstatus($ctx, $g);
	} elseif (!$partes && (isset($i['estatus']) || $perdio)) {
		$accion = botEstatus($ctx, $g);
	} elseif (isset($partes['otra_persona']) || isset($partes['requisitos'])) {
		$partes['horario'.$hOffset] = botTextoHorario($loc, $ahora, $hOffset);
	}

	if ($accion && $partes) {
		return botR(implode('+', array_keys($partes)).'+'.$accion['clave'],
			implode("\n\n", array_filter(array_merge(array_values($partes), [$accion['texto']]))), $accion['botones'], $accion['pendiente']);
	}
	if ($accion) {
		return $accion;
	}
	if ($partes) {
		return botR(implode('+', array_keys($partes)), implode("\n\n", array_filter($partes)));
	}
	if (preg_match('/\b(gracias|grasias|agradezco|agradecid[oa])\b/', $n)) {
		return botR('gracias', 'Estamos para servirle 😊');
	}
	return botAPersona($ctx, 'No entendió el mensaje');
}

/** Respuesta a una foto o documento: normalmente es la identificación. */
function botDecidirFoto($ctx) {
	list($jt, $imile) = botPaqueterias(botGuias($ctx));
	$motivo = 'Envió foto o documento';
	if (!$jt && !$imile) {
		return botAPersona($ctx, $motivo, 'Recibimos su archivo 📄');
	}
	$texto = "✅ *Confirmación recibida*\n\n";
	if ($imile) {
		$texto .= "*iMile:*\n✔️ Su identificación ha sido recibida.\n⏱️ Tiene *2 días* para recoger su paquete.\n\n";
	}
	if ($jt) {
		$texto .= "*J&T:*\n✔️ Su paquete está listo.\n⏱️ Tiene hasta *3 días* para recogerlo.\n\n";
	}
	return botR('foto', $texto.'📍 Recuerde traer una identificación oficial al momento de recoger su paquete.', [], $motivo);
}

/**
 * Decide la respuesta. $msg: ['tipo' => text|boton|foto|audio|silencio|otro, 'texto' => '', 'boton' => ''].
 * $ctx: ahora, loc, guias, salientes (24 h, del más reciente al más antiguo) y estado.
 */
function botDecidir($ctx, $msg) {
	$tipo = $msg['tipo'];
	// Reacciones y stickers no se contestan. Si atiende una persona, solo se contestan los botones.
	if ($tipo === 'silencio' || ($tipo !== 'boton' && botAtiendePersona($ctx))) {
		return botR('silencio');
	}
	if ($tipo === 'boton') {
		$r = botDecidirBoton($ctx, $msg['boton']);
	} elseif ($tipo === 'text') {
		$r = botDecidirTexto($ctx, $msg['texto']);
	} elseif ($tipo === 'foto') {
		$r = botDecidirFoto($ctx);
	} else {
		$r = botAPersona($ctx, $tipo === 'audio' ? 'Envió un audio' : 'Envió un archivo');
	}

	// Sin repetir lo mismo ni contestar sin fin
	if ($r['texto'] !== '') {
		$estado = $ctx['estado'];
		if ($r['clave'] === 'gracias') {
			$previo = (int)strtotime((string)($estado['thanks_at'] ?? ''));
			$limite = BOT_REPETIDO_GRACIAS;
		} else {
			$previo = $r['clave'] === ($estado['last_key'] ?? '') ? (int)strtotime((string)($estado['last_at'] ?? '')) : 0;
			$limite = BOT_REPETIDO;
		}
		$hora = 0;
		foreach ($ctx['salientes'] as $s) {
			$hora += ($s['source'] === 'bot' && $ctx['ahora'] - strtotime($s['datelog']) < 3600) ? 1 : 0;
		}
		if ($hora >= BOT_MAX_HORA) {
			$r['texto']     = '';
			$r['pendiente'] = $r['pendiente'] ?: 'Muchos mensajes seguidos';
		} elseif ($ctx['ahora'] - $previo < $limite && ($tipo !== 'boton' || $r['clave'] === 'gracias')) {
			$r['texto'] = '';
		}
	}
	if ($r['texto'] === '') {
		$r['botones'] = [];
	}
	return $r;
}

/* ========================= Datos, envío y estado ========================= */

/** Guías activas del teléfono en cualquier ubicación. */
function botConsultarGuias($db, $phone10) {
	return plpQuery($db,
		'SELECT p.id_package, p.tracking, p.id_status, p.id_location, p.id_cat_parcel, cp.parcel,
			cl.location_desc, cl.address, cl.address_share,
			EXISTS (SELECT 1 FROM waba_package_authorization wa WHERE wa.id_package = p.id_package) AS autorizada
		FROM cat_contact cc
		INNER JOIN package p ON p.id_contact = cc.id_contact
		INNER JOIN cat_parcel cp ON cp.id_cat_parcel = p.id_cat_parcel
		INNER JOIN cat_location cl ON cl.id_location = p.id_location
		WHERE cc.phone = ? AND p.id_status NOT IN (3,4,8)
		ORDER BY p.id_package',
		's', [$phone10]
	);
}

/** Lo que se le envió al cliente desde este número en 24 h, lo más reciente primero. */
function botConsultarSalientes($db, $wabaPhone, $phone10, $ahora) {
	return plpQuery($db,
		'SELECT datelog, source, message_text AS texto FROM waba_callbacks
		WHERE datelog > ? AND sender_phone = ? AND raw_json LIKE ?
		ORDER BY id_log DESC LIMIT 40',
		'sss', [date('Y-m-d H:i:s', $ahora - 86400), $wabaPhone, '%'.$phone10.'%']
	);
}

function botConsultarEstado($db, $from, $idLocation) {
	return plpQuery($db, 'SELECT * FROM waba_bot_state WHERE phone = ? AND id_location = ?', 'si', [$from, (int)$idLocation])[0] ?? [];
}

/** Anota lo contestado y, si aplica, el mensaje que debe atender una persona. */
function botGuardarEstado($db, $from, $idLocation, $estado, $r, $esFoto, $idLog, $enviado, $ahora) {
	$now = date('Y-m-d H:i:s', $ahora);
	$e   = [];
	foreach (['last_key', 'last_at', 'thanks_at', 'handoff_at', 'media_at', 'pending_log', 'pending_reason'] as $c) {
		$e[$c] = $estado[$c] ?? null;
	}
	if ($esFoto) {
		$e['media_at'] = $now;
	}
	if ($enviado) {
		$e['last_key'] = substr($r['clave'], 0, 100);
		$e['last_at']  = $now;
		if ($r['clave'] === 'gracias') {
			$e['thanks_at'] = $now;
		} elseif ($r['clave'] === 'persona') {
			$e['handoff_at'] = $now;
		}
	}
	if ($r['pendiente'] !== '' && $idLog > 0) {
		$e['pending_log']    = $idLog;
		$e['pending_reason'] = mb_substr($r['pendiente'], 0, 80, 'UTF-8');
	}
	plpExecute($db,
		'INSERT INTO waba_bot_state (phone, id_location, last_key, last_at, thanks_at, handoff_at, media_at, pending_log, pending_reason)
		VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
		ON DUPLICATE KEY UPDATE last_key = VALUES(last_key), last_at = VALUES(last_at), thanks_at = VALUES(thanks_at),
			handoff_at = VALUES(handoff_at), media_at = VALUES(media_at), pending_log = VALUES(pending_log), pending_reason = VALUES(pending_reason)',
		'sisssssis', array_merge([$from, (int)$idLocation], array_values($e))
	);
}

/** Chats que esperan a una persona: [teléfono => motivo]. Dejan de salir al marcarlos como leídos o contestar. */
function botPendientes($db, $idLocation) {
	try {
		$rows = plpQuery($db,
			'SELECT s.phone, s.pending_reason FROM waba_bot_state s
			INNER JOIN waba_callbacks w ON w.id_log = s.pending_log AND w.is_read = 0
			WHERE s.id_location = ?', 'i', [(int)$idLocation]);
		return array_column($rows, 'pending_reason', 'phone');
	} catch (\Throwable $e) {
		return []; // todavía no se ejecuta el SQL del bot nuevo
	}
}

/** Una persona contestó: el chat ya no está pendiente. */
function botAtendido($db, $phone, $idLocation) {
	try {
		plpExecute($db, 'UPDATE waba_bot_state SET pending_log = NULL, pending_reason = NULL WHERE phone = ? AND id_location = ?',
			'si', [(string)$phone, (int)$idLocation]);
	} catch (\Throwable $e) {
		// todavía no se ejecuta el SQL del bot nuevo
	}
}

/** Llamada a la API de Meta. Devuelve la respuesta en texto. */
function botMeta($loc, $payload) {
	$ch = curl_init('https://graph.facebook.com/v23.0/'.$loc['phone_number_id'].'/messages');
	curl_setopt_array($ch, [
		CURLOPT_HTTPHEADER     => ['Authorization: Bearer '.$loc['token'], 'Content-Type: application/json'],
		CURLOPT_POST           => true,
		CURLOPT_POSTFIELDS     => json_encode($payload),
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT        => 20,
	]);
	$response = curl_exec($ch);
	return (string)$response;
}

/** Envía la respuesta y la guarda en el chat. Devuelve true si Meta la aceptó. */
function botEnviar($db, $loc, $from, $r) {
	$payload = ['messaging_product' => 'whatsapp', 'to' => $from];
	$guardar = $r['texto'];
	if ($r['botones']) {
		$payload['type']        = 'interactive';
		$payload['interactive'] = [
			'type'   => 'button',
			'body'   => ['text' => $r['texto']],
			'action' => ['buttons' => array_map(function ($b) { return ['type' => 'reply', 'reply' => $b]; }, $r['botones'])],
		];
		$guardar .= ' | '.implode(' | ', array_column($r['botones'], 'title'));
	} else {
		$payload['type'] = 'text';
		$payload['text'] = ['body' => $r['texto']];
	}
	$response = botMeta($loc, $payload);
	$id       = json_decode($response, true)['messages'][0]['id'] ?? '';
	if ($id === '') {
		error_log('bot: Meta no aceptó la respuesta: '.substr($response, 0, 300));
		return false;
	}
	$now = date('Y-m-d H:i:s');
	plpExecute($db,
		"INSERT INTO waba_callbacks (datelog, sender_phone, message_id, message_text, raw_json, is_read, read_at, read_by, source, sent_by)
		VALUES (?, ?, ?, ?, ?, 1, ?, ?, 'bot', ?)",
		'ssssssii', [$now, $loc['phone_waba'], $id, $guardar, $response, $now, BOT_USER, BOT_USER]
	);
	return true;
}

/** Registra la autorización de las guías J&T activas de la ubicación (p_confirm.php). Devuelve cuántas. */
function botAutorizar($db, $loc, $phone10, $messageId) {
	$plantilla = plpQuery($db,
		"SELECT message_id FROM waba_callbacks
		WHERE source = 'template' AND datelog > ? AND sender_phone = ? AND raw_json LIKE ? ORDER BY id_log DESC LIMIT 1",
		'sss', [date('Y-m-d H:i:s', time() - 30 * 86400), $loc['phone_waba'], '%'.$phone10.'%']
	);
	$guias = plpQuery($db,
		'SELECT p.id_package, p.tracking, p.id_location, p.id_cat_parcel
		FROM package p INNER JOIN cat_contact cc ON cc.id_contact = p.id_contact
		WHERE cc.phone = ? AND p.id_cat_parcel = 1 AND p.id_status NOT IN (3,4,8) AND p.id_location = ?',
		'si', [$phone10, (int)$loc['id_location']]
	);
	foreach ($guias as $p) {
		plpExecute($db,
			'INSERT INTO waba_package_authorization
				(id_package, tracking, phone, id_location, id_cat_parcel, authorization_date, template_message_id, button_message_id, status)
			VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
			ON DUPLICATE KEY UPDATE authorization_date = VALUES(authorization_date), button_message_id = VALUES(button_message_id),
				template_message_id = VALUES(template_message_id), status = 1',
			'issiisss', [(int)$p['id_package'], $p['tracking'], $phone10, (int)$p['id_location'], (int)$p['id_cat_parcel'],
				date('Y-m-d H:i:s'), $plantilla[0]['message_id'] ?? '', $messageId]
		);
	}
	return count($guias);
}

/** Guarda el archivo del cliente. Devuelve el texto que se muestra en el chat. */
function botGuardarArchivo($message, $tipo, $token) {
	$id = webhookDigits($message[$tipo]['id'] ?? '');
	if ($tipo === 'image') {
		$mime = (string)($message['image']['mime_type'] ?? '');
		$ruta = 'meta/image/'.$id.'.'.(strpos($mime, 'png') !== false ? 'png' : (strpos($mime, 'webp') !== false ? 'webp' : 'jpg'));
	} elseif ($tipo === 'audio') {
		$ruta = 'meta/audio/'.$id.'.ogg';
	} else {
		$ruta = 'meta/document/'.webhookDocumentName($id, $message['document']['filename'] ?? '');
	}
	$info = $id !== '' ? getMediaUrl($id, $token) : null;
	if (!isset($info['url'])) {
		return '[UNSUPPORTED TYPE] '.$tipo.' (no se pudo descargar)';
	}
	downloadMedia($info['url'], $token, $ruta);
	return '['.strtoupper($tipo).' SAVED] '.$ruta;
}

/** Atiende un mensaje entrante. $raw es el aviso completo de Meta, para guardarlo igual que el bot clásico. */
function botProcesar($db, $loc, $message, $raw) {
	$from      = webhookDigits($message['from'] ?? '');
	$messageId = webhookId($message['id'] ?? '');
	$tipo      = webhookToken($message['type'] ?? '');
	if ($from === '' || $messageId === '') {
		error_log('bot: mensaje sin remitente o sin id');
		return;
	}
	$buscar = function () use ($db, $messageId) {
		return (int)(plpQuery($db, 'SELECT id_log FROM waba_callbacks WHERE message_id = ? LIMIT 1', 's', [$messageId])[0]['id_log'] ?? 0);
	};
	if ($buscar() > 0) {
		return; // Meta reenvió un aviso que ya se atendió
	}

	$msg   = ['tipo' => 'otro', 'texto' => '', 'boton' => ''];
	$texto = '[UNSUPPORTED TYPE] '.$tipo;
	if ($tipo === 'text') {
		$texto        = (string)($message['text']['body'] ?? '');
		$msg['tipo']  = 'text';
		$msg['texto'] = $texto;
	} elseif ($tipo === 'interactive' && ($message['interactive']['type'] ?? '') === 'button_reply') {
		$texto        = '👉 '.($message['interactive']['button_reply']['title'] ?? '');
		$msg['tipo']  = 'boton';
		$msg['boton'] = webhookToken($message['interactive']['button_reply']['id'] ?? '');
	} elseif (in_array($tipo, ['image', 'audio', 'document'], true)) {
		$texto       = botGuardarArchivo($message, $tipo, $loc['token']);
		$msg['tipo'] = $tipo === 'audio' ? 'audio' : 'foto';
	} elseif ($tipo === 'reaction') {
		$emoji       = (string)($message['reaction']['emoji'] ?? '');
		$texto       = $emoji !== '' ? '[REACTION] '.$emoji.' en mensaje '.webhookId($message['reaction']['message_id'] ?? '') : '[REACTION] sin datos';
		$msg['tipo'] = 'silencio';
	} elseif (in_array($tipo, ['sticker', 'unsupported', 'system'], true)) {
		$msg['tipo'] = 'silencio';
	}

	// Un mensaje a la vez por cliente: varias fotos juntas llegan en avisos simultáneos
	$lock    = 'plp_bot_'.$from;
	$candado = (int)(plpQuery($db, 'SELECT GET_LOCK(?, 20) AS ok', 's', [$lock])[0]['ok'] ?? 0) === 1;
	try {
		$db->getConnection()->commit(); // para ver lo que acaba de guardar el aviso anterior
		if ($buscar() > 0) {
			return;
		}
		// Primero se guarda: aunque algo falle después, el mensaje queda en el chat
		plpExecute($db,
			"INSERT INTO waba_callbacks (datelog, sender_phone, message_id, message_text, raw_json, source) VALUES (?, ?, ?, ?, ?, 'callback_user')",
			'sssss', [date('Y-m-d H:i:s'), $from, $messageId, $texto, $raw]
		);
		$activo = (int)$loc['enable_bot'] !== 0;
		if (!$candado || (!$activo && $msg['boton'] !== 'autorizar_paquete')) {
			return; // bot desactivado en la ubicación, o sin turno
		}

		$idLog   = $buscar();
		$phone10 = substr($from, -10);
		$ahora   = time();
		$estado  = botConsultarEstado($db, $from, $loc['id_location']);
		if ($msg['boton'] === 'autorizar_paquete') {
			$r = botAutorizar($db, $loc, $phone10, $messageId) > 0
				? botR('autorizado', "✅ *Autorización recibida*\n\nGracias por autorizar a Paquetería Los Pinos para recibir tu paquete en tu nombre.\n\n📅 En breve te enviaremos la nueva fecha y horario para su recolección.\n\n¡Gracias por tu confianza!")
				: botR('sin_paquetes', '⚠️ No encontramos paquetes pendientes asociados a este número.', [], 'Autorizó sin paquetes pendientes');
			if (!$activo) {
				$r['texto'] = '';
			}
		} else {
			$r = botDecidir([
				'ahora'     => $ahora,
				'loc'       => $loc,
				'guias'     => botConsultarGuias($db, $phone10),
				'salientes' => botConsultarSalientes($db, $loc['phone_waba'], $phone10, $ahora),
				'estado'    => $estado,
			], $msg);
		}

		$enviado = $r['texto'] !== '' && botEnviar($db, $loc, $from, $r);
		if ($r['texto'] !== '' && !$enviado && $r['pendiente'] === '') {
			$r['pendiente'] = 'No se pudo enviar la respuesta';
		}
		botGuardarEstado($db, $from, $loc['id_location'], $estado, $r, $msg['tipo'] === 'foto', $idLog, $enviado, $ahora);
	} finally {
		if ($candado) {
			plpQuery($db, 'SELECT RELEASE_LOCK(?) AS ok', 's', [$lock]);
		}
	}
}
