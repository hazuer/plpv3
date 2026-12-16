(() => {
	const root = document.documentElement;
	const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;

	/* ---------- Presentación ---------- */
	const username = document.getElementById('username');
	const password = document.getElementById('password');

	if (root.classList.contains('intro')) {
		// El logo arranca al centro de la pantalla y termina en su lugar dentro de la tarjeta
		const logo = document.getElementById('logo');
		let top = 0;
		for (let el = logo; el; el = el.offsetParent) top += el.offsetTop;
		logo.style.setProperty('--intro-y', `${Math.round(innerHeight / 2 - top - logo.offsetHeight / 2)}px`);

		const endIntro = () => {
			root.classList.remove('intro');
			removeEventListener('keydown', endIntro);
			removeEventListener('pointerdown', endIntro);
		};
		try { sessionStorage.setItem('login_intro', '1'); } catch (e) {}
		// Cualquier tecla o toque la salta, para no hacer esperar a nadie
		addEventListener('keydown', endIntro);
		addEventListener('pointerdown', endIntro);
		setTimeout(endIntro, 2800);
	}

	// En celular no se enfoca solo: abriría el teclado encima de la tarjeta
	if (matchMedia('(hover: hover) and (pointer: fine)').matches) {
		username.focus({ preventScroll: true });
	}

	/* ---------- Fotos de fondo ---------- */
	const FADE = 1600;
	const columns = [...document.querySelectorAll('.stage-col')].map(col => [...col.querySelectorAll('img')]);
	const all = columns.flat();
	// En celular empieza la última columna: su primera foto tiene la cara arriba de la tarjeta
	const single = [...columns].reverse().flat().filter(img => !('wide' in img.dataset));
	const wide = matchMedia('(min-width: 900px) and (orientation: landscape)');
	let paused = reducedMotion;
	let turn = 0;
	let timer = 0;

	const load = img => {
		if (img.dataset.srcset) {
			img.srcset = img.dataset.srcset;
			delete img.dataset.srcset;
		}
		return img.decode().then(() => true, () => false);
	};
	const show = img => {
		clearTimeout(img.offTimer);
		img.classList.remove(img.dataset.fx);
		void img.offsetWidth; // reinicia el efecto
		img.classList.add(img.dataset.fx, 'on');
	};
	const hide = img => {
		img.classList.remove('on');
		// El efecto sigue mientras se desvanece, si no la foto daría un salto
		img.offTimer = setTimeout(() => img.classList.remove(img.dataset.fx), FADE + 100);
	};

	// Escritorio: cada columna cambia por turnos. Celular: una sola secuencia.
	const groups = () => wide.matches ? columns : [single];
	const advance = async () => {
		const list = groups();
		const group = list[turn++ % list.length];
		const current = group.findIndex(img => img.classList.contains('on'));
		const next = group[(current + 1) % group.length];
		if (await load(next) && !paused && groups().length === list.length) {
			group.forEach(img => img !== next && img.classList.contains('on') && hide(img));
			show(next);
		}
	};
	const schedule = () => {
		clearInterval(timer);
		if (!paused) timer = setInterval(() => document.hidden || advance(), wide.matches ? 3000 : 6000);
	};
	const layout = () => {
		turn = 0;
		if (!wide.matches) all.filter(img => !single.includes(img) && img.classList.contains('on')).forEach(hide);
		groups().forEach(group => {
			const visible = group.filter(img => img.classList.contains('on'));
			visible.slice(1).forEach(hide);
			const first = visible[0] || group[0];
			load(first).then(ok => ok && show(first));
		});
		schedule();
	};
	wide.addEventListener('change', layout);
	layout();

	const pause = document.getElementById('pause');
	const paintPause = () => {
		root.classList.toggle('paused', paused);
		pause.setAttribute('aria-label', paused ? 'Reanudar fotos de fondo' : 'Pausar fotos de fondo');
	};
	pause.addEventListener('click', () => {
		paused = !paused;
		paintPause();
		schedule();
	});
	paintPause();

	/* ---------- Formulario ---------- */
	const form = document.getElementById('login-form');
	const button = document.getElementById('btn-login');
	const buttonText = button.querySelector('.submit-text');
	const formError = document.getElementById('form-error');
	const reveal = document.getElementById('reveal');
	let sending = false;

	const setInvalid = (input, invalid) => {
		const error = document.getElementById(`${input.id}-error`);
		input.setAttribute('aria-invalid', String(invalid));
		error.hidden = !invalid;
		if (invalid) input.setAttribute('aria-describedby', error.id);
		else input.removeAttribute('aria-describedby');
	};
	const setSending = on => {
		sending = on;
		button.setAttribute('aria-disabled', String(on));
		buttonText.textContent = on ? 'Verificando…' : 'Iniciar sesión';
	};
	const setReveal = on => {
		password.type = on ? 'text' : 'password';
		reveal.setAttribute('aria-pressed', String(on));
		reveal.setAttribute('aria-label', on ? 'Ocultar contraseña' : 'Mostrar contraseña');
	};

	reveal.addEventListener('click', () => setReveal(password.type === 'password'));
	[username, password].forEach(input => input.addEventListener('input', () => {
		if (input.value) setInvalid(input, false);
		formError.textContent = '';
	}));

	form.addEventListener('submit', async event => {
		event.preventDefault();
		if (sending) return;

		formError.textContent = '';
		const empty = [username, password].filter(input => {
			const missing = input.value.trim() === '';
			setInvalid(input, missing);
			return missing;
		});
		if (empty.length) {
			empty[0].focus();
			return;
		}

		const data = new FormData(form);
		let deviceId = '';
		try { deviceId = localStorage.getItem('device_id') || ''; } catch (e) {}
		data.append('device_id', deviceId);
		data.append('option', 'login');

		setReveal(false);
		setSending(true);
		try {
			const request = await fetch(`${base_url}/controllers/loginController.php`, {
				method: 'POST',
				body: data,
				credentials: 'same-origin'
			});
			if (!request.ok) throw new Error(`HTTP ${request.status}`);
			const response = await request.json();

			// El servidor confirma el identificador del dispositivo: se guarda también en el navegador
			if (response.device_id) {
				try { localStorage.setItem('device_id', response.device_id); } catch (e) {}
			}

			if (response.success === 'true') {
				const page = response.mustChangePassword == 1 ? 'change_password.php'
					: response.idRole == 3 ? 'packages.php'
					: 'dashboard.php';
				window.location.href = `${base_url}/${page}`;
				return; // el botón sigue ocupado hasta que cambie la página
			}

			setSending(false);
			if (response.device === 'pending') {
				swal(
					'Dispositivo pendiente de autorización',
					'Tu solicitud ya está con el administrador. Avísale para que autorice este dispositivo y vuelve a iniciar sesión.',
					'warning'
				);
			} else if (response.device === 'blocked') {
				swal('Dispositivo bloqueado', 'Contacta al administrador.', 'error');
			} else if (response.error) {
				formError.textContent = 'El sistema no pudo validar tu acceso. Intenta de nuevo en un momento.';
			} else {
				formError.textContent = 'Usuario o contraseña incorrectos.';
				password.select();
			}
		} catch (error) {
			console.error('Login', error);
			setSending(false);
			formError.textContent = 'No hay conexión con el sistema. Revisa tu internet e intenta de nuevo.';
		}
	});

	// Al volver con el botón "atrás" el navegador puede restaurar la página con el botón ocupado
	addEventListener('pageshow', event => event.persisted && setSending(false));
})();
