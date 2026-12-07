/*==================================================================
| Editor para encuadrar el escudo de un rival dentro del círculo de la
| convocatoria (Torneos › Equipos rivales y la pantalla de convocatoria).
|==================================================================
| Un escudo SIN fondo transparente (JPG, WEBP o PNG con fondo) va en el
| cartel dentro de un círculo. Aquí se agranda o reduce, se mueve y se
| elige el color de lo que queda vacío; se ve igual que en la imagen.
|
| Este archivo NO recorta nada: sólo calcula el encuadre y lo entrega
| (zoom, x, y, fondo). El servidor lo acota y dibuja el escudo con la
| misma cuenta (lib/convocatoria.php › convocatoria_encuadrar):
|   zoom 1      la imagen cabe entera a lo ancho o alto del círculo
|   x, y        corrimiento del centro, en diámetros del círculo
| y lo guarda como JPG de 480 px, liviano para la web.
|
| Uso:
|   EscudoCirculo.cargar(file)        → Promise<img>   (falla si no es imagen)
|   EscudoCirculo.esTransparente(img) → true si el borde es transparente
|   EscudoCirculo.editor(host, img, { reajuste, alGuardar, alCancelar })
|     alGuardar(encuadre) → Promise<true | 'texto del error'>
|
| En el celular: arrastrar con un dedo, pellizcar para el zoom, y los
| controles grandes al pie. En la PC: arrastrar, rueda del ratón y teclas
| (flechas mueven, + y − hacen zoom).
*/
(function () {
	'use strict';

	var ZMIN = 0.3, ZMAX = 5, MOVER = 1.5;   /* los mismos límites que el servidor */
	var ARO = '#D4A73C';

	var CSS = ''
		+ '.ec{display:flex;flex-direction:column;gap:.9rem}'
		+ '.ec-escena{position:relative;width:100%;max-width:340px;aspect-ratio:1/1;margin:0 auto;overflow:hidden;border-radius:.75rem;'
		+ 'touch-action:none;cursor:grab;user-select:none;-webkit-user-select:none;outline:none}'
		+ '.ec-escena:focus-visible{box-shadow:0 0 0 .25rem rgba(13,110,253,.35)}'
		+ '.ec-escena.is-arrastrando{cursor:grabbing}'
		+ '.ec-escena img{position:absolute;max-width:none;max-height:none;pointer-events:none;-webkit-user-drag:none}'
		/* Lo de afuera del círculo, oscurecido: así se ve qué queda dentro. */
		+ '.ec-circulo{position:absolute;left:10%;top:10%;width:80%;height:80%;border-radius:50%;pointer-events:none;'
		+ 'box-shadow:0 0 0 999px rgba(15,23,42,.62);outline:4px solid ' + ARO + ';outline-offset:0}'
		+ '.ec-zoom{display:flex;align-items:center;gap:.5rem}'
		+ '.ec-zoom input{flex:1}'
		+ '.ec-redondo{flex:0 0 auto;width:2.75rem;height:2.75rem;border-radius:50%;display:inline-grid;place-items:center;padding:0}'
		+ '.ec-atajos{display:grid;grid-template-columns:1fr 1fr;gap:.5rem}'
		+ '.ec-atajos .btn{min-height:2.75rem}'
		+ '.ec-fondo{display:flex;align-items:center;gap:.5rem;flex-wrap:wrap}'
		+ '.ec-fondo__titulo{font-size:.8rem;font-weight:600;color:var(--bs-secondary-color);margin-right:.25rem}'
		+ '.ec-color{width:2.5rem;height:2.5rem;border-radius:50%;border:2px solid var(--bs-border-color);padding:0;position:relative;overflow:hidden}'
		+ '.ec-color[aria-pressed="true"]{border-color:var(--bs-primary);box-shadow:0 0 0 .2rem rgba(13,110,253,.3)}'
		+ '.ec-color input{position:absolute;inset:-.5rem;width:3.5rem;height:3.5rem;opacity:0;cursor:pointer}'
		+ '.ec-color i{position:absolute;inset:0;display:grid;place-items:center;font-size:.85rem;color:#fff;mix-blend-mode:difference}'
		+ '.ec-ayuda{font-size:.8rem;color:var(--bs-secondary-color);text-align:center;margin:0}'
		+ '.ec-error{font-size:.85rem}'
		+ '.ec-acciones{display:grid;grid-template-columns:1fr 2fr;gap:.5rem;position:sticky;bottom:0;padding:.75rem 0 .25rem;'
		+ 'background:var(--bs-body-bg);margin-top:auto}'
		+ '.ec-acciones .btn{min-height:2.9rem;font-weight:600}';

	function estilos() {
		if (document.getElementById('ec-estilos')) { return; }
		var s = document.createElement('style'); s.id = 'ec-estilos'; s.textContent = CSS;
		document.head.appendChild(s);
	}

	/* La imagen en un lienzo chico (para mirar bordes y esquinas sin
	   pasear por millones de puntos). */
	function lienzo(img, max) {
		var k = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
		var c = document.createElement('canvas');
		c.width = Math.max(1, Math.round(img.naturalWidth * k)); c.height = Math.max(1, Math.round(img.naturalHeight * k));
		var x = c.getContext('2d', { willReadFrequently: true });
		x.drawImage(img, 0, 0, c.width, c.height);
		return { w: c.width, h: c.height, datos: x.getImageData(0, 0, c.width, c.height).data };
	}

	/* Lo mismo que mira el servidor (convocatoria_fondo_transparente): 200
	   puntos del borde; transparente si lo es al menos el 30 %. */
	function esTransparente(img) {
		var l = lienzo(img, 400), total = 0, claros = 0;
		var alfa = function (x, y) { return l.datos[(y * l.w + x) * 4 + 3]; };
		for (var i = 0; i < 50; i++) {
			var px = Math.round((l.w - 1) * i / 49), py = Math.round((l.h - 1) * i / 49);
			[[px, 0], [px, l.h - 1], [0, py], [l.w - 1, py]].forEach(function (p) {
				total++; if (alfa(p[0], p[1]) <= 54) { claros++; }
			});
		}
		return claros >= total * 0.3;
	}

	/* Color de las esquinas (sobre blanco) y si se parecen: logo con fondo liso.
	   Igual que convocatoria_esquinas() en el servidor. */
	function esquinas(img) {
		var l = lienzo(img, 200), esq = [];
		[[0, 0], [l.w - 1, 0], [0, l.h - 1], [l.w - 1, l.h - 1]].forEach(function (p) {
			var i = (p[1] * l.w + p[0]) * 4, t = 1 - l.datos[i + 3] / 255;
			esq.push([0, 1, 2].map(function (k) { return Math.round(l.datos[i + k] * (1 - t) + 255 * t); }));
		});
		var liso = esq.every(function (e) {
			return Math.abs(e[0] - esq[0][0]) + Math.abs(e[1] - esq[0][1]) + Math.abs(e[2] - esq[0][2]) <= 60;
		});
		var prom = [0, 1, 2].map(function (k) { return Math.round(esq.reduce(function (s, e) { return s + e[k]; }, 0) / 4); });
		return { liso: liso, color: hex(prom) };
	}
	function hex(rgb) { return '#' + rgb.map(function (v) { return ('0' + v.toString(16)).slice(-2); }).join('').toUpperCase(); }

	function cargar(file) {
		return new Promise(function (ok, mal) {
			var url = URL.createObjectURL(file), img = new Image();
			img.onload = function () { URL.revokeObjectURL(url); ok(img); };
			img.onerror = function () { URL.revokeObjectURL(url); mal(new Error('No se pudo leer la imagen.')); };
			img.src = url;
		});
	}

	var acotar = function (v, a, b) { return Math.max(a, Math.min(b, v)); };
	var redondear = function (v) { return Math.round(v * 10000) / 10000; };
	var uid = 0;

	function editor(host, img, op) {
		op = op || {};
		estilos();
		var id = 'ec' + (++uid);
		var sw = img.naturalWidth, sh = img.naturalHeight;
		var esq = esquinas(img);
		var zCompleto = Math.max(sw, sh) / Math.sqrt(sw * sw + sh * sh);   /* entera dentro del círculo */
		var zLlenar = Math.max(sw, sh) / Math.min(sw, sh);                  /* llena el círculo */
		/* Lo que propone al abrir (lo mismo que el servidor sin encuadre).
		   Al reajustar uno ya guardado, el cuadrado guardado tal cual. */
		var e = op.reajuste ? { zoom: 1, x: 0, y: 0, fondo: esq.color }
			: (esq.liso ? { zoom: 0.8, x: 0, y: 0, fondo: esq.color } : { zoom: zLlenar, x: 0, y: 0, fondo: '#FFFFFF' });
		e.zoom = acotar(e.zoom, ZMIN, ZMAX);

		host.innerHTML = ''
			+ '<div class="ec">'
			+ '  <div class="ec-escena" id="' + id + 'Escena" tabindex="0" role="application"'
			+ '       aria-label="Vista del escudo en el círculo. Arrastre para moverlo; flechas para moverlo, más y menos para el tamaño." aria-describedby="' + id + 'Ayuda">'
			+ '    <span class="ec-circulo"></span>'
			+ '  </div>'
			+ '  <p class="ec-ayuda" id="' + id + 'Ayuda"><i class="fas fa-hand-pointer me-1" aria-hidden="true"></i>Arrastre para moverlo · pellizque o use la barra para el tamaño</p>'
			+ '  <div class="ec-zoom">'
			+ '    <button type="button" class="btn btn-outline-secondary ec-redondo" data-ec="menos" aria-label="Reducir"><i class="fas fa-minus" aria-hidden="true"></i></button>'
			+ '    <label class="visually-hidden" for="' + id + 'Zoom">Tamaño del escudo</label>'
			+ '    <input type="range" class="form-range" id="' + id + 'Zoom" min="0" max="1000" step="1">'
			+ '    <button type="button" class="btn btn-outline-secondary ec-redondo" data-ec="mas" aria-label="Agrandar"><i class="fas fa-plus" aria-hidden="true"></i></button>'
			+ '  </div>'
			+ '  <div class="ec-atajos">'
			+ '    <button type="button" class="btn btn-outline-primary" data-ec="completo"><i class="fas fa-compress me-1" aria-hidden="true"></i>Completo</button>'
			+ '    <button type="button" class="btn btn-outline-primary" data-ec="llenar"><i class="fas fa-expand me-1" aria-hidden="true"></i>Llenar</button>'
			+ '  </div>'
			+ '  <div class="ec-fondo" role="group" aria-label="Color del fondo">'
			+ '    <span class="ec-fondo__titulo">Fondo</span>'
			+ '    <button type="button" class="ec-color" data-color="' + esq.color + '" style="background:' + esq.color + '" aria-label="Color de la imagen" title="Color de la imagen"></button>'
			+ (esq.color !== '#FFFFFF' ? '    <button type="button" class="ec-color" data-color="#FFFFFF" style="background:#FFFFFF" aria-label="Blanco" title="Blanco"></button>' : '')
			+ '    <button type="button" class="ec-color" data-color="#13294B" style="background:#13294B" aria-label="Azul oscuro" title="Azul oscuro"></button>'
			+ '    <span class="ec-color" data-color="" title="Otro color" style="background:conic-gradient(red,yellow,lime,cyan,blue,magenta,red)">'
			+ '      <i class="fas fa-eyedropper" aria-hidden="true"></i>'
			+ '      <input type="color" aria-label="Otro color" value="' + e.fondo.toLowerCase() + '"></span>'
			+ '  </div>'
			+ '  <div class="alert alert-danger py-2 px-3 mb-0 ec-error" role="alert" hidden></div>'
			+ '  <div class="ec-acciones">'
			+ '    <button type="button" class="btn btn-outline-secondary" data-ec="cancelar">Cancelar</button>'
			+ '    <button type="button" class="btn btn-primary" data-ec="guardar"><i class="fas fa-check me-1" aria-hidden="true"></i>Guardar escudo</button>'
			+ '  </div>'
			+ '</div>';

		/* Todo se engancha a la raíz de ESTE editor, no al contenedor: al
		   cerrarlo se va con ella. (Enganchado al contenedor, cada editor
		   abierto dejaba un oyente vivo con su imagen, y «Guardar» subía
		   también las imágenes anteriores.) */
		var raiz = host.querySelector('.ec'), cerrado = false, enviando = false;
		var q = function (s) { return raiz.querySelector(s); };
		var escena = q('.ec-escena'), zoom = q('input[type=range]'), error = q('.ec-error');
		var colorLibre = q('input[type=color]');
		/* La misma imagen ya cargada (su URL blob: ya se liberó). */
		var foto = img;
		foto.alt = ''; foto.draggable = false; foto.removeAttribute('style');
		escena.insertBefore(foto, escena.firstChild);

		/* El círculo es el 80 % de la escena; todo se mide en su diámetro. */
		function pintar() {
			var W = escena.clientWidth, D = W * 0.8;
			var k = Math.min(D / sw, D / sh) * e.zoom, dw = sw * k, dh = sh * k;
			foto.style.width = dw + 'px'; foto.style.height = dh + 'px';
			foto.style.left = (W / 2 + e.x * D - dw / 2) + 'px';
			foto.style.top = (W / 2 + e.y * D - dh / 2) + 'px';
			escena.style.background = e.fondo;
			zoom.value = Math.round(1000 * Math.log(e.zoom / ZMIN) / Math.log(ZMAX / ZMIN));
			zoom.setAttribute('aria-valuetext', Math.round(e.zoom * 100) + ' %');
			raiz.querySelectorAll('.ec-color').forEach(function (b) {
				var c = b.getAttribute('data-color');
				b.setAttribute('aria-pressed', String(c ? c === e.fondo : !raiz.querySelector('.ec-color[data-color="' + e.fondo + '"]')));
			});
		}
		function zoomA(z) { e.zoom = acotar(z, ZMIN, ZMAX); pintar(); }
		function mover(dx, dy) { e.x = acotar(e.x + dx, -MOVER, MOVER); e.y = acotar(e.y + dy, -MOVER, MOVER); pintar(); }

		/* Arrastrar (un dedo o el ratón) y pellizcar (dos dedos). */
		var dedos = new Map();
		var distancia = function () { var p = Array.from(dedos.values()); return Math.hypot(p[0].x - p[1].x, p[0].y - p[1].y); };
		escena.addEventListener('pointerdown', function (ev) {
			escena.setPointerCapture(ev.pointerId);
			dedos.set(ev.pointerId, { x: ev.clientX, y: ev.clientY });
			escena.classList.add('is-arrastrando');
		});
		escena.addEventListener('pointermove', function (ev) {
			var antes = dedos.get(ev.pointerId);
			if (!antes) { return; }
			var D = escena.clientWidth * 0.8;
			if (dedos.size === 1) {
				dedos.set(ev.pointerId, { x: ev.clientX, y: ev.clientY });
				mover((ev.clientX - antes.x) / D, (ev.clientY - antes.y) / D);
			} else if (dedos.size === 2) {
				var d0 = distancia();
				dedos.set(ev.pointerId, { x: ev.clientX, y: ev.clientY });
				var d1 = distancia();
				if (d0 > 0) { e.zoom = acotar(e.zoom * d1 / d0, ZMIN, ZMAX); }
				mover((ev.clientX - antes.x) / D / 2, (ev.clientY - antes.y) / D / 2);
			}
		});
		var soltar = function (ev) { dedos.delete(ev.pointerId); if (!dedos.size) { escena.classList.remove('is-arrastrando'); } };
		escena.addEventListener('pointerup', soltar);
		escena.addEventListener('pointercancel', soltar);
		escena.addEventListener('wheel', function (ev) { ev.preventDefault(); zoomA(e.zoom * Math.exp(-ev.deltaY * 0.0015)); }, { passive: false });
		escena.addEventListener('keydown', function (ev) {
			var paso = ev.shiftKey ? 0.1 : 0.02, k = ev.key;
			if (k === 'ArrowLeft') { mover(-paso, 0); } else if (k === 'ArrowRight') { mover(paso, 0); }
			else if (k === 'ArrowUp') { mover(0, -paso); } else if (k === 'ArrowDown') { mover(0, paso); }
			else if (k === '+' || k === '=') { zoomA(e.zoom * 1.1); } else if (k === '-' || k === '_') { zoomA(e.zoom / 1.1); }
			else { return; }
			ev.preventDefault();
		});
		zoom.addEventListener('input', function () { zoomA(ZMIN * Math.pow(ZMAX / ZMIN, zoom.value / 1000)); });

		/* Botones y colores. */
		raiz.addEventListener('click', function (ev) {
			var b = ev.target.closest('[data-ec], button.ec-color');
			if (cerrado || !b || !raiz.contains(b)) { return; }
			var que = b.getAttribute('data-ec');
			if (que === 'menos') { zoomA(e.zoom / 1.15); }
			else if (que === 'mas') { zoomA(e.zoom * 1.15); }
			else if (que === 'completo') { e.x = 0; e.y = 0; zoomA(zCompleto); }
			else if (que === 'llenar') { e.x = 0; e.y = 0; zoomA(zLlenar); }
			else if (que === 'cancelar') { if (op.alCancelar) { op.alCancelar(); } }
			else if (que === 'guardar') { guardar(b); }
			else if (b.classList.contains('ec-color')) { e.fondo = b.getAttribute('data-color'); pintar(); }
		});
		colorLibre.addEventListener('input', function () { e.fondo = colorLibre.value.toUpperCase(); pintar(); });

		/* Una sola subida a la vez: un doble toque no la repite. */
		function guardar(btn) {
			if (!op.alGuardar || enviando || cerrado) { return; }
			enviando = true;
			error.hidden = true;
			var html = btn.innerHTML;
			btn.disabled = true;
			btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Guardando…';
			Promise.resolve(op.alGuardar({ zoom: redondear(e.zoom), x: redondear(e.x), y: redondear(e.y), fondo: e.fondo }))
				.then(function (r) {
					enviando = false;
					if (cerrado) { return; }
					btn.disabled = false; btn.innerHTML = html;
					if (r !== true) { error.textContent = r || 'No se guardó el escudo.'; error.hidden = false; }
				}, function () {
					enviando = false;
					if (cerrado) { return; }
					btn.disabled = false; btn.innerHTML = html;
					error.textContent = 'No se guardó el escudo. Revise la conexión.'; error.hidden = false;
				});
		}

		/* La escena mide lo que mida el contenedor (modal recién abierto, giro del celular). */
		var ro = window.ResizeObserver ? new ResizeObserver(pintar) : null;
		if (ro) { ro.observe(escena); } else { window.addEventListener('resize', pintar); }
		pintar();

		return {
			enfocar: function () { pintar(); escena.focus({ preventScroll: true }); },
			cerrar: function () {
				if (cerrado) { return; }
				cerrado = true;
				if (ro) { ro.disconnect(); } else { window.removeEventListener('resize', pintar); }
				if (raiz.parentNode === host) { host.removeChild(raiz); }
			}
		};
	}

	/* Los campos que espera convocatoriaAjax.php › subir_escudo_rival. */
	function campos(enc) {
		return { circulo_zoom: enc.zoom, circulo_x: enc.x, circulo_y: enc.y, circulo_fondo: enc.fondo };
	}

	/* «…_c.jpg»: guardado sin fondo transparente; va en el círculo. */
	function enCirculo(url) { return /_c\.jpg(\?|$)/.test(url || ''); }

	/* Un escudo ya guardado, como archivo, para volver a ajustarlo. */
	function desdeUrl(url) {
		return fetch(url, { credentials: 'same-origin' }).then(function (r) {
			if (!r.ok) { throw new Error('No se pudo abrir el escudo guardado.'); }
			return r.blob();
		}).then(function (b) { return new File([b], 'escudo.jpg', { type: b.type || 'image/jpeg' }); });
	}

	window.EscudoCirculo = { cargar: cargar, esTransparente: esTransparente, editor: editor, campos: campos, enCirculo: enCirculo, desdeUrl: desdeUrl };
})();
